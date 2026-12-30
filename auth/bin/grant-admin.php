<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc !== 1) {
    fwrite(STDERR, "Ez az eszköz nem fogad parancssori fiókparamétert.\n");
    exit(2);
}

$ownerConfig = require dirname(__DIR__) . '/owner-config.php';
$ownerUsername = is_array($ownerConfig) ? trim((string) ($ownerConfig['owner_username'] ?? '')) : '';
if ($ownerUsername === '' || $ownerUsername === 'ÁLLÍTSD_BE_A_TULAJDONOS_FELHASZNÁLÓNEVÉT') {
    fwrite(STDERR, "Előbb állítsd be a tulajdonosi felhasználónevet az auth/owner-config.php fájlban.\n");
    exit(2);
}

require dirname(__DIR__) . '/lib/db.php';
$db = auth_db();
$db->beginTransaction();
try {
    $q = $db->prepare('SELECT id,role FROM users WHERE username=:username COLLATE NOCASE');
    $q->execute(['username' => $ownerUsername]);
    $owner = $q->fetch();
    if (!$owner) {
        throw new RuntimeException('A rögzített tulajdonosi fiók még nincs regisztrálva.');
    }
    $q = $db->prepare("UPDATE users SET role='admin',updated_at=CURRENT_TIMESTAMP WHERE id=:id AND role<>'admin'");
    $q->execute(['id' => $owner['id']]);
    $event = $q->rowCount() === 1 ? 'owner_admin_granted' : 'owner_admin_verified';
    $audit = $db->prepare('INSERT INTO auth_audit(user_id,event,detail) VALUES(:id,:event,:detail)');
    $audit->execute(['id' => $owner['id'], 'event' => $event, 'detail' => 'Tulajdonosi adminjog ellenőrzött helyi CLI-művelettel']);
    $db->commit();
    fwrite(STDOUT, "A rögzített tulajdonosi fiók adminjoga ellenőrizve.\n");
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[CarronAuth] adminjog kiosztása sikertelen (' . get_class($error) . ').');
    fwrite(STDERR, "Az adminjog művelet nem sikerült. Ellenőrizd a szervernaplót.\n");
    exit(1);
}
