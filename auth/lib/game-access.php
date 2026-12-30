<?php
declare(strict_types=1);

final class GameAccessError extends RuntimeException
{
    public function __construct(public readonly int $httpStatus, string $message)
    {
        parent::__construct($message);
    }
}

/** Reject request-supplied database identifiers instead of silently accepting them. */
function game_request_has_untrusted_game_key(): bool
{
    if (array_key_exists('game_key', $_GET) || array_key_exists('game_key', $_POST) || array_key_exists('game_key', $_COOKIE)) {
        return true;
    }
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_starts_with($contentType, 'application/json')) {
        $payload = json_decode((string) file_get_contents('php://input'), true);
        return is_array($payload) && array_key_exists('game_key', $payload);
    }
    return false;
}

/** Resolve the player's database only from the authenticated central account row. */
function game_open_for_authenticated_user(PDO $accounts): PDO
{
    if (!auth_is_logged_in()) {
        throw new GameAccessError(401, 'A játék használatához jelentkezz be.');
    }

    $q = $accounts->prepare('SELECT username, role, game_key, game_status, is_active FROM users WHERE id = :id');
    $q->execute(['id' => (int) $_SESSION['auth_user_id']]);
    $user = $q->fetch();
    if (!$user || !(int) $user['is_active']) {
        $_SESSION = [];
        session_regenerate_id(true);
        throw new GameAccessError(401, 'A bejelentkezés lejárt. Jelentkezz be újra.');
    }

    $_SESSION['auth_username'] = $user['username'];
    $_SESSION['auth_role'] = $user['role'];
    $_SESSION['auth_game_key'] = $user['game_key'];
    $_SESSION['auth_game_status'] = $user['game_status'];
    if ($user['role'] !== 'admin') {
        unset($_SESSION['admin_mode']);
    }

    if ($user['game_status'] !== 'active') {
        throw new GameAccessError(403, 'A játékfiók még nem aktív.');
    }

    try {
        // The key comes from the authenticated account row, never from request data.
        // Régebbi sémájú mentést megnyitás előtt (biztonsági másolattal) frissítünk.
        player_game_upgrade((string) $user['game_key']);
        return player_game_open((string) $user['game_key']);
    } catch (Throwable $error) {
        error_log('[CarronGame] A játékosadatbázis nem nyitható meg (' . get_class($error) . '): ' . $error->getMessage());
        throw new GameAccessError(503, 'A játékadatbázis jelenleg nem érhető el.');
    }
}
