<?php
declare(strict_types=1);

// ================================================================
// KOVÁCSMŰHELY
// Minden darabnak két, egymástól független fejlesztése van:
//   SZÍN  – sima, sárga, zöld, kék, lila, piros. Tárgyfajtánként és színenként külön tervrajz, és páratlan műhelyszint kell hozzá.
//   SZINT – +0-tól +5-ig. Páros műhelyszint kell hozzá, tervrajz nem.
// Színváltáskor a szint megmarad: a zöld +3 kardból kék +3 lesz. A két tengely együtt egy táblázat:
// vízszintesen a +, függőlegesen a szín. A lépések egyre nagyobbak, és a jobb színen a + is többet ér.
// Minden változat külön raktári tárgy, az azonosítója: alap[_szín][_pSZINT], például short_sword_green_p3.
// Csak az a változat kerül az items táblába, amelyik már elkészült valahol (game_gear_ensure).
// Új fegyverhez (például lándzsa) az items és developer_items alaptárgya, a GAME_SMITH_BASES egy sora
// és öt kép kell: gear_<alap>_<szín>.webp.
// ================================================================

/** group: melyik GAME_SMITH_GAIN sor vonatkozik rá; image: az alapdarab képe; tab: a felület csoportja. */
const GAME_SMITH_BASES = [
    'short_sword' => ['group' => 'weapon', 'image' => 'weapon_short_sword.png', 'tab' => 'Rövid kard'],
    'leather' => ['group' => 'armor', 'image' => 'item_leather.png', 'tab' => 'Bőr felszerelés'],
    'boots' => ['group' => 'boots', 'image' => 'item_boots.png', 'tab' => 'Cipő'],
    'dagger' => ['group' => 'weapon', 'image' => 'weapon_dagger.png', 'tab' => 'Tőr'],
    'shield' => ['group' => 'shield', 'image' => 'item_shield_1.webp', 'tab' => 'Pajzs'],
    'helmet' => ['group' => 'helmet', 'image' => 'item_helmet_1.webp', 'tab' => 'Sisak'],
    'battle_axe' => ['group' => 'weapon', 'image' => 'weapon_battle_axe.png', 'tab' => 'Csatabárd'],
    'chainmail' => ['group' => 'armor', 'image' => 'armor_chainmail.png', 'tab' => 'Láncing'],
    'club' => ['group' => 'weapon', 'image' => 'weapon_club.png', 'tab' => 'Bunkó'],
    'machete' => ['group' => 'weapon', 'image' => 'weapon_machete.png', 'tab' => 'Hosszú kés'],
    'sickle' => ['group' => 'weapon', 'image' => 'weapon_sickle.png', 'tab' => 'Harci sarló'],
    'mace' => ['group' => 'weapon', 'image' => 'weapon_mace.png', 'tab' => 'Buzogány'],
    'scimitar' => ['group' => 'weapon', 'image' => 'weapon_scimitar.png', 'tab' => 'Görbe kard'],
    'rapier' => ['group' => 'weapon', 'image' => 'weapon_rapier.png', 'tab' => 'Szúrókard'],
    'flail' => ['group' => 'weapon', 'image' => 'weapon_flail.png', 'tab' => 'Láncos buzogány'],
    'warhammer' => ['group' => 'weapon', 'image' => 'weapon_warhammer.png', 'tab' => 'Harci kalapács'],
];
/** A később érkezett fegyverek alapértékei: [erő, védelem, ügyesség]. A kritikus esélyük a GAME_WEAPON_CRIT-ben van. */
const GAME_SMITH_WEAPONS = [
    'club' => [3, 0, 0], 'machete' => [4, 0, 0], 'sickle' => [3, 0, 2], 'mace' => [5, 1, 0],
    'scimitar' => [4, 0, 2], 'rapier' => [4, 0, 3], 'flail' => [6, 0, 1], 'warhammer' => [7, 1, 0],
];
/** A színek sorrendben: név, a műhely szükséges szintje, hozzávalók, ár ezüstben, CSP. */
const GAME_SMITH_COLORS = [
    'yellow' => ['name' => 'sárga', 'level' => 1, 'items' => ['iron_ore' => 1, 'coal' => 1], 'gold' => 35, 'csp' => 3],
    'green' => ['name' => 'zöld', 'level' => 3, 'items' => ['iron_ore' => 2, 'coal' => 2], 'gold' => 70, 'csp' => 5],
    'blue' => ['name' => 'kék', 'level' => 5, 'items' => ['iron_ore' => 4, 'coal' => 3], 'gold' => 140, 'csp' => 8],
    'purple' => ['name' => 'lila', 'level' => 7, 'items' => ['iron_ore' => 6, 'coal' => 5], 'gold' => 290, 'csp' => 12],
    'red' => ['name' => 'piros', 'level' => 9, 'items' => ['iron_ore' => 10, 'coal' => 8], 'gold' => 580, 'csp' => 18],
];
/** A +1…+5 szintek ára. A hatásuk: GAME_SMITH_PLUS_GAIN. */
const GAME_SMITH_PLUS = [
    1 => ['level' => 2, 'items' => ['iron_ore' => 1, 'coal' => 1], 'gold' => 25, 'csp' => 2],
    2 => ['level' => 4, 'items' => ['iron_ore' => 2, 'coal' => 1], 'gold' => 45, 'csp' => 3],
    3 => ['level' => 6, 'items' => ['iron_ore' => 3, 'coal' => 2], 'gold' => 90, 'csp' => 5],
    4 => ['level' => 8, 'items' => ['iron_ore' => 4, 'coal' => 4], 'gold' => 175, 'csp' => 8],
    5 => ['level' => 10, 'items' => ['iron_ore' => 6, 'coal' => 6], 'gold' => 350, 'csp' => 12],
];
/** Ennyit ad egy szín az alapdarabhoz: [erő, védelem, ügyesség], sárgától pirosig. */
const GAME_SMITH_GAIN = [
    'weapon' => ['yellow' => [1, 0, 0], 'green' => [2, 0, 1], 'blue' => [4, 1, 1], 'purple' => [7, 1, 2], 'red' => [11, 2, 4]],
    'armor' => ['yellow' => [0, 1, 0], 'green' => [0, 2, 0], 'blue' => [0, 3, 1], 'purple' => [0, 5, 1], 'red' => [0, 8, 2]],
    'shield' => ['yellow' => [0, 1, 0], 'green' => [0, 2, 0], 'blue' => [0, 3, 0], 'purple' => [0, 5, 1], 'red' => [0, 8, 1]],
    'helmet' => ['yellow' => [0, 1, 0], 'green' => [0, 2, 0], 'blue' => [0, 3, 0], 'purple' => [0, 5, 1], 'red' => [0, 8, 1]],
    'boots' => ['yellow' => [0, 0, 1], 'green' => [0, 1, 1], 'blue' => [0, 1, 2], 'purple' => [0, 2, 3], 'red' => [0, 3, 5]],
];
/** A +1…+5 hatása a fő értékre, és ennek szorzója színenként: a piros darabon ugyanaz a szint jóval többet ér. */
const GAME_SMITH_PLUS_GAIN = ['weapon' => [0, 1, 2, 3, 5, 7], 'armor' => [0, 1, 2, 3, 4, 5], 'shield' => [0, 1, 2, 3, 4, 5], 'helmet' => [0, 1, 2, 3, 4, 5], 'boots' => [0, 1, 2, 3, 4, 5]];
const GAME_SMITH_COLOR_FACTOR = ['' => 1.0, 'yellow' => 1.0, 'green' => 1.1, 'blue' => 1.2, 'purple' => 1.35, 'red' => 1.6];
/** Melyik értéket növeli a +1…+5: 0 = erő, 1 = védelem, 2 = ügyesség. */
const GAME_SMITH_MAIN = ['weapon' => 0, 'armor' => 1, 'shield' => 1, 'helmet' => 1, 'boots' => 2];
/** Új darab a műhelyből: szükséges szint, hozzávalók, ár ezüstben, CSP. A kardon és a bunkón kívül mindhez tervrajz kell (GAME_PLAN_ITEMS). */
const GAME_SMITH_NEW = [
    'short_sword' => ['level' => 1, 'items' => ['iron_ore' => 2, 'coal' => 1], 'gold' => 45, 'csp' => 4],
    'club' => ['level' => 1, 'items' => ['log' => 2, 'iron_ore' => 1], 'gold' => 30, 'csp' => 4],
    'dagger' => ['level' => 1, 'items' => ['iron_ore' => 2, 'coal' => 1], 'gold' => 45, 'csp' => 5],
    'machete' => ['level' => 2, 'items' => ['iron_ore' => 3, 'coal' => 2], 'gold' => 60, 'csp' => 6],
    'sickle' => ['level' => 3, 'items' => ['log' => 1, 'iron_ore' => 3, 'coal' => 2], 'gold' => 80, 'csp' => 8],
    'mace' => ['level' => 4, 'items' => ['log' => 1, 'iron_ore' => 4, 'coal' => 3], 'gold' => 150, 'csp' => 10],
    'scimitar' => ['level' => 5, 'items' => ['iron_ore' => 5, 'coal' => 4], 'gold' => 190, 'csp' => 12],
    'rapier' => ['level' => 6, 'items' => ['iron_ore' => 6, 'coal' => 5], 'gold' => 240, 'csp' => 14],
    'flail' => ['level' => 7, 'items' => ['log' => 1, 'iron_ore' => 7, 'coal' => 5], 'gold' => 270, 'csp' => 15],
    'warhammer' => ['level' => 8, 'items' => ['log' => 2, 'iron_ore' => 9, 'coal' => 6], 'gold' => 320, 'csp' => 18],
    'shield' => ['level' => 2, 'items' => ['log' => 2, 'iron_ore' => 2, 'coal' => 1], 'gold' => 70, 'csp' => 6],
    'helmet' => ['level' => 3, 'items' => ['iron_ore' => 3, 'coal' => 2], 'gold' => 90, 'csp' => 8],
    'battle_axe' => ['level' => 4, 'items' => ['log' => 1, 'iron_ore' => 5, 'coal' => 3], 'gold' => 210, 'csp' => 12],
    'chainmail' => ['level' => 6, 'items' => ['iron_ore' => 8, 'coal' => 6], 'gold' => 290, 'csp' => 16],
];
/** Felveszi a tárgyat a raktárba és a Fejlesztői fül tárgylapjára. A már meglévőhöz nem nyúl. @param array{0:int,1:int,2:int} $bonus */
function game_add_item(PDO $pdo, string $slug, string $name, string $category, string $image, string $code, array $bonus): void
{
    $pdo->prepare('INSERT OR IGNORE INTO items(slug,name,category,image,qty) VALUES(?,?,?,?,0)')->execute([$slug, $name, $category, $image]);
    $group = ['weapon' => 'Fegyverek', 'armor' => 'Vértek', 'boots' => 'Cipők', 'helmet' => 'Sisakok, pajzsok', 'shield' => 'Sisakok, pajzsok'][$category] ?? 'Tárgyak';
    $pdo->prepare("INSERT INTO developer_items(name,group_name,primary_code,secondary_code,strength,defense,speed) SELECT ?,?,?,'',?,?,? WHERE NOT EXISTS(SELECT 1 FROM developer_items WHERE name=?)")->execute([$name, $group, $code, ...$bonus, $name]);
}

// ---------------------------------------------------------------- Változatok

/** @return array{base:string,color:string,plus:int} a tárgy alapja, színe ('' = sima) és szintje */
function game_gear(string $slug): array
{
    if (preg_match('/^(' . implode('|', array_keys(GAME_SMITH_BASES)) . ')(?:_(' . implode('|', array_keys(GAME_SMITH_COLORS)) . '))?(?:_p([1-5]))?$/', $slug, $m)) return ['base' => $m[1], 'color' => $m[2] ?? '', 'plus' => (int) ($m[3] ?? 0)];
    return ['base' => $slug, 'color' => '', 'plus' => 0];
}

function game_gear_slug(string $base, string $color, int $plus): string
{
    return $base . ($color === '' ? '' : '_' . $color) . ($plus ? '_p' . $plus : '');
}

/** A szín és a szint bónusza az alapdarabén felül: [erő, védelem, ügyesség]. */
function game_gear_gain(string $base, string $color, int $plus): array
{
    if (!isset(GAME_SMITH_BASES[$base])) return [0, 0, 0];
    $group = GAME_SMITH_BASES[$base]['group'];
    $gain = $color === '' ? [0, 0, 0] : GAME_SMITH_GAIN[$group][$color];
    $gain[GAME_SMITH_MAIN[$group]] += (int) round(GAME_SMITH_PLUS_GAIN[$group][$plus] * GAME_SMITH_COLOR_FACTOR[$color]);
    return $gain;
}

/** A változat raktári sora; ha még nem volt ilyen, létrejön. @return array{id:int,name:string} */
function game_gear_ensure(PDO $pdo, string $base, string $color, int $plus): array
{
    $find = $pdo->prepare('SELECT id,name,category FROM items WHERE slug=?');
    $slug = game_gear_slug($base, $color, $plus);
    $find->execute([$slug]);
    if ($row = $find->fetch(PDO::FETCH_ASSOC)) return ['id' => (int) $row['id'], 'name' => $row['name']];
    $find->execute([$base]);
    $root = $find->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('A tárgy nem található.');
    $name = $root['name'] . ($color === '' ? '' : ', ' . GAME_SMITH_COLORS[$color]['name'] . ' fényű') . ($plus ? ' +' . $plus : '');
    $image = $color === '' ? GAME_SMITH_BASES[$base]['image'] : 'gear_' . $base . '_' . $color . '.webp';
    $pdo->prepare('INSERT INTO items(slug,name,category,image,qty) VALUES(?,?,?,?,0)')->execute([$slug, $name, $root['category'], $image]);
    return ['id' => (int) $pdo->lastInsertId(), 'name' => $name];
}

// ---------------------------------------------------------------- Kovácsolás

function game_smith_need(PDO $pdo, int $level, string $plan): void
{
    if (game_building_level($pdo, 'smithy') < $level) throw new RuntimeException('Ehhez ' . $level . '. szintű Kovácsműhely kell.');
    // Admin módban a tervrajz sem akadály.
    if ($plan !== '' && !game_free_work() && !game_plan_known($pdo, $plan)) throw new RuntimeException('Ehhez még hiányzik a tervrajz: ' . game_plan_info($plan)['name'] . '.');
}

/** A hozzávaló és a pénz az első ütemben fogy el, a CSP egyesével. Igaz, ha a munka elkészült. */
function game_smith_work(PDO $pdo, string $job, array $rule): bool
{
    if (game_step_paid($pdo, $job) === 0) game_pay($pdo, $rule['gold']);
    game_take_materials($pdo, $job, $rule['items']);
    return game_pay_step($pdo, $job, $rule['csp']);
}

/**
 * Egy CSP-nyi munka egy tárgyon. line: 'color' = következő szín, 'plus' = következő szint.
 * who: 0 = a raktárból, -1 = a parancsnoké, különben a katona azonosítója. A megkezdett munka megmarad.
 */
function game_forge(PDO $pdo, string $slug, int $who, string $line): string
{
    $g = game_gear($slug);
    if (!isset(GAME_SMITH_BASES[$g['base']]) || !in_array($line, ['color', 'plus'], true)) throw new RuntimeException('Ezt a tárgyat a kovács nem tudja továbbfejleszteni.');
    if ($line === 'color') {
        $order = array_keys(GAME_SMITH_COLORS);
        $color = $order[$g['color'] === '' ? 0 : array_search($g['color'], $order, true) + 1] ?? throw new RuntimeException('Ennél szebb fényt senki sem tud kovácsolni.');
        $rule = GAME_SMITH_COLORS[$color];
        $to = [$g['base'], $color, $g['plus']];
    } else {
        $rule = GAME_SMITH_PLUS[$g['plus'] + 1] ?? throw new RuntimeException('Ez a darab már +5-ös, ez a legmagasabb szint.');
        $to = [$g['base'], $g['color'], $g['plus'] + 1];
    }
    game_smith_need($pdo, $rule['level'], $line === 'color' ? $g['base'] . '_' . $color : '');
    $q = $pdo->prepare('SELECT id,qty FROM items WHERE slug=?');
    $q->execute([$slug]);
    $old = $q->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('A tárgy nem található.');
    $has = $pdo->prepare($who > 0 ? 'SELECT id FROM soldier_gear WHERE item_id=? AND soldier_id=? LIMIT 1' : ($who < 0 ? 'SELECT 1 FROM commander_equipment WHERE item_id=?' : 'SELECT 1 FROM items WHERE id=? AND qty>0'));
    $has->execute($who > 0 ? [$old['id'], $who] : [$old['id']]);
    $gear = $has->fetchColumn();
    if (!$gear) throw new RuntimeException($who > 0 ? 'Ez a tárgy már nincs a katonánál.' : ($who < 0 ? 'Ez a tárgy már nincs a parancsnokon.' : 'Nincs ilyen tárgy a raktárban.'));
    if (!game_smith_work($pdo, "forge:$who:$slug:$line", $rule)) return '';
    $new = game_gear_ensure($pdo, ...$to);
    if ($who > 0) $pdo->prepare('UPDATE soldier_gear SET item_id=? WHERE id=?')->execute([$new['id'], $gear]);
    elseif ($who < 0) $pdo->prepare('UPDATE commander_equipment SET item_id=? WHERE item_id=?')->execute([$new['id'], $old['id']]);
    else {
        $pdo->prepare('UPDATE items SET qty=qty-1 WHERE id=?')->execute([$old['id']]);
        $pdo->prepare('UPDATE items SET qty=qty+1 WHERE id=?')->execute([$new['id']]);
    }
    // Ha a másik vonalon félbehagyott munka volt ugyanezen a darabon, az is átkerül az új változatra.
    if ($who !== 0 || (int) $old['qty'] === 1) {
        $other = $line === 'color' ? 'plus' : 'color';
        $pdo->prepare('UPDATE OR IGNORE work_progress SET job=? WHERE job=?')->execute(["forge:$who:" . game_gear_slug(...$to) . ":$other", "forge:$who:$slug:$other"]);
    }
    return 'Elkészült: ' . $new['name'] . '.';
}

/** Egy CSP-nyi munka egy új alapdarabon. */
function game_forge_new(PDO $pdo, string $base): string
{
    $rule = GAME_SMITH_NEW[$base] ?? throw new RuntimeException('Ilyet a kovács nem készít.');
    game_smith_need($pdo, $rule['level'], isset(GAME_PLAN_ITEMS[$base]) ? $base : '');
    if (!game_smith_work($pdo, 'forge:new:' . $base, $rule)) return '';
    if (!game_store_item($pdo, $base, 1)) throw new RuntimeException('A raktár megtelt. Csinálj helyet, vagy fejleszd a raktárt.');
    return 'Elkészült: ' . game_gear_ensure($pdo, $base, '', 0)['name'] . '. A raktárban találod.';
}

// A tervrajzok: game-plans.php

/** A kovácsműhely szabályai a felületnek. */
function game_smith_rules(): array
{
    return ['bases' => GAME_SMITH_BASES, 'colors' => GAME_SMITH_COLORS, 'plus' => GAME_SMITH_PLUS, 'gain' => GAME_SMITH_GAIN, 'main' => GAME_SMITH_MAIN, 'new' => GAME_SMITH_NEW, 'plusGain' => GAME_SMITH_PLUS_GAIN, 'factor' => GAME_SMITH_COLOR_FACTOR, 'crit' => GAME_WEAPON_CRIT, 'plans' => game_plan_list(), 'planCsp' => GAME_PLAN_SOURCES['csp'], 'ores' => GAME_ROUTE_ORES];
}

// ---------------------------------------------------------------- v20 -> v21

function player_game_migrate_v20_to_v21(PDO $pdo): void
{
    // Az ötszintű műhelyből tízszintű lett. A már elért színek tervrajza is megvan, így senki sem veszít.
    $level = game_building_level($pdo, 'smithy');
    $pdo->prepare("UPDATE game_buildings SET level=? WHERE building_key='smithy'")->execute([$level ? min(5, $level) * 2 - 1 : 0]);
    $plans = [];
    foreach (array_slice(array_keys(GAME_SMITH_COLORS), 0, $level) as $i => $c) $plans[$c] = $i + 1;
    game_set_state($pdo, 'plans', json_encode((object) $plans));
    game_set_state($pdo, 'plans_rest', '');
    // A régi sisak- és pajzsfokozatok ugyanolyan erős színes változatok lesznek; a színes kardok új képet kapnak.
    $moved = ['helmet_2' => ['helmet', 'yellow'], 'helmet_3' => ['helmet', 'blue'], 'shield_2' => ['shield', 'yellow'], 'shield_3' => ['shield', 'blue']];
    foreach (array_keys(GAME_SMITH_COLORS) as $c) $moved['short_sword_' . $c] = ['short_sword', $c];
    $name = $pdo->prepare('SELECT name FROM items WHERE slug=?');
    foreach ($moved as $old => [$base, $color]) {
        $name->execute([$old]);
        $was = $name->fetchColumn();
        if ($was === false) continue;
        $name->execute([$base]);
        $slug = game_gear_slug($base, $color, 0);
        $pdo->prepare('UPDATE items SET slug=?,name=?,image=? WHERE slug=?')->execute([$slug, $name->fetchColumn() . ', ' . GAME_SMITH_COLORS[$color]['name'] . ' fényű', 'gear_' . $slug . '.webp', $old]);
        $pdo->prepare('DELETE FROM developer_items WHERE name=?')->execute([$was]);
        $pdo->prepare("UPDATE OR IGNORE work_progress SET job=replace(job,?,?) WHERE job LIKE 'forge:%' AND job LIKE ?")->execute([':' . $old, ':' . $slug, '%:' . $old]);
    }
    // Ami félbemaradt, az a színezés vonalán folytatódik.
    $pdo->exec("UPDATE work_progress SET job=job||':color' WHERE job LIKE 'forge:%'");
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([21]);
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
    game_add_item($pdo, 'coal', 'Faszén', 'resource', 'item_coal.webp', 'tárgy', [0, 0, 0]);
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
    foreach (['helmet' => ['Tiszti sisak', 'Orrvédős sisak'], 'shield' => ['Díszpajzs', 'Vasalt pajzs']] as $slug => [$name, $better]) {
        $pdo->prepare('UPDATE items SET slug=?,name=?,image=? WHERE slug=?')->execute([$slug . '_2', $better, 'item_' . $slug . '_2.webp', $slug]);
        $pdo->prepare("UPDATE developer_items SET name=?,group_name='Sisakok, pajzsok' WHERE name=?")->execute([$better, $name]);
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
