<?php
declare(strict_types=1);

function admin_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('carron_admin_session');
    session_set_cookie_params([
        'lifetime' => 0,
        // Az admin mappa tényleges útvonala, bármilyen néven is telepítették a játékot.
        'path' => implode('/', array_map('rawurlencode', explode('/', rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/')))) . '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function admin_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
}

function admin_csrf_token(): string
{
    if (!isset($_SESSION['admin_csrf']) || !is_string($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['admin_csrf'];
}

function admin_check_csrf(): void
{
    $submitted = $_POST['csrf'] ?? '';
    if (!is_string($submitted) || !hash_equals(admin_csrf_token(), $submitted)) {
        throw new RuntimeException('A biztonsági token lejárt vagy érvénytelen. Töltsd újra az oldalt.');
    }
}

function admin_authenticated(): bool
{
    return isset($_SESSION['admin_user_id']) && is_int($_SESSION['admin_user_id']);
}

function admin_is_local_request(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

function admin_escape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_flash(?string $message = null, string $kind = 'success'): ?array
{
    if ($message !== null) {
        $_SESSION['admin_flash'] = ['message' => $message, 'kind' => $kind];
        return null;
    }
    $flash = $_SESSION['admin_flash'] ?? null;
    unset($_SESSION['admin_flash']);
    return is_array($flash) ? $flash : null;
}

function admin_redirect(string $query = ''): never
{
    header('Location: index.php' . ($query !== '' ? '?' . $query : ''));
    exit;
}

function admin_post_text(string $key, int $maxLength = 200): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if ($value === '' || mb_strlen($value) > $maxLength) {
        throw new RuntimeException('Töltsd ki a kötelező mezőket, és tartsd be a megadott hosszkorlátot.');
    }
    return $value;
}

function admin_field_key(string $value): string
{
    $value = strtolower(trim($value));
    if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/', $value)) {
        throw new RuntimeException('A mezőkód angol kisbetűvel kezdődjön, és csak kisbetűt, számot vagy aláhúzást tartalmazzon.');
    }
    return $value;
}
