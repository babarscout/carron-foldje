<?php
declare(strict_types=1);

require __DIR__ . '/lib/security.php';
admin_start_session();
admin_headers();
require __DIR__ . '/lib/db.php';

try {
    $db = admin_db();
} catch (Throwable $error) {
    http_response_code(503);
    ?><!doctype html><html lang="hu"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Admin adatbázis hiba</title><link rel="stylesheet" href="assets/admin.css"><body><main class="wrap"><section class="panel"><h1>Az adminadatbázis nem érhető el</h1><p><?= admin_escape($error->getMessage()) ?></p><p>A játék adatbázisát ez az oldal nem használja és nem módosítja.</p></section></main></body></html><?php
    exit;
}

function admin_return_target(): string
{
    $target = (string) ($_POST['return_to'] ?? '');
    if ($target === 'types') {
        return 'view=types';
    }
    if (preg_match('/^classes&type_id=([1-9][0-9]*)$/', $target, $m)) {
        return 'view=classes&type_id=' . $m[1];
    }
    if (preg_match('/^fields&scope=(type|class)&owner_id=([1-9][0-9]*)$/', $target, $m)) {
        return 'view=fields&scope=' . $m[1] . '&owner_id=' . $m[2];
    }
    return '';
}

function admin_field_owner(PDO $db, string $scope, int $ownerId): array
{
    if ($scope === 'type') {
        $q = $db->prepare('SELECT id, name FROM entity_types WHERE id = :id');
    } elseif ($scope === 'class') {
        $q = $db->prepare('SELECT c.id, c.name, t.name AS type_name FROM entity_classes c JOIN entity_types t ON t.id=c.type_id WHERE c.id = :id');
    } else {
        throw new RuntimeException('Érvénytelen mezőtulajdonos-típus.');
    }
    $q->execute(['id' => $ownerId]);
    $owner = $q->fetch();
    if (!$owner) {
        throw new RuntimeException('A kiválasztott adattípus vagy osztály nem található.');
    }
    return $owner;
}

function admin_transaction(PDO $db, callable $work): void
{
    $db->beginTransaction();
    try {
        $work();
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

$userCount = (int) $db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
$action = (string) ($_POST['action'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        admin_check_csrf();
        if ($action === 'setup') {
            if (!admin_is_local_request()) {
                throw new RuntimeException('Az első adminfiók kizárólag helyi gépről hozható létre.');
            }
            if ($userCount !== 0) {
                throw new RuntimeException('Az első adminfiók már létrejött.');
            }
            $username = admin_post_text('username', 60);
            if (!preg_match('/^[\pL\pN_.-]{3,60}$/u', $username)) {
                throw new RuntimeException('A felhasználónév 3–60 karakteres legyen; betű, szám, pont, kötőjel és aláhúzás használható.');
            }
            $password = (string) ($_POST['password'] ?? '');
            $passwordAgain = (string) ($_POST['password_again'] ?? '');
            if (strlen($password) < 12 || strlen($password) > 1024) {
                throw new RuntimeException('A jelszó legalább 12 karakteres legyen.');
            }
            if (!hash_equals($password, $passwordAgain)) {
                throw new RuntimeException('A két jelszó nem egyezik.');
            }
            $q = $db->prepare('INSERT INTO admin_users(username, password_hash) VALUES (:username, :hash)');
            $q->execute(['username' => $username, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['admin_user_id'] = (int) $db->lastInsertId();
            $_SESSION['admin_username'] = $username;
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            admin_flash('Az első adminfiók elkészült.');
            admin_redirect();
        }

        if ($action === 'login') {
            if ($userCount < 1) {
                throw new RuntimeException('Előbb hozd létre az első adminfiókot ezen a gépen.');
            }
            $username = admin_post_text('username', 60);
            $password = (string) ($_POST['password'] ?? '');
            $q = $db->prepare('SELECT id, username, password_hash FROM admin_users WHERE username = :username COLLATE NOCASE');
            $q->execute(['username' => $username]);
            $user = $q->fetch();
            if (!$user || !password_verify($password, $user['password_hash'])) {
                throw new RuntimeException('Hibás felhasználónév vagy jelszó.');
            }
            session_regenerate_id(true);
            $_SESSION['admin_user_id'] = (int) $user['id'];
            $_SESSION['admin_username'] = $user['username'];
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            admin_flash('Sikeres bejelentkezés.');
            admin_redirect();
        }

        if (!admin_authenticated()) {
            throw new RuntimeException('A művelethez be kell jelentkezni.');
        }
        if ($action === 'logout') {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
            }
            session_destroy();
            admin_redirect();
        }

        $target = admin_return_target();
        if ($action === 'type_save') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = admin_post_text('name', 120);
            $description = trim((string) ($_POST['description'] ?? ''));
            if (mb_strlen($description) > 2000) {
                throw new RuntimeException('A leírás legfeljebb 2000 karakter lehet.');
            }
            admin_transaction($db, static function () use ($db, $id, $name, $description): void {
                if ($id > 0) {
                    $q = $db->prepare("UPDATE entity_types SET name=:name, description=:description, updated_at=CURRENT_TIMESTAMP WHERE id=:id");
                    $q->execute(['name' => $name, 'description' => $description, 'id' => $id]);
                    if ($q->rowCount() < 1) {
                        $check = $db->prepare('SELECT 1 FROM entity_types WHERE id=:id');
                        $check->execute(['id' => $id]);
                        if (!$check->fetchColumn()) {
                            throw new RuntimeException('Az adattípus nem található.');
                        }
                    }
                } else {
                    $q = $db->prepare('INSERT INTO entity_types(name, description) VALUES (:name, :description)');
                    $q->execute(['name' => $name, 'description' => $description]);
                }
            });
            admin_flash($id > 0 ? 'Az adattípus frissült.' : 'Az adattípus létrejött.');
        } elseif ($action === 'type_delete') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
            admin_transaction($db, static function () use ($db, $id): void {
                $q = $db->prepare('DELETE FROM entity_types WHERE id=:id');
                $q->execute(['id' => $id]);
                if ($q->rowCount() !== 1) {
                    throw new RuntimeException('Az adattípus nem található.');
                }
            });
            admin_flash('Az adattípus és a hozzá tartozó alárendelt elemek törlődtek.');
        } elseif ($action === 'class_save') {
            $id = (int) ($_POST['id'] ?? 0);
            $typeId = (int) ($_POST['type_id'] ?? 0);
            $name = admin_post_text('name', 120);
            $description = trim((string) ($_POST['description'] ?? ''));
            if ($typeId < 1 || mb_strlen($description) > 2000) {
                throw new RuntimeException('Érvénytelen adattípus vagy túl hosszú leírás.');
            }
            admin_transaction($db, static function () use ($db, $id, $typeId, $name, $description): void {
                if ($id > 0) {
                    $q = $db->prepare('UPDATE entity_classes SET name=:name, description=:description, updated_at=CURRENT_TIMESTAMP WHERE id=:id AND type_id=:type_id');
                    $q->execute(['name' => $name, 'description' => $description, 'id' => $id, 'type_id' => $typeId]);
                    if ($q->rowCount() < 1) {
                        $check = $db->prepare('SELECT 1 FROM entity_classes WHERE id=:id AND type_id=:type_id');
                        $check->execute(['id' => $id, 'type_id' => $typeId]);
                        if (!$check->fetchColumn()) {
                            throw new RuntimeException('Az osztály nem található.');
                        }
                    }
                } else {
                    $q = $db->prepare('INSERT INTO entity_classes(type_id, name, description) VALUES (:type_id, :name, :description)');
                    $q->execute(['type_id' => $typeId, 'name' => $name, 'description' => $description]);
                }
            });
            admin_flash($id > 0 ? 'Az osztály frissült.' : 'Az osztály létrejött.');
        } elseif ($action === 'class_delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $typeId = (int) ($_POST['type_id'] ?? 0);
            admin_transaction($db, static function () use ($db, $id, $typeId): void {
                $q = $db->prepare('DELETE FROM entity_classes WHERE id=:id AND type_id=:type_id');
                $q->execute(['id' => $id, 'type_id' => $typeId]);
                if ($q->rowCount() !== 1) {
                    throw new RuntimeException('Az osztály nem található.');
                }
            });
            admin_flash('Az osztály és a hozzá tartozó alárendelt elemek törlődtek.');
        } elseif ($action === 'field_save') {
            $scope = (string) ($_POST['scope'] ?? '');
            $ownerId = (int) ($_POST['owner_id'] ?? 0);
            $owner = admin_field_owner($db, $scope, $ownerId);
            $id = (int) ($_POST['id'] ?? 0);
            $label = admin_post_text('label', 120);
            $key = admin_field_key((string) ($_POST['field_key'] ?? ''));
            $dataType = (string) ($_POST['data_type'] ?? '');
            $validTypes = ['text', 'integer', 'decimal', 'boolean', 'date', 'list', 'relation', 'composite'];
            if (!in_array($dataType, $validTypes, true)) {
                throw new RuntimeException('Ismeretlen mezőtípus.');
            }
            $isRequired = isset($_POST['is_required']) ? 1 : 0;
            $sortOrder = filter_var($_POST['sort_order'] ?? '0', FILTER_VALIDATE_INT);
            if ($sortOrder === false || $sortOrder < -100000 || $sortOrder > 100000) {
                throw new RuntimeException('A sorrend egész szám legyen −100000 és 100000 között.');
            }
            $configText = trim((string) ($_POST['config_json'] ?? '{}'));
            try {
                $config = json_decode($configText === '' ? '{}' : $configText, true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RuntimeException('A beállításoknak érvényes JSON-adatnak kell lenniük.');
            }
            if (!is_array($config) || mb_strlen($configText) > 10000) {
                throw new RuntimeException('A mező beállításai JSON-objektum vagy -lista legyenek, legfeljebb 10000 karakterrel.');
            }
            $configJson = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $parentId = (int) ($_POST['parent_field_id'] ?? 0);
            if ($parentId > 0) {
                if ($parentId === $id) {
                    throw new RuntimeException('Egy mező nem lehet saját almezője.');
                }
                $ownerColumn = ['type' => 'type_id', 'class' => 'class_id'][$scope];
                $parent = $db->prepare("SELECT id, data_type FROM field_definitions WHERE id=:id AND scope=:scope AND $ownerColumn=:owner_id");
                $parent->execute(['id' => $parentId, 'scope' => $scope, 'owner_id' => $ownerId]);
                $parentRow = $parent->fetch();
                if (!$parentRow || $parentRow['data_type'] !== 'composite') {
                    throw new RuntimeException('Az almező szülőjének azonos tulajdonosú összetett mezőnek kell lennie.');
                }
                if ($id > 0) {
                    $cycle = $db->prepare('WITH RECURSIVE descendants(id) AS (SELECT id FROM field_definitions WHERE parent_field_id=:id UNION ALL SELECT f.id FROM field_definitions f JOIN descendants d ON f.parent_field_id=d.id) SELECT 1 FROM descendants WHERE id=:parent_id');
                    $cycle->execute(['id' => $id, 'parent_id' => $parentId]);
                    if ($cycle->fetchColumn()) {
                        throw new RuntimeException('Az almező-hierarchia nem tartalmazhat kört.');
                    }
                }
            }
            $ownerColumn = ['type' => 'type_id', 'class' => 'class_id'][$scope];
            $ownerFields = ['type_id' => null, 'class_id' => null, 'instance_id' => null];
            $ownerFields[$ownerColumn] = $ownerId;
            $return = 'fields&scope=' . $scope . '&owner_id=' . $ownerId;
            admin_transaction($db, static function () use ($db, $id, $ownerFields, $scope, $key, $label, $dataType, $isRequired, $sortOrder, $configJson, $parentId): void {
                if ($id > 0) {
                    $q = $db->prepare('UPDATE field_definitions SET field_key=:field_key, label=:label, data_type=:data_type, is_required=:is_required, sort_order=:sort_order, config_json=:config_json, parent_field_id=:parent_field_id, updated_at=CURRENT_TIMESTAMP WHERE id=:id AND scope=:scope AND COALESCE(type_id,0)=COALESCE(:type_id,0) AND COALESCE(class_id,0)=COALESCE(:class_id,0)');
                    $q->execute(['field_key' => $key, 'label' => $label, 'data_type' => $dataType, 'is_required' => $isRequired, 'sort_order' => $sortOrder, 'config_json' => $configJson, 'parent_field_id' => $parentId ?: null, 'id' => $id, 'scope' => $scope, 'type_id' => $ownerFields['type_id'], 'class_id' => $ownerFields['class_id']]);
                    if ($q->rowCount() < 1) {
                        $check = $db->prepare('SELECT 1 FROM field_definitions WHERE id=:id AND scope=:scope AND COALESCE(type_id,0)=COALESCE(:type_id,0) AND COALESCE(class_id,0)=COALESCE(:class_id,0)');
                        $check->execute(['id' => $id, 'scope' => $scope, 'type_id' => $ownerFields['type_id'], 'class_id' => $ownerFields['class_id']]);
                        if (!$check->fetchColumn()) {
                            throw new RuntimeException('Az adatmező nem található.');
                        }
                    }
                } else {
                    $q = $db->prepare('INSERT INTO field_definitions(scope, type_id, class_id, field_key, label, data_type, is_required, sort_order, config_json, parent_field_id) VALUES (:scope, :type_id, :class_id, :field_key, :label, :data_type, :is_required, :sort_order, :config_json, :parent_field_id)');
                    $q->execute(['scope' => $scope, 'type_id' => $ownerFields['type_id'], 'class_id' => $ownerFields['class_id'], 'field_key' => $key, 'label' => $label, 'data_type' => $dataType, 'is_required' => $isRequired, 'sort_order' => $sortOrder, 'config_json' => $configJson, 'parent_field_id' => $parentId ?: null]);
                }
            });
            admin_flash($id > 0 ? 'Az adatmező frissült.' : 'Az adatmező létrejött.');
            admin_redirect('view=' . $return);
        } elseif ($action === 'field_delete') {
            $scope = (string) ($_POST['scope'] ?? '');
            $ownerId = (int) ($_POST['owner_id'] ?? 0);
            admin_field_owner($db, $scope, $ownerId);
            $id = (int) ($_POST['id'] ?? 0);
            $ownerColumn = ['type' => 'type_id', 'class' => 'class_id'][$scope];
            admin_transaction($db, static function () use ($db, $id, $scope, $ownerId, $ownerColumn): void {
                $q = $db->prepare("DELETE FROM field_definitions WHERE id=:id AND scope=:scope AND $ownerColumn=:owner_id");
                $q->execute(['id' => $id, 'scope' => $scope, 'owner_id' => $ownerId]);
                if ($q->rowCount() !== 1) {
                    throw new RuntimeException('Az adatmező nem található.');
                }
            });
            admin_flash('Az adatmező és almezői törlődtek.');
        } else {
            throw new RuntimeException('Ismeretlen művelet.');
        }
        admin_redirect($target);
    } catch (Throwable $error) {
        admin_flash($error instanceof PDOException ? 'Az adat nem menthető: ellenőrizd az egyedi neveket és a mezőértékeket.' : $error->getMessage(), 'error');
        admin_redirect(admin_return_target());
    }
}

$view = (string) ($_GET['view'] ?? 'home');
$allowedViews = ['home', 'types', 'classes', 'fields'];
if (!in_array($view, $allowedViews, true)) {
    $view = 'home';
}
$flash = admin_flash();
$token = admin_csrf_token();
$loggedIn = admin_authenticated();
$setupAllowed = !$loggedIn && $userCount === 0 && admin_is_local_request();
$postForm = static fn (string $postAction, string $return = ''): string => '<input type="hidden" name="csrf" value="' . admin_escape($token) . '"><input type="hidden" name="action" value="' . admin_escape($postAction) . '"><input type="hidden" name="return_to" value="' . admin_escape($return) . '">';

?><!doctype html>
<html lang="hu">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $loggedIn ? 'Adminisztráció – Carron földje' : 'Belépés – Carron földje admin' ?></title>
  <link rel="stylesheet" href="assets/admin.css">
  <script src="assets/admin.js" defer></script>
</head>
<body>
<?php if (!$loggedIn): ?>
  <main class="wrap login">
    <section class="hero"><p class="crumb">CARRON FÖLDJE · ADMINISZTRÁCIÓ</p><h1><?= $setupAllowed ? 'Első adminfiók létrehozása' : 'Adminisztrátori belépés' ?></h1><p class="muted">A játék saját SQLite-adatbázisát ez az adminfelület nem használja.</p></section>
    <?php if ($flash): ?><div class="flash <?= $flash['kind'] === 'error' ? 'error' : '' ?>"><?= admin_escape($flash['message']) ?></div><?php endif; ?>
    <?php if ($setupAllowed): ?>
      <section class="panel"><p>Az első fiók beállítása csak a helyi gépről engedélyezett. Használj legalább 12 karakteres, egyedi jelszót.</p><form method="post" class="formgrid">
        <?= $postForm('setup') ?>
        <div class="wide"><label for="username">Felhasználónév</label><input id="username" name="username" minlength="3" maxlength="60" autocomplete="username" required></div>
        <div><label for="password">Jelszó</label><input id="password" name="password" type="password" minlength="12" autocomplete="new-password" required></div>
        <div><label for="password_again">Jelszó ismét</label><input id="password_again" name="password_again" type="password" minlength="12" autocomplete="new-password" required></div>
        <div class="wide"><button>Adminfiók létrehozása</button></div>
      </form></section>
    <?php elseif ($userCount > 0): ?>
      <section class="panel"><form method="post" class="formgrid">
        <?= $postForm('login') ?>
        <div class="wide"><label for="username">Felhasználónév</label><input id="username" name="username" autocomplete="username" required></div>
        <div class="wide"><label for="password">Jelszó</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
        <div class="wide"><button>Bejelentkezés</button></div>
      </form></section>
    <?php else: ?>
      <section class="panel"><p>Az első adminfiókot csak a szerveren vagy a helyi gépen lehet létrehozni.</p></section>
    <?php endif; ?>
  </main>
<?php else: ?>
  <header class="topbar"><a class="brand" href="index.php">CARRON FÖLDJE <small>ADMINISZTRÁCIÓ</small></a><nav><a href="index.php">Kezdőlap</a><a href="index.php?view=types">Adattípusok</a><span class="muted"><?= admin_escape($_SESSION['admin_username'] ?? '') ?></span><form class="inline" method="post"><?= $postForm('logout') ?><button class="secondary small">Kilépés</button></form></nav></header>
  <main class="wrap">
    <?php if ($flash): ?><div class="flash <?= $flash['kind'] === 'error' ? 'error' : '' ?>"><?= admin_escape($flash['message']) ?></div><?php endif; ?>
    <?php if ($view === 'home'): ?>
      <?php
      $stats = [
          'Adattípus' => (int) $db->query('SELECT COUNT(*) FROM entity_types')->fetchColumn(),
          'Osztály' => (int) $db->query('SELECT COUNT(*) FROM entity_classes')->fetchColumn(),
          'Adatmező' => (int) $db->query('SELECT COUNT(*) FROM field_definitions')->fetchColumn(),
          'Példány' => (int) $db->query('SELECT COUNT(*) FROM entity_instances')->fetchColumn(),
      ];
      ?>
      <section class="hero"><p class="crumb">KÜLÖNÁLLÓ ADMINMODUL · 1. MODUL</p><h1>Adminisztrációs kezdőlap</h1><p class="muted">Az adattípusok, osztályok és bővíthető adatmezők kezelése. Az admin adatai a különálló <code>data/admin.sqlite</code> adatbázisban vannak.</p><p><a class="button" href="index.php?view=types">Adattípusok kezelése</a></p></section>
      <section class="grid"><?php foreach ($stats as $label => $count): ?><article class="stat"><b><?= $count ?></b><?= admin_escape($label) ?></article><?php endforeach; ?></section>
      <section class="panel"><h2>Az adminrendszer felépítése</h2><p class="muted">Az adatmező-séma támogatja a szöveg, egész szám, tizedes szám, igen/nem, dátum, lista, kapcsolat és összetett értékeket. Az összetett mezők további almezőket tartalmazhatnak. A példány- és kapcsolat-táblák elő vannak készítve; ezekhez még nincs adatkarbantartó képernyő.</p></section>
    <?php elseif ($view === 'types'): ?>
      <?php $types = $db->query('SELECT t.*, (SELECT COUNT(*) FROM entity_classes c WHERE c.type_id=t.id) AS class_count, (SELECT COUNT(*) FROM field_definitions f WHERE f.scope=\'type\' AND f.type_id=t.id) AS field_count FROM entity_types t ORDER BY t.name')->fetchAll(); ?>
      <p class="crumb"><a href="index.php">Kezdőlap</a> / Adattípusok</p><h1>Adattípusok</h1><p class="muted">Itt kezelhetők a kasztok és az azokhoz rendelt osztályok.</p>
      <section class="panel"><h2>Új kaszt</h2><form method="post" class="formgrid">
        <?= $postForm('type_save', 'types') ?>
        <div><label for="new_type_name">Kaszt neve</label><input id="new_type_name" name="name" maxlength="120" required></div>
        <div><label for="new_type_desc">Leírás</label><input id="new_type_desc" name="description" maxlength="2000"></div>
        <div class="wide"><button>Kaszt hozzáadása</button></div>
      </form></section>
      <section class="panel"><h2>Kasztok</h2><?php if (!$types): ?><p class="empty">Még nincs kaszt.</p><?php else: ?><div class="tablewrap"><table><thead><tr><th>Kaszt</th><th>Leírás</th><th>Osztályok</th><th>Mezők</th><th>Műveletek</th></tr></thead><tbody>
        <?php foreach ($types as $type): $typeFormId = 'type-save-' . (int) $type['id']; ?><tr><td><label class="muted" for="type_name_<?= (int) $type['id'] ?>">Név</label><input form="<?= $typeFormId ?>" id="type_name_<?= (int) $type['id'] ?>" name="name" value="<?= admin_escape($type['name']) ?>" maxlength="120" required></td><td><label class="muted" for="type_desc_<?= (int) $type['id'] ?>">Leírás</label><input form="<?= $typeFormId ?>" id="type_desc_<?= (int) $type['id'] ?>" name="description" value="<?= admin_escape($type['description']) ?>" maxlength="2000"></td><td><?= (int) $type['class_count'] ?></td><td><?= (int) $type['field_count'] ?></td><td><div class="actions"><form id="<?= $typeFormId ?>" method="post"><?= $postForm('type_save', 'types') ?><input type="hidden" name="id" value="<?= (int) $type['id'] ?>"></form><button class="small" form="<?= $typeFormId ?>">Mentés</button><a class="button secondary small" href="index.php?view=classes&amp;type_id=<?= (int) $type['id'] ?>">Osztályok</a><a class="button secondary small" href="index.php?view=fields&amp;scope=type&amp;owner_id=<?= (int) $type['id'] ?>">Mezők</a><form method="post" data-confirm="Biztosan törlöd ezt a kasztot? A hozzá tartozó osztályok, példányok és mezők is törlődnek."><?= $postForm('type_delete', 'types') ?><input type="hidden" name="id" value="<?= (int) $type['id'] ?>"><button class="danger small">Törlés</button></form></div></td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?></section>
    <?php elseif ($view === 'classes'): ?>
      <?php
      $typeId = (int) ($_GET['type_id'] ?? 0);
      $typeQ = $db->prepare('SELECT id, name, description FROM entity_types WHERE id=:id');
      $typeQ->execute(['id' => $typeId]);
      $type = $typeQ->fetch();
      $classes = [];
      if ($type) {
          $q = $db->prepare('SELECT c.*, (SELECT COUNT(*) FROM field_definitions f WHERE f.scope=\'class\' AND f.class_id=c.id) AS field_count FROM entity_classes c WHERE c.type_id=:type_id ORDER BY c.name');
          $q->execute(['type_id' => $typeId]);
          $classes = $q->fetchAll();
      }
      ?>
      <p class="crumb"><a href="index.php">Kezdőlap</a> / <a href="index.php?view=types">Adattípusok</a> / Osztályok</p>
      <?php if (!$type): ?><section class="panel"><h1>A kaszt nem található</h1><p><a href="index.php?view=types">Vissza az adattípusokhoz</a></p></section><?php else: ?>
        <h1><?= admin_escape($type['name']) ?> · osztályok</h1><p class="muted">A kaszthoz tetszőleges számú osztály rendelhető.</p>
        <section class="panel"><h2>Új osztály</h2><form method="post" class="formgrid">
          <?= $postForm('class_save', 'classes&type_id=' . $typeId) ?><input type="hidden" name="type_id" value="<?= $typeId ?>">
          <div><label for="new_class_name">Osztály neve</label><input id="new_class_name" name="name" maxlength="120" required></div><div><label for="new_class_desc">Leírás</label><input id="new_class_desc" name="description" maxlength="2000"></div><div class="wide"><button>Osztály hozzáadása</button></div>
        </form></section>
        <section class="panel"><h2>Osztályok</h2><?php if (!$classes): ?><p class="empty">Ehhez a kaszthoz még nincs osztály.</p><?php else: ?><div class="tablewrap"><table><thead><tr><th>Osztály</th><th>Leírás</th><th>Mezők</th><th>Műveletek</th></tr></thead><tbody>
          <?php foreach ($classes as $class): $classFormId = 'class-save-' . (int) $class['id']; ?><tr><td><label class="muted" for="class_name_<?= (int) $class['id'] ?>">Név</label><input form="<?= $classFormId ?>" id="class_name_<?= (int) $class['id'] ?>" name="name" value="<?= admin_escape($class['name']) ?>" maxlength="120" required></td><td><label class="muted" for="class_desc_<?= (int) $class['id'] ?>">Leírás</label><input form="<?= $classFormId ?>" id="class_desc_<?= (int) $class['id'] ?>" name="description" value="<?= admin_escape($class['description']) ?>" maxlength="2000"></td><td><?= (int) $class['field_count'] ?></td><td><div class="actions"><form id="<?= $classFormId ?>" method="post"><?= $postForm('class_save', 'classes&type_id=' . $typeId) ?><input type="hidden" name="id" value="<?= (int) $class['id'] ?>"><input type="hidden" name="type_id" value="<?= $typeId ?>"></form><button class="small" form="<?= $classFormId ?>">Mentés</button><a class="button secondary small" href="index.php?view=fields&amp;scope=class&amp;owner_id=<?= (int) $class['id'] ?>">Mezők</a><form method="post" data-confirm="Biztosan törlöd ezt az osztályt és a hozzá tartozó alárendelt adatokat?"><?= $postForm('class_delete', 'classes&type_id=' . $typeId) ?><input type="hidden" name="id" value="<?= (int) $class['id'] ?>"><input type="hidden" name="type_id" value="<?= $typeId ?>"><button class="danger small">Törlés</button></form></div></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?></section>
      <?php endif; ?>
    <?php elseif ($view === 'fields'): ?>
      <?php
      $scope = (string) ($_GET['scope'] ?? '');
      $ownerId = (int) ($_GET['owner_id'] ?? 0);
      try {
          $owner = admin_field_owner($db, $scope, $ownerId);
          $ownerError = null;
      } catch (Throwable $error) {
          $owner = null;
          $ownerError = $error->getMessage();
      }
      $fields = [];
      $editField = null;
      if ($owner) {
          $ownerColumn = $scope === 'type' ? 'type_id' : 'class_id';
          $q = $db->prepare("SELECT f.*, p.label AS parent_label FROM field_definitions f LEFT JOIN field_definitions p ON p.id=f.parent_field_id WHERE f.scope=:scope AND f.$ownerColumn=:owner_id ORDER BY COALESCE(f.parent_field_id,f.id), f.sort_order, f.id");
          $q->execute(['scope' => $scope, 'owner_id' => $ownerId]);
          $fields = $q->fetchAll();
          $editId = (int) ($_GET['edit_field'] ?? 0);
          foreach ($fields as $row) {
              if ((int) $row['id'] === $editId) {
                  $editField = $row;
                  break;
              }
          }
      }
      $typeLabels = ['text' => 'Szöveg', 'integer' => 'Egész szám', 'decimal' => 'Tizedes szám', 'boolean' => 'Igen / nem', 'date' => 'Dátum', 'list' => 'Lista', 'relation' => 'Kapcsolat', 'composite' => 'Összetett adat'];
      $return = 'fields&scope=' . $scope . '&owner_id=' . $ownerId;
      ?>
      <p class="crumb"><a href="index.php">Kezdőlap</a> / <a href="index.php?view=types">Adattípusok</a> / Adatmezők</p>
      <?php if (!$owner): ?><section class="panel"><h1>Az adatmező-tulajdonos nem található</h1><p><?= admin_escape($ownerError ?? '') ?></p></section><?php else: ?>
        <h1><?= $scope === 'type' ? 'Kaszt' : 'Osztály' ?> adatmezői</h1><p class="muted"><?= admin_escape($owner['name']) ?><?= $scope === 'class' ? ' · ' . admin_escape($owner['type_name']) : '' ?></p>
        <?php $fieldFormAction = $editField ? 'Adatmező mentése' : 'Adatmező hozzáadása'; ?>
        <section class="panel"><h2><?= $editField ? 'Adatmező szerkesztése' : 'Új adatmező' ?></h2><form method="post" class="formgrid">
          <?= $postForm('field_save', $return) ?><input type="hidden" name="scope" value="<?= admin_escape($scope) ?>"><input type="hidden" name="owner_id" value="<?= $ownerId ?>"><input type="hidden" name="id" value="<?= (int) ($editField['id'] ?? 0) ?>">
          <div><label for="field_label">Megjelenített név</label><input id="field_label" name="label" maxlength="120" value="<?= admin_escape($editField['label'] ?? '') ?>" required></div>
          <div><label for="field_key">Mezőkód</label><input id="field_key" name="field_key" maxlength="64" pattern="[a-z][a-z0-9_]*" value="<?= admin_escape($editField['field_key'] ?? '') ?>" required><small class="hint">Példa: birth_date</small></div>
          <div><label for="data_type">Adattípus</label><select id="data_type" name="data_type"><?php foreach ($typeLabels as $key => $label): ?><option value="<?= admin_escape($key) ?>" <?= ($editField['data_type'] ?? '') === $key ? 'selected' : '' ?>><?= admin_escape($label) ?></option><?php endforeach; ?></select></div>
          <div><label for="parent_field_id">Összetett mező szülője</label><select id="parent_field_id" name="parent_field_id"><option value="0">Nincs, önálló mező</option><?php foreach ($fields as $candidate): if ($candidate['data_type'] === 'composite' && (int) $candidate['id'] !== (int) ($editField['id'] ?? 0)): ?><option value="<?= (int) $candidate['id'] ?>" <?= (int) ($editField['parent_field_id'] ?? 0) === (int) $candidate['id'] ? 'selected' : '' ?>><?= admin_escape($candidate['label']) ?></option><?php endif; endforeach; ?></select></div>
          <div><label for="sort_order">Sorrend</label><input id="sort_order" name="sort_order" type="number" value="<?= (int) ($editField['sort_order'] ?? 0) ?>"></div>
          <div><label><input class="checkbox" type="checkbox" name="is_required" value="1" <?= !empty($editField['is_required']) ? 'checked' : '' ?>> Kötelező mező</label></div>
          <div class="wide"><label for="config_json">Típusbeállítások (JSON)</label><textarea id="config_json" name="config_json"><?= admin_escape($editField['config_json'] ?? '{}') ?></textarea><small class="hint">Lista például: {"options":["Első","Második"]}. Kapcsolatnál itt tárolható a cél adattípus vagy kapcsolati szabály.</small></div>
          <div class="wide"><button><?= $fieldFormAction ?></button><?php if ($editField): ?> <a class="button secondary" href="index.php?view=fields&amp;scope=<?= admin_escape($scope) ?>&amp;owner_id=<?= $ownerId ?>">Mégse</a><?php endif; ?></div>
        </form></section>
        <section class="panel"><h2>Mezők</h2><?php if (!$fields): ?><p class="empty">Ehhez a tulajdonoshoz még nincs adatmező.</p><?php else: ?><div class="tablewrap"><table><thead><tr><th>Név / kód</th><th>Típus</th><th>Szülő</th><th>Kötelező</th><th>Műveletek</th></tr></thead><tbody>
          <?php foreach ($fields as $field): ?><tr><td><?= $field['parent_field_id'] ? '<span class="field-child">↳ ' : '' ?><?= admin_escape($field['label']) ?><?= $field['parent_field_id'] ? '</span>' : '' ?><br><code><?= admin_escape($field['field_key']) ?></code></td><td><span class="tag"><?= admin_escape($typeLabels[$field['data_type']] ?? $field['data_type']) ?></span></td><td><?= admin_escape($field['parent_label'] ?? '—') ?></td><td><?= $field['is_required'] ? 'Igen' : 'Nem' ?></td><td><div class="actions"><a class="button secondary small" href="index.php?view=fields&amp;scope=<?= admin_escape($scope) ?>&amp;owner_id=<?= $ownerId ?>&amp;edit_field=<?= (int) $field['id'] ?>">Szerkesztés</a><form method="post" data-confirm="Biztosan törlöd ezt a mezőt és az almezőit?"><?= $postForm('field_delete', $return) ?><input type="hidden" name="scope" value="<?= admin_escape($scope) ?>"><input type="hidden" name="owner_id" value="<?= $ownerId ?>"><input type="hidden" name="id" value="<?= (int) $field['id'] ?>"><button class="danger small">Törlés</button></form></div></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?></section>
      <?php endif; ?>
    <?php endif; ?>
    <footer class="footer">Carron földje admin · különálló adatbázis · sémaverzió 1</footer>
  </main>
<?php endif; ?>
</body>
</html>
