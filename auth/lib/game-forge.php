<?php
declare(strict_types=1);

// ================================================================
// KOVÁCSMŰHELY
// A tárgyak láncban fejlődnek: minden fokozat egy külön raktári tárgy, ezért a katonák, a raktár és a csata
// ugyanúgy kezeli, mint a többit. Új fegyver fejlesztéséhez elég ide felvenni a fokozatait.
// ================================================================

/**
 * Új tárgy => miből készül (from), név, kép, fajta, a műhely szükséges szintje (level), fényének színe (aura),
 * [erő, védelem, ügyesség], hozzávalók, arany, CSP.
 */
const GAME_FORGE = [
    'short_sword_yellow' => ['from' => 'short_sword', 'name' => 'Rövid kard, sárga fényű', 'image' => 'weapon_short_sword_yellow.webp', 'category' => 'weapon', 'code' => 'fegyver', 'level' => 1, 'aura' => 'yellow', 'bonus' => [4, 1, 1], 'items' => ['iron_ore' => 1, 'coal' => 1], 'gold' => 3, 'csp' => 3],
    'short_sword_green' => ['from' => 'short_sword_yellow', 'name' => 'Rövid kard, zöld fényű', 'image' => 'weapon_short_sword_green.webp', 'category' => 'weapon', 'code' => 'fegyver', 'level' => 2, 'aura' => 'green', 'bonus' => [5, 1, 2], 'items' => ['iron_ore' => 2, 'coal' => 2], 'gold' => 6, 'csp' => 5],
    'short_sword_blue' => ['from' => 'short_sword_green', 'name' => 'Rövid kard, kék fényű', 'image' => 'weapon_short_sword_blue.webp', 'category' => 'weapon', 'code' => 'fegyver', 'level' => 3, 'aura' => 'blue', 'bonus' => [6, 2, 2], 'items' => ['iron_ore' => 4, 'coal' => 3], 'gold' => 12, 'csp' => 8],
    'short_sword_purple' => ['from' => 'short_sword_blue', 'name' => 'Rövid kard, lila fényű', 'image' => 'weapon_short_sword_purple.webp', 'category' => 'weapon', 'code' => 'fegyver', 'level' => 4, 'aura' => 'purple', 'bonus' => [8, 2, 3], 'items' => ['iron_ore' => 6, 'coal' => 5], 'gold' => 25, 'csp' => 12],
    'short_sword_red' => ['from' => 'short_sword_purple', 'name' => 'Rövid kard, piros fényű', 'image' => 'weapon_short_sword_red.webp', 'category' => 'weapon', 'code' => 'fegyver', 'level' => 5, 'aura' => 'red', 'bonus' => [10, 3, 4], 'items' => ['iron_ore' => 10, 'coal' => 8], 'gold' => 50, 'csp' => 18],
    'helmet_2' => ['from' => 'helmet', 'name' => 'Orrvédős sisak', 'image' => 'item_helmet_2.webp', 'category' => 'helmet', 'code' => 'sisak', 'level' => 2, 'aura' => '', 'bonus' => [0, 2, 0], 'items' => ['iron_ore' => 2, 'coal' => 1], 'gold' => 5, 'csp' => 5],
    'helmet_3' => ['from' => 'helmet_2', 'name' => 'Pofalemezes sisak', 'image' => 'item_helmet_3.webp', 'category' => 'helmet', 'code' => 'sisak', 'level' => 4, 'aura' => '', 'bonus' => [0, 4, 0], 'items' => ['iron_ore' => 5, 'coal' => 4], 'gold' => 18, 'csp' => 10],
    'shield_2' => ['from' => 'shield', 'name' => 'Vasalt pajzs', 'image' => 'item_shield_2.webp', 'category' => 'shield', 'code' => 'pajzs', 'level' => 2, 'aura' => '', 'bonus' => [0, 3, 0], 'items' => ['iron_ore' => 2, 'coal' => 1, 'log' => 1], 'gold' => 5, 'csp' => 5],
    'shield_3' => ['from' => 'shield_2', 'name' => 'Vaspajzs', 'image' => 'item_shield_3.webp', 'category' => 'shield', 'code' => 'pajzs', 'level' => 4, 'aura' => '', 'bonus' => [0, 5, 0], 'items' => ['iron_ore' => 6, 'coal' => 4], 'gold' => 18, 'csp' => 10],
];

/** Felveszi a tárgyat a raktárba és a Fejlesztői fül tárgylapjára. A már meglévőhöz nem nyúl. @param array{0:int,1:int,2:int} $bonus */
function game_add_item(PDO $pdo, string $slug, string $name, string $category, string $image, string $code, array $bonus): void
{
    $pdo->prepare('INSERT OR IGNORE INTO items(slug,name,category,image,qty) VALUES(?,?,?,?,0)')->execute([$slug, $name, $category, $image]);
    $group = ['weapon' => 'Fegyverek', 'armor' => 'Vértek', 'boots' => 'Cipők', 'helmet' => 'Sisakok, pajzsok', 'shield' => 'Sisakok, pajzsok'][$category] ?? 'Tárgyak';
    $pdo->prepare("INSERT INTO developer_items(name,group_name,primary_code,secondary_code,strength,defense,speed) SELECT ?,?,?,'',?,?,? WHERE NOT EXISTS(SELECT 1 FROM developer_items WHERE name=?)")->execute([$name, $group, $code, ...$bonus, $name]);
}

function game_forge_items(PDO $pdo): void
{
    game_add_item($pdo, 'coal', 'Faszén', 'resource', 'item_coal.webp', 'tárgy', [0, 0, 0]);
    foreach (GAME_FORGE as $slug => $f) game_add_item($pdo, $slug, $f['name'], $f['category'], $f['image'], $f['code'], $f['bonus']);
}

/** Amibe az adott tárgy fejleszthető: [új tárgy, szabály]. @return array{0:string,1:array<string,mixed>}|null */
function game_forge_next(string $slug): ?array
{
    foreach (GAME_FORGE as $to => $f) if ($f['from'] === $slug) return [$to, $f];
    return null;
}

/**
 * Egy CSP-nyi munka egy tárgyon. who: 0 = a raktárból, -1 = a parancsnoké, különben a katona azonosítója.
 * A megkezdett munka megmarad; a hozzávaló és az arany az első ütemben fogy el.
 */
function game_forge(PDO $pdo, string $slug, int $who): string
{
    [$to, $f] = game_forge_next($slug) ?? throw new RuntimeException('Ezt a tárgyat a kovács nem tudja továbbfejleszteni.');
    if (game_building_level($pdo, 'smithy') < $f['level']) throw new RuntimeException('Ehhez ' . $f['level'] . '. szintű Kovácsműhely kell.');
    $item = $pdo->prepare('SELECT id,name FROM items WHERE slug=?');
    $item->execute([$slug]);
    $old = $item->fetch(PDO::FETCH_ASSOC);
    $item->execute([$to]);
    $new = $item->fetch(PDO::FETCH_ASSOC);
    if (!$old || !$new) throw new RuntimeException('A tárgy nem található.');
    $has = $pdo->prepare($who > 0 ? 'SELECT id FROM soldier_gear WHERE item_id=? AND soldier_id=? LIMIT 1' : ($who < 0 ? 'SELECT 1 FROM commander_equipment WHERE item_id=?' : 'SELECT 1 FROM items WHERE id=? AND qty>0'));
    $has->execute($who > 0 ? [$old['id'], $who] : [$old['id']]);
    $gear = $has->fetchColumn();
    if (!$gear) throw new RuntimeException($who > 0 ? 'Ez a tárgy már nincs a katonánál.' : ($who < 0 ? 'Ez a tárgy már nincs a parancsnokon.' : 'Nincs ilyen tárgy a raktárban.'));
    $job = 'forge:' . $who . ':' . $slug;
    if (game_step_paid($pdo, $job) === 0) game_spend($pdo, 'gold', $f['gold'], 'Nincs elég aranyad: ' . $f['gold'] . ' kell.');
    game_take_materials($pdo, $job, $f['items']);
    if (!game_pay_step($pdo, $job, $f['csp'])) return '';
    if ($who > 0) $pdo->prepare('UPDATE soldier_gear SET item_id=? WHERE id=?')->execute([$new['id'], $gear]);
    elseif ($who < 0) $pdo->prepare('UPDATE commander_equipment SET item_id=? WHERE item_id=?')->execute([$new['id'], $old['id']]);
    else {
        $pdo->prepare('UPDATE items SET qty=qty-1 WHERE id=?')->execute([$old['id']]);
        $pdo->prepare('UPDATE items SET qty=qty+1 WHERE id=?')->execute([$new['id']]);
    }
    return 'Elkészült: ' . $new['name'] . '.';
}

// ---------------------------------------------------------------- v19 -> v20

/** A képzés alatt lefoglalt ló, és a lovászképzés. */
function player_game_v20_schema(PDO $pdo): void
{
    $pdo->exec('ALTER TABLE recruit_training ADD COLUMN horse_id INTEGER NULL');
    $pdo->exec("CREATE TABLE trainings_new(soldier_id INTEGER PRIMARY KEY,kind TEXT NOT NULL CHECK(kind IN ('leader','doctor','groom')),started_at TEXT NOT NULL,finish_day INTEGER NOT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)");
    $pdo->exec('INSERT INTO trainings_new SELECT soldier_id,kind,started_at,finish_day FROM trainings');
    $pdo->exec('DROP TABLE trainings');
    $pdo->exec('ALTER TABLE trainings_new RENAME TO trainings');
}

function player_game_v20_content(PDO $pdo): void
{
    game_forge_items($pdo);
    $pdo->exec("INSERT OR IGNORE INTO game_buildings(building_key,name,level,base_capacity,capacity_per_level,unlocked) VALUES('smithy','Kovácsműhely',0,0,0,1)");
    $pdo->exec("UPDATE garrison_posts SET label='1. lovász' WHERE post_key='stable-hand-1'");
    foreach ([2, 3] as $n) $pdo->prepare("INSERT OR IGNORE INTO garrison_posts(post_key,role,label,unlocked) VALUES(?,'stable_hand',?,0)")->execute(['stable-hand-' . $n, $n . '. lovász']);
    $province = $pdo->prepare('INSERT OR IGNORE INTO provinces(name,description) VALUES(?,?)');
    foreach (GAME_PROVINCES as $name => $p) if (isset($p['text'])) $province->execute([$name, $p['text']]);
    foreach (GAME_WORKS as $key => $w) game_set_state($pdo, 'work_' . $key, '0');
    game_set_state($pdo, 'career_offer', '');
    game_set_state($pdo, 'offers_seen', '');
}

function player_game_migrate_v19_to_v20(PDO $pdo): void
{
    player_game_v20_schema($pdo);
    // Ami eddig Tiszti sisak és Díszpajzs volt, az a második fokozat lesz: senkinél sem gyengül a felszerelés.
    foreach (['helmet' => 'Tiszti sisak', 'shield' => 'Díszpajzs'] as $slug => $name) {
        $f = GAME_FORGE[$slug . '_2'];
        $pdo->prepare('UPDATE items SET slug=?,name=?,image=? WHERE slug=?')->execute([$slug . '_2', $f['name'], $f['image'], $slug]);
        $pdo->prepare("UPDATE developer_items SET name=?,group_name='Sisakok, pajzsok' WHERE name=?")->execute([$f['name'], $name]);
    }
    game_commander_items($pdo);
    player_game_v20_content($pdo);
    // A háromszintű kórházból tizenkét szintű lett: az ágyak és az orvosi helyek száma nem csökken.
    $level = [0 => 0, 1 => 3, 2 => 7, 3 => 10];
    $pdo->prepare("UPDATE game_buildings SET level=? WHERE building_key='hospital'")->execute([$level[min(3, game_building_level($pdo, 'hospital'))]]);
    game_unlock_posts($pdo);
    // Egy régi hiba miatt két vezető is kerülhetett egy alakulatba, és egyikük elvesztette a beosztását.
    $now = game_simulated_time($pdo);
    $lost = $pdo->query('SELECT id,name,squad FROM soldiers WHERE leader=1 AND id NOT IN (SELECT soldier_id FROM squad_leaders) AND id NOT IN (SELECT soldier_id FROM soldier_missions) ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($lost as $s) {
        $free = $pdo->query('SELECT n.squad FROM squad_names n WHERE n.squad NOT IN (SELECT squad FROM squad_leaders) AND NOT EXISTS(SELECT 1 FROM soldiers s JOIN soldier_missions m ON m.soldier_id=s.id WHERE s.squad=n.squad AND m.mission_type IN ' . game_road_sql() . ') ORDER BY n.squad=' . (int) $s['squad'] . ' DESC,n.squad=0,n.squad LIMIT 1')->fetchColumn();
        if ($free === false) break;
        $pdo->prepare('UPDATE soldiers SET squad=? WHERE id=?')->execute([(int) $free, (int) $s['id']]);
        $pdo->prepare('INSERT INTO squad_leaders(squad,soldier_id) VALUES(?,?)')->execute([(int) $free, (int) $s['id']]);
        game_log_event($pdo, $now, 'home', $s['name'] . ' ismét alakulatot vezet: ' . $pdo->query('SELECT name FROM squad_names WHERE squad=' . (int) $free)->fetchColumn() . '.');
    }
    // A házassági ajánlat mostantól a tizedik nap körül jön, a hírnévhez igazodva.
    if ($pdo->query("SELECT v FROM game_state WHERE k='career_letter'")->fetchColumn() === 'family_wedding') {
        game_set_state($pdo, 'career_letter', '');
        game_set_state($pdo, 'next_letter_day', (string) (game_state_int($pdo, 'day_counter') + 1));
    }
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([20]);
}
