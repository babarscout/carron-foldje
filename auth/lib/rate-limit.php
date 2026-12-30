<?php
declare(strict_types=1);

function auth_rate_limits(): array
{
    return [
        'login_username' => ['max' => 5, 'window' => 900],
        'login_ip' => ['max' => 20, 'window' => 900],
        'register_username' => ['max' => 3, 'window' => 3600],
        'register_ip' => ['max' => 10, 'window' => 3600],
    ];
}

function auth_rate_subjects(PDO $db, string $username, string $ip, string $action): array
{
    $secret = $db->query("SELECT value FROM auth_settings WHERE key='rate_hmac_key'")->fetchColumn();
    if (!is_string($secret) || strlen($secret) < 32) {
        throw new RuntimeException('A próbálkozáskorlátozás konfigurációja hiányzik.');
    }
    $normalizedUsername = function_exists('mb_strtolower') ? mb_strtolower(trim($username), 'UTF-8') : strtolower(trim($username));
    $validIp = filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
    return [
        [$action . '_username', hash_hmac('sha256', $normalizedUsername, $secret)],
        [$action . '_ip', hash_hmac('sha256', $validIp, $secret)],
    ];
}

function auth_rate_blocked(PDO $db, string $username, string $ip, string $action): bool
{
    $now = time();
    $q = $db->prepare('SELECT blocked_until FROM auth_rate_limits WHERE scope=:scope AND subject_hash=:subject');
    foreach (auth_rate_subjects($db, $username, $ip, $action) as [$scope, $subject]) {
        $q->execute(['scope' => $scope, 'subject' => $subject]);
        if ((int) $q->fetchColumn() > $now) {
            return true;
        }
    }
    return false;
}

function auth_rate_record_failure(PDO $db, string $username, string $ip, string $action): void
{
    $now = time();
    $limits = auth_rate_limits();
    $db->beginTransaction();
    try {
        $cleanup = $db->prepare('DELETE FROM auth_rate_limits WHERE updated_at < :cutoff');
        $cleanup->execute(['cutoff' => $now - 604800]);
        $read = $db->prepare('SELECT failures,window_started_at FROM auth_rate_limits WHERE scope=:scope AND subject_hash=:subject');
        $write = $db->prepare('INSERT INTO auth_rate_limits(scope,subject_hash,failures,window_started_at,blocked_until,updated_at) VALUES(:scope,:subject,:failures,:window,:blocked,:now) ON CONFLICT(scope,subject_hash) DO UPDATE SET failures=excluded.failures,window_started_at=excluded.window_started_at,blocked_until=excluded.blocked_until,updated_at=excluded.updated_at');
        foreach (auth_rate_subjects($db, $username, $ip, $action) as [$scope, $subject]) {
            $limit = $limits[$scope];
            $read->execute(['scope' => $scope, 'subject' => $subject]);
            $previous = $read->fetch();
            $resetWindow = !$previous || ($now - (int) $previous['window_started_at']) >= $limit['window'];
            $window = $resetWindow ? $now : (int) $previous['window_started_at'];
            $failures = $resetWindow ? 1 : (int) $previous['failures'] + 1;
            $blockedUntil = $failures >= $limit['max'] ? $window + $limit['window'] : 0;
            $write->execute(['scope' => $scope, 'subject' => $subject, 'failures' => $failures, 'window' => $window, 'blocked' => $blockedUntil, 'now' => $now]);
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}
