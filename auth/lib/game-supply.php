<?php
declare(strict_types=1);

/** A helyőrség összefüggő területe: a felfedezett hexák, amelyek egymás mellett sorakozva elérnek hazáig. Felderíteni csak ennek a szélén lehet. @return array<string,true> "q:r" */
function game_home_ground(PDO $pdo): array
{
    $open = [];
    $reach = [];
    $next = [];
    foreach ($pdo->query('SELECT q,r,is_home FROM map_hexes WHERE discovered=1')->fetchAll(PDO::FETCH_NUM) as [$q, $r, $home]) {
        $open["$q:$r"] = true;
        if ((int) $home) $next[] = [(int) $q, (int) $r];
    }
    while ($next) {
        [$q, $r] = array_pop($next);
        if (!isset($open["$q:$r"]) || isset($reach["$q:$r"])) continue;
        $reach["$q:$r"] = true;
        foreach ([[1, 0], [-1, 0], [0, 1], [0, -1], [1, -1], [-1, 1]] as [$dq, $dr]) $next[] = [$q + $dq, $r + $dr];
    }
    return $reach;
}

function game_can_explore(PDO $pdo, int $q, int $r): bool
{
    $ground = game_home_ground($pdo);
    foreach ([[1, 0], [-1, 0], [0, 1], [0, -1], [1, -1], [-1, 1]] as [$dq, $dr]) if (isset($ground[($q + $dq) . ':' . ($r + $dr)])) return true;
    return false;
}

// ================================================================
// ELLÁTMÁNY, MUNKA, MÁLHA ÉS MŰHELY
// A számok itt állíthatók; a böngésző a game_rules_for_client() útján kapja meg őket.
// ================================================================

/** Zsoldnapon ennyi katonánként fogy el egy láda ellátmány. */
const GAME_SOLDIERS_PER_SUPPLY = 5;
/** Földmunka: 1–2 katona a helyőrség melletti mezőn. Az idejét és a termést az évszak adja (GAME_SEASONS). */
const GAME_FIELD = ['crew' => 2, 'hours' => 24, 'csp' => 1, 'yield' => 1];
/** Favágás: lassú munka, és a hozama a létszámmal arányos. men: ennyi farönk, twigs: ennyi köteg rőzse emberenként; crew: legfeljebb ennyien mehetnek. */
const GAME_WOODCUT = ['crew' => 30, 'hours' => 36, 'csp' => 2, 'per_hex' => 2, 'men' => 0.4, 'twigs' => 0.3];

/** A katonákra adható málha; amelyik true, az a hadjáraton elfogy. Egy katonánál legfeljebb GAME_CARRY_MAX holmi lehet. */
const GAME_PACK_ITEMS = ['backpack' => false, 'rope' => false, 'brushwood' => true, 'wheel' => false, 'cart' => false];
/** Az Építőudvar műhelye: hozzávalók a raktárból és CSP. */
const GAME_CRAFTS = [
    'wheel' => ['name' => 'Kerék', 'items' => ['log' => 2], 'csp' => 2],
    'cart' => ['name' => 'Szekér', 'items' => ['log' => 4, 'wheel' => 2, 'rope' => 1], 'csp' => 4],
];

// ---------------------------------------------------------------- Tárolók a raktárban

/**
 * Négy tároló, mindegyik külön fejleszthető GAME_RACK_MAX szintig. space: ennyi hely jár minden szintért, a raktár fejlesztése nélkül.
 * Költség: a hozzávalók és a CSP szorozva a következő szint felével, felfelé kerekítve. A szint a game_state rack_KULCS sorában van.
 */
const GAME_RACK_MAX = 10;
const GAME_RACKS = [
    'weapon' => ['name' => 'Fegyverállvány', 'image' => 'rack_weapon.webp', 'space' => 2, 'items' => ['log' => 1], 'csp' => 2, 'text' => 'Lándzsák, kardok és pajzsok állva, nem halomban.'],
    'bow' => ['name' => 'Íjtartó', 'image' => 'rack_bow.webp', 'space' => 2, 'items' => ['log' => 1], 'csp' => 2, 'text' => 'Az íjak lógva pihennek, a tegezek mellettük.'],
    'armor' => ['name' => 'Páncélállvány', 'image' => 'rack_armor.webp', 'space' => 3, 'items' => ['log' => 1, 'iron_ore' => 1], 'csp' => 3, 'text' => 'Egy állványon elfér a sisak, a vért, a kard és a pajzs.'],
    'shelf' => ['name' => 'Tárolópolc', 'image' => 'rack_shelf.webp', 'space' => 4, 'items' => ['log' => 2], 'csp' => 4, 'text' => 'Vasalt polc ládákkal: minden apróságnak helye van rajta.'],
];

/** Ennyi hellyel bővítik a tárolók a raktárat. */
function game_rack_space(PDO $pdo): int
{
    $sum = 0;
    foreach (GAME_RACKS as $k => $r) $sum += $r['space'] * game_state_int($pdo, 'rack_' . $k);
    return $sum;
}

/** Egy CSP-nyi munka egy tárolón. Üres szöveg: még nincs kész. */
function game_build_rack(PDO $pdo, string $key): string
{
    $r = GAME_RACKS[$key] ?? throw new RuntimeException('Ismeretlen tároló.');
    $n = game_state_int($pdo, 'rack_' . $key) + 1;
    if ($n > GAME_RACK_MAX) throw new RuntimeException($r['name'] . ': ez már a legmagasabb szint.');
    if (game_building_level($pdo, 'warehouse') < 1) throw new RuntimeException('Előbb fel kell építeni a raktárat.');
    $times = (int) ceil($n / 2);
    game_take_materials($pdo, 'build:rack_' . $key, array_map(static fn (int $x): int => $x * $times, $r['items']));
    if (!game_pay_step($pdo, 'build:rack_' . $key, $r['csp'] * $times)) return '';
    game_set_state($pdo, 'rack_' . $key, (string) $n);
    return $r['name'] . ': ' . $n . '. szint. A raktárban +' . $r['space'] . ' hely lett.';
}

// ---------------------------------------------------------------- Ellátmány

// Az évszakhoz igazodó igény: game_supply_need() a game-life.php fájlban.

// ---------------------------------------------------------------- Földmunka és favágás

/** Elindít egy munkáscsapatot. @param int[] $ids */
function game_start_work(PDO $pdo, string $kind, int $q, int $r, array $ids, int $hours, int $squad, int $yield = 1): string
{
    $now = game_simulated_time($pdo);
    $return = (new DateTimeImmutable($now, new DateTimeZone('UTC')))->modify('+' . $hours . ' hours')->format('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO work_crews(kind,q,r,squad,started_at,return_at,yield) VALUES(?,?,?,?,?,?,?)')->execute([$kind, $q, $r, $squad, $now, $return, $yield]);
    $ref = (string) $pdo->lastInsertId();
    game_lock_soldiers($pdo, $ids, 'work', $ref, 'working', $now);
    $pdo->prepare("UPDATE soldier_missions SET available_at=? WHERE mission_type='work' AND mission_ref=?")->execute([$return, $ref]);
    return $return;
}

/** A lejárt munkák: a csapat hazaér, a termés és a fa a raktárba kerül. */
function game_process_work(PDO $pdo, string $now): void
{
    $done = $pdo->prepare('SELECT w.*,n.name squad_name FROM work_crews w LEFT JOIN squad_names n ON n.squad=w.squad WHERE w.return_at<=? ORDER BY w.return_at,w.id');
    $done->execute([$now]);
    foreach ($done->fetchAll(PDO::FETCH_ASSOC) as $w) {
        $ids = game_mission_soldiers($pdo, 'work', (string) $w['id']);
        game_release_mission($pdo, 'work', (string) $w['id']);
        $pdo->prepare('DELETE FROM work_crews WHERE id=?')->execute([(int) $w['id']]);
        if (!$ids) continue;
        if ($w['kind'] === 'camp') {
            game_log_event($pdo, (string) $w['return_at'], 'home', count($ids) . ' katona hazaért a betörők táborától.');
            continue;
        }
        if (in_array($w['kind'], ['field', 'mine'], true)) game_count($pdo, 'stat_' . $w['kind']);
        $skilled = static fn (string $trait): int => (int) $pdo->query("SELECT COUNT(*) FROM soldiers WHERE trait='$trait' AND id IN (" . implode(',', $ids) . ')')->fetchColumn();
        if ($w['kind'] === 'field') {
            $qty = count($ids) * (int) $w['yield'] + $skilled('farmer') + game_bonus($pdo, 'field');
            $stored = game_store_item($pdo, 'supplies', $qty);
            game_note_flow($pdo, 'supplies', $stored, 'Munka a mezőkön');
            $names = $pdo->query('SELECT name FROM soldiers WHERE id IN (' . implode(',', $ids) . ') ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
            $text = implode(' és ', $names) . ' végzett a földeken: +' . $stored . ' láda ellátmány';
        } elseif ($w['kind'] === 'mine') {
            [$qty, $stored, $text] = game_mine_haul($pdo, $ids);
        } else {
            // A hozam a létszámmal arányos; egy favágó két ember munkáját végzi. A törtrész esély: 2,4-ből hol 2, hol 3 lesz.
            $qty = game_chance_round((count($ids) + $skilled('woodsman')) * GAME_WOODCUT['men'] * game_work_factor($pdo, 'wood')) + min(intdiv(count($ids), 4), game_backpack_extra($pdo, $ids));
            $stored = game_store_item($pdo, 'log', $qty);
            game_count($pdo, 'stat_wood');
            // A kivágott fák ágaiból rőzse lesz.
            $twigs = game_store_item($pdo, 'brushwood', game_chance_round(count($ids) * GAME_WOODCUT['twigs']));
            $text = count($ids) . ' katona hazatért a favágásból: +' . $stored . ' farönk' . ($twigs ? ', +' . $twigs . ' rőzse' : '');
        }
        game_log_event($pdo, (string) $w['return_at'], $stored < $qty ? 'warning' : 'home', $text . ($stored < $qty ? ', a többi nem fért be a raktárba.' : '.'));
    }
}

// ---------------------------------------------------------------- Hadjárati felszerelés: amit a katonák magukkal visznek

/** Ami a katonáknál van a málhába való tárgyakból. @param int[] $ids @return array<string,int> */
function game_carried(PDO $pdo, array $ids): array
{
    if (!$ids) return [];
    return array_map('intval', $pdo->query('SELECT i.slug,SUM(g.qty) FROM soldier_gear g JOIN items i ON i.id=g.item_id WHERE g.soldier_id IN (' . implode(',', array_map('intval', $ids)) . ") AND i.slug IN ('" . implode("','", array_keys(GAME_PACK_ITEMS)) . "') GROUP BY i.slug")->fetchAll(PDO::FETCH_KEY_PAIR));
}

/** Egy hadjárat kötelező használati tárgyai; egyedül induló katonának a GAME_SINGLE_NEEDS elég. @return array<string,int> */
function game_campaign_needs(string $province, bool $single): array
{
    return $single ? GAME_SINGLE_NEEDS : (GAME_PROVINCES[$province] ?? GAME_PROVINCE_DEFAULT)['needs'];
}

/** @param int[] $ids @return array<string,int> ami még hiányzik a katonáktól */
function game_campaign_missing(PDO $pdo, string $province, array $ids, bool $single): array
{
    $carried = game_carried($pdo, $ids);
    $rest = [];
    foreach (game_campaign_needs($province, $single) as $slug => $n) if (($left = $n - ($carried[$slug] ?? 0)) > 0) $rest[$slug] = $left;
    return $rest;
}

/** Ellenőrzi, megvan-e minden a katonáknál. Az úton elfogyó holmit az induló hadjárathoz csatolja. @param int[] $ids */
function game_pack_for_campaign(PDO $pdo, int $campaign, string $province, array $ids, bool $single): void
{
    $names = $pdo->query('SELECT slug,name FROM items')->fetchAll(PDO::FETCH_KEY_PAIR);
    $missing = [];
    foreach (game_campaign_missing($pdo, $province, $ids, $single) as $slug => $n) $missing[] = $n . ' ' . mb_strtolower($names[$slug] ?? $slug);
    if ($missing) throw new RuntimeException('Hiányos a felszerelés, még kell: ' . implode(', ', $missing) . '. Add oda a katonáknak a raktárból.');
    foreach (game_campaign_needs($province, $single) as $slug => $n) {
        if (!(GAME_PACK_ITEMS[$slug] ?? false)) continue;
        game_load_consume($pdo, $ids, $slug, $n);
        $pdo->prepare('INSERT INTO campaign_pack(campaign_id,item_id,qty) SELECT ?,id,? FROM items WHERE slug=?')->execute([$campaign, $n, $slug]);
    }
}

/** Hazatéréskor a megmaradt holmi visszakerül a katonákhoz. Teljesítetlen úton semmi sem fogy el. @param int[] $ids */
function game_unpack_campaign(PDO $pdo, int $campaign, array $ids, bool $served): void
{
    $q = $pdo->prepare('SELECT i.slug,p.qty FROM campaign_pack p JOIN items i ON i.id=p.item_id WHERE p.campaign_id=?');
    $q->execute([$campaign]);
    foreach ($q->fetchAll(PDO::FETCH_KEY_PAIR) as $slug => $qty) {
        if ($served && (GAME_PACK_ITEMS[$slug] ?? false)) continue;
        $left = (int) $qty - ($ids ? game_load_spread($pdo, $ids, $slug, (int) $qty) : 0);
        if ($left) $pdo->prepare('UPDATE items SET qty=qty+? WHERE slug=?')->execute([$left, $slug]);
    }
}

/** @return int[] a hadjárattal tartó lovak */
function game_campaign_horses(PDO $pdo, int $campaign): array
{
    $q = $pdo->prepare('SELECT horse_id FROM campaign_horses WHERE campaign_id=? ORDER BY horse_id');
    $q->execute([$campaign]);
    return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
}

/** Legfeljebb ennyi ló mehet egy egységgel: két katonánként egy. */
function game_horse_limit(int $soldiers): int
{
    return max(1, (int) ceil($soldiers / 2));
}

/** Az úton lévő és a kiképzésre lefoglalt lovak azonosítói, SQL-részletként. */
const GAME_BUSY_HORSES = "SELECT horse_id FROM campaign_horses UNION SELECT horse_id FROM journey_horses UNION SELECT horse_id FROM recruit_training WHERE horse_id IS NOT NULL";

// ---------------------------------------------------------------- v12 -> v13

/** Az új táblák; új játéknál és frissítésnél is ez fut le. */
function player_game_v13_schema(PDO $pdo): void
{
    $pdo->exec("ALTER TABLE map_hexes ADD COLUMN site TEXT NOT NULL DEFAULT ''");
    $pdo->exec("ALTER TABLE journey ADD COLUMN place TEXT NOT NULL DEFAULT 'forest'");
    $pdo->exec("CREATE TABLE work_crews(id INTEGER PRIMARY KEY AUTOINCREMENT,kind TEXT NOT NULL CHECK(kind IN ('field','wood')),q INTEGER NOT NULL,r INTEGER NOT NULL,squad INTEGER NOT NULL,started_at TEXT NOT NULL,return_at TEXT NOT NULL,UNIQUE(q,r),FOREIGN KEY(q,r) REFERENCES map_hexes(q,r),FOREIGN KEY(squad) REFERENCES squad_names(squad))");
    $pdo->exec('CREATE TABLE squad_pack(squad INTEGER NOT NULL,item_id INTEGER NOT NULL,qty INTEGER NOT NULL CHECK(qty>=0),PRIMARY KEY(squad,item_id),FOREIGN KEY(squad) REFERENCES squad_names(squad),FOREIGN KEY(item_id) REFERENCES items(id))');
    $pdo->exec('CREATE TABLE campaign_pack(campaign_id INTEGER NOT NULL,item_id INTEGER NOT NULL,qty INTEGER NOT NULL CHECK(qty>0),PRIMARY KEY(campaign_id,item_id),FOREIGN KEY(campaign_id) REFERENCES campaign_assignments(id) ON DELETE CASCADE,FOREIGN KEY(item_id) REFERENCES items(id))');
    $pdo->exec('CREATE TABLE campaign_horses(horse_id INTEGER PRIMARY KEY,campaign_id INTEGER NOT NULL,FOREIGN KEY(campaign_id) REFERENCES campaign_assignments(id) ON DELETE CASCADE,FOREIGN KEY(horse_id) REFERENCES horses(id))');
    $pdo->exec('INSERT INTO campaign_horses(horse_id,campaign_id) SELECT horse_id,MIN(id) FROM campaign_assignments WHERE horse_id IS NOT NULL GROUP BY horse_id');
    $pdo->exec('UPDATE campaign_assignments SET horse_id=NULL');
    $pdo->exec('CREATE TABLE garrison_rumors(id INTEGER PRIMARY KEY AUTOINCREMENT,relation_id INTEGER NOT NULL,day INTEGER NOT NULL,kind TEXT NOT NULL,message TEXT NOT NULL,FOREIGN KEY(relation_id) REFERENCES diplomacy_relations(id))');
    $pdo->exec('CREATE INDEX idx_garrison_rumors_day ON garrison_rumors(day,relation_id)');
    // A gyógyulás mostantól percre pontos: hátralévő percek kórházi ágyon, orvos nélkül. Egy régi sebpont hat órát ért.
    $pdo->exec('CREATE TABLE wounds_new(soldier_id INTEGER PRIMARY KEY,serious INTEGER NOT NULL CHECK(serious IN (0,1)),minutes REAL NOT NULL,wounded_at TEXT NOT NULL,updated_at TEXT NOT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)');
    $pdo->exec("INSERT INTO wounds_new SELECT soldier_id,serious,points*360,wounded_at,COALESCE((SELECT v FROM game_state WHERE k='sim_time'),wounded_at) FROM wounds");
    $pdo->exec('DROP TABLE wounds');
    $pdo->exec('ALTER TABLE wounds_new RENAME TO wounds');
    $pdo->exec("CREATE TABLE soldier_missions_new(soldier_id INTEGER PRIMARY KEY,mission_type TEXT NOT NULL CHECK(mission_type IN ('campaign','map_expedition','forest_journey','recruit_training','hospital','training','post','work')),mission_ref TEXT NOT NULL,status TEXT NOT NULL CHECK(status IN ('outbound','at_destination','returning','training','healing','working')),origin_squad INTEGER NOT NULL,started_at TEXT NOT NULL,available_at TEXT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE,FOREIGN KEY(origin_squad) REFERENCES squad_names(squad))");
    $pdo->exec('INSERT INTO soldier_missions_new SELECT soldier_id,mission_type,mission_ref,status,origin_squad,started_at,available_at FROM soldier_missions');
    $pdo->exec('DROP TABLE soldier_missions');
    $pdo->exec('ALTER TABLE soldier_missions_new RENAME TO soldier_missions');
    $pdo->exec('CREATE INDEX idx_soldier_missions_ref ON soldier_missions(mission_type,mission_ref)');
}

/** Az új tárgyak és orvosi helyek; az első zsoldnapra elég ellátmánnyal. */
function player_game_v13_content(PDO $pdo): void
{
    $supplies = max(4, game_supply_need((int) $pdo->query('SELECT COUNT(*) FROM soldiers')->fetchColumn()));
    $item = $pdo->prepare("INSERT OR IGNORE INTO items(slug,name,category,image,qty) VALUES(?,?,'resource',?,?)");
    foreach ([['supplies', 'Ellátmány', 'item_supplies.webp', $supplies], ['wheel', 'Kerék', 'item_wheel.webp', 0], ['cart', 'Szekér', 'item_cart.webp', 0], ['iron_ore', 'Vasérc', 'item_iron_ore.png', 0]] as $row) $item->execute($row);
    $post = $pdo->prepare("INSERT OR IGNORE INTO garrison_posts(post_key,role,label,unlocked) VALUES(?,'doctor',?,0)");
    foreach ([3, 4] as $n) $post->execute(['hospital-doctor-' . $n, 'Kórházi orvos ' . $n]);
    game_unlock_posts($pdo);
}

function player_game_migrate_v12_to_v13(PDO $pdo): void
{
    player_game_v13_schema($pdo);
    player_game_v13_content($pdo);
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([13]);
}
