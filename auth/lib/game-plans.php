<?php
declare(strict_types=1);

// ================================================================
// TERVRAJZOK
// Minden tárgyfajta minden színének külön tervrajza van (például short_sword_green), és az új
// tárgyfajták elkészítéséhez is tervrajz kell (például dagger). Mindegyik több lapból áll össze.
// A játékos nem tudja, hol van a többi lap: néha egy város megnevezi, mit rejteget, néha csak nyom van.
// ================================================================

/** Egy szín tervrajzának lapjai: [könnyű darab, nehéz darab]. A nehéz darabok: GAME_PLAN_HEAVY. */
const GAME_PLAN_PAGES = ['yellow' => [2, 2], 'green' => [3, 3], 'blue' => [4, 4], 'purple' => [5, 6], 'red' => [6, 7]];
/** Milyen gyakran kerül elő egy szín lapja; item: egy új tárgyfajtáé. started: a megkezdett rajz, owned: a nálatok lévő tárgyfajta ennyiszer esélyesebb. */
const GAME_PLAN_WEIGHTS = ['yellow' => 40, 'green' => 26, 'blue' => 14, 'purple' => 7, 'red' => 3, 'item' => 22, 'started' => 4, 'owned' => 4];
/**
 * Lapok esélye (%): letter = elejtett levél, merchant = a kereskedő hírei, hint = csak nyom a kereskedőtől,
 * short, mid, long = az ösvény vége, raid = visszavert betörés, campaign = hazatérő hadjárat.
 * csp, rest: egy városi lap ára, és ennyi nap múlva ad újra. score: színfokozatonként ennyi kapcsolat kell.
 */
const GAME_PLAN_SOURCES = ['letter' => 40, 'merchant' => 60, 'hint' => 60, 'short' => 8, 'mid' => 15, 'long' => 30, 'raid' => 50, 'campaign' => 40, 'csp' => 3, 'rest' => 5, 'score' => 8];

/** Egy tervrajz adatai, vagy null. @return array{name:string,pages:int,base:string,color:string}|null */
function game_plan_info(string $key): ?array
{
    if (isset(GAME_PLAN_ITEMS[$key])) return ['name' => GAME_SMITH_BASES[$key]['tab'], 'pages' => GAME_PLAN_ITEMS[$key], 'base' => $key, 'color' => ''];
    $g = game_gear($key);
    if (!isset(GAME_SMITH_BASES[$g['base']]) || $g['color'] === '' || $g['plus'] || $g['fit'] !== '') return null;
    return ['name' => GAME_SMITH_BASES[$g['base']]['tab'] . ', ' . GAME_SMITH_COLORS[$g['color']]['name'] . ' izzítás', 'pages' => GAME_PLAN_PAGES[$g['color']][(int) in_array($g['base'], GAME_PLAN_HEAVY, true)], 'base' => $g['base'], 'color' => $g['color']];
}

/** @return array<string,array{name:string,pages:int,base:string,color:string}> minden tervrajz */
function game_plan_list(): array
{
    static $list = null;
    if ($list !== null) return $list;
    $list = [];
    foreach (array_keys(GAME_SMITH_BASES) as $base) {
        if (isset(GAME_PLAN_ITEMS[$base])) $list[$base] = game_plan_info($base);
        foreach (array_keys(GAME_SMITH_COLORS) as $c) $list[$base . '_' . $c] = game_plan_info($base . '_' . $c);
    }
    return $list;
}

/** @return array<string,int> tervrajz => ennyi lapja van meg; csak a megkezdettek szerepelnek benne */
function game_plans(PDO $pdo): array
{
    $have = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='plans'")->fetchColumn(), true) ?: [];
    $list = [];
    foreach ($have as $k => $n) if (($p = game_plan_list()[$k] ?? null) && (int) $n > 0) $list[$k] = min($p['pages'], (int) $n);
    return $list;
}

function game_plan_known(PDO $pdo, string $plan): bool
{
    return (game_plans($pdo)[$plan] ?? 0) >= game_plan_info($plan)['pages'];
}

/** Tárgyfajták, amelyekből van a helyőrségben vagy valakinél. @return list<string> */
function game_gear_owned(PDO $pdo): array
{
    $slugs = $pdo->query('SELECT DISTINCT slug FROM items WHERE qty>0 OR id IN (SELECT item_id FROM soldier_gear) OR id IN (SELECT item_id FROM commander_equipment)')->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_intersect(array_unique(array_map(static fn (string $s): string => game_gear($s)['base'], $slugs)), array_keys(GAME_SMITH_BASES)));
}

/**
 * Amiből most lap kerülhet elő, súlyokkal. Tárgyfajtánként az első két hiányzó szín, legfeljebb egy fokozattal a műhely előtt;
 * amilyen tárgyat még nem ismertek, annak előbb a saját tervrajza jön, csoportonként mindig a sorban következő kettőé.
 * @return array<string,int>
 */
function game_plan_weights(PDO $pdo): array
{
    $have = game_plans($pdo);
    $owned = game_gear_owned($pdo);
    $reach = game_building_level($pdo, 'smithy') + 2;
    $w = GAME_PLAN_WEIGHTS;
    $list = $next = [];
    foreach (GAME_SMITH_BASES as $base => ['group' => $group]) {
        $mine = in_array($base, $owned, true);
        $known = !isset(GAME_PLAN_ITEMS[$base]) || ($have[$base] ?? 0) >= GAME_PLAN_ITEMS[$base];
        if (!$known && GAME_SMITH_NEW[$base]['level'] <= $reach && (($next[$group] = ($next[$group] ?? 0) + 1) <= 2 || isset($have[$base]))) $list[$base] = $w['item'] * (isset($have[$base]) ? $w['started'] : 1);
        // Az egyszerű, tervrajz nélkül is elkészíthető darabok színei csak annak kellenek, akinek van ilyen tárgya.
        if (!$mine && (!$known || !isset(GAME_PLAN_ITEMS[$base]))) continue;
        $open = 0;
        foreach (GAME_SMITH_COLORS as $c => $rule) {
            $key = $base . '_' . $c;
            if (($have[$key] ?? 0) >= game_plan_info($key)['pages']) continue;
            if ($rule['level'] > $reach || ++$open > 2) break;
            $list[$key] = $w[$c] * (isset($have[$key]) ? $w['started'] : 1) * ($mine ? $w['owned'] : 1);
        }
    }
    return $list;
}

/**
 * Napló a megszerzett lapokról: melyik rajz, hányadik lap, honnan és melyik napon. A seen fölötti sorszámok újak.
 * Régi mentésnél az eseménynaplóból áll össze.
 * @return array{seen:int,list:list<array{id:int,plan:string,have:int,from:string,day:int}>}
 */
function game_plan_log(PDO $pdo): array
{
    $log = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='plan_log'")->fetchColumn(), true);
    if (is_array($log)) return $log;
    $names = array_column(array_map(static fn (string $k, array $p): array => [$p['name'], $k], array_keys(game_plan_list()), game_plan_list()), 1, 0);
    $today = game_state_int($pdo, 'day_counter');
    $now = strtotime(game_simulated_time($pdo));
    $list = [];
    foreach ($pdo->query("SELECT at,message FROM game_events WHERE message LIKE 'Tervrajz: %' ORDER BY id")->fetchAll(PDO::FETCH_NUM) as [$at, $m]) {
        if (preg_match('~^Tervrajz: (.+), (\d+)/\d+ lap.* Forrás: (.+)\.$~u', $m, $x) && isset($names[$x[1]])) $list[] = ['id' => count($list) + 1, 'plan' => $names[$x[1]], 'have' => (int) $x[2], 'from' => $x[3], 'day' => max(0, $today - max(0, intdiv($now - strtotime($at), 86400)))];
    }
    return ['seen' => 0, 'list' => $list];
}

/** A játékos megnézte a jegyzetet: innentől egyik lap sem új. */
function game_plan_log_seen(PDO $pdo): void
{
    $log = game_plan_log($pdo);
    $log['seen'] = $log['list'] ? max(array_column($log['list'], 'id')) : 0;
    game_set_state($pdo, 'plan_log', json_encode($log));
}

/** Egy lap bekerül a gyűjteménybe. Kész rajzhoz sosem jár több lap: a game_plan_weights() kihagyja. @return array{name:string,have:int,pages:int,text:string} */
function game_plan_add(PDO $pdo, string $plan, string $from): array
{
    $have = game_plans($pdo);
    $p = game_plan_info($plan);
    if (($have[$plan] ?? 0) >= $p['pages']) throw new RuntimeException('Ez a tervrajz már teljes: ' . $p['name'] . '.');
    $log = game_plan_log($pdo);
    $log['list'][] = ['id' => 1 + max([0, ...array_column($log['list'], 'id')]), 'plan' => $plan, 'have' => ($have[$plan] ?? 0) + 1, 'from' => $from, 'day' => game_state_int($pdo, 'day_counter')];
    game_set_state($pdo, 'plan_log', json_encode(['list' => array_slice($log['list'], -80)] + $log));
    $have[$plan] = min($p['pages'], ($have[$plan] ?? 0) + 1);
    game_set_state($pdo, 'plans', json_encode($have));
    $text = 'Tervrajz: ' . $p['name'] . ', ' . $have[$plan] . '/' . $p['pages'] . ' lap' . ($have[$plan] >= $p['pages'] ? '. Összeállt, a Kovácsműhely már dolgozhat belőle!' : '.');
    game_log_event($pdo, game_simulated_time($pdo), 'quest', $text . ' Forrás: ' . $from . '.');
    return ['name' => $p['name'], 'have' => $have[$plan], 'pages' => $p['pages'], 'text' => $text];
}

/** Ekkora eséllyel előkerül egy lap, ha a műhely már megnyílt. @return array{name:string,have:int,pages:int,text:string}|null */
function game_plan_find(PDO $pdo, int $chance, string $from): ?array
{
    if (!game_is_open($pdo, 'smithy') || random_int(1, 100) > $chance * (1 + game_bonus($pdo, 'plan') / 100) || !($list = game_plan_weights($pdo))) return null;
    return game_plan_add($pdo, game_plan_draw($list, random_int(0, array_sum($list) - 1)), $from);
}

/** A súlyozott lista $at-adik eleme. @param array<string,int> $list */
function game_plan_draw(array $list, int $at): string
{
    foreach ($list as $key => $weight) if (($at -= $weight) < 0) return $key;
    return (string) array_key_last($list);
}

/** Tervlap egy hírben. @return array<string,mixed>|null a hír */
function game_plan_news(PDO $pdo, int $chance, string $from): ?array
{
    $page = game_plan_find($pdo, $chance, $from);
    return $page ? ['kind' => 'plan', 'title' => 'Egy tervrajz lapja', 'text' => 'Egy kovács jegyzetei kerültek elő. ' . $page['text']] : null;
}

// ---------------------------------------------------------------- A városok mesterei

/** @return array{rest?:array<int,int>,hint?:array<int,int>,given?:array<int,int>} mikor adnak újra, mit árult el róluk a kereskedő, hány lapot adtak */
function game_city_state(PDO $pdo): array
{
    $v = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='plans_rest'")->fetchColumn(), true) ?: [];
    return $v + ['rest' => [], 'hint' => [], 'given' => []];
}

/**
 * A megismert városok mesterei. tell: 'open' = a mester megmondja, mit rejteget, 'kind' = csak a tárgyfajta tudható, '' = titok.
 * A plan csak a szervernek szól: a felület a game_city_view() listáját kapja.
 * @return array<int,array{name:string,plan:?string,score:int,wait:int,tell:string}>
 */
function game_city_plans(PDO $pdo): array
{
    $list = [];
    $weights = game_plan_weights($pdo);
    $state = game_city_state($pdo);
    $day = game_state_int($pdo, 'day_counter');
    foreach ($pdo->query("SELECT g.relation_id,g.name FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r WHERE h.discovered=1 AND g.kind<>'fort'")->fetchAll(PDO::FETCH_NUM) as [$id, $name]) {
        $given = $state['given'][$id] ?? 0;
        $plan = $weights ? game_plan_draw($weights, crc32('plan:' . $name . ':' . $given) % array_sum($weights)) : null;
        $step = $plan ? 1 + (int) array_search(game_plan_info($plan)['color'], array_keys(GAME_SMITH_COLORS), true) : 0;
        $list[(int) $id] = [
            'name' => $name, 'plan' => $plan, 'score' => $step * GAME_PLAN_SOURCES['score'], 'wait' => max(0, ($state['rest'][$id] ?? 0) - $day),
            'tell' => isset($state['hint'][$id]) ? 'open' : ['open', 'kind', '', ''][crc32('tell:' . $name . ':' . $given) % 4],
        ];
    }
    return $list;
}

/** Amit a játékos tudhat a városok tervlapjairól. @return array<int,array{score:int,wait:int,any:bool,text:string}> */
function game_city_view(PDO $pdo): array
{
    return array_map(static function (array $c): array {
        $p = $c['plan'] ? game_plan_info($c['plan']) : null;
        return ['score' => $c['score'], 'wait' => $c['wait'], 'any' => $p !== null, 'text' => !$p ? '' : match ($c['tell']) {
            'open' => 'A mester ládájában ez a rajz lapul: ' . $p['name'] . '.',
            'kind' => 'Azt beszélik, a mester ilyesmin dolgozik: ' . mb_strtolower(GAME_SMITH_BASES[$p['base']]['tab']) . '.',
            default => 'A mester nem árulja el, melyik rajz van a ládájában. Másolás után derül ki, de biztosan olyan, ami még hiányzik nektek.',
        }];
    }, game_city_plans($pdo));
}

/** A kereskedő elárulja, mit őriz egy ismert város mestere. Üres szöveg: nincs új nyom. */
function game_plan_hint(PDO $pdo, int $chance): string
{
    if (!game_is_open($pdo, 'smithy') || random_int(1, 100) > $chance) return '';
    $cities = array_filter(game_city_plans($pdo), static fn (array $c): bool => $c['plan'] !== null && $c['tell'] !== 'open');
    if (!$cities) return '';
    $id = array_rand($cities);
    $state = game_city_state($pdo);
    $state['hint'][$id] = 1;
    game_set_state($pdo, 'plans_rest', json_encode($state));
    return 'Azt hallotta, hogy ' . $cities[$id]['name'] . ' mestere egy régi rajzot őriz: ' . game_plan_info($cities[$id]['plan'])['name'] . '.';
}

/** Egy tervlap lemásolása egy városban: jó kapcsolat és CSP kell hozzá, pénz nem. */
function game_plan_copy(PDO $pdo, int $relation): string
{
    $g = game_known_garrison($pdo, $relation);
    $c = game_city_plans($pdo)[$relation] ?? throw new RuntimeException('Tervrajzot csak a városok mesterei adnak.');
    if (!$c['plan']) throw new RuntimeException('Most nincs olyan rajzuk, amelyre szükségetek van.');
    if ($c['wait']) throw new RuntimeException('A mester ' . $c['wait'] . ' nap múlva tud újabb lapot adni.');
    if ((int) $g['score'] < $c['score']) throw new RuntimeException('Ehhez legalább +' . $c['score'] . ' kapcsolat kell.');
    if (!game_pay_step($pdo, 'plan:' . $relation, GAME_PLAN_SOURCES['csp'])) return '';
    $state = game_city_state($pdo);
    $state['rest'][$relation] = game_state_int($pdo, 'day_counter') + GAME_PLAN_SOURCES['rest'];
    $state['given'][$relation] = ($state['given'][$relation] ?? 0) + 1;
    unset($state['hint'][$relation]);
    game_set_state($pdo, 'plans_rest', json_encode($state));
    return game_plan_add($pdo, $c['plan'], $g['name'])['text'];
}
