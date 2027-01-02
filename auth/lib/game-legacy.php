<?php
declare(strict_types=1);

// ================================================================
// NÉVVEL ŐRZÖTT FEGYVEREK
// Aki elég csatát nyer ugyanazzal a fegyverrel, annak a fegyvere nevet kap, és erősebb lesz a kezében.
// A név a katonához és a fegyver fajtájához tartozik, ezért a kovács bátran fejlesztheti.
// Ha a gazdája leszerel, a fegyvert egy másik katona örökölheti, aki ugyanilyet hord.
// ================================================================

/** wins: ennyi megnyert csata kell. attack: ennyivel erősebb vele a gazdája. */
const GAME_NAMED = ['wins' => 6, 'attack' => 0.05];
const GAME_WEAPON_NAMES = ['Farkasfog', 'Hollókarom', 'Villámcsapás', 'Hajnalfény', 'Vasvirág', 'Csendes Ítélet', 'Medveagyar', 'Tüskebokor', 'Viharmadár', 'Kígyónyelv', 'Napnyugta', 'Éjfutó', 'Sasköröm', 'Jégcsap', 'Parázs', 'Mars Haragja', 'Bellona Csókja', 'Hű Barát', 'Utolsó Szó', 'Vörös Szél', 'Kőtörő', 'Szélhasító', 'Vadkanölő', 'Keserű Fű'];

/** Mit forgat a katona? Két fegyver közül a nagyobbik számít, a tőr csak akkor, ha más nincs nála. @return array<int,string> katona => a fegyver alapja */
function game_main_weapons(PDO $pdo): array
{
    $list = [];
    foreach ($pdo->query("SELECT g.soldier_id,i.slug FROM soldier_gear g JOIN items i ON i.id=g.item_id WHERE i.category IN ('weapon','bow') ORDER BY g.id")->fetchAll(PDO::FETCH_NUM) as [$id, $slug]) {
        $base = game_gear($slug)['base'];
        if (!isset($list[(int) $id]) || $list[(int) $id] === 'dagger') $list[(int) $id] = $base;
    }
    return $list;
}

/** @return array<int,true> akiknek most a kezükben van a névvel őrzött fegyverük */
function game_named_wielders(PDO $pdo): array
{
    $owned = $pdo->query('SELECT soldier_id,base FROM named_weapons WHERE soldier_id IS NOT NULL')->fetchAll(PDO::FETCH_NUM);
    if (!$owned) return [];
    $hold = game_main_weapons($pdo);
    $list = [];
    foreach ($owned as [$id, $base]) if (($hold[(int) $id] ?? '') === $base) $list[(int) $id] = true;
    return $list;
}

/** Megnyert csata után. @param int[] $ids */
function game_weapon_wins(PDO $pdo, array $ids, string $now): void
{
    $hold = game_main_weapons($pdo);
    foreach ($ids as $id) {
        if (!$base = $hold[$id] ?? null) continue;
        $pdo->prepare('INSERT INTO weapon_wins(soldier_id,base,wins) VALUES(?,?,1) ON CONFLICT(soldier_id,base) DO UPDATE SET wins=wins+1')->execute([$id, $base]);
        $q = $pdo->prepare('SELECT w.wins,s.name FROM weapon_wins w JOIN soldiers s ON s.id=w.soldier_id WHERE w.soldier_id=? AND w.base=? AND NOT EXISTS(SELECT 1 FROM named_weapons n WHERE n.soldier_id=w.soldier_id AND n.base=w.base)');
        $q->execute([$id, $base]);
        $w = $q->fetch(PDO::FETCH_ASSOC);
        if (!$w || (int) $w['wins'] < GAME_NAMED['wins']) continue;
        $used = $pdo->query('SELECT name FROM named_weapons')->fetchAll(PDO::FETCH_COLUMN);
        $free = array_values(array_diff(GAME_WEAPON_NAMES, $used));
        $name = $free ? $free[random_int(0, count($free) - 1)] : GAME_WEAPON_NAMES[random_int(0, count(GAME_WEAPON_NAMES) - 1)] . ' ' . (count($used) + 1);
        $pdo->prepare('INSERT INTO named_weapons(name,base,soldier_id,made_day,past) VALUES(?,?,?,?,?)')->execute([$name, $base, $id, game_state_int($pdo, 'day_counter'), '']);
        game_log_event($pdo, $now, 'quest', $w['name'] . ' fegyvere nevet kapott: ' . $name . '. ' . (int) $w['wins'] . ' győzelmet arattak együtt, ezért mostantól +' . round(GAME_NAMED['attack'] * 100) . '% támadás jár vele.');
    }
}

/** A leszerelő katona fegyvere a táborban marad. @return string a levélbe való mondat */
function game_weapon_release(PDO $pdo, int $id, string $name): string
{
    $q = $pdo->prepare('SELECT name FROM named_weapons WHERE soldier_id=?');
    $q->execute([$id]);
    $list = $q->fetchAll(PDO::FETCH_COLUMN);
    $pdo->prepare("UPDATE named_weapons SET soldier_id=NULL,past=CASE WHEN past='' THEN ? ELSE past||', '||? END WHERE soldier_id=?")->execute([$name, $name, $id]);
    $pdo->prepare('DELETE FROM weapon_wins WHERE soldier_id=?')->execute([$id]);
    return $list ? ' Híres fegyvere, ' . implode(' és ', $list) . ', új gazdára vár: a Laktanyában örökítheted tovább.' : '';
}

function game_weapon_inherit(PDO $pdo, int $weapon, array $soldier): string
{
    $q = $pdo->prepare('SELECT * FROM named_weapons WHERE id=? AND soldier_id IS NULL');
    $q->execute([$weapon]);
    $w = $q->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('Ennek a fegyvernek már van gazdája.');
    if ((game_main_weapons($pdo)[(int) $soldier['id']] ?? '') !== $w['base']) throw new RuntimeException('Csak az örökölheti, aki ugyanilyen fegyvert hord: ' . mb_strtolower(GAME_SMITH_BASES[$w['base']]['tab']) . '.');
    $has = $pdo->prepare('SELECT 1 FROM named_weapons WHERE soldier_id=? AND base=?');
    $has->execute([$soldier['id'], $w['base']]);
    if ($has->fetchColumn()) throw new RuntimeException($soldier['name'] . ' fegyverének már van neve.');
    $pdo->prepare('UPDATE named_weapons SET soldier_id=? WHERE id=?')->execute([$soldier['id'], $weapon]);
    game_change_morale($pdo, [(int) $soldier['id']], 5);
    return $soldier['name'] . ' megörökölte: ' . $w['name'] . '. Előtte az övé volt: ' . $w['past'] . '.';
}

// ---------------------------------------------------------------- Napi összefoglaló

/** Mi történt az utolsó megnyitás óta? Ugyanazon a napon nincs mit összefoglalni. */
function game_digest(PDO $pdo): ?array
{
    $s = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='digest'")->fetchColumn(), true);
    $day = game_state_int($pdo, 'day_counter');
    if (!$s || $s['day'] >= $day) return null;
    $q = $pdo->prepare("SELECT kind,message FROM game_events WHERE at>? AND message NOT LIKE 'Megnyílt:%' ORDER BY at,id");
    $q->execute([$s['at']]);
    return ['days' => $day - $s['day'], 'gold' => game_state_int($pdo, 'gold') - $s['gold'], 'supplies' => (int) $pdo->query("SELECT qty FROM items WHERE slug='supplies'")->fetchColumn() - $s['supplies'], 'flow' => (object) (json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='flow'")->fetchColumn(), true) ?: []), 'events' => $q->fetchAll(PDO::FETCH_ASSOC)];
}

function game_digest_seen(PDO $pdo): void
{
    game_set_state($pdo, 'flow', '');
    game_set_state($pdo, 'digest', json_encode(['day' => game_state_int($pdo, 'day_counter'), 'at' => game_simulated_time($pdo), 'gold' => game_state_int($pdo, 'gold'), 'supplies' => (int) $pdo->query("SELECT qty FROM items WHERE slug='supplies'")->fetchColumn()]));
}

// ---------------------------------------------------------------- v26 -> v27

/** A névvel őrzött fegyverek, és a munkák között a tábor elleni rajtaütés; új játéknál és frissítésnél is ez fut le. */
function player_game_v27_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE named_weapons(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,base TEXT NOT NULL,soldier_id INTEGER NULL,made_day INTEGER NOT NULL,past TEXT NOT NULL DEFAULT '',FOREIGN KEY(soldier_id) REFERENCES soldiers(id))");
    $pdo->exec('CREATE TABLE weapon_wins(soldier_id INTEGER NOT NULL,base TEXT NOT NULL,wins INTEGER NOT NULL,PRIMARY KEY(soldier_id,base),FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)');
    $pdo->exec('CREATE TABLE work_crews_new(id INTEGER PRIMARY KEY AUTOINCREMENT,kind TEXT NOT NULL,q INTEGER NOT NULL,r INTEGER NOT NULL,squad INTEGER NOT NULL,started_at TEXT NOT NULL,return_at TEXT NOT NULL,yield INTEGER NOT NULL DEFAULT 1,UNIQUE(q,r),FOREIGN KEY(q,r) REFERENCES map_hexes(q,r),FOREIGN KEY(squad) REFERENCES squad_names(squad))');
    $pdo->exec('INSERT INTO work_crews_new(id,kind,q,r,squad,started_at,return_at,yield) SELECT id,kind,q,r,squad,started_at,return_at,yield FROM work_crews');
    $pdo->exec('DROP TABLE work_crews');
    $pdo->exec('ALTER TABLE work_crews_new RENAME TO work_crews');
}

function player_game_migrate_v26_to_v27(PDO $pdo): void
{
    player_game_v27_schema($pdo);
    // A családi levelek közé újak kerültek: a sorszám ugyanarra a levélre mutasson, mint eddig. Aki már mindet megkapta, az új befejezésnél folytatja.
    $stage = game_state_int($pdo, 'family_stage');
    $keys = array_keys(GAME_FAMILY_LETTERS);
    $old = GAME_FAMILY_LETTERS_OLD[$stage] ?? null;
    if ($stage > 0) game_set_state($pdo, 'family_stage', (string) ($old ? array_search($old, $keys, true) : array_search('family_career', $keys, true)));
    game_digest_seen($pdo);
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([27]);
}
