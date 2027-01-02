<?php
declare(strict_types=1);

// ================================================================
// ERDEI ÉS HEGYI ÖSVÉNYEK
// Egy erdőben egy, két vagy három ösvény van: rövid, közepes, hosszú. A hosszabb veszélyesebb,
// de többet ér. A jutalom az ösvény végén jár.
// ================================================================

/**
 * csp: állomások száma (állomásonként 1 CSP). meet: állatok esélye állomásonként (%). danger: a falkák ereje.
 * guard: az ösvény végét őrző falka ereje (0 = nincs őr). gold, xp, lead: ezüst, XP katonánként, parancsnoki XP.
 * prize: a különleges lelet esélye (%). supplies: egy láda ellátmány esélye, a lelettől függetlenül (%). rest: ennyi nap múlva járható be újra ugyanaz az ösvény.
 */
const GAME_ROUTES = [
    'short' => ['csp' => 5, 'meet' => 18, 'danger' => 0.6, 'guard' => 0.0, 'gold' => [5, 10], 'xp' => 1, 'lead' => 1, 'prize' => 25, 'supplies' => 10, 'rest' => 1, 'risk' => 1, 'label' => 'Könnyű', 'advice' => 'Kezdő szakasznak is való.'],
    'mid' => ['csp' => 10, 'meet' => 24, 'danger' => 1.0, 'guard' => 1.4, 'gold' => [20, 30], 'xp' => 3, 'lead' => 2, 'prize' => 35, 'supplies' => 20, 'rest' => 2, 'risk' => 2, 'label' => 'Közepes', 'advice' => 'Legalább nyolc katonával induljatok.'],
    'long' => ['csp' => 15, 'meet' => 30, 'danger' => 1.8, 'guard' => 2.2, 'gold' => [45, 65], 'xp' => 6, 'lead' => 4, 'prize' => 60, 'supplies' => 35, 'rest' => 3, 'risk' => 3, 'label' => 'Veszélyes', 'advice' => 'Felszerelt, 2–3. szintű szakasznak való. Számítsatok sebesültekre.'],
];
/** Az őr kikerülésekor a pénznek csak ennyi része jár, lelet nem. */
const GAME_ROUTE_EVADED = 0.5;
/**
 * Hegyi ösvények: mindig mindhárom hossz megvan. A közös szabályokat írja felül. Az őrök itt a rövid út végén is ott állnak.
 * gold: ezüst; count: hány szörny jut egy nyolcfős szakaszra útközben és a végén; pay: a szörnyek miatt ennyiszer annyi XP és parancsnoki XP jár; pack: kikből áll egy csapat, guards: kik őrzik az út végét.
 */
const GAME_MOUNTAIN_ROUTES = [
    'short' => ['guard' => 0.7, 'meet' => 20, 'gold' => [25, 40], 'pay' => 3, 'prize' => 35, 'count' => [2, 3], 'pack' => ['goblin', 'goblin_thief', 'goblin'], 'guards' => ['goblin', 'goblin', 'goblin_thief'], 'label' => 'Kemény', 'advice' => 'Kiképzett, legalább 3. szintű szakasznak való. Goblinok, kisebb csapatokban.'],
    'mid' => ['gold' => [60, 90], 'pay' => 3, 'prize' => 50, 'count' => [3, 3], 'pack' => ['goblin_guard', 'goblin', 'goblin_thief', 'goblin'], 'guards' => ['orc', 'goblin_guard', 'goblin', 'goblin'], 'label' => 'Nagyon kemény', 'advice' => 'Jó fegyver, vért és begyakorolt harcmodor kell hozzá. A végén pajzsosok vagy egy ork vár.'],
    'long' => ['gold' => [130, 190], 'pay' => 3, 'prize' => 75, 'count' => [2.4, 3], 'pack' => ['orc', 'goblin_guard', 'goblin_thief', 'goblin'], 'guards' => ['goblin_king', 'orc', 'goblin_guard', 'goblin_thief', 'goblin_guard'], 'label' => 'Halálos', 'advice' => 'Csak a legjobb szakaszodat küldd. A végén a Goblinkirály vár, a testőreivel.'],
];

/** Név, az ösvényt uraló állat, leírás. */
const GAME_ROUTE_NAMES = [
    'forest' => [
        'short' => [['Rókalyuk ösvény', 'fox', 'Rövid kör az erdő szélén. Rókák tanyáznak a gyökerek alatt.'], ['Patakparti csapás', 'fox', 'A patak mentén vezet, jól kitaposott ösvény.'], ['Szedres kerülő', 'fox', 'Tüskés bokrok közt kanyarog, de hamar visszaér.']],
        'mid' => [['Farkasok ösvénye', 'wolf', 'Üvöltés hallatszik a fák közül. A végén egy falka őrzi a barlangját.'], ['A régi irtás', 'boar', 'Felhagyott favágóhely. Vaddisznók vették birtokba.'], ['Szürke völgy', 'wolf', 'Ködös völgy az erdő mélyén. A farkasok már észrevettek benneteket.']],
        'long' => [['Az öreg kan birodalma', 'boar', 'Az erdő legsötétebb része. Egy hatalmas vadkan és a csordája az úr.'], ['A fekete tölgyes', 'wolf', 'Ide a helyi vadászok sem jönnek. Nagy falka zárja el a kiutat.'], ['Elveszett tábor útja', 'boar', 'Egy eltűnt légiós tábor felé vezet. Vadak őrzik, ami megmaradt belőle.']],
    ],
    'mountain' => [
        'short' => [['Külső járat', 'goblin', 'A bejárat melletti tágas üregek. Goblinok lopkodnak itt, kisebb csapatokban.'], ['Napfényes hasadék', 'goblin_thief', 'Felülről fény szűrődik be. A párkányokról goblin tolvajok figyelnek.']],
        'mid' => [['Az elhagyott tárna', 'goblin_guard', 'Régi bányajárat, tele érccel. A végén goblin pajzsosok zárják el az utat.'], ['Visszhangos folyosó', 'orc', 'Hosszú, kanyargós járat. A végén valami nagy mozog: egy bárdos ork.']],
        'long' => [['A Goblinkirály csarnoka', 'goblin_king', 'A legmélyebb terem a hegy szívében. Itt ül trónján a Goblinkirály a testőreivel.'], ['Föld alatti folyó', 'goblin_king', 'Sötét víz mellett vezet lefelé. A túlparton orkok és goblinok táboroznak a királyuk körül.']],
    ],
];
/** Különleges lelet az ösvény végén, hosszúság szerint. A hegy veszélyes ösvényének végén mindig a cave lelete van. */
const GAME_ROUTE_PRIZES = [
    'short' => ['rope', 'log', 'brushwood'],
    'mid' => ['backpack', 'rope', 'log'],
    'long' => ['backpack', 'rope', 'iron_ore', 'log'],
    'cave' => ['gem', 'ruby'],
    // A hegyi utaké.
    'mountain_short' => ['iron_ore', 'coal'],
    'mountain_mid' => ['iron_ore', 'coal', 'rope'],
];
/**
 * Új felszerelés csak így kerül a helyőrségbe: minden végigjárt ösvény végén ekkora eséllyel (%) előkerül egy darab,
 * amely eggyel erősebb a legjobbnál, ami abból a csoportból nálatok van (a raktárban, egy katonán vagy a parancsnokon).
 */
const GAME_ROUTE_GEAR = 5;
/** Ennyi van egy leletből; ami nincs itt, abból egy. */
const GAME_ROUTE_PRIZE_QTY = ['coal' => 2, 'log' => 2, 'brushwood' => 4, 'iron_ore' => 2];
/** Kovácsalapanyag az ösvény végén, a lelettől függetlenül: esély (%), darab. A hosszú ösvényen vasérc és faszén is jár, a többin az egyik. */
const GAME_ROUTE_ORES = ['short' => ['chance' => 10, 'qty' => [1, 2]], 'mid' => ['chance' => 25, 'qty' => [1, 2]], 'long' => ['chance' => 50, 'qty' => [1, 2]]];

function game_route_place(array $hex): ?string
{
    return in_array($hex['terrain'], ['forest', 'mountain'], true) ? $hex['terrain'] : null;
}

/** Egy hexa ösvényei. A helyből következnek, ezért mindig ugyanazok. @return array<string,array<string,mixed>> */
function game_hex_routes(int $q, int $r, string $place, int $homeDistance, bool $cave = false): array
{
    $dice = static fn (string $what): int => crc32("route:$what:$q:$r") >> 4;
    $kinds = array_keys(GAME_ROUTES);
    // A helyőrség melletti erdőben mindhárom megvan, máshol egy, kettő vagy három.
    $count = $homeDistance <= 1 ? 3 : [1, 2, 2, 3][$dice('count') % 4];
    if ($place === 'mountain') $count = 3;
    if ($count === 1) $kinds = [$kinds[$dice('which') % 3]];
    if ($count === 2) array_splice($kinds, $dice('which') % 3, 1);
    $list = [];
    foreach ($kinds as $k) {
        $names = GAME_ROUTE_NAMES[$place][$k];
        [$name, $animal, $text] = $names[$dice($k . 'name') % count($names)];
        $prizes = GAME_ROUTE_PRIZES[$cave && $k === 'long' ? 'cave' : ($place === 'mountain' && $k !== 'long' ? 'mountain_' . $k : $k)];
        $rule = GAME_ROUTES[$k];
        if ($place === 'mountain') {
            $own = GAME_MOUNTAIN_ROUTES[$k];
            $rule = array_diff_key($own, ['pay' => 1, 'pack' => 1, 'guards' => 1, 'count' => 1]) + ['xp' => $rule['xp'] * $own['pay'], 'lead' => $rule['lead'] * 2] + $rule;
        }
        $list[$k] = ['kind' => $k, 'q' => $q, 'r' => $r, 'place' => $place, 'name' => $name, 'animal' => $animal, 'text' => $text, 'item' => $item = $prizes[$dice($k . 'prize') % count($prizes)], 'item_qty' => GAME_ROUTE_PRIZE_QTY[$item] ?? 1] + $rule;
    }
    return $list;
}

/** @return array<string,int> "q:r:fajta" => ettől a naptól járható újra */
function game_routes_resting(PDO $pdo): array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='routes_rest'")->fetchColumn(), true) ?: [];
}

/**
 * Az évszak az ösvényeken. meet, prize, supplies: ennyivel nő vagy csökken az esély (százalékpont). gold: a pénz szorzója.
 * beast: melyik állat kerül elő gyakrabban útközben, és a találkozások hány százalékában.
 */
const GAME_ROUTE_SEASONS = [
    'winter' => ['meet' => 7, 'prize' => -10, 'supplies' => -5, 'gold' => 1.0, 'beast' => ['wolf', 60], 'text' => 'Éhes farkasok járnak az ösvényeken, és a hó sok mindent eltakar.'],
    'spring' => ['meet' => 0, 'prize' => 0, 'supplies' => 0, 'gold' => 1.0, 'beast' => ['boar', 45], 'text' => 'A vaddisznók a malacaikat védik, egyébként minden a szokásos.'],
    'summer' => ['meet' => -5, 'prize' => 0, 'supplies' => 10, 'gold' => 1.0, 'beast' => ['fox', 40], 'text' => 'Nyugodt, száraz utak: kevesebb az állat, és több az elhagyott ellátmány.'],
    'autumn' => ['meet' => 0, 'prize' => 10, 'supplies' => 5, 'gold' => 1.2, 'beast' => ['boar', 45], 'text' => 'A legjobb idő az indulásra: gazdagabb a zsákmány, és több a különleges lelet.'],
];

/** Az ösvény számai az adott évszakban. Induláskor rögzülnek, így út közben nem változnak. */
function game_route_in_season(array $x, string $season): array
{
    // A hegy belsejében nincs évszak.
    if ($x['place'] === 'mountain') return $x;
    $s = GAME_ROUTE_SEASONS[$season];
    foreach (['meet', 'prize', 'supplies'] as $k) $x[$k] = max(5, min(90, $x[$k] + $s[$k]));
    $x['gold'] = array_map(static fn (int $n): int => (int) round($n * $s['gold']), $x['gold']);
    return ['beast' => $s['beast']] + $x;
}

/** Az ismert erdők és hegyek ösvényei a felületnek. @return array<string,list<array<string,mixed>>> */
function game_routes_view(PDO $pdo): array
{
    $home = $pdo->query('SELECT q,r FROM map_hexes WHERE is_home=1')->fetch(PDO::FETCH_ASSOC);
    $day = game_state_int($pdo, 'day_counter');
    $rest = game_routes_resting($pdo);
    $all = [];
    foreach ($pdo->query("SELECT q,r,terrain,site FROM map_hexes WHERE discovered=1 AND terrain IN ('forest','mountain')")->fetchAll(PDO::FETCH_ASSOC) as $h) {
        $q = (int) $h['q']; $r = (int) $h['r'];
        $routes = game_hex_routes($q, $r, game_route_place($h), game_hex_distance((int) $home['q'], (int) $home['r'], $q, $r), $h['site'] === 'cave');
        $supply = game_supply_line($pdo, $q, $r);
        foreach ($routes as $k => $x) $routes[$k] = ['supply' => $supply['cut'], 'supply_from' => $supply['from'], 'wait' => max(0, ($rest["$q:$r:$k"] ?? 0) - $day)] + game_route_in_season($x, game_season($day));
        $all["$q:$r"] = array_values($routes);
    }
    return $all;
}

/** Az éppen járt ösvény. A 0.17-ben elindult útnak nincs ilyenje: az közepesnek számít, őr nélkül. */
function game_route(PDO $pdo): array
{
    $v = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='journey_route'")->fetchColumn(), true);
    // A korábban elindult úton még felszerelés lehetne a lelet; helyette hátizsák jár.
    if ($v) return (isset(GAME_SMITH_BASES[$v['item']]) || isset(GAME_RINGS[$v['item']]) ? ['item' => 'backpack', 'item_qty' => 1] : []) + $v;
    $place = (string) $pdo->query('SELECT place FROM journey WHERE id=1')->fetchColumn();
    return ['kind' => 'mid', 'q' => null, 'r' => null, 'place' => $place, 'name' => $place === 'mountain' ? 'Hegyi járat' : 'Erdei ösvény', 'animal' => 'wolf', 'text' => '', 'item' => 'rope', 'guard' => 0] + GAME_ROUTES['mid'];
}

function game_save_route(PDO $pdo, ?array $route): void
{
    game_set_state($pdo, 'journey_route', $route ? json_encode($route, JSON_UNESCAPED_UNICODE) : '');
}

/** Kiválasztja és lefoglalja az ösvényt. */
function game_pick_route(PDO $pdo, int $q, int $r, string $kind): array
{
    foreach (game_routes_view($pdo)["$q:$r"] ?? [] as $x) if ($x['kind'] === $kind) {
        if ($x['wait'] > 0) throw new RuntimeException('Ezt az ösvényt nemrég jártátok végig. ' . $x['wait'] . ' nap múlva lesz újra érdemes elindulni rajta.');
        game_save_route($pdo, $x);
        return $x;
    }
    throw new RuntimeException('Ezt az ösvényt még nem ismeritek. Válassz egy felfedezett erdőt vagy hegyet.');
}

/** Mi lehetne a következő új darab? Csoportonként a legjobb tárgyatok után következő; ha semmi sincs, a legegyszerűbb. @return list<string> */
function game_next_gear(PDO $pdo): array
{
    $owned = game_gear_owned($pdo);
    $groups = [];
    foreach (GAME_SMITH_BASES as $slug => $b) $groups[$b['group']][] = $slug;
    $next = [];
    foreach ($groups as $list) {
        $best = array_keys(array_intersect($list, $owned));
        if ($slug = $list[$best ? max($best) + 1 : 0] ?? null) $next[] = $slug;
    }
    // Gyűrűt csak a parancsnok visel, ezért mindig a legjobbnál eggyel erősebb kerülhet elő.
    $rings = array_keys(GAME_RINGS);
    $best = array_keys(array_intersect($rings, $pdo->query("SELECT slug FROM items WHERE category='ring' AND (qty>0 OR id IN (SELECT item_id FROM commander_equipment))")->fetchAll(PDO::FETCH_COLUMN)));
    if ($slug = $rings[$best ? max($best) + 1 : 0] ?? null) $next[] = $slug;
    return $next;
}

/** Ritka lelet: egy új darab. A raktár férőhelye nem akadály, ilyet nem hagytok ott. @return array{slug:string,name:string,image:string}|null */
function game_route_gear(PDO $pdo, string $from): ?array
{
    if (random_int(1, 100) > GAME_ROUTE_GEAR || !($next = game_next_gear($pdo))) return null;
    $slug = $next[random_int(0, count($next) - 1)];
    $pdo->prepare('UPDATE items SET qty=qty+1 WHERE slug=?')->execute([$slug]);
    $q = $pdo->prepare('SELECT slug,name,image FROM items WHERE slug=?');
    $q->execute([$slug]);
    $item = $q->fetch(PDO::FETCH_ASSOC);
    game_log_event($pdo, game_simulated_time($pdo), 'quest', 'Ritka lelet: ' . mb_strtolower($item['name']) . '. Itt találtátok: ' . $from . '.');
    return $item;
}

/** Az ösvény végén járó jutalom. @return array{message:string,reward:array<string,mixed>} */
function game_route_reward(PDO $pdo): array
{
    $x = game_route($pdo);
    $ids = game_mission_soldiers($pdo, 'forest_journey', '1');
    $evaded = !empty($x['evaded']);
    $gold = (int) max(1, round(random_int(...$x['gold']) * ($evaded ? GAME_ROUTE_EVADED : 1)));
    $ally = game_joint_trip_end($pdo, true, $gold);
    $gold -= $ally['gold'] ?? 0;
    game_add_gold($pdo, $gold, 'Végigjárt ösvények');
    if (($x['place'] ?? '') !== 'mountain') $x['xp'] = game_chance_round($x['xp'] * GAME_FOREST_XP);
    $up = game_award_xp($pdo, $ids, $x['xp']);
    game_award_commander_xp($pdo, $x['lead']);
    $found = null;
    $lost = false;
    if (!$evaded && random_int(1, 100) <= $x['prize']) {
        $q = $pdo->prepare('SELECT name,image FROM items WHERE slug=?');
        $q->execute([$x['item']]);
        $found = $q->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($found) {
            $got = game_store_item($pdo, $x['item'], $x['item_qty'] ?? 1);
            $lost = !$got;
            $found['qty'] = $got ?: 1;
        }
    }
    // Egy láda ellátmány, majd vasérc és faszén a kovácsműhelybe.
    $ores = [];
    if (!$evaded && random_int(1, 100) <= ($x['supplies'] ?? 0)) $ores[] = $pdo->query("SELECT name,image FROM items WHERE slug='supplies'")->fetch(PDO::FETCH_ASSOC) + ['got' => $got = game_store_item($pdo, 'supplies', 1), 'lost' => 1 - $got];
    $ore = GAME_ROUTE_ORES[$x['kind']];
    if (!$evaded && random_int(1, 100) <= $ore['chance']) {
        $slugs = ['iron_ore', 'coal'];
        foreach ($x['kind'] === 'long' ? $slugs : [$slugs[random_int(0, 1)]] as $slug) {
            $q = $pdo->prepare('SELECT name,image FROM items WHERE slug=?');
            $q->execute([$slug]);
            $qty = random_int(...$ore['qty']);
            $ores[] = $q->fetch(PDO::FETCH_ASSOC) + ['got' => $got = game_store_item($pdo, $slug, $qty), 'lost' => $qty - $got];
        }
    }
    $gear = $evaded ? null : game_route_gear($pdo, $x['name']);
    $page = $evaded ? null : game_plan_find($pdo, GAME_PLAN_SOURCES[$x['kind']], 'az ösvény végén: ' . $x['name']);
    foreach (['stat_trips', ...($x['kind'] === 'long' ? ['stat_long'] : []), ...(($x['place'] ?? '') === 'mountain' ? ['stat_mountain'] : [])] as $k) game_count($pdo, $k);
    if ($x['q'] !== null) {
        $day = game_state_int($pdo, 'day_counter');
        $rest = array_filter(game_routes_resting($pdo), static fn (int $d): bool => $d > $day);
        $rest["{$x['q']}:{$x['r']}:{$x['kind']}"] = $day + $x['rest'];
        game_set_state($pdo, 'routes_rest', json_encode($rest));
    }
    $mountain = $pdo->query('SELECT place FROM journey WHERE id=1')->fetchColumn() === 'mountain';
    if ($x['kind'] === 'long' && !$evaded) game_relic_roll($pdo, $mountain ? 'mountain' : 'forest', GAME_RELIC_CHANCE['long'], 'Veszélyes ösvény: ' . $x['name'], game_simulated_time($pdo));
    game_finish_journey($pdo);
    game_log_event($pdo, game_simulated_time($pdo), 'home', 'Végigjárt ösvény: ' . $x['name'] . '. +' . game_money($gold) . ($found && !$lost ? ', +' . $found['qty'] . ' ' . mb_strtolower($found['name']) : '') . implode('', array_map(static fn (array $o): string => $o['got'] ? ', +' . $o['got'] . ' ' . mb_strtolower($o['name']) : '', $ores)) . '.');
    return ['message' => '', 'reward' => ['name' => $x['name'], 'gold' => $gold, 'xp' => $x['xp'], 'lead' => $x['lead'], 'item' => $found, 'lost' => $lost, 'ores' => $ores, 'plan' => $page, 'gear' => $gear, 'evaded' => $evaded, 'leveled' => $up, 'ally' => $ally ? $ally + ['relation' => GAME_JOINT['relation']] : null]];
}
