<?php
declare(strict_types=1);

const AUTH_SCHEMA_VERSION = 4;

function auth_schema_requirements(): array
{
    return [
        'auth_migrations' => ['version', 'applied_at'],
        'users' => ['id', 'username', 'password_hash', 'role', 'game_key', 'game_status', 'is_active', 'created_at', 'updated_at'],
        'auth_audit' => ['id', 'user_id', 'event', 'detail', 'created_at'],
        'auth_settings' => ['key', 'value'],
        'auth_rate_limits' => ['scope', 'subject_hash', 'failures', 'window_started_at', 'blocked_until', 'updated_at'],
    ];
}

function auth_verify_schema(PDO $pdo): void
{
    foreach (auth_schema_requirements() as $table => $requiredColumns) {
        $check = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=:name");
        $check->execute(['name' => $table]);
        if (!$check->fetchColumn()) {
            throw new RuntimeException('Hiányzó auth sémaelem: ' . $table);
        }
        $columns = [];
        foreach ($pdo->query('PRAGMA table_info("' . str_replace('"', '""', $table) . '")') as $column) {
            $columns[] = $column['name'];
        }
        foreach ($requiredColumns as $column) {
            if (!in_array($column, $columns, true)) {
                throw new RuntimeException('Hiányzó auth oszlop: ' . $table . '.' . $column);
            }
        }
    }
}

/** A fiókok adatbázisa a játékmenet-adatoktól elkülönül. */
function auth_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $path = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'accounts.sqlite';
    // Egy félbeszakadt első indítás után visszamaradt 0 bájtos fájl újnak számít.
    $exists = is_file($path) && filesize($path) > 0;
    if (!$exists && file_exists($path) && !is_file($path)) {
        throw new RuntimeException('A data/accounts.sqlite útvonal létezik, de nem fájl.');
    }
    $dsn = $exists ? 'sqlite:file:' . str_replace('\\', '/', $path) . '?mode=rw' : 'sqlite:' . $path;
    $pdo = new PDO($dsn, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys=ON');
    $pdo->exec('PRAGMA busy_timeout=5000');

    // Az IMMEDIATE zár a konkurens első indításokat sorba állítja.
    $pdo->exec('BEGIN IMMEDIATE');
    $transactionStarted = true;
    try {
        $known = $pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='auth_migrations'")->fetchColumn();
        if (!$known) {
            if ($exists) {
                throw new RuntimeException('A meglévő accounts.sqlite nem ismert auth-adatbázis. Nem módosítottam.');
            }
            $pdo->exec("CREATE TABLE auth_migrations(version INTEGER PRIMARY KEY, applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
            $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL COLLATE NOCASE UNIQUE, password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'player' CHECK(role IN ('player','admin')), game_key TEXT NOT NULL UNIQUE, is_active INTEGER NOT NULL DEFAULT 1 CHECK(is_active IN (0,1)), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
            $pdo->exec("CREATE TABLE auth_audit(id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NULL, event TEXT NOT NULL, detail TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL)");
            $pdo->exec('CREATE INDEX auth_audit_user_time_idx ON auth_audit(user_id, created_at)');
            $pdo->exec("INSERT INTO auth_migrations(version) VALUES (1)");
            $version = 1;
        } else {
            $version = (int) $pdo->query('SELECT MAX(version) FROM auth_migrations')->fetchColumn();
        }

        if ($version === 1) {
            // A v1 alapsémát migráció előtt ellenőrizzük, adatot nem törlünk.
            foreach (['auth_migrations' => ['version'], 'users' => ['id','username','password_hash','role','game_key','is_active'], 'auth_audit' => ['id','user_id','event']] as $table => $required) {
                $q = $pdo->query('PRAGMA table_info("' . str_replace('"', '""', $table) . '")');
                $found = [];
                foreach ($q as $column) $found[] = $column['name'];
                if (!$found || array_diff($required, $found)) {
                    throw new RuntimeException('A meglévő auth adatbázis v1 sémája hiányos.');
                }
            }
            $pdo->exec("CREATE TABLE IF NOT EXISTS auth_settings(key TEXT PRIMARY KEY, value TEXT NOT NULL)");
            $pdo->exec("CREATE TABLE IF NOT EXISTS auth_rate_limits(scope TEXT NOT NULL, subject_hash TEXT NOT NULL, failures INTEGER NOT NULL DEFAULT 0, window_started_at INTEGER NOT NULL, blocked_until INTEGER NOT NULL DEFAULT 0, updated_at INTEGER NOT NULL, PRIMARY KEY(scope,subject_hash))");
            $pdo->exec('CREATE INDEX IF NOT EXISTS auth_rate_block_idx ON auth_rate_limits(blocked_until)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS auth_rate_updated_idx ON auth_rate_limits(updated_at)');
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS auth_single_admin_idx ON users(role) WHERE role='admin'");
            $settings = $pdo->prepare("INSERT OR IGNORE INTO auth_settings(key,value) VALUES('rate_hmac_key',:value)");
            $settings->execute(['value' => bin2hex(random_bytes(32))]);
            $pdo->exec('INSERT INTO auth_migrations(version) VALUES (2)');
            $version = 2;
        }

        if ($version === 2) {
            $columns = [];
            foreach ($pdo->query('PRAGMA table_info("users")') as $column) {
                $columns[] = $column['name'];
            }
            if (!in_array('game_status', $columns, true)) {
                $pdo->exec("ALTER TABLE users ADD COLUMN game_status TEXT NOT NULL DEFAULT 'legacy_pending' CHECK(game_status IN ('provisioning','active','legacy_pending','failed'))");
            }
            $q = $pdo->prepare('INSERT INTO auth_migrations(version) VALUES (:version)');
            $q->execute(['version' => 3]);
            $version = 3;
        }

        if ($version === 3) {
            // Több admin is lehet: a tulajdonos a Fejlesztői fülön ad és von vissza adminjogot.
            $pdo->exec('DROP INDEX IF EXISTS auth_single_admin_idx');
            $pdo->exec('INSERT INTO auth_migrations(version) VALUES (4)');
            $version = 4;
        }

        if ($version !== AUTH_SCHEMA_VERSION) {
            throw new RuntimeException('Az accounts.sqlite sémaverziója nem támogatott.');
        }
        auth_verify_schema($pdo);
        $pdo->exec('COMMIT');
        $transactionStarted = false;
    } catch (Throwable $error) {
        if ($transactionStarted) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable) {
                // A kapcsolat sullyedése esetén a SQLite a nyitott tranzakciót is visszagörgeti.
            }
        }
        error_log('[CarronAuth] adatbázis inicializálás/migráció sikertelen (' . get_class($error) . ').');
        throw new RuntimeException('A fiókrendszer adatbázisa nem használható. Részletek a szervernaplóban.');
    }
    return $pdo;
}
