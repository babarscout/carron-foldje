<?php
declare(strict_types=1);

require __DIR__ . '/lib/session.php';
auth_start_session();
auth_headers();
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/rate-limit.php';
require __DIR__ . '/lib/game-database.php';

try {
    $db = auth_db();
    auth_refresh_identity($db);
} catch (Throwable $error) {
    error_log('[CarronAuth] adatbázis-elérés sikertelen (' . get_class($error) . '): ' . $error->getMessage());
    http_response_code(503);
    ?><!doctype html><html lang="hu"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fiókrendszer hiba</title><link rel="stylesheet" href="assets/auth.css"><body><main class="box"><h1>A fiókrendszer átmenetileg nem érhető el</h1><p>Próbáld meg később. A részleteket a szervernapló tartalmazza.</p></main></body></html><?php
    exit;
}

$view = (string) ($_GET['view'] ?? (auth_is_logged_in() ? 'account' : 'login'));
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        auth_check_csrf();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'register') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $passwordAgain = (string) ($_POST['password_again'] ?? '');
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            if (auth_rate_blocked($db, $username, $ip, 'register')) {
                throw new AuthUserError('A regisztráció átmenetileg nem érhető el. Próbáld meg később.');
            }
            if (!preg_match('/^[\pL\pN_.-]{3,60}$/u', $username)) {
                auth_rate_record_failure($db, $username, $ip, 'register');
                throw new AuthUserError('A regisztrációs adatok nem megfelelőek.');
            }
            if (strlen($password) < 12 || strlen($password) > 1024) {
                auth_rate_record_failure($db, $username, $ip, 'register');
                throw new AuthUserError('A regisztrációs adatok nem megfelelőek.');
            }
            if (!hash_equals($password, $passwordAgain)) {
                auth_rate_record_failure($db, $username, $ip, 'register');
                throw new AuthUserError('A regisztrációs adatok nem megfelelőek.');
            }
            $gameKey = bin2hex(random_bytes(16));
            $db->beginTransaction();
            $gameCreated = false;
            try {
                $q = $db->prepare("INSERT INTO users(username,password_hash,role,game_key,game_status,is_active) VALUES(:username,:hash,'player',:game_key,'provisioning',0)");
                $q->execute(['username' => $username, 'hash' => password_hash($password, auth_password_algorithm()), 'game_key' => $gameKey]);
                $userId = (int) $db->lastInsertId();
                player_game_create($gameKey);
                $gameCreated = true;
                $ready = $db->prepare("UPDATE users SET game_status='active',is_active=1,updated_at=CURRENT_TIMESTAMP WHERE id=:id AND role='player'");
                $ready->execute(['id' => $userId]);
                if ($ready->rowCount() !== 1) {
                    throw new RuntimeException('A játékosfiók aktiválása sikertelen.');
                }
                $audit = $db->prepare("INSERT INTO auth_audit(user_id,event,detail) VALUES(:id,'registration','Játékosfiók és saját játékadatbázis létrehozva')");
                $audit->execute(['id' => $userId]);
                $db->commit();
            } catch (Throwable $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                if ($gameCreated) {
                    player_game_remove_created($gameKey);
                }
                throw $exception;
            }
            session_regenerate_id(true);
            $_SESSION['auth_user_id'] = $userId;
            $_SESSION['auth_username'] = $username;
            $_SESSION['auth_role'] = 'player';
            $_SESSION['auth_game_key'] = $gameKey;
            $_SESSION['auth_game_status'] = 'active';
            $_SESSION['auth_last_activity'] = time();
            unset($_SESSION['admin_mode']);
            $_SESSION['auth_csrf'] = bin2hex(random_bytes(32));
            auth_flash('A játékosfiók elkészült.');
            header('Location: ../index.php');
            exit;
        }
        if ($action === 'login') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            if (auth_rate_blocked($db, $username, $ip, 'login')) {
                throw new AuthUserError('A belépés átmenetileg nem érhető el. Próbáld meg később.');
            }
            $q = $db->prepare('SELECT id,username,password_hash,role,game_key,game_status FROM users WHERE username=:username COLLATE NOCASE AND is_active=1');
            $q->execute(['username' => $username]);
            $user = $q->fetch();
            if (!$user || !password_verify($password, $user['password_hash'])) {
                auth_rate_record_failure($db, $username, $ip, 'login');
                throw new AuthUserError('Hibás felhasználónév vagy jelszó.');
            }
            if (password_needs_rehash($user['password_hash'], auth_password_algorithm())) {
                $q = $db->prepare('UPDATE users SET password_hash=:hash,updated_at=CURRENT_TIMESTAMP WHERE id=:id');
                $q->execute(['hash' => password_hash($password, auth_password_algorithm()), 'id' => $user['id']]);
            }
            session_regenerate_id(true);
            $_SESSION['auth_user_id'] = (int) $user['id'];
            $_SESSION['auth_username'] = $user['username'];
            $_SESSION['auth_role'] = $user['role'];
            $_SESSION['auth_game_key'] = $user['game_key'];
            $_SESSION['auth_game_status'] = $user['game_status'];
            $_SESSION['auth_last_activity'] = time();
            unset($_SESSION['admin_mode']);
            $_SESSION['auth_csrf'] = bin2hex(random_bytes(32));
            auth_flash('Sikeres bejelentkezés.');
            if (($user['game_status'] ?? '') === 'active') {
                header('Location: ../index.php');
                exit;
            }
            auth_redirect('account');
        }
        if ($action === 'logout') {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $cookie = session_get_cookie_params();
                setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $cookie['path'], 'domain' => $cookie['domain'], 'secure' => $cookie['secure'], 'httponly' => true, 'samesite' => 'Strict']);
            }
            session_destroy();
            header('Location: index.php?view=login');
            exit;
        }
        if ($action === 'enter_game') {
            if (($_SESSION['auth_game_status'] ?? '') !== 'active') {
                throw new AuthUserError('A játékfiók még nem aktív, ezért a játék nem indítható el.');
            }
            unset($_SESSION['admin_mode']);
            header('Location: ../index.php');
            exit;
        }
        throw new AuthUserError('A kérés nem hajtható végre.');
    } catch (AuthUserError $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if (in_array($action, ['login', 'register'], true)) {
            try {
                auth_rate_record_failure($db, (string) ($_POST['username'] ?? ''), (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), $action);
            } catch (Throwable $rateError) {
                error_log('[CarronAuth] próbálkozáskorlátozás mentése sikertelen (' . get_class($rateError) . ').');
            }
        }
        error_log('[CarronAuth] adatbázis-művelet sikertelen (' . get_class($exception) . '): ' . $exception->getMessage());
        $error = 'A fiókművelet nem sikerült. Próbáld meg később.';
    } catch (Throwable $exception) {
        error_log('[CarronAuth] nem kezelt alkalmazáshiba (' . get_class($exception) . '): ' . $exception->getMessage());
        $error = 'Váratlan hiba történt. Próbáld meg később.';
    }
}

$flash = auth_flash();
$token = auth_csrf_token();
$userCount = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
$csrf = '<input type="hidden" name="csrf" value="' . auth_escape($token) . '">';
?><!doctype html>
<html lang="hu"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Carron földje – fiók</title><link rel="stylesheet" href="assets/auth.css"></head><body>
<main class="box">
  <header><a href="index.php">CARRON FÖLDJE</a><span>Fiók és belépés</span></header>
  <?php if ($error): ?><div class="notice error"><?= auth_escape($error) ?></div><?php endif; ?>
  <?php if ($flash): ?><div class="notice"><?= auth_escape($flash['message']) ?></div><?php endif; ?>
  <?php if (auth_is_logged_in()): ?>
    <h1>Saját fiók</h1><p>Bejelentkezve: <strong><?= auth_escape($_SESSION['auth_username'] ?? '') ?></strong></p><p>Szerepkör: <?= auth_is_admin() ? 'Adminisztrátor és játékos' : 'Játékos' ?></p>
    <?php if (($_SESSION['auth_game_status'] ?? '') === 'active'): ?>
      <form method="post" class="mode"><?= $csrf ?><input type="hidden" name="action" value="enter_game"><button>Belépés a játékba</button><p>Adminfióknál a játék bal felső sarkában válthatsz játékos- és adminnézet között.</p></form>
    <?php else: ?>
      <p class="notice">A játékfiók állapota: <?= auth_escape($_SESSION['auth_game_status'] ?? 'ismeretlen') ?>. A játék csak aktív fiókkal indítható.</p>
      <button disabled>Belépés a játékba</button>
    <?php endif; ?>
    <form method="post"><?= $csrf ?><input type="hidden" name="action" value="logout"><button class="secondary">Kijelentkezés</button></form>
  <?php elseif ($view === 'register'): ?>
    <h1>Játékosfiók létrehozása</h1><p>Minden nyilvános regisztráció normál játékosfiókot hoz létre.</p>
    <form method="post" class="stack"><?= $csrf ?><input type="hidden" name="action" value="register"><label>Felhasználónév<input name="username" minlength="3" maxlength="60" autocomplete="username" required></label><label>Jelszó<input name="password" type="password" minlength="12" autocomplete="new-password" required></label><label>Jelszó ismét<input name="password_again" type="password" minlength="12" autocomplete="new-password" required></label><button>Regisztráció</button></form><p>Már van fiókod? <a href="index.php?view=login">Bejelentkezés</a></p>
  <?php else: ?>
    <h1>Bejelentkezés</h1><?php if ($userCount === 0): ?><p>Még nincs fiók. <a href="index.php?view=register">Hozd létre az első játékosfiókot</a>.</p><?php endif; ?><form method="post" class="stack"><?= $csrf ?><input type="hidden" name="action" value="login"><label>Felhasználónév<input name="username" autocomplete="username" required></label><label>Jelszó<input name="password" type="password" autocomplete="current-password" required></label><button>Belépés</button></form><p>Új vagy itt? <a href="index.php?view=register">Regisztráció</a></p>
  <?php endif; ?>
  <footer>Az admin mód külön jogosultság-ellenőrzést igényel.</footer>
</main></body></html>
