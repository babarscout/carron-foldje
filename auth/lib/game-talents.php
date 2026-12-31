<?php
declare(strict_types=1);

// ================================================================
// A PARANCSNOK KÉPESSÉGFÁJA ÉS A TISZTIKAR
// Képességpont: a parancsnok minden szintje után egy (az 1. szint után nem jár). A három ágon felülről lefelé lehet haladni.
// Tisztek: az itthon maradó katonák különleges beosztásai. A tiszt a soldier_missions táblában szolgál („post”, officer-…),
// ezért nem megy útra, és a betörésnél sem harcol. Leszereléskor a beosztása magától megszűnik.
// ================================================================

/** Ágak: név, leírás, és a képességek sorrendben [név, hatás]. */
const GAME_TALENTS = [
    'war' => ['name' => 'Hadvezér', 'text' => 'Erősebb katonák minden csatában.', 'list' => [
        'discipline' => ['Vasfegyelem', '+3% támadás minden csatában'],
        'example' => ['Jó példa', '+10% tapasztalat minden katonának'],
        'stand' => ['Kemény sor', '+1 védelem minden katonának'],
        'eye' => ['Éles szem', '+3% esély kritikus találatra'],
        'glory' => ['Győzhetetlen hírében', '+4% támadás, és 10%-kal ritkábban kerül kórházba, aki elesik'],
    ]],
    'house' => ['name' => 'Gazda', 'text' => 'Telibb raktár és kassza.', 'list' => [
        'kitchen' => ['Takarékos konyha', 'Zsoldnapon egy ládával kevesebb ellátmány kell'],
        'bargain' => ['Jó alkudozó', 'A piacon minden 8%-kal olcsóbb'],
        'barn' => ['Tele csűr', '+15 hely a raktárban'],
        'hands' => ['Dolgos kezek', 'Minden favágás, földmunka és bányászás eggyel többet hoz'],
        'caravan' => ['Gazdag hazatérés', 'Minden hadjárat 10%-kal több pénzt hoz'],
    ]],
    'state' => ['name' => 'Államférfi', 'text' => 'Jobb szomszédok, nagyobb tekintély.', 'list' => [
        'speech' => ['Ékesszólás', 'Minden követjárás 2 ponttal többet javít'],
        'renown' => ['Jó hír', 'Minden hírnevet érő tett 1 hírnévvel többet ér'],
        'courier' => ['Gyors futárok', 'A követjárás 1 CSP-vel olcsóbb'],
        'brothers' => ['Fegyvertársak', 'A szomszédok eggyel több harcost küldenek a közös utakra és a betörések ellen'],
        'patronage' => ['Római kapcsolatok', 'Róma küldetései 25%-kal többet fizetnek'],
    ]],
];
const GAME_TALENT_VALUES = ['discipline' => 0.03, 'glory' => 0.04, 'example' => 10, 'stand' => 1, 'eye' => 3, 'wound' => -10, 'bargain' => 0.92, 'barn' => 15, 'caravan' => 0.10, 'speech' => 2, 'patronage' => 1.25];
/** Az összes képesség újraosztásának ára ezüstben. */
const GAME_TALENT_RESET = 500;

/** @return list<string> a megtanult képességek */
function game_talents(PDO $pdo): array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='talents'")->fetchColumn(), true) ?: [];
}

function game_talent(PDO $pdo, string $key): bool
{
    return in_array($key, game_talents($pdo), true);
}

/** A követjárás ára. */
function game_envoy_csp(PDO $pdo): int
{
    return max(1, GAME_ENVOY_CSP - (int) game_talent($pdo, 'courier'));
}

/** Még elkölthető képességpontok. */
function game_talent_points(PDO $pdo): int
{
    return max(0, (int) $pdo->query('SELECT level FROM commander WHERE id=1')->fetchColumn() - 1 - count(game_talents($pdo)));
}

function game_learn_talent(PDO $pdo, string $key): string
{
    $have = game_talents($pdo);
    foreach (GAME_TALENTS as $branch) {
        if (!isset($branch['list'][$key])) continue;
        if (in_array($key, $have, true)) throw new RuntimeException('Ezt a képességet már ismered.');
        if (game_talent_points($pdo) < 1) throw new RuntimeException('Nincs elkölthető képességpontod. A következő szintlépéskor kapsz egyet.');
        foreach (array_keys($branch['list']) as $before) {
            if ($before === $key) break;
            if (!in_array($before, $have, true)) throw new RuntimeException('Ezen az ágon előbb ez jön: ' . $branch['list'][$before][0] . '.');
        }
        game_set_state($pdo, 'talents', json_encode([...$have, $key]));
        return $branch['name'] . ': ' . $branch['list'][$key][0] . '. ' . $branch['list'][$key][1] . '.';
    }
    throw new RuntimeException('Ilyen képesség nincs.');
}

function game_reset_talents(PDO $pdo): string
{
    if (!game_talents($pdo)) throw new RuntimeException('Még nincs mit újraosztani.');
    game_pay($pdo, GAME_TALENT_RESET);
    game_set_state($pdo, 'talents', '[]');
    return 'Minden képességpontod visszakaptad, újra eloszthatod őket.';
}

// ---------------------------------------------------------------- Tisztikar

/** level: a parancsnok szükséges szintje. A katona legalább GAME_OFFICER_LEVEL szintű legyen. */
const GAME_OFFICERS = [
    'signifer' => ['name' => 'Signifer', 'title' => 'jelvényhordozó', 'level' => 3, 'text' => 'A csapat jelvényét őrzi, és tartja a lelket a többiekben.', 'gain' => 'Teljes zsoldnapon +2 morál. Ha nem jut mindenkinek zsold vagy étel, feleannyi morál vész el.'],
    'optio' => ['name' => 'Optio', 'title' => 'kiképzőtiszt', 'level' => 4, 'text' => 'Reggeltől estig a Gyakorlótéren van.', 'gain' => 'Minden gyakorlat 1 CSP-vel olcsóbb, és az újoncok eggyel magasabb szinten érkeznek.'],
    'medicus' => ['name' => 'Medicus', 'title' => 'főorvos', 'level' => 5, 'text' => 'A betegágyak mellett virraszt.', 'gain' => 'Minden sebesült negyedével hamarabb felépül.'],
    'quaestor' => ['name' => 'Quaestor', 'title' => 'pénztárnok', 'level' => 6, 'text' => 'Minden ezüst sorsát ismeri.', 'gain' => 'A heti zsold 10%-kal kevesebb, a szerződések és Róma támogatása másfélszer annyit hoz.'],
];
const GAME_OFFICER_LEVEL = 3;
const GAME_OFFICER_VALUES = ['morale' => 2, 'heal' => 0.75, 'wage' => 0.9, 'income' => 1.5];

/** @return array<string,int> beosztás => katona */
function game_officers(PDO $pdo): array
{
    $list = [];
    foreach ($pdo->query("SELECT mission_ref,soldier_id FROM soldier_missions WHERE mission_type='post' AND mission_ref LIKE 'officer-%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $ref => $id) $list[substr($ref, 8)] = (int) $id;
    return $list;
}

function game_officer(PDO $pdo, string $key): bool
{
    return isset(game_officers($pdo)[$key]);
}

/** A katona legyen itthon és szabad; ezt a hívó ellenőrzi. */
function game_appoint_officer(PDO $pdo, string $key, array $soldier): string
{
    $o = GAME_OFFICERS[$key] ?? throw new RuntimeException('Ilyen tiszti beosztás nincs.');
    if ((int) $pdo->query('SELECT level FROM commander WHERE id=1')->fetchColumn() < $o['level']) throw new RuntimeException('Ehhez ' . $o['level'] . '. szintű parancsnok kell.');
    if (game_officer($pdo, $key)) throw new RuntimeException('Ez a beosztás már foglalt.');
    if ((int) $soldier['level'] < GAME_OFFICER_LEVEL) throw new RuntimeException('Tiszt csak legalább ' . GAME_OFFICER_LEVEL . '. szintű katonából lehet.');
    $q = $pdo->prepare('SELECT 1 FROM squad_leaders WHERE soldier_id=?');
    $q->execute([$soldier['id']]);
    if ($q->fetchColumn()) throw new RuntimeException($soldier['name'] . ' egy alakulatot vezet. Válassz mást, hogy a szakasza ne maradjon vezető nélkül.');
    game_lock_soldiers($pdo, [(int) $soldier['id']], 'post', 'officer-' . $key, 'working', game_simulated_time($pdo));
    game_life_note($pdo, 'rank', $soldier['name'] . ' tiszti beosztást kapott: ' . $o['title'] . ' (' . mb_strtolower($o['name']) . ').');
    return $soldier['name'] . ' mostantól ' . mb_strtolower($o['name']) . '. ' . $o['gain'];
}

function game_dismiss_officer(PDO $pdo, string $key): string
{
    if (!isset(GAME_OFFICERS[$key]) || !game_officer($pdo, $key)) throw new RuntimeException('Ez a beosztás most üres.');
    game_release_mission($pdo, 'post', 'officer-' . $key);
    return 'A ' . mb_strtolower(GAME_OFFICERS[$key]['name']) . ' visszatért az alakulatához.';
}
