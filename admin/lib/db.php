<?php
declare(strict_types=1);

const ADMIN_SCHEMA_VERSION = 1;

/**
 * Az admin-adatbázis elkülönül a játék adatbázisától.
 * Meglévő fájlt soha nem inicializál vagy migrál automatikusan.
 */
function admin_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $path = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'admin.sqlite';
    $exists = is_file($path);
    if (!$exists && file_exists($path)) {
        throw new RuntimeException('A data/admin.sqlite útvonal létezik, de nem fájl.');
    }

    $dsn = $exists
        ? 'sqlite:file:' . str_replace('\\', '/', $path) . '?mode=rw'
        : 'sqlite:' . $path;
    $pdo = new PDO($dsn, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');

    if (!$exists) {
        $pdo->beginTransaction();
        try {
            $schema = [
                "CREATE TABLE admin_migrations (version INTEGER PRIMARY KEY, applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
                "CREATE TABLE admin_users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL COLLATE NOCASE UNIQUE, password_hash TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
                "CREATE TABLE entity_types (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL COLLATE NOCASE UNIQUE, description TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
                "CREATE TABLE entity_classes (id INTEGER PRIMARY KEY AUTOINCREMENT, type_id INTEGER NOT NULL, name TEXT NOT NULL COLLATE NOCASE, description TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(type_id, name), UNIQUE(id, type_id), FOREIGN KEY(type_id) REFERENCES entity_types(id) ON DELETE CASCADE)",
                "CREATE TABLE entity_instances (id INTEGER PRIMARY KEY AUTOINCREMENT, type_id INTEGER NOT NULL, class_id INTEGER NULL, name TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(type_id) REFERENCES entity_types(id) ON DELETE CASCADE, FOREIGN KEY(class_id, type_id) REFERENCES entity_classes(id, type_id) ON DELETE CASCADE)",
                "CREATE TABLE field_definitions (id INTEGER PRIMARY KEY AUTOINCREMENT, scope TEXT NOT NULL CHECK(scope IN ('type','class','instance')), type_id INTEGER NULL, class_id INTEGER NULL, instance_id INTEGER NULL, field_key TEXT NOT NULL, label TEXT NOT NULL, data_type TEXT NOT NULL CHECK(data_type IN ('text','integer','decimal','boolean','date','list','relation','composite')), is_required INTEGER NOT NULL DEFAULT 0 CHECK(is_required IN (0,1)), sort_order INTEGER NOT NULL DEFAULT 0, config_json TEXT NOT NULL DEFAULT '{}', parent_field_id INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, CHECK((scope='type' AND type_id IS NOT NULL AND class_id IS NULL AND instance_id IS NULL) OR (scope='class' AND type_id IS NULL AND class_id IS NOT NULL AND instance_id IS NULL) OR (scope='instance' AND type_id IS NULL AND class_id IS NULL AND instance_id IS NOT NULL)), FOREIGN KEY(type_id) REFERENCES entity_types(id) ON DELETE CASCADE, FOREIGN KEY(class_id) REFERENCES entity_classes(id) ON DELETE CASCADE, FOREIGN KEY(instance_id) REFERENCES entity_instances(id) ON DELETE CASCADE, FOREIGN KEY(parent_field_id) REFERENCES field_definitions(id) ON DELETE CASCADE)",
                "CREATE UNIQUE INDEX field_type_key_unique ON field_definitions(type_id, field_key) WHERE scope='type'",
                "CREATE UNIQUE INDEX field_class_key_unique ON field_definitions(class_id, field_key) WHERE scope='class'",
                "CREATE UNIQUE INDEX field_instance_key_unique ON field_definitions(instance_id, field_key) WHERE scope='instance'",
                "CREATE INDEX field_parent_idx ON field_definitions(parent_field_id)",
                "CREATE TABLE field_values (instance_id INTEGER NOT NULL, field_id INTEGER NOT NULL, value_text TEXT NULL, value_json TEXT NULL, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(instance_id, field_id), FOREIGN KEY(instance_id) REFERENCES entity_instances(id) ON DELETE CASCADE, FOREIGN KEY(field_id) REFERENCES field_definitions(id) ON DELETE CASCADE)",
                "CREATE TABLE entity_relations (id INTEGER PRIMARY KEY AUTOINCREMENT, source_instance_id INTEGER NOT NULL, field_id INTEGER NOT NULL, target_instance_id INTEGER NOT NULL, relation_key TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(source_instance_id) REFERENCES entity_instances(id) ON DELETE CASCADE, FOREIGN KEY(field_id) REFERENCES field_definitions(id) ON DELETE CASCADE, FOREIGN KEY(target_instance_id) REFERENCES entity_instances(id) ON DELETE CASCADE, UNIQUE(source_instance_id, field_id, target_instance_id))",
            ];
            foreach ($schema as $statement) {
                $pdo->exec($statement);
            }
            $insert = $pdo->prepare('INSERT INTO admin_migrations(version) VALUES (:version)');
            $insert->execute(['version' => ADMIN_SCHEMA_VERSION]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    } else {
        $check = $pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='admin_migrations'")->fetchColumn();
        if (!$check) {
            throw new RuntimeException('A meglévő admin.sqlite nem ismert admin-adatbázis. Nem módosítottam.');
        }
        $version = $pdo->query('SELECT MAX(version) FROM admin_migrations')->fetchColumn();
        if ((int) $version !== ADMIN_SCHEMA_VERSION) {
            throw new RuntimeException('Az admin-adatbázis sémaverziója nem támogatott. Kézi migráció szükséges.');
        }
    }

    return $pdo;
}
