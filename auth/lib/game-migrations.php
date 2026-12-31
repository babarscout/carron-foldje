<?php
declare(strict_types=1);

/**
 * Játékosadatbázis frissítése a jelenlegi sémaverzióra.
 *
 * Ugyanezt a függvényt használja a játék megnyitása és a CLI-eszköz is
 * (auth/bin/migrate-player-games.php), így egy sémaváltás után a meglévő
 * mentések nem ragadnak le a régi verzión.
 *
 * A frissítés előtt mindig biztonsági másolat készül a data/player_backups/
 * mappába. A teljes migráció és az ellenőrzése egyetlen tranzakció: hiba esetén
 * a mentés változatlan marad.
 *
 * Szükséges hozzá: game-database.php és game-missions.php.
 *
 * @return bool true, ha történt frissítés; false, ha az adatbázis már aktuális.
 */
function player_game_upgrade(string $gameKey): bool
{
    $path = player_game_path($gameKey);
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('Egy aktív játékos adatbázisa hiányzik vagy nem biztonságos fájl.');
    }
    $db = new PDO('sqlite:file:' . str_replace('\\', '/', $path) . '?mode=rw', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $readVersion = static fn (): int => (int) $db->query('SELECT MAX(version) FROM game_schema_migrations')->fetchColumn();
    if ($readVersion() === PLAYER_GAME_SCHEMA_VERSION) {
        return false;
    }

    $db->exec('PRAGMA foreign_keys=ON');
    // Az írási zár miatt két egyszerre érkező kérés közül csak az egyik migrál.
    $db->exec('BEGIN IMMEDIATE');
    try {
        $version = $readVersion();
        if ($version === PLAYER_GAME_SCHEMA_VERSION) {
            $db->exec('ROLLBACK');
            return false;
        }
        if ($version < 1 || $version > PLAYER_GAME_SCHEMA_VERSION) {
            throw new RuntimeException('Nem támogatott játékadatbázis-sémaverzió; migráció leállítva.');
        }
        if ($db->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
            throw new RuntimeException('Egy játékadatbázis integritásellenőrzése sikertelen.');
        }
        player_game_backup($path);

        $record = $db->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)');
        if ($version === 1) {
            $db->exec('CREATE TABLE commander_gear(item_id INTEGER PRIMARY KEY,qty INTEGER NOT NULL CHECK(qty>0),FOREIGN KEY(item_id) REFERENCES items(id) ON DELETE CASCADE)');
            $record->execute([2]);
            $version = 2;
        }
        if ($version === 2) {
            $db->exec("CREATE TABLE map_hexes(q INTEGER NOT NULL,r INTEGER NOT NULL,terrain TEXT NOT NULL CHECK(terrain IN ('plains','forest','mountain','garrison')),discovered INTEGER NOT NULL DEFAULT 0 CHECK(discovered IN (0,1)),is_home INTEGER NOT NULL DEFAULT 0 CHECK(is_home IN (0,1)),npc_name TEXT NOT NULL DEFAULT '',PRIMARY KEY(q,r))");
            $db->exec("CREATE TABLE map_expeditions(q INTEGER NOT NULL,r INTEGER NOT NULL,squad INTEGER NOT NULL,started_at TEXT NOT NULL,finish_at TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'scouting' CHECK(status IN ('scouting','completed')),PRIMARY KEY(q,r),FOREIGN KEY(q,r) REFERENCES map_hexes(q,r),FOREIGN KEY(squad) REFERENCES squad_names(squad))");
            $db->exec("CREATE UNIQUE INDEX idx_map_expedition_active_squad ON map_expeditions(squad) WHERE status='scouting'");
            player_game_seed_map($db);
            $record->execute([3]);
            $version = 3;
        }
        if ($version === 3) {
            player_game_migrate_v3_to_v4($db);
            $record->execute([4]);
            $version = 4;
        }
        // Innentől a migrációs függvények maguk rögzítik a verziószámukat.
        if ($version === 4) {
            player_game_migrate_v4_to_v5($db);
            $version = 5;
        }
        if ($version === 5) {
            player_game_migrate_v5_to_v6($db);
            $version = 6;
        }
        if ($version === 6) {
            player_game_migrate_v6_to_v7($db);
            $version = 7;
        }
        if ($version === 7) {
            player_game_migrate_v7_to_v8($db);
            $version = 8;
        }
        if ($version === 8) {
            player_game_migrate_v8_to_v9($db);
            $version = 9;
        }
        if ($version === 9) {
            player_game_migrate_v9_to_v10($db);
            $version = 10;
        }
        if ($version === 10) {
            player_game_migrate_v10_to_v11($db);
            $version = 11;
        }
        if ($version === 11) {
            player_game_migrate_v11_to_v12($db);
            $version = 12;
        }
        if ($version === 12) {
            player_game_migrate_v12_to_v13($db);
            $version = 13;
        }
        if ($version === 13) {
            player_game_migrate_v13_to_v14($db);
            $version = 14;
        }
        if ($version === 14) {
            player_game_migrate_v14_to_v15($db);
            $version = 15;
        }
        if ($version === 15) {
            player_game_migrate_v15_to_v16($db);
            $version = 16;
        }
        if ($version === 16) {
            player_game_migrate_v16_to_v17($db);
            $version = 17;
        }
        if ($version === 17) {
            player_game_migrate_v17_to_v18($db);
            $version = 18;
        }
        if ($version === 18) {
            player_game_migrate_v18_to_v19($db);
            $version = 19;
        }
        if ($version === 19) {
            player_game_migrate_v19_to_v20($db);
            $version = 20;
        }
        if ($version === 20) {
            player_game_migrate_v20_to_v21($db);
            $version = 21;
        }
        if ($version === 21) {
            player_game_migrate_v21_to_v22($db);
            $version = 22;
        }
        if ($version === 22) {
            player_game_migrate_v22_to_v23($db);
            $version = 23;
        }
        if ($version === 23) {
            player_game_migrate_v23_to_v24($db);
            $version = 24;
        }
        if ($version === 24) {
            player_game_migrate_v24_to_v25($db);
            $version = 25;
        }
        if ($version === 25) {
            player_game_migrate_v25_to_v26($db);
            $version = 26;
        }
        if ($version === 26) {
            player_game_migrate_v26_to_v27($db);
            $version = 27;
        }
        if ($version === 27) {
            player_game_migrate_v27_to_v28($db);
        }
        $record = null;

        if ($readVersion() !== PLAYER_GAME_SCHEMA_VERSION
            || $db->query('PRAGMA integrity_check')->fetchColumn() !== 'ok'
            || (int) $db->query('SELECT COUNT(*) FROM map_hexes')->fetchColumn() < array_sum(array_map('count', game_empire_hexes()))
            || $db->query('PRAGMA foreign_key_check')->fetchAll()) {
            throw new RuntimeException('A migrált adatbázis ellenőrzése sikertelen; a mentés változatlan maradt.');
        }
        $db->exec('COMMIT');
    } catch (Throwable $error) {
        try {
            $db->exec('ROLLBACK');
        } catch (Throwable) {
            // Az SQLite bizonyos hibáknál már maga visszagörgette a tranzakciót.
        }
        throw $error;
    }
    return true;
}

function player_game_backup(string $path): void
{
    $backupDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'player_backups';
    if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
        throw new RuntimeException('A játékadatbázis-mentések mappája nem hozható létre.');
    }
    $backupPath = $backupDir . DIRECTORY_SEPARATOR . 'player-' . bin2hex(random_bytes(12)) . '.sqlite';
    if (!copy($path, $backupPath)) {
        throw new RuntimeException('A migráció előtti biztonsági másolat nem készült el.');
    }
    @chmod($backupPath, 0600);
}
