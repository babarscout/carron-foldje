<?php
declare(strict_types=1);

// ================================================================
// KOVÁCSMŰHELY
// Minden darabnak két, egymástól független fejlesztése van:
//   SZÍN  – sima, sárga, zöld, kék, lila, piros. Tervrajz és páratlan műhelyszint kell hozzá.
//   SZINT – +0-tól +5-ig. Páros műhelyszint kell hozzá, tervrajz nem.
// Színváltáskor a szint megmarad: a zöld +3 kardból kék +3 lesz.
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
];
/** A színek sorrendben: név, a műhely szükséges szintje, hozzávalók, arany, CSP. */
const GAME_SMITH_COLORS = [
    'yellow' => ['name' => 'sárga', 'level' => 1, 'items' => ['iron_ore' => 1, 'coal' => 1], 'gold' => 3, 'csp' => 3],
    'green' => ['name' => 'zöld', 'level' => 3, 'items' => ['iron_ore' => 2, 'coal' => 2], 'gold' => 6, 'csp' => 5],
    'blue' => ['name' => 'kék', 'level' => 5, 'items' => ['iron_ore' => 4, 'coal' => 3], 'gold' => 12, 'csp' => 8],
    'purple' => ['name' => 'lila', 'level' => 7, 'items' => ['iron_ore' => 6, 'coal' => 5], 'gold' => 25, 'csp' => 12],
    'red' => ['name' => 'piros', 'level' => 9, 'items' => ['iron_ore' => 10, 'coal' => 8], 'gold' => 50, 'csp' => 18],
];
/** A +1…+5 szintek ára. Minden szint egy pontot ad a darab fő értékére (GAME_SMITH_MAIN). */
const GAME_SMITH_PLUS = [
    1 => ['level' => 2, 'items' => ['iron_ore' => 1, 'coal' => 1], 'gold' => 2, 'csp' => 2],
    2 => ['level' => 4, 'items' => ['iron_ore' => 2, 'coal' => 1], 'gold' => 4, 'csp' => 3],
    3 => ['level' => 6, 'items' => ['iron_ore' => 3, 'coal' => 2], 'gold' => 8, 'csp' => 5],
    4 => ['level' => 8, 'items' => ['iron_ore' => 4, 'coal' => 4], 'gold' => 15, 'csp' => 8],
    5 => ['level' => 10, 'items' => ['iron_ore' => 6, 'coal' => 6], 'gold' => 30, 'csp' => 12],
];
/** Ennyit ad egy szín az alapdarabhoz: [erő, védelem, ügyesség], sárgától pirosig. */
const GAME_SMITH_GAIN = [
    'weapon' => ['yellow' => [1, 0, 0], 'green' => [2, 0, 1], 'blue' => [3, 1, 1], 'purple' => [5, 1, 2], 'red' => [7, 2, 3]],
    'armor' => ['yellow' => [0, 1, 0], 'green' => [0, 2, 0], 'blue' => [0, 3, 1], 'purple' => [0, 5, 1], 'red' => [0, 7, 2]],
    'shield' => ['yellow' => [0, 1, 0], 'green' => [0, 2, 0], 'blue' => [0, 3, 0], 'purple' => [0, 4, 1], 'red' => [0, 6, 1]],
    'helmet' => ['yellow' => [0, 1, 0], 'green' => [0, 2, 0], 'blue' => [0, 3, 0], 'purple' => [0, 4, 1], 'red' => [0, 6, 1]],
    'boots' => ['yellow' => [0, 0, 1], 'green' => [0, 1, 1], 'blue' => [0, 1, 2], 'purple' => [0, 2, 3], 'red' => [0, 3, 4]],
];
/** Melyik értéket növeli a +1…+5: 0 = erő, 1 = védelem, 2 = ügyesség. */
const GAME_SMITH_MAIN = ['weapon' => 0, 'armor' => 1, 'shield' => 1, 'helmet' => 1, 'boots' => 2];
/** Új darab a műhelyből: szükséges szint, hozzávalók, arany, CSP. A kardon kívül mindhez tervrajz kell (GAME_PLANS). */
const GAME_SMITH_NEW = [
    'short_sword' => ['level' => 1, 'items' => ['iron_ore' => 2, 'coal' => 1], 'gold' => 4, 'csp' => 4],
    'dagger' => ['level' => 1, 'items' => ['iron_ore' => 2, 'coal' => 1], 'gold' => 4, 'csp' => 5],
    'shield' => ['level' => 2, 'items' => ['log' => 2, 'iron_ore' => 2, 'coal' => 1], 'gold' => 6, 'csp' => 6],
    'helmet' => ['level' => 3, 'items' => ['iron_ore' => 3, 'coal' => 2], 'gold' => 8, 'csp' => 8],
    'battle_axe' => ['level' => 4, 'items' => ['log' => 1, 'iron_ore' => 5, 'coal' => 3], 'gold' => 18, 'csp' => 12],
    'chainmail' => ['level' => 6, 'items' => ['iron_ore' => 8, 'coal' => 6], 'gold' => 25, 'csp' => 16],
];
/** Tervrajzok: név és ennyi lapból áll. A színek tervrajza minden tárgyra érvényes. */
const GAME_PLANS = [
    'yellow' => ['name' => 'A sárga izzítás titka', 'pages' => 1], 'green' => ['name' => 'A zöld izzítás titka', 'pages' => 2],
    'blue' => ['name' => 'A kék izzítás titka', 'pages' => 3], 'purple' => ['name' => 'A lila izzítás titka', 'pages' => 4],
    'red' => ['name' => 'A piros izzítás titka', 'pages' => 5],
    'dagger' => ['name' => 'Tőr', 'pages' => 1], 'shield' => ['name' => 'Pajzs', 'pages' => 2], 'helmet' => ['name' => 'Sisak', 'pages' => 2],
    'battle_axe' => ['name' => 'Csatabárd', 'pages' => 3], 'chainmail' => ['name' => 'Láncing', 'pages' => 3],
];
/** letter, merchant: ennyi % eséllyel van tervlap egy elejtett levélben és a kereskedő hírei között. csp, rest: egy városi lap ára, és ennyi nap múlva ad újra. score: laponként ennyi kapcsolat kell. */
const GAME_PLAN_SOURCES = ['letter' => 40, 'merchant' => 70, 'csp' => 3, 'rest' => 5, 'score' => 5];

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
    $gain[GAME_SMITH_MAIN[$group]] += $plus;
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
    if ($plan !== '' && !game_free_work() && !game_plan_known($pdo, $plan)) throw new RuntimeException('Ehhez még hiányzik a tervrajz: ' . GAME_PLANS[$plan]['name'] . '.');
}

/** A hozzávaló és az arany az első ütemben fogy el, a CSP egyesével. Igaz, ha a munka elkészült. */
function game_smith_work(PDO $pdo, string $job, array $rule): bool
{
    if (game_step_paid($pdo, $job) === 0) game_spend($pdo, 'gold', $rule['gold'], 'Nincs elég aranyad: ' . $rule['gold'] . ' kell.');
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
    game_smith_need($pdo, $rule['level'], $line === 'color' ? $color : '');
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
    game_smith_need($pdo, $rule['level'], isset(GAME_PLANS[$base]) ? $base : '');
    if (!game_smith_work($pdo, 'forge:new:' . $base, $rule)) return '';
    if (!game_store_item($pdo, $base, 1)) throw new RuntimeException('A raktár megtelt. Csinálj helyet, vagy fejleszd a raktárt.');
    return 'Elkészült: ' . game_gear_ensure($pdo, $base, '', 0)['name'] . '. A raktárban találod.';
}

// ---------------------------------------------------------------- Tervrajzok

/** @return array<string,int> tervrajz => ennyi lapja van meg */
function game_plans(PDO $pdo): array
{
    $have = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='plans'")->fetchColumn(), true) ?: [];
    $list = [];
    foreach (GAME_PLANS as $k => $p) $list[$k] = min($p['pages'], (int) ($have[$k] ?? 0));
    return $list;
}

function game_plan_known(PDO $pdo, string $plan): bool
{
    return game_plans($pdo)[$plan] >= GAME_PLANS[$plan]['pages'];
}

/** Amit most érdemes keresni: a következő hiányzó szín, és a két legközelebbi hiányzó tárgy. @return list<string> */
function game_plans_wanted(PDO $pdo): array
{
    $have = game_plans($pdo);
    $missing = array_values(array_filter(array_keys(GAME_PLANS), static fn (string $k): bool => $have[$k] < GAME_PLANS[$k]['pages']));
    $colors = array_values(array_filter($missing, static fn (string $k): bool => isset(GAME_SMITH_COLORS[$k])));
    return [...array_slice($colors, 0, 1), ...array_slice(array_values(array_diff($missing, $colors)), 0, 2)];
}

/** Egy lap bekerül a gyűjteménybe. @return string mi lett belőle */
function game_plan_add(PDO $pdo, string $plan, string $from): string
{
    $have = game_plans($pdo);
    $have[$plan]++;
    game_set_state($pdo, 'plans', json_encode($have));
    $p = GAME_PLANS[$plan];
    $text = 'Tervrajz: ' . $p['name'] . ', ' . $have[$plan] . '/' . $p['pages'] . ' lap' . ($have[$plan] >= $p['pages'] ? '. Összeállt, a Kovácsműhely már dolgozhat belőle!' : '.');
    game_log_event($pdo, game_simulated_time($pdo), 'quest', $text . ' Forrás: ' . $from . '.');
    return $text;
}

/** Tervlap egy hírben, ha a műhely már megnyílt, és van még mit keresni. @return array<string,mixed>|null a hír */
function game_plan_news(PDO $pdo, int $chance, string $from): ?array
{
    if (!game_is_open($pdo, 'smithy') || random_int(1, 100) > $chance || !($wanted = game_plans_wanted($pdo))) return null;
    // Az esetek felében a következő szín lapja kerül elő.
    $plan = random_int(0, 1) ? $wanted[0] : $wanted[array_rand($wanted)];
    return ['kind' => 'plan', 'title' => 'Egy tervrajz lapja', 'text' => 'Egy kovács jegyzetei kerültek elő. ' . game_plan_add($pdo, $plan, $from)];
}

/** Melyik tervrajzból ad lapot egy város. A nevéből következik; ha az már megvan, a sorban következő hiányzó. */
function game_city_plan(string $city, array $have): ?string
{
    $keys = array_keys(GAME_PLANS);
    $n = count($keys);
    for ($i = 0, $start = crc32('plan:' . $city) % $n; $i < $n; $i++) if ($have[$k = $keys[($start + $i) % $n]] < GAME_PLANS[$k]['pages']) return $k;
    return null;
}

/** @return array<int,array{plan:?string,score:int,wait:int}> a megismert városok tervlapjai */
function game_city_plans(PDO $pdo): array
{
    $have = game_plans($pdo);
    $day = game_state_int($pdo, 'day_counter');
    $rest = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='plans_rest'")->fetchColumn(), true) ?: [];
    $list = [];
    foreach ($pdo->query("SELECT g.relation_id,g.name FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r WHERE h.discovered=1 AND g.kind<>'fort'")->fetchAll(PDO::FETCH_NUM) as [$id, $name]) {
        $plan = game_city_plan($name, $have);
        $list[(int) $id] = ['plan' => $plan, 'score' => $plan ? GAME_PLANS[$plan]['pages'] * GAME_PLAN_SOURCES['score'] : 0, 'wait' => max(0, ($rest[$id] ?? 0) - $day)];
    }
    return $list;
}

/** Egy tervlap lemásolása egy városban: jó kapcsolat és CSP kell hozzá, arany nem. */
function game_plan_copy(PDO $pdo, int $relation): string
{
    $g = game_known_garrison($pdo, $relation);
    $c = game_city_plans($pdo)[$relation] ?? throw new RuntimeException('Tervrajzot csak a városok mesterei adnak.');
    if (!$c['plan']) throw new RuntimeException('Már minden tervrajzotok megvan.');
    if ($c['wait']) throw new RuntimeException('A mester ' . $c['wait'] . ' nap múlva tud újabb lapot adni.');
    if ((int) $g['score'] < $c['score']) throw new RuntimeException('Ehhez legalább +' . $c['score'] . ' kapcsolat kell.');
    if (!game_pay_step($pdo, 'plan:' . $relation, GAME_PLAN_SOURCES['csp'])) return '';
    $rest = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='plans_rest'")->fetchColumn(), true) ?: [];
    $rest[$relation] = game_state_int($pdo, 'day_counter') + GAME_PLAN_SOURCES['rest'];
    game_set_state($pdo, 'plans_rest', json_encode($rest));
    return game_plan_add($pdo, $c['plan'], $g['name']);
}

/** A kovácsműhely szabályai a felületnek. */
function game_smith_rules(): array
{
    return ['bases' => GAME_SMITH_BASES, 'colors' => GAME_SMITH_COLORS, 'plus' => GAME_SMITH_PLUS, 'gain' => GAME_SMITH_GAIN, 'main' => GAME_SMITH_MAIN, 'new' => GAME_SMITH_NEW, 'plans' => GAME_PLANS, 'planCsp' => GAME_PLAN_SOURCES['csp'], 'ores' => GAME_ROUTE_ORES];
}

// ---------------------------------------------------------------- v20 -> v21

function player_game_migrate_v20_to_v21(PDO $pdo): void
{
    // Az ötszintű műhelyből tízszintű lett. A már elért színek tervrajza is megvan, így senki sem veszít.
    $level = game_building_level($pdo, 'smithy');
    $pdo->prepare("UPDATE game_buildings SET level=? WHERE building_key='smithy'")->execute([$level ? min(5, $level) * 2 - 1 : 0]);
    $plans = [];
    foreach (array_slice(array_keys(GAME_SMITH_COLORS), 0, $level) as $c) $plans[$c] = GAME_PLANS[$c]['pages'];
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
