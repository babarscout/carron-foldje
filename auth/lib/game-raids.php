<?php
declare(strict_types=1);

// ================================================================
// BARBÁR BETÖRÉSEK
// Az őrszemek napokkal előbb jelzik a támadást. Az itthon lévő, szabad katonák védekeznek,
// a palánk és a szövetségesek segítenek. A csata magától lezajlik, amikor a támadók megérkeznek.
// ================================================================

/** every: ennyi nap múlva észlelik a következő betörést; az elsőé: GAME_RAID_DEMO. warning: óra az érkezésig. */
const GAME_RAIDS = ['every' => [10, 15], 'warning' => [66, 84], 'rounds' => 10, 'trials' => 60, 'share' => 0.72, 'min' => 6, 'max' => 24, 'breaks' => 0.75];
/**
 * Az első betörés bemutató: a day. napon egyetlen portyázó tűnik fel, hours óra múlva ér ide, és ezzel nyílik meg a palánk.
 * Csak a Helyőrség katonái állnak ki ellene; ha ott kevesebben vannak, a többiekből late főre egészülnek ki. next: ennyi nap múlva jön az első igazi csapat.
 */
const GAME_RAID_DEMO = ['day' => 3, 'hours' => 24, 'late' => 2, 'next' => [6, 8], 'hp' => 1.5, 'attack' => 1.1, 'gold' => 15];
/** A Helyőrség bárhány katonája őrségben várja a támadást: ennyivel erősebbek a palánknál. */
const GAME_GUARD = ['attack' => 0.10, 'defense' => 3];
/** Egy támadó egy kezdő helyőrség ellen: életerő, támadás, védelem, gyorsaság. A törzsfő erősebb. */
const GAME_RAIDER = ['hp' => 34, 'attack' => 11, 'defense' => 2, 'guard' => 2, 'speed' => 4];
const GAME_CHIEF = 1.5;
/** Harcosfajták: [név, védelem közelharc ellen, védelem lövések ellen, messziről támad-e]. */
const GAME_RAIDER_KINDS = [
    'axe' => ['Bárdos', 4, 0, false], 'shield' => ['Pajzsos', 1, 9, false], 'archer' => ['Íjász', 0, 2, true], 'spear' => ['Lándzsás', 3, 2, false],
    'sword' => ['Kardforgató', 4, 1, false], 'club' => ['Buzogányos', 5, 0, false], 'javelin' => ['Dárdavető', 1, 1, true], 'sling' => ['Parittyás', 0, 3, true],
    'tower' => ['Hosszúpajzsos', 2, 7, false], 'bear' => ['Medvebőrös', 6, 0, false], 'wolf' => ['Farkasbőrös', 3, 3, false], 'thrower' => ['Hajítóbárdos', 2, 0, true],
    'old' => ['Vén harcos', 4, 3, false], 'young' => ['Ifjú harcos', 1, 0, false], 'rider' => ['Lóról szállt lovas', 2, 4, false], 'hunter' => ['Vadász', 0, 1, true],
];
/** Hadrendek: a harcosok ebben a sorrendben ismétlődnek. A szöveg elárulja, mire készüljetek. */
const GAME_RAID_LINES = [
    'mixed' => ['kinds' => ['axe', 'shield', 'axe', 'archer', 'spear'], 'text' => 'Vegyes csapat: van köztük bárdos, pajzsos és íjász is.'],
    'shields' => ['kinds' => ['shield', 'tower', 'spear', 'javelin', 'young'], 'text' => 'Sok a pajzsos. A lövések ellen jól védettek, közelharcban sebezhetőbbek.'],
    'axes' => ['kinds' => ['axe', 'club', 'thrower', 'axe', 'young'], 'text' => 'Bárdosok és buzogányosok pajzs nélkül. A lövészeitek sokat érnek ellenük.'],
    'bows' => ['kinds' => ['archer', 'spear', 'sling', 'sword', 'young'], 'text' => 'Sok a lövészük. A pajzs most aranyat ér.'],
    'riders' => ['kinds' => ['rider', 'javelin', 'rider', 'spear', 'sword'], 'text' => 'Lovon jönnek, de a palánk előtt leszállnak. Messziről dárdát vetnek.'],
    'pirates' => ['kinds' => ['sword', 'thrower', 'tower', 'sword', 'archer'], 'text' => 'Karddal és hajítóbárddal harcolnak, összeszokott csapat.'],
    'wild' => ['kinds' => ['bear', 'wolf', 'hunter', 'wolf', 'young'], 'text' => 'Állatbőrbe öltözött harcosok. A medvebőrösöket messziről érdemes lőni.'],
    'veterans' => ['kinds' => ['old', 'spear', 'shield', 'archer', 'old'], 'text' => 'Sokat látott, vén harcosok. Kevés a gyenge pontjuk.'],
];
const GAME_CHIEF_GUARD = ['defense' => 3, 'guard' => 6];
/** A támadók ereje a katonák átlagos harcértékével nő, de lassabban: a fejlődés megéri. */
const GAME_RAID_SCALE = ['base' => 24, 'follow' => 0.5];
/** A palánk szintenként ennyi védelmet ad, és ennyivel gyengíti a támadók csapásait. */
const GAME_PALISADE = ['max' => 5, 'log' => 4, 'csp' => 4, 'defense' => 2, 'weaken' => 0.07];
/**
 * Védművek a palánk mellett. Költség: a hozzávalók és a CSP szorozva a következő szinttel. need: [mi kell hozzá, hányadik szint].
 * Hatás szintenként, ha a palánkon védekeztek: ranged = a lövészek támadása, slow = a támadók gyorsasága és csapásai, hp = a támadók életereje.
 */
const GAME_WORKS = [
    'tower' => ['name' => 'Őrtornyok', 'one' => 'őrtorony', 'max' => 4, 'items' => ['log' => 3, 'rope' => 1], 'csp' => 3, 'need' => ['palisade', 1], 'group' => 'defence', 'ranged' => 0.08, 'text' => 'Magasról messzebbre száll a nyíl: a lövészek támadása tornyonként 8%-kal nő.'],
    'ditch' => ['name' => 'Árok', 'one' => 'árok', 'max' => 3, 'items' => [], 'csp' => 5, 'need' => ['palisade', 1], 'group' => 'defence', 'slow' => 0.04, 'text' => 'A mélyebb árokban lelassul a roham: a támadók szintenként lassabbak, és 4%-kal gyengébbet ütnek. Csak ásni kell, anyag nem fogy.'],
    'abatis' => ['name' => 'Szöges fák', 'one' => 'szöges fák', 'max' => 3, 'items' => ['log' => 3], 'csp' => 3, 'need' => ['palisade', 1], 'group' => 'defence', 'hp' => 0.05, 'text' => 'Kihegyezett ágú, ledöntött fák gyűrűje a tábor körül. A támadók szintenként 5% életerőt veszítenek, mire a palánkhoz érnek.'],
    'catapult' => ['name' => 'Katapult', 'one' => 'katapult', 'max' => 2, 'items' => ['log' => 6, 'rope' => 3, 'iron_ore' => 3], 'csp' => 10, 'need' => ['tower', 2], 'group' => 'siege', 'text' => 'Ostromgép. A palánk védelmében nem vesz részt: a későbbi ostromokhoz készíted elő.'],
];
const GAME_TACTICS = [
    'wall' => ['Védelem a palánkon', 'A katonák a palánk mögül harcolnak. A palánk, a tornyok, az árok és a szöges fák minden szintje véd.'],
    'sortie' => ['Kirohanás', 'A nyílt mezőn, a palánk védelme nélkül támadtok: +15% támadás, győzelemnél másfélszeres zsákmány, de az elesettek 15%-kal gyakrabban kerülnek kórházba.'],
];
const GAME_SORTIE = ['attack' => 1.15, 'loot' => 1.5, 'wound' => 15];
/** Váltságdíj támadónként; zsákmány elesett támadónként; sikeres betöréskor a pénz negyede vész el, de legfeljebb ennyi. Mind ezüstben. */
const GAME_TRIBUTE = 20;
const GAME_RAID_LOOT = 6;
const GAME_RAID_LOSS = 120;
/** Egy szövetséges helyőrség ennyi harcost küld. */
const GAME_ALLY_HELP = 3;
/** Törzsek és a hadrendjük (GAME_RAID_LINES). */
const GAME_RAID_TRIBES = [
    'Chattus portyázók' => 'veterans', 'Cheruscus harcosok' => 'mixed', 'Tencter lovasok' => 'riders', 'Usipus fosztogatók' => 'axes', 'Chaucus kalózok' => 'pirates', 'Bructer hadinép' => 'shields',
    'Marsus bárdosok' => 'axes', 'Sugamber martalócok' => 'mixed', 'Frisius partjárók' => 'bows', 'Angrivarius erdőjárók' => 'wild', 'Chamavus portya' => 'bows', 'Ampsivarius menekültek' => 'mixed',
    'Hermundur pajzsosok' => 'shields', 'Mattiacus lázadók' => 'veterans', 'Suebus vándorok' => 'riders', 'Marcomann harcosok' => 'shields', 'Quad lovasok' => 'riders', 'Canninefas hajósok' => 'pirates',
    'Longobard medvebőrösök' => 'wild', 'Semno farkasbőrösök' => 'wild',
];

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

/** Egy törzs hadrendje; a régi mentések ismeretlen nevű csapata vegyes. */
function game_raid_line(string $tribe): array
{
    return GAME_RAID_LINES[GAME_RAID_TRIBES[$tribe] ?? 'mixed'];
}

/** Egy barbár csapat, élén a törzsfővel. weak: ennyivel gyengébb a csapásuk (a palánk miatt). */
function game_raid_foes(int $strength, float $scale, string $tribe, float $weak = 0): array
{
    $kinds = game_raid_line($tribe)['kinds'];
    $foes = [];
    for ($i = 1; $i <= $strength; $i++) {
        $k = $scale * ($i === 1 ? GAME_CHIEF : 1);
        $hp = (int) round(GAME_RAIDER['hp'] * $k);
        [$name, $defense, $guard, $ranged] = $i === 1 ? ['Törzsfő', GAME_CHIEF_GUARD['defense'], GAME_CHIEF_GUARD['guard'], false] : GAME_RAIDER_KINDS[$kinds[($i - 2) % count($kinds)]];
        $foes[] = ['id' => $i, 'name' => $i === 1 ? $name : $name . ' ' . ($i - 1), 'ranged' => $ranged, 'hp' => $hp, 'max' => $hp, 'slug' => 'raider', 'attack' => GAME_RAIDER['attack'] * $k * (1 - $weak), 'defense' => (float) $defense, 'guard' => (float) $guard, 'speed' => GAME_RAIDER['speed'], 'crit' => 8];
    }
    return $foes;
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
    $allies = [];
    if (!$demo) foreach ($pdo->query("SELECT g.name,g.trait FROM treaties t JOIN npc_garrisons g ON g.relation_id=t.relation_id WHERE t.kind='aid' ORDER BY g.name")->fetchAll(PDO::FETCH_ASSOC) as $g) {
        $allies[] = $g['name'];
        for ($i = 1, $n = GAME_ALLY_HELP + (int) ($g['trait'] === 'rider') + game_bonus($pdo, 'brothers'); $i <= $n; $i++) $team['units'][] = ['id' => -count($team['units']) - 1, 'name' => $g['name'] . ' harcosa ' . $i, 'ranged' => $i === $n, 'hp' => (int) round(28 * $scale), 'volleys' => (int) ($i === $n), 'charge' => 0, 'attack' => 10 * $scale, 'defense' => 4.0, 'guard' => 6.0, 'speed' => 5, 'crit' => 6];
    }
    $relic = 1 + game_relic_effects($pdo)['raid'] / 100;
    foreach ($team['units'] as &$u) {
        $u['attack'] *= $relic;
        if (in_array($u['id'], $guard, true)) { $u['attack'] *= 1 + GAME_GUARD['attack']; $u['defense'] += GAME_GUARD['defense']; $u['guard'] += GAME_GUARD['defense']; }
        $u['defense'] += $wall * GAME_PALISADE['defense'];
        $u['guard'] += $wall * GAME_PALISADE['defense'];
        if ($u['ranged']) $u['attack'] *= 1 + $works['tower'] * GAME_WORKS['tower']['ranged'];
        if ($raid['tactic'] === 'sortie') $u['attack'] *= GAME_SORTIE['attack'];
    }
    unset($u);
    $foes = [];
    if ($demo) {
        $hp = (int) round(GAME_RAIDER['hp'] * GAME_RAID_DEMO['hp'] * $scale);
        $foes[] = ['id' => 1, 'name' => 'Portyázó', 'ranged' => false, 'hp' => $hp, 'max' => $hp, 'slug' => 'raider', 'attack' => GAME_RAIDER['attack'] * GAME_RAID_DEMO['attack'] * $scale * (1 - $wall * GAME_PALISADE['weaken']), 'defense' => (float) GAME_RAIDER['defense'], 'guard' => (float) GAME_RAIDER['guard'], 'speed' => GAME_RAIDER['speed'], 'crit' => 8];
    } else $foes = game_raid_foes((int) $raid['strength'], $scale, (string) $raid['tribe'], $wall * GAME_PALISADE['weaken']);
    foreach ($foes as &$f) {
        $f['attack'] *= 1 - $works['ditch'] * GAME_WORKS['ditch']['slow'];
        $f['speed'] = max(0, $f['speed'] - $works['ditch']);
        $f['hp'] = (int) max(1, round($f['hp'] * (1 - $works['abatis'] * GAME_WORKS['abatis']['hp'])));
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

/** Egy CSP-nyi munka egy védművön. */
function game_build_work(PDO $pdo, string $key, bool $free): string
{
    $w = GAME_WORKS[$key] ?? throw new RuntimeException('Ismeretlen védmű.');
    $n = game_state_int($pdo, 'work_' . $key) + 1;
    if ($n > $w['max']) throw new RuntimeException($w['name'] . ': ez már a legmagasabb szint.');
    if (!$free) game_require_research($pdo, $key, $n);
    [$need, $level] = $w['need'];
    if (game_state_int($pdo, $need === 'palisade' ? 'palisade' : 'work_' . $need) < $level) throw new RuntimeException('Előbb kell hozzá: ' . ($need === 'palisade' ? 'palánk, ' : mb_strtolower(GAME_WORKS[$need]['name']) . ', ') . $level . '. szint.');
    game_take_materials($pdo, 'build:work_' . $key, $free ? [] : array_map(static fn (int $x): int => $x * $n, $w['items']));
    if (!game_pay_step($pdo, 'build:work_' . $key, $free ? 0 : $w['csp'] * $n)) return '';
    game_set_state($pdo, 'work_' . $key, (string) $n);
    return $w['name'] . ': elkészült ' . ($n === 1 ? 'az ' : 'a ') . $n . '. szint.';
}

/** A védők akkor tartják meg a helyőrséget, ha a soruk nem bomlik fel. */
function game_raid_held(array $result): bool
{
    return $result['win'] || !$result['broke'];
}

/** A közelgő betörés minden adata a felületnek. */
function game_raid_view(PDO $pdo): array
{
    $raid = game_raid_current($pdo);
    $last = $pdo->query("SELECT id,tribe,status,arrive_at,report FROM raids WHERE status IN ('won','lost') ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($last) $last['report'] = json_decode((string) $last['report'], true);
    $view = ['camp' => game_camp_view($pdo), 'coming' => null, 'order' => game_raid_order($pdo), 'last' => $last, 'works' => game_works($pdo), 'palisade' => game_state_int($pdo, 'palisade'), 'won' => (int) $pdo->query("SELECT COUNT(*) FROM raids WHERE status='won'")->fetchColumn(), 'defenders' => count(game_defenders($pdo))];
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
    $view['coming'] = $raid + ['demo' => $demo, 'note' => $demo ? '' : game_raid_line((string) $raid['tribe'])['text'], 'odds' => $odds, 'allies' => $s['allies'], 'tribute' => (int) $raid['strength'] * GAME_TRIBUTE];
    return $view;
}

/** Az őrszemek időnként újabb betörést jeleznek. */
function game_raid_day(PDO $pdo, int $day, string $now): void
{
    $next = game_state_int($pdo, 'next_raid_day', max(GAME_RAID_DEMO['day'], $day));
    game_set_state($pdo, 'next_raid_day', (string) $next);
    if ($day < $next || game_raid_current($pdo)) return;
    if (!$pdo->query('SELECT 1 FROM raids LIMIT 1')->fetchColumn()) {
        $arrive = (new DateTimeImmutable($now, new DateTimeZone('UTC')))->modify('+' . GAME_RAID_DEMO['hours'] . ' hours')->format('Y-m-d H:i:s');
        $pdo->prepare("INSERT INTO raids(tribe,strength,level,seen_day,arrive_at,status,tactic) VALUES('Magányos portyázó',1,?,?,?,'coming',?)")->execute([game_raid_scale($pdo), $day, $arrive, game_raid_order($pdo)]);
        game_set_state($pdo, 'next_raid_day', (string) ($day + random_int(...GAME_RAID_DEMO['next'])));
        game_log_event($pdo, $now, 'warning', 'Az őrszemek barbár portyázót láttak az erdő szélén! ' . GAME_RAID_DEMO['hours'] . ' óra múlva ér ide. Állíts embereket a Helyőrségbe, és építsétek fel a palánkot.');
        game_mail($pdo, $now, 'alarm', 'Barbár az erdő szélén', 'Az őrszemek egy magányos portyázót láttak. ' . GAME_RAID_DEMO['hours'] . ' óra múlva ér ide. Állíts embereket a Helyőrségbe, és építsétek fel a palánkot.', 'defence');
        // Erről a riadó ablaka is szól, ezért a levél nem ugrik fel külön.
        $pdo->exec('UPDATE letters SET popped=1 WHERE id=(SELECT MAX(id) FROM letters)');
        return;
    }
    $count = $pdo->query('SELECT COUNT(*) FROM soldiers')->fetchColumn();
    // Portyázni annyian jönnek, amennyit érdemes: ha kevesen vannak itthon, kisebb csapat is nekivág.
    $count = ((int) $count + count(game_defenders($pdo))) / 2;
    $strength = max(GAME_RAIDS['min'], min(GAME_RAIDS['max'], (int) round($count * GAME_RAIDS['share'] * random_int(80, 115) / 100)));
    $arrive = (new DateTimeImmutable($now, new DateTimeZone('UTC')))->modify('+' . random_int(...GAME_RAIDS['warning']) + game_bonus($pdo, 'warning') . ' hours')->format('Y-m-d H:i:s');
    // A legutóbbi három törzs nem jön újra.
    $recent = $pdo->query('SELECT tribe FROM raids ORDER BY id DESC LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);
    $tribe = (string) array_rand(array_diff_key(GAME_RAID_TRIBES, array_flip($recent)));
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
        game_add_gold($pdo, $gold);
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
        game_add_gold($pdo, -$gold);
        $lines = ['−' . game_money($gold), 'a portyázó elszaladt vele'];
    } else {
        // A raktár rejtekhelye megvédi a pénzt és az ellátmányt.
        $hidden = game_building_level($pdo, 'warehouse') >= 8;
        $gold = $hidden ? 0 : min(GAME_RAID_LOSS, intdiv(game_state_int($pdo, 'gold'), 4));
        game_add_gold($pdo, -$gold);
        $food = $hidden ? 0 : min(3, (int) $pdo->query("SELECT qty FROM items WHERE slug='supplies'")->fetchColumn());
        $pdo->prepare("UPDATE items SET qty=qty-? WHERE slug='supplies'")->execute([$food]);
        $wall = game_state_int($pdo, 'palisade');
        if ($wall) game_set_state($pdo, 'palisade', (string) ($wall - 1));
        game_change_morale($pdo, array_map('intval', $pdo->query('SELECT id FROM soldiers')->fetchAll(PDO::FETCH_COLUMN)), -4);
        $lines = $hidden ? ['a rejtekhelyet nem találták meg', '−4 morál'] : ['−' . game_money($gold), '−' . $food . ' láda ellátmány', '−4 morál'];
        if ($wall) $lines[] = 'a palánk egy szintet romlott';
    }
    $report = ['demo' => $demo, 'won' => $held, 'fled' => $held && !$result['win'], 'tribe' => $raid['tribe'], 'strength' => (int) $raid['strength'], 'slain' => $slain, 'lines' => $lines, 'fighters' => $fighters, 'wounded' => $wounded, 'bruised' => $bruised, 'allies' => $s['allies'], 'rounds' => $result['rounds']];
    $pdo->prepare('UPDATE raids SET status=?,report=? WHERE id=?')->execute([$held ? 'won' : 'lost', json_encode($report, JSON_UNESCAPED_UNICODE), $raid['id']]);
    $pdo->exec("UPDATE raids SET report=NULL WHERE id<(SELECT MAX(id) FROM raids)");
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
