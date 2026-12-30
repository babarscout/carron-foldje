<?php
declare(strict_types=1);

/** A süti útvonala a játék tényleges mappája, bármilyen néven is telepítették. */
function auth_cookie_path(): string
{
    $directory = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
    $directory = (string) preg_replace('#/auth$#Di', '', rtrim($directory, '/'));
    return implode('/', array_map('rawurlencode', explode('/', $directory))) . '/';
}

function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', '1800');
    session_name('carron_auth_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => auth_cookie_path(),
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
    $now = time();
    if (isset($_SESSION['auth_user_id'], $_SESSION['auth_last_activity']) && $now - (int) $_SESSION['auth_last_activity'] > 1800) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['auth_last_activity'] = $now;
}

function auth_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
}

function auth_is_logged_in(): bool
{
    return isset($_SESSION['auth_user_id'], $_SESSION['auth_role']) && is_int($_SESSION['auth_user_id']);
}

function auth_is_admin(): bool
{
    return auth_is_logged_in() && ($_SESSION['auth_role'] ?? '') === 'admin';
}

function auth_admin_mode(): bool
{
    return auth_is_admin() && ($_SESSION['admin_mode'] ?? false) === true;
}

/** A tulajdonos az owner-config.php-ban rögzített fiók. Csak ő oszthat adminjogot. */
function auth_is_owner(): bool
{
    $config = require dirname(__DIR__) . '/owner-config.php';
    $owner = is_array($config) ? trim((string) ($config['owner_username'] ?? '')) : '';
    return $owner !== '' && auth_is_admin() && mb_strtolower($owner) === mb_strtolower((string) ($_SESSION['auth_username'] ?? ''));
}

/** A regisztrált fiókok a tulajdonosnak; jelszó és játékkulcs nélkül. */
function auth_players(PDO $db): array
{
    return $db->query('SELECT id,username,role,is_active,created_at FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
}

/** Adminjog adása vagy visszavétele. A változás a játékos következő kérésénél már él. */
function auth_set_role(PDO $db, int $id, bool $admin): string
{
    if (!auth_is_owner()) throw new AuthUserError('Adminjogot csak a tulajdonos adhat.');
    if ($id === (int) $_SESSION['auth_user_id']) throw new AuthUserError('A saját adminjogodat nem módosíthatod.');
    $q = $db->prepare('SELECT username,is_active FROM users WHERE id=:id');
    $q->execute(['id' => $id]);
    $user = $q->fetch(PDO::FETCH_ASSOC);
    if (!$user || !(int) $user['is_active']) throw new AuthUserError('Nincs ilyen aktív játékos.');
    $db->beginTransaction();
    try {
        $q = $db->prepare('UPDATE users SET role=:role,updated_at=CURRENT_TIMESTAMP WHERE id=:id AND role<>:same');
        $q->execute(['role' => $admin ? 'admin' : 'player', 'same' => $admin ? 'admin' : 'player', 'id' => $id]);
        if ($q->rowCount() === 1) $db->prepare('INSERT INTO auth_audit(user_id,event,detail) VALUES(:id,:event,:detail)')->execute(['id' => $id, 'event' => $admin ? 'admin_granted' : 'admin_revoked', 'detail' => 'A tulajdonos művelete a Fejlesztői fülön']);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    return $user['username'] . ($admin ? ' mostantól admin.' : ' már nem admin.');
}

/** A munkamenet jogait minden kéréskor a központi adatbázisból frissítjük. */
function auth_refresh_identity(PDO $db): void
{
    if (!isset($_SESSION['auth_user_id'])) {
        return;
    }
    $q = $db->prepare('SELECT username, role, game_key, game_status, is_active FROM users WHERE id=:id');
    $q->execute(['id' => (int) $_SESSION['auth_user_id']]);
    $user = $q->fetch();
    if (!$user || !(int) $user['is_active']) {
        $_SESSION = [];
        session_regenerate_id(true);
        return;
    }
    $_SESSION['auth_username'] = $user['username'];
    $_SESSION['auth_role'] = $user['role'];
    $_SESSION['auth_game_key'] = $user['game_key'];
    $_SESSION['auth_game_status'] = $user['game_status'];
    if ($user['role'] !== 'admin') {
        unset($_SESSION['admin_mode']);
    }
}

function auth_csrf_token(): string
{
    if (!isset($_SESSION['auth_csrf']) || !is_string($_SESSION['auth_csrf'])) {
        $_SESSION['auth_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['auth_csrf'];
}

function auth_check_csrf(): void
{
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals(auth_csrf_token(), $token)) {
        throw new AuthUserError('Érvénytelen vagy lejárt biztonsági token. Töltsd újra az oldalt.');
    }
}

final class AuthUserError extends RuntimeException
{
}

function auth_escape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function auth_flash(?string $message = null, bool $error = false): ?array
{
    if ($message !== null) {
        $_SESSION['auth_flash'] = ['message' => $message, 'error' => $error];
        return null;
    }
    $value = $_SESSION['auth_flash'] ?? null;
    unset($_SESSION['auth_flash']);
    return is_array($value) ? $value : null;
}

function auth_redirect(string $view = ''): never
{
    header('Location: index.php' . ($view !== '' ? '?view=' . rawurlencode($view) : ''));
    exit;
}

function auth_password_algorithm(): string|int
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}
