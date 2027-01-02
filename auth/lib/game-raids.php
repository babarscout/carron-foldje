<?php
declare(strict_types=1);

// ================================================================
// BARBÁR BETÖRÉSEK
// Az őrszemek napokkal előbb jelzik a támadást. Az itthon lévő, szabad katonák védekeznek,
// a palánk és a szövetségesek segítenek. A csata magától lezajlik, amikor a támadók megérkeznek.
// ================================================================

/** every: ennyi nap múlva észlelik a következő betörést; az elsőé: GAME_RAID_DEMO. warning: óra az érkezésig. */
const GAME_RAIDS = ['every' => [10, 15], 'warning' => [66, 84], 'rounds' => 10, 'trials' => 60, 'share' => 0.85, 'min' => 6, 'max' => 24, 'breaks' => 0.75];
/**
 * Az első betörés bemutató: a day. napon egyetlen portyázó tűnik fel, hours óra múlva ér ide, és ezzel nyílik meg a palánk.
 * Csak a Helyőrség katonái állnak ki ellene; ha ott kevesebben vannak, a többiekből late főre egészülnek ki. next: ennyi nap múlva jön az első igazi csapat.
 */
const GAME_RAID_DEMO = ['day' => 3, 'hours' => 24, 'late' => 2, 'next' => [6, 8], 'hp' => 1.5, 'attack' => 1.1, 'gold' => 15];
/** A Helyőrség bárhány katonája őrségben várja a támadást: ennyivel erősebbek a palánknál. */
const GAME_GUARD = ['attack' => 0.10, 'defense' => 3];
/** A támadók ereje a katonák átlagos harcértékével nő, de lassabban: a fejlődés megéri. */
const GAME_RAID_SCALE = ['base' => 24, 'follow' => 0.5];
/** A palánk szintenként ennyi védelmet ad, és ennyivel gyengíti a támadók csapásait. */
const GAME_PALISADE = ['max' => 5, 'log' => 4, 'csp' => 4, 'defense' => 2, 'weaken' => 0.07];
/**
 * Védművek a palánk mellett. Költség: a hozzávalók és a CSP szorozva a következő szinttel; flat: minden darab ugyanannyiba kerül. need: [mi kell hozzá, hányadik szint].
 * Hatás szintenként, ha a palánkon védekeztek: ranged = a lövészek támadása, slow = a támadók gyorsasága és csapásai, hp = a támadók életereje.
 */
const GAME_WORKS = [
    'tower' => ['name' => 'Őrtornyok', 'one' => 'őrtorony', 'max' => 8, 'flat' => true, 'items' => ['log' => 4, 'rope' => 1], 'csp' => 4, 'need' => ['palisade', 1], 'group' => 'defence', 'ranged' => 0.04, 'text' => 'Magasról messzebbre száll a nyíl: a lövészek támadása tornyonként 4%-kal nő. Egyesével épülnek a falra, a négy saroktorony közé.'],
    'ditch' => ['name' => 'Árok', 'one' => 'árok', 'max' => 3, 'steps' => ['Sekély árok', 'Mély árok', 'Vizes árok'], 'items' => [], 'csp' => 5, 'need' => ['palisade', 1], 'group' => 'defence', 'slow' => 0.04, 'text' => 'A mélyebb árokban lelassul a roham: a támadók szintenként lassabbak, és 4%-kal gyengébbet ütnek. Előbb sekély, aztán mély, végül vizes árok lesz belőle. Csak ásni kell, anyag nem fogy.'],
    'abatis' => ['name' => 'Szöges fák', 'one' => 'szöges fák', 'max' => 3, 'items' => ['log' => 3], 'csp' => 3, 'need' => ['palisade', 1], 'group' => 'defence', 'hp' => 0.05, 'text' => 'Kihegyezett ágú, ledöntött fák gyűrűje a tábor körül. A támadók szintenként 5% életerőt veszítenek, mire a palánkhoz érnek.'],
    'ballista' => ['name' => 'Nyílvetők', 'one' => 'nyílvető', 'image' => 'work_ballista.webp', 'max' => 12, 'flat' => true, 'items' => ['log' => 3, 'rope' => 2, 'iron_ore' => 2], 'csp' => 6, 'need' => ['palisade', 1], 'group' => 'defence', 'hp' => 0.02, 'text' => 'Az első négy a saroktornyokba kerül, utána minden új őrtoronyba még egy. A palánkról védekezve már a roham alatt lőnek: a támadók nyílvetőnként 2% életerőt veszítenek, mielőtt a falhoz érnek.'],
    'catapult' => ['name' => 'Katapult', 'image' => 'work_catapult.webp', 'one' => 'katapult', 'max' => 2, 'items' => ['log' => 6, 'rope' => 3, 'iron_ore' => 3], 'csp' => 10, 'need' => ['tower', 4], 'group' => 'siege', 'text' => 'Ostromgép. A palánk védelmében nem vesz részt: a későbbi ostromokhoz készíted elő.'],
];
const GAME_TACTICS = [
    'wall' => ['Védelem a palánkon', 'A katonák a palánk mögül harcolnak. A palánk, a tornyok, a nyílvetők, az árok és a szöges fák mind védenek.'],
    'sortie' => ['Kirohanás', 'A nyílt mezőn, a palánk védelme nélkül támadtok: +15% támadás, győzelemnél másfélszeres zsákmány, de az elesettek 15%-kal gyakrabban kerülnek kórházba.'],
];
const GAME_SORTIE = ['attack' => 1.15, 'loot' => 1.5, 'wound' => 15];
/** Váltságdíj támadónként; zsákmány elesett támadónként; sikeres betöréskor a pénz negyede vész el, de legfeljebb ennyi. Mind ezüstben. */
const GAME_TRIBUTE = 20;
const GAME_RAID_LOOT = 6;
const GAME_RAID_LOSS = 120;
/** Egy szövetséges helyőrség ennyi harcost küld. */
const GAME_ALLY_HELP = 3;
/** Az állandó védelmi parancs: a következő betörés ezzel a harcmodorral indul. */
function game_raid_order(PDO $pdo): string
{
    $t = (string) $pdo->query("SELECT v FROM game_state WHERE k='raid_order'")->fetchColumn();
    return isset(GAME_TACTICS[$t]) ? $t : 'wall';
}

function game_raid_current(PDO $pdo): ?array
{
    return $pdo->query("SELECT * FROM raids WHERE status='coming' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
}

function game_raid_scale(PDO $pdo): float
{
    $powers = game_all_powers($pdo);
    $average = $powers ? array_sum($powers) / count($powers) : 0;
    return round(max(0.9, 1 + ($average / GAME_RAID_SCALE['base'] - 1) * GAME_RAID_SCALE['follow']), 2);
}

/** Az itthon lévő, szabad katonák; a bemutató ellen csak a Helyőrség őrei. @return int[] */
function game_defenders(PDO $pdo, bool $demo = false): array
{
    $home = static fn (string $where = ''): array => array_map('intval', $pdo->query('SELECT id FROM soldiers WHERE id NOT IN (SELECT soldier_id FROM soldier_missions)' . $where . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    if (!$demo) return $home();
    $guard = $home(' AND squad=0');
    // Ha kevés az őr, a szakaszokból fut oda annyi ember, hogy legalább ketten legyenek.
    return array_merge($guard, array_slice($home(' AND squad<>0'), 0, max(0, GAME_RAID_DEMO['late'] - count($guard))));
}

function game_raid_is_demo(array $raid): bool
{
    return (int) $raid['strength'] === 1;
}

/** @return array{team:array,foes:array,allies:list<string>} a két sereg a választott harcmodorral */
function game_raid_sides(PDO $pdo, array $raid): array
{
    $demo = game_raid_is_demo($raid);
    $team = game_battle_team($pdo, game_defenders($pdo, $demo), true);
    $guard = array_map('intval', $pdo->query('SELECT id FROM soldiers WHERE squad=0')->fetchAll(PDO::FETCH_COLUMN));
    if ($raid['tactic'] === 'sortie') $team['wound'] += GAME_SORTIE['wound'];
    $wall = $raid['tactic'] === 'wall' ? game_state_int($pdo, 'palisade') : 0;
    $works = $raid['tactic'] === 'wall' ? game_works($pdo) : array_fill_keys(array_keys(GAME_WORKS), 0);
    $scale = (float) $raid['level'];
    // Az otthonukat védők tovább kitartanak, mint egy szakasz az erdőben.
    $team['breaks'] = min(0.95, GAME_RAIDS['breaks'] + game_bonus($pdo, 'breaks') / 100);
    // Aki régóta őrzi a tábort, beásta magát; ha egy kém ismeri a támadók tervét, az mindenkinek előny.
    $dug = game_dug($pdo);
    $edge = $demo ? 1.0 : game_spy_edge($pdo, (string) $raid['tribe']);
    $allies = [];
    if (!$demo) foreach ($pdo->query("SELECT g.name,g.trait FROM treaties t JOIN npc_garrisons g ON g.relation_id=t.relation_id WHERE t.kind='aid' ORDER BY g.name")->fetchAll(PDO::FETCH_ASSOC) as $g) {
        $allies[] = $g['name'];
        for ($i = 1, $n = GAME_ALLY_HELP + (int) ($g['trait'] === 'rider') + game_bonus($pdo, 'brothers'); $i <= $n; $i++) $team['units'][] = ['id' => -count($team['units']) - 1, 'name' => $g['name'] . ' harcosa ' . $i, 'ranged' => $i === $n, 'hp' => (int) round(28 * $scale), 'volleys' => (int) ($i === $n), 'charge' => 0, 'attack' => 10 * $scale, 'defense' => 4.0, 'guard' => 6.0, 'speed' => 5, 'crit' => 6];
    }
    $relic = 1 + game_relic_effects($pdo)['raid'] / 100;
    foreach ($team['units'] as &$u) {
        $u['attack'] *= $relic * $edge * (1 + ($dug[$u['id']] ?? 0) * GAME_DIG['attack']);
        $u['defense'] += ($dug[$u['id']] ?? 0) * GAME_DIG['defense'];
        $u['guard'] += ($dug[$u['id']] ?? 0) * GAME_DIG['defense'];
        if (in_array($u['id'], $guard, true)) { $u['attack'] *= 1 + GAME_GUARD['attack']; $u['defense'] += GAME_GUARD['defense']; $u['guard'] += GAME_GUARD['defense']; }
        $u['defense'] += $wall * GAME_PALISADE['defense'];
        $u['guard'] += $wall * GAME_PALISADE['defense'];
        if ($u['ranged']) $u['attack'] *= 1 + $works['tower'] * GAME_WORKS['tower']['ranged'];
        if ($raid['tactic'] === 'sortie') $u['attack'] *= GAME_SORTIE['attack'];
    }
    unset($u);
    $foes = [];
    if ($demo) {
        $foes[] = game_barbarian_unit(GAME_RAID_SCOUT, 1, 'Portyázó', $scale, $wall * GAME_PALISADE['weaken'], GAME_RAID_DEMO['hp'], GAME_RAID_DEMO['attack']);
    } else $foes = game_raid_foes((int) $raid['strength'], $scale, (string) $raid['tribe'], $wall * GAME_PALISADE['weaken']);
    foreach ($foes as &$f) {
        $f['attack'] *= 1 - $works['ditch'] * GAME_WORKS['ditch']['slow'];
        $f['speed'] = max(0, $f['speed'] - $works['ditch']);
        $f['hp'] = (int) max(1, round($f['hp'] * (1 - $works['abatis'] * GAME_WORKS['abatis']['hp']) * (1 - $works['ballista'] * GAME_WORKS['ballista']['hp'])));
    }
    unset($f);
    return ['team' => $team, 'foes' => $foes, 'allies' => $allies];
}

/** @return array<string,int> a védművek szintjei */
function game_works(PDO $pdo): array
{
    $list = [];
    foreach (array_keys(GAME_WORKS) as $k) $list[$k] = game_state_int($pdo, 'work_' . $k);
    return $list;
}

/** 0.39 óta minden őrtorony külön épül: a régi mentések egy toronyszintje két tornyot ér, így a hatása nem változik. */
function game_tower_units(PDO $pdo): void
{
    if (game_state_int($pdo, 'tower_units')) return;
    game_set_state($pdo, 'work_tower', (string) min(GAME_WORKS['tower']['max'], 2 * game_state_int($pdo, 'work_tower')));
    game_set_state($pdo, 'tower_units', '1');
    $pdo->exec("DELETE FROM game_state WHERE k IN ('tower_size','tower_set')");
}

/** Ennyi készülhet egy védműből most. Nyílvetőből annyi, ahány torony áll: a négy saroktorony és az újak. */
function game_work_max(PDO $pdo, string $key): int
{
    $max = GAME_WORKS[$key]['max'];
    return $key === 'ballista' ? min($max, 4 + game_state_int($pdo, 'work_tower')) : $max;
}

/** Egy CSP-nyi munka egy védművön. */
function game_build_work(PDO $pdo, string $key, bool $free): string
{
    $w = GAME_WORKS[$key] ?? throw new RuntimeException('Ismeretlen védmű.');
    $n = game_state_int($pdo, 'work_' . $key) + 1;
    if ($n > $w['max']) throw new RuntimeException($w['name'] . ': ez már a legmagasabb szint.');
    if ($n > game_work_max($pdo, $key)) throw new RuntimeException('Már minden toronyban áll nyílvető. Előbb építsetek egy új őrtornyot.');
    if (!$free) game_require_research($pdo, $key, $n);
    [$need, $level] = $w['need'];
    if (game_state_int($pdo, $need === 'palisade' ? 'palisade' : 'work_' . $need) < $level) throw new RuntimeException('Előbb kell hozzá: ' . ($need === 'palisade' ? 'palánk, ' : mb_strtolower(GAME_WORKS[$need]['name']) . ', ') . $level . ($need === 'tower' ? ' db.' : '. szint.'));
    $times = empty($w['flat']) ? $n : 1;
    game_take_materials($pdo, 'build:work_' . $key, $free ? [] : array_map(static fn (int $x): int => $x * $times, $w['items']));
    if (!game_pay_step($pdo, 'build:work_' . $key, $free ? 0 : $w['csp'] * $times)) return '';
    game_set_state($pdo, 'work_' . $key, (string) $n);
    if ($key === 'ballista') return 'Elkészült egy új nyílvető. Most ' . $n . ' toronyban áll.';
    if (!empty($w['flat'])) return 'Elkészült egy új ' . $w['one'] . '. Most ' . $n . ' áll a saroktornyokon kívül.';
    if (isset($w['steps'])) return 'Elkészült: ' . mb_strtolower($w['steps'][$n - 1]) . '.';
    return $w['name'] . ': elkészült ' . ($n === 1 ? 'az ' : 'a ') . $n . '. szint.';
}

/** A védők akkor tartják meg a helyőrséget, ha a soruk nem bomlik fel. */
function game_raid_held(array $result): bool
{
    return $result['win'] || !$result['broke'];
}

/** Ennyi csata teljes jelentése marad meg a támadásnaplóban; a régebbiekből a dátum, a törzs, az eredmény és a veszteség. */
const GAME_RAID_REPORTS = 40;

/** A támadásnapló: minden eddigi betörés, a legfrissebb elöl. approx: a pontos nap nincs feljegyezve, az őrszemek jelzésének napja látszik. */
function game_raid_log(PDO $pdo): array
{
    // A napló előtti csaták napját a róluk szóló levél őrizte meg.
    $mail = $pdo->query("SELECT at,day,body FROM letters WHERE kind='raid'")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $list = [];
    foreach ($pdo->query("SELECT id,tribe,strength,seen_day,arrive_at,status,report FROM raids WHERE status<>'coming' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $x = json_decode((string) $r['report'], true) ?: [];
        $letter = $mail[$r['arrive_at']] ?? null;
        $known = $x['day'] ?? $letter['day'] ?? null;
        $day = (int) ($known ?? $r['seen_day']);
        $full = isset($x['fighters']);
        $list[] = ['id' => (int) $r['id'], 'day' => $day, 'date' => game_date_text($day), 'approx' => $known === null, 'tribe' => $r['tribe'], 'strength' => (int) $r['strength'], 'status' => $r['status'], 'demo' => game_raid_is_demo($r),
            'tribute' => $x['tribute'] ?? null, 'report' => $full, 'text' => isset($x['lines']) ? '' : (string) ($letter['body'] ?? '')]
            + (isset($x['lines']) ? ['slain' => $x['slain'], 'lines' => $x['lines'], 'wounded' => count($x['wounded']), 'tactic' => GAME_TACTICS[$x['tactic'] ?? ''][0] ?? ''] : []);
    }
    return $list;
}

/** Egy régi csata teljes jelentése a naplóból. */
function game_raid_log_report(PDO $pdo, int $id): array
{
    $q = $pdo->prepare("SELECT report FROM raids WHERE id=? AND status IN ('won','lost')");
    $q->execute([$id]);
    $report = json_decode((string) $q->fetchColumn(), true);
    return isset($report['fighters']) ? $report : throw new RuntimeException('Erről a csatáról már nincs meg a részletes jelentés.');
}

/** A közelgő betörés minden adata a felületnek. */
function game_raid_view(PDO $pdo): array
{
    $raid = game_raid_current($pdo);
    $last = $pdo->query("SELECT id,tribe,status,arrive_at,report FROM raids WHERE status IN ('won','lost') ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($last) $last['report'] = json_decode((string) $last['report'], true);
    $view = ['camp' => game_camp_view($pdo), 'coming' => null, 'order' => game_raid_order($pdo), 'last' => $last, 'count' => (int) $pdo->query("SELECT COUNT(*) FROM raids WHERE status<>'coming'")->fetchColumn(), 'works' => game_works($pdo), 'palisade' => game_state_int($pdo, 'palisade'), 'won' => (int) $pdo->query("SELECT COUNT(*) FROM raids WHERE status='won'")->fetchColumn(), 'defenders' => count(game_defenders($pdo))];
    if (!$raid) return $view;
    $demo = game_raid_is_demo($raid);
    $view['defenders'] = count(game_defenders($pdo, $demo));
    $view['guards'] = (int) $pdo->query('SELECT COUNT(*) FROM soldiers WHERE squad=0 AND id NOT IN (SELECT soldier_id FROM soldier_missions)')->fetchColumn();
    $odds = [];
    foreach (array_keys(GAME_TACTICS) as $tactic) {
        $s = game_raid_sides($pdo, ['tactic' => $tactic] + $raid);
        $dice = new Random\Randomizer(new Random\Engine\Mt19937(crc32(serialize($s))));
        $held = 0; $down = 0;
        if ($s['team']['units']) for ($i = 0; $i < GAME_RAIDS['trials']; $i++) {
            $result = game_battle_play($s['team'], $s['foes'], $dice, false, GAME_RAIDS['rounds']);
            $held += (int) game_raid_held($result);
            $down += count(array_filter($result['fallen'], static fn (int $id): bool => $id > 0));
        }
        $odds[$tactic] = ['chance' => $s['team']['units'] ? (int) max(1, min(99, round(100 * $held / GAME_RAIDS['trials']))) : 0, 'down' => round($down / GAME_RAIDS['trials'], 1)];
    }
    unset($raid['report']);
    $band = $demo ? [game_barbarian_unit(GAME_RAID_SCOUT, 1, 'Portyázó', (float) $raid['level'], 0, GAME_RAID_DEMO['hp'], GAME_RAID_DEMO['attack'])] : game_raid_foes((int) $raid['strength'], (float) $raid['level'], (string) $raid['tribe']);
    $view['coming'] = $raid + ['foes' => game_raid_band($band), 'demo' => $demo, 'note' => $demo ? '' : game_raid_line((string) $raid['tribe'])['text'], 'odds' => $odds, 'allies' => $s['allies'], 'tribute' => (int) $raid['strength'] * GAME_TRIBUTE];
    return $view;
}

/** Az őrszemek időnként újabb betörést jeleznek. force: a Fejlesztői fül próbája, ez a törzs most rögtön elindul. */
function game_raid_day(PDO $pdo, int $day, string $now, string $force = ''): void
{
    $next = game_state_int($pdo, 'next_raid_day', max(GAME_RAID_DEMO['day'], $day));
    game_set_state($pdo, 'next_raid_day', (string) $next);
    if (($day < $next && $force === '') || game_raid_current($pdo)) return;
    if ($force === '' && !$pdo->query('SELECT 1 FROM raids LIMIT 1')->fetchColumn()) {
        $arrive = (new DateTimeImmutable($now, new DateTimeZone('UTC')))->modify('+' . GAME_RAID_DEMO['hours'] . ' hours')->format('Y-m-d H:i:s');
        $pdo->prepare("INSERT INTO raids(tribe,strength,level,seen_day,arrive_at,status,tactic) VALUES('Magányos portyázó',1,?,?,?,'coming',?)")->execute([game_raid_scale($pdo), $day, $arrive, game_raid_order($pdo)]);
        game_set_state($pdo, 'next_raid_day', (string) ($day + random_int(...GAME_RAID_DEMO['next'])));
        game_log_event($pdo, $now, 'warning', 'Az őrszemek barbár portyázót láttak az erdő szélén! ' . GAME_RAID_DEMO['hours'] . ' óra múlva ér ide. Állíts embereket a Helyőrségbe, és építsétek fel a palánkot.');
        game_mail($pdo, $now, 'alarm', 'Barbár az erdő szélén', 'Az őrszemek egy magányos portyázót láttak. ' . GAME_RAID_DEMO['hours'] . ' óra múlva ér ide. Állíts embereket a Helyőrségbe, és építsétek fel a palánkot.', 'defence');
        // Erről a riadó ablaka is szól, ezért a levél nem ugrik fel külön.
        $pdo->exec('UPDATE letters SET popped=1 WHERE id=(SELECT MAX(id) FROM letters)');
        return;
    }
    // Ki jön és mekkora erővel: ez már az előző betörés után eldőlt, ezért a kémek megtudhatták (game-realm.php).
    $plan = $force !== '' ? ['tribe' => $force, 'force' => random_int(80, 115), 'plot' => false] : game_next_raid($pdo);
    $strength = game_raid_strength($pdo, $plan['force'], $plan['plot']);
    $arrive = (new DateTimeImmutable($now, new DateTimeZone('UTC')))->modify('+' . random_int(...GAME_RAIDS['warning']) + game_bonus($pdo, 'warning') . ' hours')->format('Y-m-d H:i:s');
    $tribe = $plan['tribe'];
    if ($force === '') game_set_state($pdo, 'next_raid', '');
    $pdo->prepare("INSERT INTO raids(tribe,strength,level,seen_day,arrive_at,status,tactic) VALUES(?,?,?,?,?,'coming',?)")->execute([$tribe, $strength, game_raid_scale($pdo), $day, $arrive, game_raid_order($pdo)]);
    game_set_state($pdo, 'next_raid_day', (string) ($day + random_int(...GAME_RAIDS['every'])));
    game_log_event($pdo, $now, 'warning', 'Barbár betörés közeledik! ' . $tribe . ', ' . $strength . ' fő. Hívd haza a katonáidat, és erősítsd meg a palánkot.');
    game_mail($pdo, $now, 'alarm', 'Barbár betörés közeledik', 'Az őrszemek jelentése: ' . $tribe . ', ' . $strength . ' harcos tart felénk. ' . game_raid_line($tribe)['text'] . ' Nagyjából ' . (int) round((strtotime($arrive) - strtotime($now)) / 86400) . ' nap múlva érnek ide. Hívd haza a katonáidat, és erősítsd meg a palánkot. A csata magától lezajlik, az eredményéről levél jön.', 'defence');
}

/** A megérkezett támadók megütköznek a védőkkel. */
function game_process_raids(PDO $pdo, string $now): void
{
    $raid = game_raid_current($pdo);
    if (!$raid || $raid['arrive_at'] > $now) return;
    $at = (string) $raid['arrive_at'];
    $demo = game_raid_is_demo($raid);
    $s = game_raid_sides($pdo, $raid);
    $team = $s['team'];
    $result = $team['units'] ? game_battle_play($team, $s['foes'], new Random\Randomizer(new Random\Engine\Secure()), true, GAME_RAIDS['rounds']) : ['win' => false, 'broke' => true, 'left' => array_column($s['foes'], 'hp'), 'fallen' => [], 'deeds' => [], 'rounds' => []];
    $held = $team['units'] && game_raid_held($result);
    $slain = count(array_filter($result['left'], static fn (int $hp): bool => $hp < 1));

    $fighters = []; $kills = [];
    if ($team['units']) foreach (game_share_xp($result['deeds'], max(1, $slain * 6)) as $i => $gain) {
        $u = $team['units'][$i];
        if ($u['id'] > 0) { game_award_xp($pdo, [$u['id']], $gain); $kills[$u['id']] = $result['deeds'][$i]['kills']; }
        $fighters[] = ['id' => $u['id'], 'name' => $u['name'], 'xp' => $u['id'] > 0 ? $gain : 0] + $result['deeds'][$i];
    }
    usort($fighters, static fn (array $a, array $b): int => $b['damage'] + $b['taken'] <=> $a['damage'] + $a['taken']);
    $names = array_column($team['units'], 'name', 'id');
    $wounded = $bruised = [];
    foreach ($result['fallen'] as $id) {
        if ($id < 0) continue;
        if ($held && random_int(1, 100) > $team['wound']) { $bruised[] = $names[$id]; continue; }
        $serious = !$held && random_int(0, 1) === 1;
        game_wound_soldier($pdo, $id, $serious, $at);
        $wounded[] = ['name' => $names[$id], 'serious' => $serious];
    }
    game_after_battle($pdo, $kills, $held, $bruised, $at);

    $lines = [];
    if ($held) {
        $gold = $demo ? GAME_RAID_DEMO['gold'] : (int) round($slain * GAME_RAID_LOOT * ($raid['tactic'] === 'sortie' ? GAME_SORTIE['loot'] : 1));
        game_add_gold($pdo, $gold, 'Zsákmány a visszavert betörésből');
        $lines[] = '+' . game_money($gold) . ' zsákmány';
        if (!$demo && random_int(1, 100) <= 35) {
            $slug = ['iron_ore', 'coal', 'rope', 'iron_ore'][random_int(0, 3)];
            if (game_store_item($pdo, $slug, 1)) $lines[] = '+1 ' . mb_strtolower((string) $pdo->query("SELECT name FROM items WHERE slug='$slug'")->fetchColumn());
        }
        if ($page = $demo ? null : game_plan_find($pdo, GAME_PLAN_SOURCES['raid'], 'a támadók málhája')) $lines[] = 'tervlap: ' . $page['name'] . ' (' . $page['have'] . '/' . $page['pages'] . ')';
        $gain = $demo ? 0 : game_add_prestige($pdo, 'raid');
        // Az életútba az első győzelem kerül be, utána minden ötödik.
        $wins = 1 + (int) $pdo->query("SELECT COUNT(*) FROM raids WHERE status='won' AND strength>1 AND id<>" . (int) $raid['id'])->fetchColumn();
        if ($demo) game_life_note($pdo, 'battle', 'Az őrség elűzte az első barbár portyázót a palánknál.');
        elseif ($wins === 1 || $wins % 5 === 0) game_life_note($pdo, 'battle', ($wins > 1 ? $wins . '. győzelem a palánknál. ' : '') . 'Visszavertétek a barbár betörést: ' . $raid['tribe'] . ', ' . $raid['strength'] . ' harcos.');
        if ($gain) $lines[] = '+' . $gain . ' hírnév Rómában';
        if (!$demo && game_camp_pitch($pdo, $raid)) $lines[] = 'a menekülők a közelben tábort vertek, a térképen láthatod';
        if (!$demo && $joy = game_bonus($pdo, 'triumph')) { game_change_morale($pdo, array_map('intval', $pdo->query('SELECT id FROM soldiers')->fetchAll(PDO::FETCH_COLUMN)), $joy); $lines[] = '+' . $joy . ' morál mindenkinek'; }
        if (!$demo && $relic = game_relic_roll($pdo, 'raid', GAME_RELIC_CHANCE['raid'], 'Visszavert betörés: ' . $raid['tribe'], $at)) $lines[] = 'relikvia: ' . $relic['name'];
        if (!$demo) foreach ($fighters as $f) if ($f['id'] > 0) { if ($f['kills'] >= 2 && !in_array($f['name'], array_column($wounded, 'name'), true)) game_give_medal($pdo, $f['id'], 'vallaris', $at); break; }
    } elseif ($demo) {
        $gold = min(GAME_RAID_DEMO['gold'], game_state_int($pdo, 'gold'));
        game_add_gold($pdo, -$gold, 'A portyázó elszaladt vele');
        $lines = ['−' . game_money($gold), 'a portyázó elszaladt vele'];
    } else {
        // A raktár rejtekhelye megvédi a pénzt és az ellátmányt.
        $hidden = game_building_level($pdo, 'warehouse') >= 8;
        $gold = $hidden ? 0 : min(GAME_RAID_LOSS, intdiv(game_state_int($pdo, 'gold'), 4));
        game_add_gold($pdo, -$gold, 'A betörők elvitték');
        $food = $hidden ? 0 : min(3, (int) $pdo->query("SELECT qty FROM items WHERE slug='supplies'")->fetchColumn());
        $pdo->prepare("UPDATE items SET qty=qty-? WHERE slug='supplies'")->execute([$food]);
        game_note_flow($pdo, 'supplies', -$food, 'A betörők elvitték');
        $wall = game_state_int($pdo, 'palisade');
        if ($wall) game_set_state($pdo, 'palisade', (string) ($wall - 1));
        game_change_morale($pdo, array_map('intval', $pdo->query('SELECT id FROM soldiers')->fetchAll(PDO::FETCH_COLUMN)), -4);
        $lines = $hidden ? ['a rejtekhelyet nem találták meg', '−4 morál'] : ['−' . game_money($gold), '−' . $food . ' láda ellátmány', '−4 morál'];
        if ($wall) $lines[] = 'a palánk egy szintet romlott';
    }
    if (!$demo && $army = game_add_army_xp($pdo, GAME_ARMY_XP[$held ? 'raid' : 'raid_lost'])) $lines[] = '+' . $army . ' hadsereg-tapasztalat';
    $report = ['day' => game_state_int($pdo, 'day_counter'), 'tactic' => $raid['tactic'], 'demo' => $demo, 'won' => $held, 'fled' => $held && !$result['win'], 'tribe' => $raid['tribe'], 'strength' => (int) $raid['strength'], 'foes' => game_raid_band($s['foes'], $result['left']), 'slain' => $slain, 'lines' => $lines, 'fighters' => $fighters, 'wounded' => $wounded, 'bruised' => $bruised, 'allies' => $s['allies'], 'rounds' => $result['rounds']];
    $pdo->prepare('UPDATE raids SET status=?,report=? WHERE id=?')->execute([$held ? 'won' : 'lost', json_encode($report, JSON_UNESCAPED_UNICODE), $raid['id']]);
    $pdo->exec("UPDATE raids SET report=json_remove(report,'$.fighters','$.rounds','$.foes') WHERE json_type(report,'$.fighters') IS NOT NULL AND id NOT IN (SELECT id FROM raids WHERE json_type(report,'$.fighters') IS NOT NULL ORDER BY id DESC LIMIT " . GAME_RAID_REPORTS . ')');
    game_mail($pdo, $at, 'raid', $demo ? ($held ? 'Elűztétek a portyázót' : 'A portyázó átjutott') : ($held ? 'Visszavert barbár betörés' : 'Barbárok törtek be a helyőrségbe'), game_raid_story($report), 'defence', $report);
    game_log_event($pdo, $at, $held ? 'pay' : 'warning', ($held ? 'Visszavertétek a betörést! ' : 'A támadók betörtek a helyőrségbe. ') . $raid['tribe'] . ': ' . implode(', ', $lines) . '.' . ($wounded ? ' Kórházba került: ' . implode(', ', array_column($wounded, 'name')) . '.' : ''));
}

function player_game_raid_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE raids(id INTEGER PRIMARY KEY AUTOINCREMENT,tribe TEXT NOT NULL,strength INTEGER NOT NULL,level REAL NOT NULL,seen_day INTEGER NOT NULL,arrive_at TEXT NOT NULL,status TEXT NOT NULL CHECK(status IN ('coming','won','lost','paid')),tactic TEXT NOT NULL DEFAULT 'wall',report TEXT NULL)");
}

function player_game_raid_content(PDO $pdo): void
{
    game_set_state($pdo, 'palisade', '0');
    game_set_state($pdo, 'next_raid_day', (string) max(GAME_RAID_DEMO['day'], game_state_int($pdo, 'day_counter') + 1));
}
