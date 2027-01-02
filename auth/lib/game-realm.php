<?php
declare(strict_types=1);

// ================================================================
// A HELYŐRSÉG JÖVŐJE
// Hosszú távú célok (egyszerre egy), rövid rendeletek és kémek a törzseknél.
// ================================================================

// ---------------------------------------------------------------- Célok

/**
 * days: ennyi nap alatt valósul meg. gain: állandó hatás (GAME_BONUS_TEXT). now: egyszeri ajándék, amikor elkészül.
 * not: ezzel a céllal együtt nem választható.
 */
const GAME_FOCUSES = [
    'shield' => ['name' => 'Gallia pajzsa', 'text' => 'Aki itt él, nyugodtan alszik.', 'list' => [
        'f_watch' => ['name' => 'Éber határ', 'text' => 'Minden dombon ül valaki, akinek jó a szeme és rossz az alvása.', 'icon' => 'eye', 'at' => [3, 1], 'days' => 3, 'need' => [], 'gain' => ['warning' => 12]],
        'f_walls' => ['name' => 'Magas falak', 'text' => 'Zárkózunk, építünk, és megvárjuk, hogy ők fáradjanak el.', 'icon' => 'wall', 'at' => [2, 2], 'days' => 4, 'need' => ['f_watch'], 'not' => 'f_patrols', 'gain' => ['raid' => 5, 'dig' => 1], 'now' => ['log' => 6]],
        'f_patrols' => ['name' => 'Járőröző helyőrség', 'text' => 'A legjobb védelem, ha mi kopogtatunk náluk.', 'icon' => 'boot', 'at' => [4, 2], 'days' => 4, 'need' => ['f_watch'], 'not' => 'f_walls', 'gain' => ['trail' => 4, 'reach' => 1]],
        'f_levy' => ['name' => 'Falusi őrség', 'text' => 'A földművesek is kaptak lándzsát. Meglepően jól bánnak vele.', 'icon' => 'hands', 'at' => [2, 3], 'days' => 5, 'need' => ['f_walls', 'f_patrols'], 'gain' => ['brothers' => 1]],
        'f_informers' => ['name' => 'Besúgóhálózat', 'text' => 'A kocsmáros, a révész és a pék. Mindenki mond valamit.', 'icon' => 'speech', 'at' => [4, 3], 'days' => 5, 'need' => ['f_walls', 'f_patrols'], 'gain' => ['spies' => 1, 'spy' => 10]],
        'f_shield' => ['name' => 'Gallia pajzsa', 'text' => 'Így hívnak benneteket már Lugdunumban is.', 'icon' => 'shield', 'at' => [3, 4], 'days' => 8, 'need' => ['f_levy', 'f_informers'], 'all' => true, 'gain' => ['raid' => 6, 'defense' => 1, 'triumph' => 2], 'now' => ['fame' => 20]],
    ]],
    'market' => ['name' => 'Kereskedőváros', 'text' => 'Ahol sok az út, ott sok a pénz is.', 'list' => [
        'f_stalls' => ['name' => 'Piac a kapunál', 'text' => 'Kezdetben három sátor és egy kecske.', 'icon' => 'scales', 'at' => [3, 1], 'days' => 3, 'need' => [], 'gain' => ['sell' => 5], 'now' => ['gold' => 60]],
        'f_tolls' => ['name' => 'Vám a hídon', 'text' => 'Aki átmegy, fizet. Aki visszajön, szintén.', 'icon' => 'coins', 'at' => [2, 2], 'days' => 4, 'need' => ['f_stalls'], 'not' => 'f_free', 'gain' => ['income' => 15, 'interest' => 2]],
        'f_free' => ['name' => 'Szabad vásár', 'text' => 'Vám nincs, ezért mindenki ide jön.', 'icon' => 'gate', 'at' => [4, 2], 'days' => 4, 'need' => ['f_stalls'], 'not' => 'f_tolls', 'gain' => ['buy' => 6, 'sell' => 5]],
        'f_fields' => ['name' => 'Öntözött földek', 'text' => 'Egy kis csatorna, és a mező kétszer olyan zöld.', 'icon' => 'wheat', 'at' => [2, 3], 'days' => 5, 'need' => ['f_tolls', 'f_free'], 'gain' => ['field' => 1, 'food' => 1]],
        'f_guild' => ['name' => 'Kézművesek utcája', 'text' => 'Ács, kovács, fazekas. A kutya is mesterember.', 'icon' => 'hammer', 'at' => [4, 3], 'days' => 5, 'need' => ['f_tolls', 'f_free'], 'gain' => ['build' => 6, 'smithgold' => 6, 'work' => 8]],
        'f_city' => ['name' => 'Kereskedőváros', 'text' => 'A térképen már nem pont, hanem név vagytok.', 'icon' => 'crate', 'at' => [3, 4], 'days' => 8, 'need' => ['f_fields', 'f_guild'], 'all' => true, 'gain' => ['store' => 20, 'sell' => 6, 'gift' => 8], 'now' => ['gold' => 250]],
    ]],
    'favour' => ['name' => 'Róma kegyeltje', 'text' => 'Jó, ha az emberről jót mondanak a fővárosban.', 'list' => [
        'f_reports' => ['name' => 'Pontos jelentések', 'text' => 'Rövid, igaz, és nincs benne zsírfolt.', 'icon' => 'letter', 'at' => [3, 1], 'days' => 3, 'need' => [], 'gain' => ['rome' => 8], 'now' => ['fame' => 5]],
        'f_senate' => ['name' => 'A senatus barátja', 'text' => 'Régi családok, hosszú vacsorák.', 'icon' => 'column', 'at' => [2, 2], 'days' => 4, 'need' => ['f_reports'], 'not' => 'f_emperor', 'gain' => ['fame' => 1, 'courier' => 1]],
        'f_emperor' => ['name' => 'A császár embere', 'text' => 'Claudius megjegyezte a neved. Ez jó. Talán.', 'icon' => 'laurel', 'at' => [4, 2], 'days' => 4, 'need' => ['f_reports'], 'not' => 'f_senate', 'gain' => ['csp' => 1, 'rome' => 8]],
        'f_school' => ['name' => 'Írnokok iskolája', 'text' => 'Aki írni tud, az számolni is fog.', 'icon' => 'quill', 'at' => [2, 3], 'days' => 5, 'need' => ['f_senate', 'f_emperor'], 'gain' => ['studytime' => 8, 'studygold' => 8]],
        'f_hospitality' => ['name' => 'Vendégház', 'text' => 'Három ágy, egyikben sincs bolha. Ennek híre megy.', 'icon' => 'pot', 'at' => [4, 3], 'days' => 5, 'need' => ['f_senate', 'f_emperor'], 'gain' => ['speech' => 1, 'plan' => 8], 'now' => ['relation' => 5]],
        'f_favour' => ['name' => 'Róma kegyeltje', 'text' => 'A küldönc már név nélkül is tudja, hová jön.', 'icon' => 'eagle', 'at' => [3, 4], 'days' => 8, 'need' => ['f_school', 'f_hospitality'], 'all' => true, 'gain' => ['csp' => 1, 'cspmax' => 10, 'income' => 10], 'now' => ['fame' => 25]],
    ]],
    'legion' => ['name' => 'Hadak útja', 'text' => 'Ez a helyőrség egyszer légió lesz.', 'list' => [
        'f_drill' => ['name' => 'Hajnali riadó', 'text' => 'Napkelte előtt, esőben is. Főleg esőben.', 'icon' => 'trumpet', 'at' => [3, 1], 'days' => 3, 'need' => [], 'gain' => ['xp' => 4], 'now' => ['army_xp' => 8]],
        'f_heavy' => ['name' => 'Nehézgyalogság', 'text' => 'Több vas, több verejték, kevesebb temetés.', 'icon' => 'fist', 'at' => [2, 2], 'days' => 4, 'need' => ['f_drill'], 'not' => 'f_light', 'gain' => ['melee' => 3, 'hp' => 2]],
        'f_light' => ['name' => 'Könnyű csapatok', 'text' => 'Kevés holmi, gyors láb, messzi nyíl.', 'icon' => 'wing', 'at' => [4, 2], 'days' => 4, 'need' => ['f_drill'], 'not' => 'f_heavy', 'gain' => ['ranged' => 3, 'mounted' => 3, 'speed' => 1]],
        'f_sutler' => ['name' => 'Markotányosok', 'text' => 'A sereg mögött mindig jön valaki, aki kolbászt árul.', 'icon' => 'cart', 'at' => [2, 3], 'days' => 5, 'need' => ['f_heavy', 'f_light'], 'gain' => ['reach' => 1, 'loot' => 6]],
        'f_archive' => ['name' => 'Hadinapló', 'text' => 'Minden csatának van tanulsága. Csak le kell írni.', 'icon' => 'scroll', 'at' => [4, 3], 'days' => 5, 'need' => ['f_heavy', 'f_light'], 'gain' => ['armyxp' => 20]],
        'f_legion' => ['name' => 'Sasos zászló', 'text' => 'Aki alatta áll, egy fejjel magasabbnak érzi magát.', 'icon' => 'banner', 'at' => [3, 4], 'days' => 8, 'need' => ['f_sutler', 'f_archive'], 'all' => true, 'gain' => ['attack' => 4, 'breaks' => 4], 'now' => ['army_xp' => 25]],
    ]],
];

function game_focus_list(): array
{
    static $all = null;
    return $all ??= array_merge(...array_column(GAME_FOCUSES, 'list'));
}

/** @return array{done:list<string>,run:string,days:array<string,int>} */
function game_focus(PDO $pdo): array
{
    return (json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='focus'")->fetchColumn(), true) ?: []) + ['done' => [], 'run' => '', 'days' => []];
}

function game_save_focus(PDO $pdo, array $f): void
{
    game_set_state($pdo, 'focus', json_encode(['days' => (object) $f['days']] + $f));
}

/** Kijelöli a célt. Az elkezdett cél haladása megmarad, ha közben másikra váltasz. */
function game_focus_start(PDO $pdo, string $key): string
{
    $all = game_focus_list();
    $x = $all[$key] ?? throw new RuntimeException('Ilyen cél nincs.');
    $f = game_focus($pdo);
    if (in_array($key, $f['done'], true)) throw new RuntimeException('Ezt a célt már elértétek.');
    if (isset($x['not']) && in_array($x['not'], $f['done'], true)) throw new RuntimeException('Ez már nem választható: a másik utat jártátok végig (' . $all[$x['not']]['name'] . ').');
    if (($why = game_tree_blocked($all, $x, $f['done'])) !== '') throw new RuntimeException($why);
    $f['run'] = $key;
    game_save_focus($pdo, $f);
    return 'Az új cél: ' . $x['name'] . '. ' . ($x['days'] - ($f['days'][$key] ?? 0)) . ' nap múlva valósul meg.';
}

function game_focus_done(PDO $pdo, string $now): string
{
    $f = game_focus($pdo);
    $key = $f['run'];
    $x = game_focus_list()[$key] ?? throw new RuntimeException('Most nincs kijelölt cél.');
    unset($f['days'][$key]);
    game_save_focus($pdo, ['done' => [...$f['done'], $key], 'run' => '', 'days' => $f['days']]);
    $got = game_give($pdo, $x['now'] ?? []);
    $text = [];
    foreach ($x['gain'] as $k => $n) $text[] = str_replace('{n}', (string) $n, GAME_BONUS_TEXT[$k]);
    game_log_event($pdo, $now, 'quest', 'Elértétek a célt: ' . $x['name'] . '.' . ($got ? ' ' . implode(', ', $got) . '.' : ''));
    game_mail($pdo, $now, 'story', 'Elért cél: ' . $x['name'], $x['text'] . ' Mostantól állandóan hat: ' . implode('; ', $text) . '.' . ($got ? ' Azonnal megkaptátok: ' . implode(', ', $got) . '.' : '') . ' Jelöld ki a következő célt a Tisztikarban.', 'goals');
    return 'Elértétek a célt: ' . $x['name'] . '.';
}

/** Egyszeri ajándék. @return list<string> */
function game_give(PDO $pdo, array $list): array
{
    $got = [];
    foreach ($list as $what => $n) {
        if ($what === 'gold') { game_add_gold($pdo, $n, 'Célok és rendeletek'); $got[] = '+' . game_money($n); }
        elseif ($what === 'fame') { game_set_state($pdo, 'fame', (string) (game_state_int($pdo, 'fame') + $n)); $got[] = '+' . $n . ' hírnév'; }
        elseif ($what === 'csp') { game_set_state($pdo, 'csp', (string) (game_state_int($pdo, 'csp') + $n)); $got[] = '+' . $n . ' CSP'; }
        elseif ($what === 'army_xp') { game_set_state($pdo, 'army_xp', (string) (game_state_int($pdo, 'army_xp') + $n)); $got[] = '+' . $n . ' hadsereg-tapasztalat'; }
        elseif ($what === 'morale') { game_change_morale($pdo, array_map('intval', $pdo->query('SELECT id FROM soldiers')->fetchAll(PDO::FETCH_COLUMN)), $n); $got[] = ($n > 0 ? '+' : '−') . abs($n) . ' morál mindenkinek'; }
        elseif ($what === 'relation') {
            foreach ($pdo->query('SELECT g.relation_id FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r WHERE h.discovered=1')->fetchAll(PDO::FETCH_COLUMN) as $id) game_change_relation($pdo, (int) $id, $n);
            $got[] = '+' . $n . ' viszony minden ismert szomszéddal';
        } elseif ($have = game_store_item($pdo, $what, $n)) $got[] = '+' . $have . ' ' . mb_strtolower((string) $pdo->query('SELECT name FROM items WHERE slug=' . $pdo->quote($what))->fetchColumn());
    }
    return $got;
}

// ---------------------------------------------------------------- Rendeletek

/** slots: ennyi lehet egyszerre érvényben. */
const GAME_DECREE_SLOTS = 2;
/**
 * pay: ár (csp, fame, gold, army_xp). days: ennyi napig hat a gain. now: azonnali hatás. rest: a kiadástól ennyi nap múlva adható ki újra.
 */
const GAME_DECREES = [
    'guard' => ['name' => 'Dupla őrség', 'text' => 'Két ember áll ott, ahol eddig egy bóbiskolt.', 'icon' => 'tower', 'pay' => ['csp' => 4], 'days' => 4, 'rest' => 10, 'gain' => ['raid' => 8, 'defense' => 1]],
    'march' => ['name' => 'Erőltetett menet', 'text' => 'Napi harminc mérföld. A cipész már dörzsöli a kezét.', 'icon' => 'boot', 'pay' => ['csp' => 3], 'days' => 3, 'rest' => 8, 'gain' => ['reach' => 2, 'scout' => 15, 'speed' => 1], 'now' => ['morale' => -1]],
    'manoeuvre' => ['name' => 'Hadgyakorlat', 'text' => 'Fakarddal is fáj, de legalább tanulságos.', 'icon' => 'swords', 'pay' => ['csp' => 4, 'gold' => 30], 'days' => 4, 'rest' => 10, 'gain' => ['xp' => 15, 'armyxp' => 40]],
    'hospital' => ['name' => 'Éjjel-nappal ügyelet', 'text' => 'Az orvosok felváltva alszanak. Nagyjából.', 'icon' => 'cross', 'pay' => ['csp' => 3], 'days' => 3, 'rest' => 8, 'gain' => ['heal' => 50]],
    'timber' => ['name' => 'Nagy favágás', 'text' => 'Minden fejsze kint van az erdőn, a séf bárdja is.', 'icon' => 'axe', 'pay' => ['csp' => 3], 'days' => 4, 'rest' => 9, 'gain' => ['work' => 30, 'field' => 1]],
    'feast' => ['name' => 'Ünnep a táborban', 'text' => 'Egy este, amikor senki sem kérdezi, ki van szolgálatban.', 'icon' => 'flame', 'pay' => ['gold' => 80, 'csp' => 2], 'days' => 0, 'rest' => 12, 'now' => ['morale' => 6]],
    'fair' => ['name' => 'Rendkívüli vásár', 'text' => 'A hírnevedre eljönnek a messzi kereskedők is.', 'icon' => 'scales', 'pay' => ['fame' => 4], 'days' => 3, 'rest' => 10, 'gain' => ['buy' => 12, 'sell' => 15]],
    'scholars' => ['name' => 'Vendég tudósok', 'text' => 'Sokat beszélnek, keveset esznek.', 'icon' => 'bulb', 'pay' => ['fame' => 5], 'days' => 5, 'rest' => 12, 'gain' => ['studytime' => 20, 'insight' => 10]],
    'speech' => ['name' => 'Beszéd a fórumon', 'text' => 'A nép tapsol, és másnap mindenki ott segít, ahol tud.', 'icon' => 'column', 'pay' => ['fame' => 6], 'days' => 0, 'rest' => 9, 'now' => ['csp' => 8]],
    'envoys' => ['name' => 'Ajándék a szomszédoknak', 'text' => 'Egy hordó bor minden kapuhoz, a neveddel a dongáján.', 'icon' => 'hands', 'pay' => ['fame' => 4, 'gold' => 60], 'days' => 0, 'rest' => 14, 'now' => ['relation' => 6]],
    'triumph' => ['name' => 'Kisebb diadalmenet', 'text' => 'Egyszer körbe a táboron, kürtökkel, zsákmánnyal.', 'icon' => 'laurel', 'pay' => ['army_xp' => 12], 'days' => 0, 'rest' => 14, 'now' => ['fame' => 8, 'morale' => 3]],
    'lessons' => ['name' => 'A csaták tanulsága', 'text' => 'Este a tűznél mindenki elmondja, mit csinálna másképp.', 'icon' => 'book', 'pay' => ['csp' => 5], 'days' => 0, 'rest' => 9, 'now' => ['army_xp' => 6]],
];

/** @return array<string,array{until:int,rest:int}> */
function game_decrees(PDO $pdo): array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='decrees'")->fetchColumn(), true) ?: [];
}

function game_issue_decree(PDO $pdo, string $key): string
{
    $d = GAME_DECREES[$key] ?? throw new RuntimeException('Ilyen rendelet nincs.');
    $day = game_state_int($pdo, 'day_counter');
    $list = game_decrees($pdo);
    if (($wait = ($list[$key]['rest'] ?? 0) - $day) > 0) throw new RuntimeException('Ezt a rendeletet nemrég adtad ki. ' . $wait . ' nap múlva lehet újra.');
    if ($d['days'] && count(array_filter($list, static fn (array $x): bool => $x['until'] > $day)) >= GAME_DECREE_SLOTS) throw new RuntimeException('Egyszerre legfeljebb ' . GAME_DECREE_SLOTS . ' rendelet lehet érvényben.');
    foreach ($d['pay'] as $what => $n) {
        if ($what === 'gold') game_pay($pdo, $n, 'Rendeletek');
        elseif ($what === 'army_xp') game_pay_army($pdo, $n);
        else game_spend($pdo, $what, $n, 'Nincs elég ' . ($what === 'csp' ? 'CSP' : 'hírneved') . ': ' . $n . ' kell.');
    }
    $list[$key] = ['until' => $day + $d['days'], 'rest' => $day + $d['rest']];
    game_set_state($pdo, 'decrees', json_encode($list));
    $got = game_give($pdo, $d['now'] ?? []);
    return $d['name'] . ': ' . ($d['days'] ? $d['days'] . ' napig érvényes.' : 'kihirdetve.') . ($got ? ' ' . implode(', ', $got) . '.' : '');
}

// ---------------------------------------------------------------- Kémek

/**
 * gold, csp: egy kém kiküldése; keep: a napi bére; slots: ennyi kém szolgálhat; daily: naponta ennyit tud meg (százalék); risk: naponta ekkora eséllyel bukik le.
 * who, when, count: ennyi ismeretnél derül ki, hogy az a törzs jön-e, mikor és hányan. plot: ennyi kell a szabotázshoz.
 * edge: ha a kém ismeri a tervüket, ennyivel erősebbek a védők (%). cut: a szabotázs után ennyivel kevesebben jönnek; caught: ekkora eséllyel lebukik közben (%).
 */
const GAME_SPY = ['gold' => 40, 'csp' => 2, 'keep' => 4, 'slots' => 1, 'rumour' => 4, 'daily' => 25, 'risk' => 3, 'who' => 25, 'when' => 50, 'count' => 75, 'plot' => 75, 'plot_csp' => 4, 'edge' => 5, 'cut' => 0.25, 'caught' => 35];

/** @return array<string,int> törzs => ismeret százalékban */
function game_spies(PDO $pdo): array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='spies'")->fetchColumn(), true) ?: [];
}

/** Melyik törzs készül, és mekkora erővel? A betörés után dől el, így a kémek előre megtudhatják. Az első portyázó előtt nincs mit megtudni. */
function game_next_raid(PDO $pdo): ?array
{
    if (!$pdo->query('SELECT 1 FROM raids LIMIT 1')->fetchColumn()) return null;
    $next = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='next_raid'")->fetchColumn(), true);
    $near = game_near_tribes($pdo);
    if ($next && in_array($next['tribe'], $near, true) && isset($next['rumour'])) return $next;
    // Mindig a környékbeli nép jön, de a legutóbbi három törzs nem ismétlődik.
    $recent = $pdo->query('SELECT tribe FROM raids ORDER BY id DESC LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);
    $list = array_values(array_diff($near, $recent)) ?: $near;
    $next = ['tribe' => $list[random_int(0, count($list) - 1)], 'force' => random_int(80, 115), 'plot' => false];
    // A hírek néhány törzsre szűkítik a kört: egyikük valóban készül, a többit egy kém zárhatja ki.
    $others = array_values(array_diff($list, [$next['tribe']]));
    shuffle($others);
    $next['rumour'] = [$next['tribe'], ...array_slice($others, 0, GAME_SPY['rumour'] - 1)];
    sort($next['rumour']);
    $next['clear'] = [];
    game_set_state($pdo, 'next_raid', json_encode($next, JSON_UNESCAPED_UNICODE));
    return $next;
}

/** Ennyien jönnének a mostani létszámotok mellett. */
function game_raid_strength(PDO $pdo, int $force, bool $plot = false): int
{
    // Portyázni annyian jönnek, amennyit érdemes: ha kevesen vannak itthon, kisebb csapat is nekivág.
    $count = ((int) $pdo->query('SELECT COUNT(*) FROM soldiers')->fetchColumn() + count(game_defenders($pdo))) / 2;
    return max(GAME_RAIDS['min'], min(GAME_RAIDS['max'], (int) round($count * GAME_RAIDS['share'] * $force / 100 * ($plot ? 1 - GAME_SPY['cut'] : 1))));
}

function game_spy_slots(PDO $pdo): int
{
    return GAME_SPY['slots'] + game_bonus($pdo, 'spies');
}

function game_send_spy(PDO $pdo, string $tribe): string
{
    if (!in_array($tribe, game_next_raid($pdo)['rumour'] ?? [], true)) throw new RuntimeException('Erről a törzsről most nem hallani semmi gyanúsat.');
    $list = game_spies($pdo);
    if (isset($list[$tribe])) throw new RuntimeException('Ennél a törzsnél már van embered.');
    if (count($list) >= game_spy_slots($pdo)) throw new RuntimeException('Most ' . game_spy_slots($pdo) . ' kémed lehet egyszerre. Előbb hívd vissza a másikat.');
    game_spend($pdo, 'csp', GAME_SPY['csp'], 'Nincs elég CSP: ' . GAME_SPY['csp'] . ' kell.');
    game_pay($pdo, GAME_SPY['gold'], 'Kém küldése');
    game_set_state($pdo, 'spies', json_encode($list + [$tribe => 0], JSON_UNESCAPED_UNICODE));
    return 'A kém elindult. ' . $tribe . ': naponta többet tudtok majd róluk.';
}

function game_recall_spy(PDO $pdo, string $tribe): string
{
    $list = game_spies($pdo);
    if (!isset($list[$tribe])) throw new RuntimeException('Ennél a törzsnél nincs embered.');
    unset($list[$tribe]);
    game_set_state($pdo, 'spies', json_encode((object) $list, JSON_UNESCAPED_UNICODE));
    return 'A kém hazatért.';
}

/** Szabotázs: a kém szétzülleszti a készülő csapatot. */
function game_spy_plot(PDO $pdo, string $tribe): string
{
    $known = game_spies($pdo)[$tribe] ?? throw new RuntimeException('Ennél a törzsnél nincs embered.');
    if ($known < GAME_SPY['plot']) throw new RuntimeException('A kém még nem ismeri őket eléggé. Legalább ' . GAME_SPY['plot'] . '% kell.');
    $next = game_next_raid($pdo);
    if (!$next || $next['tribe'] !== $tribe || game_raid_current($pdo)) throw new RuntimeException('Ez a törzs most nem készül támadásra.');
    if ($next['plot']) throw new RuntimeException('Ezt a csapatot már megbontottátok.');
    game_spend($pdo, 'csp', GAME_SPY['plot_csp'], 'Nincs elég CSP: ' . GAME_SPY['plot_csp'] . ' kell.');
    game_set_state($pdo, 'next_raid', json_encode(['plot' => true] + $next, JSON_UNESCAPED_UNICODE));
    $text = 'Sikerült! Eltűnt a só, megsántult két ló, és a fél csapat összeveszett a zsákmányon: negyedével kevesebben jönnek.';
    if (random_int(1, 100) > GAME_SPY['caught']) return $text;
    game_recall_spy($pdo, $tribe);
    return $text . ' A kém közben lebukott, és épphogy hazaért. Ide új embert kell küldeni.';
}

function game_spy_day(PDO $pdo, string $now): void
{
    $list = game_spies($pdo);
    if (!$list) return;
    $next = game_next_raid($pdo);
    foreach ($list as $tribe => $known) {
        if (game_state_int($pdo, 'gold') < GAME_SPY['keep']) { unset($list[$tribe]); game_log_event($pdo, $now, 'warning', 'Nem jutott pénz a kémre, ezért otthagyta a munkát: ' . $tribe . '.'); continue; }
        game_add_gold($pdo, -GAME_SPY['keep'], 'Kémek napi fizetése');
        if (random_int(1, 100) <= GAME_SPY['risk']) { unset($list[$tribe]); game_log_event($pdo, $now, 'warning', 'Lebukott a kémed, de ép bőrrel hazaért: ' . $tribe . '.'); continue; }
        $list[$tribe] = min(100, $known + GAME_SPY['daily'] + game_bonus($pdo, 'spy'));
        if ($next && $next['tribe'] !== $tribe && $list[$tribe] >= GAME_SPY['who'] && !in_array($tribe, $next['clear'], true)) {
            $next['clear'][] = $tribe;
            game_set_state($pdo, 'next_raid', json_encode($next, JSON_UNESCAPED_UNICODE));
        }
        if ($known < GAME_SPY['who'] && $list[$tribe] >= GAME_SPY['who'] && $next) game_log_event($pdo, $now, 'map', 'A kém jelenti: ' . $tribe . ($next['tribe'] === $tribe ? ' támadásra készül ellenetek!' : ' most békén hagy benneteket. Más törzsnél érdemes keresni.'));
    }
    game_set_state($pdo, 'spies', json_encode((object) $list, JSON_UNESCAPED_UNICODE));
}

/** Ismeri-e a kém a támadók tervét? */
function game_spy_edge(PDO $pdo, string $tribe): float
{
    return (game_spies($pdo)[$tribe] ?? 0) >= GAME_SPY['count'] ? 1 + GAME_SPY['edge'] / 100 : 1.0;
}

/** A felületnek csak az megy ki, amit a kémek már megtudtak. */
function game_spy_view(PDO $pdo): array
{
    $open = game_is_open($pdo, 'spies') && $pdo->query('SELECT 1 FROM raids LIMIT 1')->fetchColumn();
    $view = ['open' => $open, 'slots' => game_spy_slots($pdo), 'tribes' => []];
    if (!$open) return $view;
    $next = game_next_raid($pdo);
    $spies = game_spies($pdo);
    foreach (array_unique([...$next['rumour'], ...array_keys($spies)]) as $tribe) {
        $known = $spies[$tribe] ?? null;
        $row = ['name' => $tribe, 'known' => $known, 'note' => game_raid_line($tribe)['text'], 'comes' => in_array($tribe, $next['clear'], true) ? false : null];
        if ($known !== null && $known >= GAME_SPY['who']) {
            $row['comes'] = $next['tribe'] === $tribe;
            if ($row['comes']) {
                if ($known >= GAME_SPY['when']) $row['in'] = max(0, game_state_int($pdo, 'next_raid_day') - game_state_int($pdo, 'day_counter'));
                if ($known >= GAME_SPY['count']) $row['men'] = game_raid_strength($pdo, $next['force'], $next['plot']);
                $row['plot'] = $next['plot'];
            }
        }
        $view['tribes'][] = $row;
    }
    return $view;
}

// ---------------------------------------------------------------- Naponta, és a közös hatások

function game_realm_day(PDO $pdo, int $day, string $now): void
{
    $old = game_decrees($pdo);
    foreach ($old as $key => $d) {
        // A rendelet a lejárta napján veszti érvényét; utána csak a pihenője marad.
        if ($d['until'] && $d['until'] <= $day) { if (GAME_DECREES[$key]['days']) game_log_event($pdo, $now, 'home', 'Lejárt a rendelet: ' . GAME_DECREES[$key]['name'] . '.'); $old[$key]['until'] = 0; }
        if ($d['rest'] <= $day) unset($old[$key]);
    }
    game_set_state($pdo, 'decrees', json_encode((object) $old));
    $f = game_focus($pdo);
    if ($f['run'] !== '') {
        $f['days'][$f['run']] = ($f['days'][$f['run']] ?? 0) + 1;
        game_save_focus($pdo, $f);
        if ($f['days'][$f['run']] >= game_focus_list()[$f['run']]['days']) game_focus_done($pdo, $now);
    }
    game_dug_day($pdo);
    game_spy_day($pdo, $now);
}

/** A hadi tanítás, az elért célok és az érvényes rendeletek hatásai. @param array<string,string> $raw a game_state sorai @return list<array<string,int>> */
function game_realm_gains(array $raw): array
{
    $gains = [];
    foreach (json_decode($raw['doctrines'] ?? '', true) ?: [] as $k) $gains[] = game_doctrine_list()[$k]['gain'] ?? [];
    foreach (json_decode($raw['focus'] ?? '', true)['done'] ?? [] as $k) $gains[] = game_focus_list()[$k]['gain'] ?? [];
    foreach (json_decode($raw['decrees'] ?? '', true) ?: [] as $k => $d) if ($d['until']) $gains[] = GAME_DECREES[$k]['gain'] ?? [];
    return $gains;
}

function game_realm_view(PDO $pdo): array
{
    $day = game_state_int($pdo, 'day_counter');
    $focus = game_focus($pdo);
    return ['focus' => ['days' => (object) $focus['days']] + $focus, 'decrees' => (object) array_map(static fn (array $d): array => ['left' => max(0, $d['until'] - $day), 'wait' => max(0, $d['rest'] - $day)], game_decrees($pdo)), 'spies' => game_spy_view($pdo)];
}
