<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/game-database.php';
require_once dirname(__DIR__) . '/lib/game-rules.php';
require_once dirname(__DIR__) . '/lib/game-missions.php';
require_once dirname(__DIR__) . '/lib/game-economy.php';
require_once dirname(__DIR__) . '/lib/game-migrations.php';

$root = dirname(__DIR__, 2);
$accountsPath = $root . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'accounts.sqlite';
if (!is_file($accountsPath) || is_link($accountsPath)) {
    fwrite(STDERR, "A központi fiókadatbázis nem érhető el biztonságos fájlként.\n");
    exit(1);
}

try {
    $accounts = new PDO(
        'sqlite:file:' . str_replace('\\', '/', $accountsPath) . '?mode=ro',
        null,
        null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $users = $accounts->query("SELECT game_key FROM users WHERE is_active=1 AND game_status='active' ORDER BY id")->fetchAll();
    $migrated = 0;
    $alreadyCurrent = 0;
    foreach ($users as $user) {
        if (player_game_upgrade((string) $user['game_key'])) {
            $migrated++;
        } else {
            $alreadyCurrent++;
        }
    }

    fwrite(STDOUT, "Játékadatbázis-migráció kész. Frissítve: {$migrated}; már aktuális: {$alreadyCurrent}.\n");
} catch (Throwable $error) {
    error_log('[CarronGame] Játékadatbázis-migráció sikertelen (' . get_class($error) . ').');
    fwrite(STDERR, "A migráció megállt; ellenőrizd a szervernaplót és a megőrzött mentéseket.\n");
    exit(1);
}
