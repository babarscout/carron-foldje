<?php
declare(strict_types=1);

// ================================================================
// A HADSEREG
// Hadsereg-tapasztalat és hadi tanítás, beásás, szakaszminta, csatatér szélessége, távolsági ellátás.
// ================================================================

// ---------------------------------------------------------------- Hadsereg-tapasztalat

/**
 * Miért mennyi jár. start: ennyivel indul minden helyőrség. A régi mentésekben minden korábbi út és visszavert betörés is számít (trip, raid).
 * day: hadjáraton töltött naponként, legfeljebb campaign.
 */
const GAME_ARMY_XP = ['start' => 10, 'trip' => 2, 'forest' => 2, 'mountain' => 4, 'loss' => 1, 'raid' => 8, 'raid_lost' => 3, 'camp' => 6, 'camp_lost' => 2, 'day' => 1, 'campaign' => 8];
/** A Hadvezér ág felső soraiban minden fokozat hadsereg-tapasztalatba is kerül: sor => pont. */
const GAME_TALENT_ARMY = [5 => 3, 6 => 4, 7 => 8, 8 => 15];
/** Hadi kutatások, amelyekhez a csaták tanulsága is kell. */
const GAME_TECH_ARMY = ['rimwork' => 5, 'balance' => 6, 'plume' => 8, 'steel' => 10, 'serration' => 16, 'lamellar' => 16, 'signals' => 5, 'strategy' => 8, 'beacons' => 10, 'commentary' => 25];

/**
 * Hadi tanítás: az egész sereg tudása. cost: hadsereg-tapasztalat; gain: GAME_BONUS_TEXT kulcsai.
 * top: az ág csúcsa. Négyből egyszerre csak egy lehet a tiétek; ha másikat tanultok meg, a régi elvész.
 */
const GAME_DOCTRINES = [
    'line' => ['name' => 'A fal', 'text' => 'Kitartó sor, kevés sebesült, erős védelem.', 'list' => [
        'd_stance' => ['name' => 'Tömör alapállás', 'text' => 'Bal láb elöl, pajzs a vállhoz. A többi innen jön.', 'icon' => 'shield', 'at' => [3, 1], 'cost' => 8, 'need' => [], 'gain' => ['defense' => 1]],
        'd_relief' => ['name' => 'Begyakorolt sorváltás', 'text' => 'Egy füttyszó, és pihent ember áll az első sorban.', 'icon' => 'cycle', 'at' => [2, 2], 'cost' => 12, 'need' => ['d_stance'], 'gain' => ['breaks' => 5]],
        'd_spade' => ['name' => 'Ásó és karó', 'text' => 'A légionárius többet ásott, mint harcolt. Ezért élt tovább.', 'icon' => 'pick', 'at' => [4, 2], 'cost' => 12, 'need' => ['d_stance'], 'gain' => ['dig' => 2]],
        'd_lock' => ['name' => 'Összezárt pajzsok', 'text' => 'Két pajzs közt egy ujjnyi rés se legyen.', 'icon' => 'wall', 'at' => [2, 3], 'cost' => 18, 'need' => ['d_relief'], 'gain' => ['block' => 3]],
        'd_rampart' => ['name' => 'Sáncok népe', 'text' => 'Mindenki tudja, riadónál melyik karóhoz fut.', 'icon' => 'tower', 'at' => [4, 3], 'cost' => 18, 'need' => ['d_spade'], 'gain' => ['raid' => 5]],
        'd_triarii' => ['name' => 'Triarii', 'text' => 'Ha már rájuk kerül a sor, komolyra fordult a dolog.', 'icon' => 'eagle', 'at' => [3, 4], 'cost' => 26, 'need' => ['d_lock', 'd_rampart'], 'gain' => ['hp' => 4]],
        'd_unbroken' => ['name' => 'Áttörhetetlen', 'text' => 'A sor nem azért áll, mert parancsba kapta.', 'icon' => 'crown', 'at' => [3, 5], 'cost' => 45, 'need' => ['d_triarii'], 'top' => true, 'gain' => ['defense' => 2, 'breaks' => 8, 'dig' => 1]],
    ]],
    'strike' => ['name' => 'A csapás', 'text' => 'Gyors, kemény támadás, mielőtt az ellenség felocsúdna.', 'list' => [
        'd_tempo' => ['name' => 'Egy ütemre', 'text' => 'Lépés, döfés, lépés. Nyolc kard, egyetlen mozdulat.', 'icon' => 'swords', 'at' => [3, 1], 'cost' => 8, 'need' => [], 'gain' => ['melee' => 3]],
        'd_rush' => ['name' => 'Futólépés', 'text' => 'Az utolsó harminc lépést már futva teszik meg.', 'icon' => 'boot', 'at' => [2, 2], 'cost' => 12, 'need' => ['d_tempo'], 'gain' => ['speed' => 1]],
        'd_gap' => ['name' => 'Rés a soron', 'text' => 'Nem a pajzsot kell nézni, hanem ami mellette van.', 'icon' => 'bolt', 'at' => [4, 2], 'cost' => 12, 'need' => ['d_tempo'], 'gain' => ['crit' => 3]],
        'd_narrow' => ['name' => 'Szűk hely mesterei', 'text' => 'Ahol más négyen fér el, ott ti öten álltok.', 'icon' => 'gate', 'at' => [2, 3], 'cost' => 20, 'need' => ['d_rush'], 'gain' => ['width' => 1]],
        'd_flank' => ['name' => 'Szárnytámadás', 'text' => 'A gyalogság tart, a lovasság dönt.', 'icon' => 'horse', 'at' => [4, 3], 'cost' => 18, 'need' => ['d_gap'], 'gain' => ['mounted' => 6]],
        'd_chase' => ['name' => 'Üldözés', 'text' => 'Aki egyszer megfutott, ne kapjon időt gondolkodni.', 'icon' => 'paw', 'at' => [3, 4], 'cost' => 26, 'need' => ['d_narrow', 'd_flank'], 'gain' => ['trail' => 5, 'melee' => 2]],
        'd_lightning' => ['name' => 'Villámcsapás', 'text' => 'Mire megfújják a kürtöt, már vége.', 'icon' => 'crown', 'at' => [3, 5], 'cost' => 45, 'need' => ['d_chase'], 'top' => true, 'gain' => ['attack' => 6, 'speed' => 1, 'crit' => 2]],
    ]],
    'hail' => ['name' => 'A nyílzápor', 'text' => 'Az ellenség messziről fogyjon, a közelharc csak a vége.', 'list' => [
        'd_volley' => ['name' => 'Közös vezényszó', 'text' => 'Tíz nyíl egyszerre ijesztőbb, mint tíz nyíl egymás után.', 'icon' => 'bow', 'at' => [3, 1], 'cost' => 8, 'need' => [], 'gain' => ['ranged' => 4]],
        'd_ranging' => ['name' => 'Kimért távolság', 'text' => 'Kövek jelzik a mezőn: eddig ér el az íj.', 'icon' => 'eye', 'at' => [2, 2], 'cost' => 12, 'need' => ['d_volley'], 'gain' => ['crit' => 2, 'ranged' => 2]],
        'd_outpost' => ['name' => 'Előőrsök', 'text' => 'Aki előbb lát, előbb is lő.', 'icon' => 'compass', 'at' => [4, 2], 'cost' => 12, 'need' => ['d_volley'], 'gain' => ['warning' => 12, 'scout' => 5]],
        'd_loose' => ['name' => 'Laza rajvonal', 'text' => 'Lőnek, hátralépnek, megint lőnek.', 'icon' => 'wing', 'at' => [2, 3], 'cost' => 18, 'need' => ['d_ranging'], 'gain' => ['ranged' => 5]],
        'd_forage' => ['name' => 'Vadászó menet', 'text' => 'A lövészek útközben a vacsorát is meghozzák.', 'icon' => 'leaf', 'at' => [4, 3], 'cost' => 18, 'need' => ['d_outpost'], 'gain' => ['find' => 5, 'reach' => 1]],
        'd_cover' => ['name' => 'Fedezőtűz', 'text' => 'Amíg repül a nyíl, a társad nyugodtan hátrébb húzódhat.', 'icon' => 'sun', 'at' => [3, 4], 'cost' => 26, 'need' => ['d_loose', 'd_forage'], 'gain' => ['wound' => 6, 'ranged' => 3]],
        'd_dark' => ['name' => 'Elsötétül az ég', 'text' => 'Legalább árnyékban harcoltok majd.', 'icon' => 'crown', 'at' => [3, 5], 'cost' => 45, 'need' => ['d_cover'], 'top' => true, 'gain' => ['ranged' => 10, 'crit' => 3]],
    ]],
    'staff' => ['name' => 'A törzskar', 'text' => 'Tanulás, ellátás, hírszerzés: a csata előtti munka.', 'list' => [
        'd_notes' => ['name' => 'Csata utáni beszámoló', 'text' => 'Mi ment jól, mi nem, és ki ejtette el a zászlót.', 'icon' => 'scroll', 'at' => [3, 1], 'cost' => 8, 'need' => [], 'gain' => ['armyxp' => 15]],
        'd_train' => ['name' => 'Rendezett málha', 'text' => 'Minden öszvéren ugyanaz ugyanott.', 'icon' => 'cart', 'at' => [2, 2], 'cost' => 12, 'need' => ['d_notes'], 'gain' => ['reach' => 1]],
        'd_roster' => ['name' => 'Névjegyzék', 'text' => 'Mindenki tudja a helyét, mielőtt kimondanák.', 'icon' => 'book', 'at' => [4, 2], 'cost' => 12, 'need' => ['d_notes'], 'gain' => ['shape' => 25]],
        'd_milestone' => ['name' => 'Mérföldkövek', 'text' => 'Aki tudja, mennyi van hátra, kevesebbet panaszkodik.', 'icon' => 'map', 'at' => [2, 3], 'cost' => 18, 'need' => ['d_train'], 'gain' => ['reach' => 1, 'scout' => 5]],
        'd_ears' => ['name' => 'Fülek a fogadóban', 'text' => 'Egy pohár bor olcsóbb, mint egy csata.', 'icon' => 'speech', 'at' => [4, 3], 'cost' => 18, 'need' => ['d_roster'], 'gain' => ['spies' => 1, 'spy' => 10]],
        'd_veterans' => ['name' => 'Öregek tanítanak', 'text' => 'A hibákat olcsóbb meghallgatni, mint megismételni.', 'icon' => 'laurel', 'at' => [3, 4], 'cost' => 26, 'need' => ['d_milestone', 'd_ears'], 'gain' => ['xp' => 8]],
        'd_staff' => ['name' => 'Vezérkar', 'text' => 'A győzelem a térképasztalnál kezdődik.', 'icon' => 'crown', 'at' => [3, 5], 'cost' => 45, 'need' => ['d_veterans'], 'top' => true, 'gain' => ['armyxp' => 20, 'shape' => 50, 'reach' => 1, 'attack' => 2]],
    ]],
];

/** @return array<string,array<string,mixed>> */
function game_doctrine_list(): array
{
    static $all = null;
    return $all ??= array_merge(...array_column(GAME_DOCTRINES, 'list'));
}

/** @return list<string> */
function game_doctrines(PDO $pdo): array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='doctrines'")->fetchColumn(), true) ?: [];
}

/** A 0.35 előtti mentésben ez a két adat még nincs meg. A korábbi utak és győzelmek tanulságai is beszámítanak. */
function game_army_init(PDO $pdo): void
{
    game_tower_units($pdo);
    game_gear_refresh($pdo);
    if ($pdo->query("SELECT 1 FROM game_state WHERE k='army_xp'")->fetchColumn()) return;
    $won = (int) $pdo->query("SELECT COUNT(*) FROM raids WHERE status='won' AND strength>1")->fetchColumn();
    game_set_state($pdo, 'army_xp', (string) (GAME_ARMY_XP['start'] + GAME_ARMY_XP['trip'] * game_state_int($pdo, 'stat_trips') + GAME_ARMY_XP['raid'] * $won));
    $home = $pdo->query('SELECT id FROM soldiers WHERE id NOT IN (SELECT soldier_id FROM soldier_missions)')->fetchAll(PDO::FETCH_COLUMN);
    game_set_state($pdo, 'dug', json_encode((object) array_fill_keys($home, min(3, game_state_int($pdo, 'day_counter')))));
}

/** @return int ennyi jött össze */
function game_add_army_xp(PDO $pdo, float $n): int
{
    $n = game_chance_round($n * (1 + game_bonus($pdo, 'armyxp') / 100));
    if ($n > 0) game_set_state($pdo, 'army_xp', (string) (game_state_int($pdo, 'army_xp') + $n));
    return $n;
}

function game_pay_army(PDO $pdo, int $n): void
{
    if ($n > 0) game_spend($pdo, 'army_xp', $n, 'Nincs elég hadsereg-tapasztalat: ' . $n . ' kell. Csatákból, visszavert betörésekből és hadjáratokból gyűlik.');
}

/** Ennyi hadsereg-tapasztalat kell egy képesség egy fokozatához. */
function game_talent_army(string $key): int
{
    $t = GAME_TALENTS['war']['list'][$key] ?? null;
    return $t ? GAME_TALENT_ARMY[$t['at'][1]] ?? 0 : 0;
}

function game_learn_doctrine(PDO $pdo, string $key): string
{
    $all = game_doctrine_list();
    $d = $all[$key] ?? throw new RuntimeException('Ilyen tanítás nincs.');
    $have = game_doctrines($pdo);
    if (in_array($key, $have, true)) throw new RuntimeException('Ezt már tudja a sereg.');
    if (($why = game_tree_blocked($all, $d, $have)) !== '') throw new RuntimeException($why);
    game_pay_army($pdo, $d['cost']);
    $old = empty($d['top']) ? [] : array_values(array_filter($have, static fn (string $k): bool => !empty($all[$k]['top'])));
    game_set_state($pdo, 'doctrines', json_encode([...array_values(array_diff($have, $old)), $key]));
    return $d['name'] . ': mostantól az egész sereg így harcol.' . ($old ? ' A régi csúcs elveszett: ' . $all[$old[0]]['name'] . '.' : '');
}

// ---------------------------------------------------------------- Beásás

/** days: ennyi nap alatt ássa be magát teljesen egy katona. Naponta ennyivel nő a támadása (arány) és a védelme, ha betörés jön. */
const GAME_DIG = ['days' => 5, 'attack' => 0.015, 'defense' => 0.4];

/** @return array<int,int> katona => ennyi napja őrzi a tábort */
function game_dug(PDO $pdo): array
{
    $list = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='dug'")->fetchColumn(), true) ?: [];
    $max = GAME_DIG['days'] + game_bonus($pdo, 'dig');
    return array_map(static fn (int $n): int => min($max, $n), $list);
}

/** Naponta: aki itthon van, egy nappal jobban beássa magát. Aki gyakorlaton vagy a kórházban van, annak megáll a számláló. */
function game_dug_day(PDO $pdo): void
{
    $old = game_dug($pdo);
    $max = GAME_DIG['days'] + game_bonus($pdo, 'dig');
    $new = [];
    foreach ($pdo->query('SELECT s.id,m.mission_type busy FROM soldiers s LEFT JOIN soldier_missions m ON m.soldier_id=s.id')->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $id = (int) $s['id'];
        $n = $s['busy'] === null ? min($max, ($old[$id] ?? 0) + 1) : ($old[$id] ?? 0);
        if ($n) $new[$id] = $n;
    }
    game_set_state($pdo, 'dug', json_encode((object) $new));
}

/** Aki kimegy a kapun, elölről kezdi. @param int[] $ids */
function game_dug_leave(PDO $pdo, array $ids): void
{
    $list = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='dug'")->fetchColumn(), true) ?: [];
    $left = array_diff_key($list, array_flip($ids));
    if (count($left) !== count($list)) game_set_state($pdo, 'dug', json_encode((object) $left));
}

// ---------------------------------------------------------------- Szakaszminta

/** min, max: ennyi fős mintát lehet készíteni. xp: a kész minta átrajzolásának ára hadsereg-tapasztalatban (az első ingyenes). full: ez alatti egyezésnél nincs bónusz. */
const GAME_DESIGN = ['min' => 4, 'max' => 16, 'xp' => 3, 'full' => 0.6];
/** A kiforrott arányok (százalék a teljes létszámból). Az első illő számít. Hatás: % támadás (attack, melee, ranged, mounted), a többi pont. */
const GAME_SHAPES = [
    'turma' => ['name' => 'Turma', 'text' => 'Lovascsapat: legalább a fele eques.', 'foot' => [0, 50], 'ranged' => [0, 50], 'horse' => [50, 100], 'gain' => ['mounted' => 10, 'speed' => 1]],
    'mixed' => ['name' => 'Vegyes cohors', 'text' => 'Mindhárom fegyvernem együtt: közelharcos, lövész és lovas.', 'foot' => [30, 65], 'ranged' => [20, 40], 'horse' => [12, 40], 'gain' => ['attack' => 6, 'defense' => 1, 'crit' => 2]],
    'phalanx' => ['name' => 'Falanx', 'text' => 'Szinte csak közelharcos, vállvetve.', 'foot' => [80, 100], 'ranged' => [0, 20], 'horse' => [0, 20], 'gain' => ['defense' => 2, 'block' => 4]],
    'maniple' => ['name' => 'Manipulus', 'text' => 'Két-három közelharcosra egy lövész jut.', 'foot' => [55, 79], 'ranged' => [21, 45], 'horse' => [0, 11], 'gain' => ['attack' => 5, 'defense' => 1]],
    'velites' => ['name' => 'Velites', 'text' => 'Legalább a fele lövész, néhány emberrel előttük.', 'foot' => [0, 50], 'ranged' => [50, 100], 'horse' => [0, 40], 'gain' => ['ranged' => 10, 'speed' => 1]],
];
const GAME_SHAPE_ROLES = ['foot' => 'közelharcos', 'ranged' => 'lövész', 'horse' => 'eques'];

/** Melyik kiforrott arány ez? @param array<string,int> $men */
function game_shape(array $men): string
{
    $all = array_sum($men);
    if ($all < 1) return '';
    foreach (GAME_SHAPES as $key => $s) {
        $fits = true;
        foreach (array_keys(GAME_SHAPE_ROLES) as $role) { $p = (int) round(100 * ($men[$role] ?? 0) / $all); $fits = $fits && $p >= $s[$role][0] && $p <= $s[$role][1]; }
        if ($fits) return $key;
    }
    return '';
}

/** @return array<int,array<string,int>> szakasz => fegyvernem => létszám */
function game_designs(PDO $pdo): array
{
    $list = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='designs'")->fetchColumn(), true) ?: [];
    return array_intersect_key($list, array_flip($pdo->query('SELECT squad FROM squad_names WHERE squad<>0')->fetchAll(PDO::FETCH_COLUMN)));
}

function game_save_design(PDO $pdo, int $squad, array $men): string
{
    $name = $pdo->prepare('SELECT name FROM squad_names WHERE squad=? AND squad<>0');
    $name->execute([$squad]);
    $name = $name->fetchColumn();
    if ($name === false) throw new RuntimeException('Ehhez az alakulathoz nem készíthető minta.');
    $men = array_map(static fn (string $r): int => max(0, (int) ($men[$r] ?? 0)), array_combine(array_keys(GAME_SHAPE_ROLES), array_keys(GAME_SHAPE_ROLES)));
    $all = array_sum($men);
    if ($all < GAME_DESIGN['min'] || $all > GAME_DESIGN['max']) throw new RuntimeException('A minta ' . GAME_DESIGN['min'] . ' és ' . GAME_DESIGN['max'] . ' fő közötti lehet.');
    $list = game_designs($pdo);
    if (($list[$squad] ?? null) === $men) return 'Ez már a szakasz mintája.';
    if (isset($list[$squad])) game_pay_army($pdo, GAME_DESIGN['xp']);
    $list[$squad] = $men;
    game_set_state($pdo, 'designs', json_encode((object) $list));
    $shape = game_shape($men);
    return $name . ' új mintája: ' . ($shape ? GAME_SHAPES[$shape]['name'] . '.' : 'kiforratlan arány, ezért nem jár érte bónusz.');
}

/** A hiányzó helyekre a Helyőrség legerősebb szabad emberei kerülnek. */
function game_fill_design(PDO $pdo, int $squad): string
{
    $plan = game_designs($pdo)[$squad] ?? throw new RuntimeException('Előbb készíts mintát ennek a szakasznak.');
    $busy = $pdo->prepare('SELECT 1 FROM soldiers s JOIN soldier_missions m ON m.soldier_id=s.id WHERE s.squad=? AND m.mission_type IN ' . game_road_sql() . ' LIMIT 1');
    $busy->execute([$squad]);
    if ($busy->fetchColumn()) throw new RuntimeException('A szakasz úton van. Várd meg, amíg hazaér.');
    $role = "CASE WHEN class='Eques' THEN 'horse' WHEN combat_role='ranged' THEN 'ranged' ELSE 'foot' END";
    $q = $pdo->prepare("SELECT $role,COUNT(*) FROM soldiers WHERE squad=? GROUP BY 1");
    $q->execute([$squad]);
    $have = $q->fetchAll(PDO::FETCH_KEY_PAIR);
    $moved = []; $short = [];
    foreach ($plan as $r => $n) {
        if (($miss = $n - ($have[$r] ?? 0)) < 1) continue;
        $pick = $pdo->query("SELECT id,name FROM soldiers WHERE squad=0 AND leader=0 AND $role='$r' AND id NOT IN (SELECT soldier_id FROM soldier_missions) ORDER BY level DESC,strength+dexterity DESC,id LIMIT $miss")->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($pick as $id => $name) { $pdo->prepare('UPDATE soldiers SET squad=? WHERE id=?')->execute([$squad, $id]); $moved[] = $name; }
        if (count($pick) < $miss) $short[] = ($miss - count($pick)) . ' ' . GAME_SHAPE_ROLES[$r];
    }
    if (!$moved && !$short) return 'A szakasz már teljes.';
    if (!$moved) throw new RuntimeException('A Helyőrségben nincs szabad ember, aki kellene: ' . implode(', ', $short) . ' hiányzik.');
    return 'A szakaszba került: ' . implode(', ', $moved) . '.' . ($short ? ' Még hiányzik: ' . implode(', ', $short) . '.' : '');
}

/** Mennyire felel meg egy csapat a mintának? @return array{key:string,name:string,match:int,gain:array<string,float>} */
function game_shape_bonus(PDO $pdo, int $squad, array $men): array
{
    $plan = game_designs($pdo)[$squad] ?? null;
    if (!$plan) return ['key' => '', 'name' => '', 'match' => 0, 'gain' => []];
    $same = 0;
    foreach ($plan as $r => $n) $same += min($n, $men[$r] ?? 0);
    $match = $same / max(1, array_sum($plan), array_sum($men));
    $key = game_shape($plan);
    $x = $key && $match >= GAME_DESIGN['full'] ? $match * (1 + game_bonus($pdo, 'shape') / 100) : 0;
    return ['key' => $key, 'name' => $key ? GAME_SHAPES[$key]['name'] : '', 'match' => (int) round(100 * $match), 'gain' => $x ? array_map(static fn (int $n): float => round($n * $x, 1), GAME_SHAPES[$key]['gain']) : []];
}

// ---------------------------------------------------------------- Távolsági ellátás

/**
 * home, depot, friend: a helyőrség, az előretolt raktár és egy baráti helyőrség (legalább score kapcsolat) ennyi hexáig lát el.
 * Azon túl hexánként step a veszteség a támadásból, legfeljebb worst. horse: egy málhás lóval ennyivel messzebb ér. max: ennyi raktár lehet.
 */
const GAME_SUPPLY_LINE = ['home' => 2, 'depot' => 2, 'friend' => 1, 'score' => 25, 'step' => 0.05, 'worst' => 0.30, 'horse' => 1, 'max' => 2, 'items' => ['log' => 3, 'supplies' => 2], 'csp' => 3];

/** @return list<array{q:int,r:int}> az előretolt raktárak */
function game_depots(PDO $pdo): array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='depots'")->fetchColumn(), true) ?: [];
}

/** Mennyit gyengül egy szakasz egy hexán? cut: százalék; from: honnan jön az ellátás. @return array{cut:int,miss:int,from:string,reach:int} */
function game_supply_line(PDO $pdo, int $q, int $r, bool $horse = false): array
{
    static $memo = [];
    $L = GAME_SUPPLY_LINE;
    $raw = (string) $pdo->query("SELECT v FROM game_state WHERE k='depots'")->fetchColumn();
    $friends = $pdo->query("SELECT g.q,g.r,g.name FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r JOIN diplomacy_relations d ON d.id=g.relation_id WHERE h.discovered=1 AND d.score>=" . $L['score'])->fetchAll(PDO::FETCH_ASSOC);
    $key = md5($raw . serialize($friends));
    if (!isset($memo[$key])) {
        $home = $pdo->query('SELECT q,r FROM map_hexes WHERE is_home=1')->fetch(PDO::FETCH_ASSOC);
        $memo = [$key => [[(int) $home['q'], (int) $home['r'], $L['home'], 'a helyőrségből'], ...array_map(static fn (array $d): array => [$d['q'], $d['r'], $L['depot'], 'az előretolt raktárból'], json_decode($raw, true) ?: []), ...array_map(static fn (array $f): array => [(int) $f['q'], (int) $f['r'], $L['friend'], 'innen: ' . $f['name']], $friends)]];
    }
    $miss = PHP_INT_MAX; $from = '';
    foreach ($memo[$key] as [$a, $b, $range, $name]) if (($n = max(0, game_hex_distance($a, $b, $q, $r) - $range)) < $miss) { $miss = $n; $from = $name; }
    $reach = game_bonus($pdo, 'reach') + ($horse ? $L['horse'] : 0);
    $miss = max(0, $miss - $reach);
    return ['cut' => (int) round(100 * min($L['worst'], $miss * $L['step'])), 'miss' => $miss, 'from' => $from, 'reach' => $reach];
}

function game_build_depot(PDO $pdo, int $q, int $r): string
{
    $L = GAME_SUPPLY_LINE;
    $hex = $pdo->prepare('SELECT 1 FROM map_hexes h WHERE q=? AND r=? AND discovered=1 AND is_home=0 AND NOT EXISTS(SELECT 1 FROM npc_garrisons g WHERE g.q=h.q AND g.r=h.r)');
    $hex->execute([$q, $r]);
    if (!$hex->fetchColumn()) throw new RuntimeException('Raktárat csak felfedezett, lakatlan területre építhettek.');
    $list = game_depots($pdo);
    foreach ($list as $d) if ($d['q'] === $q && $d['r'] === $r) throw new RuntimeException('Itt már áll egy raktár.');
    $camp = game_camp($pdo);
    if ($camp && $camp['q'] === $q && $camp['r'] === $r) throw new RuntimeException('Itt a betörők tábora áll. Előbb verjétek szét.');
    if (count($list) >= $L['max']) throw new RuntimeException('Legfeljebb ' . $L['max'] . ' előretolt raktáratok lehet. Előbb bontsatok le egyet.');
    $job = 'depot:' . $q . ':' . $r;
    game_take_materials($pdo, $job, $L['items']);
    if (!game_pay_step($pdo, $job, $L['csp'])) return '';
    game_set_state($pdo, 'depots', json_encode([...$list, ['q' => $q, 'r' => $r]]));
    return 'Elkészült az előretolt raktár. Innen ' . $L['depot'] . ' hexán belül mindenkit el tudtok látni.';
}

function game_drop_depot(PDO $pdo, int $q, int $r): string
{
    $list = game_depots($pdo);
    $left = array_values(array_filter($list, static fn (array $d): bool => $d['q'] !== $q || $d['r'] !== $r));
    if (count($left) === count($list)) throw new RuntimeException('Itt nincs raktáratok.');
    game_set_state($pdo, 'depots', json_encode($left));
    $got = game_store_item($pdo, 'log', 1);
    return 'Lebontottátok a raktárat.' . ($got ? ' Egy farönk megmaradt belőle.' : '');
}

// ---------------------------------------------------------------- A falakon kívül harcoló csapat

/** Szűk járatban ennyien férnek el az első sorban; mögülük fele ennyi lövész lő. */
const GAME_WIDTH = ['mountain' => 4, 'reserve' => 0.75];

/**
 * A szakaszminta bónusza, a messziről hozott ellátás hiánya és a hely szűkössége.
 * @param ?array{q:mixed,r:mixed} $hex hol harcolnak
 */
function game_field_team(PDO $pdo, array $team, ?array $hex, bool $horse, bool $mountain): array
{
    $team['width'] = $mountain ? GAME_WIDTH['mountain'] + game_bonus($pdo, 'width') : 0;
    $men = array_fill_keys(array_keys(GAME_SHAPE_ROLES), 0);
    foreach ($team['units'] as $u) $men[$u['mounted'] ? 'horse' : ($u['ranged'] ? 'ranged' : 'foot')]++;
    $ids = implode(',', array_map('intval', array_column($team['units'], 'id')));
    $squads = $ids === '' ? [] : $pdo->query("SELECT DISTINCT squad FROM soldiers WHERE id IN ($ids)")->fetchAll(PDO::FETCH_COLUMN);
    $shape = game_shape_bonus($pdo, count($squads) === 1 ? (int) $squads[0] : 0, $men);
    $supply = $hex && $hex['q'] !== null ? game_supply_line($pdo, (int) $hex['q'], (int) $hex['r'], $horse) : ['cut' => 0, 'miss' => 0, 'from' => '', 'reach' => 0];
    $g = $shape['gain'] + ['attack' => 0, 'melee' => 0, 'ranged' => 0, 'mounted' => 0, 'defense' => 0, 'block' => 0, 'crit' => 0, 'speed' => 0];
    foreach ($team['units'] as &$u) {
        $u['attack'] *= (1 + ($g['attack'] + $g[$u['ranged'] ? 'ranged' : 'melee'] + ($u['mounted'] ? $g['mounted'] : 0)) / 100) * (1 - $supply['cut'] / 100);
        $u['defense'] += $g['defense'];
        $u['guard'] += $g['defense'];
        $u['speed'] += $g['speed'];
        $u['crit'] += $g['crit'];
        if (!$u['ranged']) $u['block'] = min(GAME_BLOCK_MAX, $u['block'] + $g['block']);
    }
    unset($u);
    $team['field'] = ['shape' => $shape, 'supply' => $supply, 'width' => $team['width']];
    return $team;
}

/** Az éppen ösvényen járó csapat. */
function game_trail_team(PDO $pdo, array $team, bool $mountain): array
{
    return game_field_team($pdo, $team, game_route($pdo), (bool) $pdo->query('SELECT 1 FROM journey_horses LIMIT 1')->fetchColumn(), $mountain);
}

/** Minden hadseregadat a felületnek. */
function game_army_view(PDO $pdo): array
{
    $home = game_defenders($pdo);
    $dug = game_dug($pdo);
    $max = GAME_DIG['days'] + game_bonus($pdo, 'dig');
    return [
        'xp' => game_state_int($pdo, 'army_xp'), 'doctrines' => game_doctrines($pdo), 'designs' => (object) game_designs($pdo), 'depots' => game_depots($pdo),
        'dug' => (object) $dug, 'dig' => ['max' => $max, 'average' => round(array_sum(array_intersect_key($dug, array_flip($home))) / max(1, count($home)), 1), 'full' => count(array_filter($home, static fn (int $id): bool => ($dug[$id] ?? 0) >= $max)), 'home' => count($home)],
    ];
}
