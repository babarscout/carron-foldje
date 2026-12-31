<?php
declare(strict_types=1);

// ================================================================
// CSATARENDSZER
// Körökre osztott csata, amelyben minden katona és minden állat külön harcol.
//  1. A lövészek a közelharc előtt ingyen lőnek: az íjász egyszer, a parittyás kétszer (GAME_UNITS).
//     A választott harcmodor (GAME_STYLES) a szakasz támadását, védelmét és nyitását módosítja.
//  2. Körönként mindenki egyszer támad, a gyorsabbak előbb (gyorsaság + 1–6 szerencse).
//  3. Találat: 70% + 2% minden gyorsaságpont-különbségért (35–95%).
//  4. Sebzés: támadás ±20%, mínusz a célpont védelmének fele. Közelharcos ellen a defense, lövés ellen a guard véd.
//     A támadás ötöde mindig átüt (GAME_MIN_DAMAGE). A kritikus találat másfélszeres.
//     Akinek van blokkolása (pajzs vagy a Fejlesztői fülön beállított tárgy), az ekkora eséllyel teljesen kivédi a csapást.
//  5. Az állatok négyből háromszor az elöl álló közelharcosokra támadnak.
//  6. Vereség, ha a szakasz fele elesett. Kinevezett vezetővel csak kétharmadnál bomlik fel a sor.
//  7. Tapasztalat: a szakasz közös XP-jéből mindenki annyit kap, amennyit harcolt (bevitt sebzés,
//     elviselt sebzés fele, legyőzött állatok).
//  8. Az elesettek egy része kórházba kerül (GAME_WOUND_CHANCE); a harcmodor és a vezető utasítása ezt módosítja.
//  9. Egy roham legfeljebb GAME_CLASH_ROUNDS kör. Ha az állatok kitartanak, sebzetten maradnak az ösvényen:
//     megmaradt életerejükkel újra megtámadhatók. A talpon maradt katonák közben kifújják magukat.
// Az esély, amit a játékos lát, ugyanennek a csatának sok próbalejátszásából jön.
// ================================================================
const GAME_BATTLE_TRIALS = 160;
/**
 * Harcmodorok az ösvényeken. Eleinte csak az Arcvonal használható. A Pajzsfalat és a Nyílzáport a parancsnok fejleszti
 * (GAME_STYLE_LEARN), a Rohamot és a Lovasrohamot a vezető ereje nyitja meg (GAME_STYLE_LEADER). A tiers sorai fokozatonként
 * írják felül az alapértékeket; gain: amit a fokozat ad, szavakkal. guard: a közelharcosok távolsági védelme.
 * wound: ennyi százalékponttal változik, hogy egy elesett kórházba kerül-e. hurt: aki ütést kapott, de talpon maradt, ekkora eséllyel (%) könnyen megsebesül. melee, ranged: támadásszorzó; defense: a közelharcosok védelme; volleys: ennyivel több nyitó lövés;
 * front: az állatok csak az első sort érik el; charge: a lovasok ekkora erejű nyitó rohama; need: [épület, szint]; men: [milyen katona, hány] kell hozzá.
 */
const GAME_STYLES = [
    'acies' => ['name' => 'Acies', 'title' => 'Arcvonal', 'text' => 'Zárt sor, elöl a gyalogosok, mögöttük a lövészek. Se előnye, se hátránya.', 'melee' => 1.0, 'ranged' => 1.0, 'defense' => 0, 'guard' => 0, 'volleys' => 0, 'front' => false, 'charge' => 0, 'wound' => 0, 'hurt' => 0, 'need' => null, 'men' => null, 'tiers' => []],
    'testudo' => ['name' => 'Testudo', 'title' => 'Pajzsfal', 'text' => 'Összezárt pajzsok: az első sort nehezebb megsebezni, és a lövészeket semmi sem éri el. A közelharcosok viszont gyengébben ütnek, ezért lassabb a győzelem.', 'melee' => 0.9, 'ranged' => 1.0, 'defense' => 4, 'guard' => 6, 'volleys' => 0, 'front' => true, 'charge' => 0, 'wound' => -8, 'hurt' => 0, 'need' => null, 'men' => ['melee', 2], 'tiers' => [
        1 => ['gain' => '+4 védelem, nyilak ellen +6; 8%-kal ritkább kórház; −10% támadás'],
        2 => ['defense' => 6, 'guard' => 9, 'wound' => -15, 'gain' => '+6 védelem, nyilak ellen +9; 15%-kal ritkább kórház; −10% támadás'],
        3 => ['defense' => 8, 'guard' => 12, 'wound' => -20, 'melee' => 0.95, 'gain' => '+8 védelem, nyilak ellen +12; 20%-kal ritkább kórház; csak −5% támadás']]],
    'imber' => ['name' => 'Imber sagittarum', 'title' => 'Nyílzápor', 'text' => 'A lövészek eggyel többször lőnek, mielőtt az ellenség odaér. Az első sor ritkább, ezért sebezhetőbb. Sok lövésszel a legjobb.', 'melee' => 0.94, 'ranged' => 1.05, 'defense' => -2, 'guard' => 0, 'volleys' => 1, 'front' => false, 'charge' => 0, 'wound' => 0, 'hurt' => 0, 'need' => null, 'men' => ['ranged', 2], 'tiers' => [
        1 => ['gain' => '+1 nyitó lövés, +5% lövés; az első sornak −2 védelem és −6% támadás'],
        2 => ['ranged' => 1.12, 'gain' => '+1 nyitó lövés, +12% lövés; az első sornak −2 védelem és −6% támadás'],
        3 => ['ranged' => 1.2, 'defense' => -1, 'gain' => '+1 nyitó lövés, +20% lövés; az első sornak csak −1 védelem és −6% támadás']]],
    'cuneus' => ['name' => 'Cuneus', 'title' => 'Roham', 'text' => 'Ék alakban, a vezető mögött törtök előre: erősebb a közelharc, de az is megsebesülhet, aki ütést kap, és talpon marad.', 'melee' => 1.14, 'ranged' => 1.0, 'defense' => -2, 'guard' => -2, 'volleys' => 0, 'front' => false, 'charge' => 0, 'wound' => 0, 'hurt' => 15, 'need' => null, 'men' => ['melee', 2], 'tiers' => [
        1 => ['gain' => '+14% közelharci támadás; −2 védelem; 15% könnyű seb'],
        2 => ['melee' => 1.22, 'hurt' => 12, 'gain' => '+22% közelharci támadás; −2 védelem; 12% könnyű seb'],
        3 => ['melee' => 1.3, 'hurt' => 8, 'defense' => -1, 'guard' => -1, 'gain' => '+30% közelharci támadás; csak −1 védelem; 8% könnyű seb']]],
    'impetus' => ['name' => 'Impetus equitum', 'title' => 'Lovasroham', 'text' => 'Az equesek a közelharc előtt berontanak. Utána −2 védelemmel harcolnak, és az is megsebesülhet, aki ütést kap, de talpon marad.', 'melee' => 1.0, 'ranged' => 1.0, 'defense' => 0, 'guard' => 0, 'volleys' => 0, 'front' => false, 'charge' => 1.15, 'wound' => 0, 'hurt' => 12, 'need' => ['training', 3], 'men' => ['mounted', 2], 'tiers' => [
        1 => ['gain' => 'minden eques egy 15%-kal erősebb nyitó csapása; 12% könnyű seb'],
        2 => ['charge' => 1.35, 'hurt' => 10, 'gain' => 'minden eques egy 35%-kal erősebb nyitó csapása; 10% könnyű seb'],
        3 => ['charge' => 1.6, 'hurt' => 6, 'gain' => 'minden eques egy 60%-kal erősebb nyitó csapása; 6% könnyű seb']]],
];
/** A parancsnok sátrában fejleszthető harcmodorok: fokozat => szükséges parancsnoki szint és CSP. */
const GAME_STYLE_LEARN = [
    'testudo' => [1 => ['level' => 3, 'csp' => 8], 2 => ['level' => 5, 'csp' => 12], 3 => ['level' => 8, 'csp' => 18]],
    'imber' => [1 => ['level' => 4, 'csp' => 8], 2 => ['level' => 6, 'csp' => 12], 3 => ['level' => 9, 'csp' => 18]],
];
/** Az alakulatvezető erejéhez kötött harcmodorok: fokozat => szükséges vezetői erő (game_leader_score). */
const GAME_STYLE_LEADER = ['cuneus' => [1 => 4, 2 => 7, 3 => 11], 'impetus' => [1 => 5, 2 => 8, 3 => 12]];
/** A támadás ekkora része mindig átüt a védelmen. */
const GAME_MIN_DAMAGE = 0.2;
/** Ennyivel több a pajzsos katona védelme a lövések ellen. */
const GAME_SHIELD_GUARD = 3;

/** Egy roham ennyi körig tart; utána a két fél szétválik. */
const GAME_CLASH_ROUNDS = 5;
/** A már megsebzett állatok elleni újabb roham ára. */
const GAME_CLASH_AGAIN_CSP = 1;
/** Az állatok szorzói a Fejlesztői fül alapértékeihez képest. */
const GAME_BEAST_HP = 1.6;
const GAME_BEAST_ATTACK = 1.8;
/**
 * Az állatok a szakasszal együtt erősödnek, de lassabban, így a fejlődés mindig megéri. level: minden további átlagszintért;
 * power: az átlagos harcérték ekkora részben számít a base fölött.
 */
const GAME_BEAST_SCALE = ['level' => 0.03, 'base' => 21, 'power' => 0.55];
/** Ekkora szakaszhoz van szabva egy falka; nagyobb szakaszra arányosan több állat jön [legkisebb, legnagyobb arány]. */
const GAME_PACK_FOR = ['men' => 8, 'range' => [0.7, 2.0]];
/** Egy találkozás összereje egy nyolcfős szakasznak [legkevesebb, legtöbb]: a falka teljes életereje × támadása / 100 (lásd a might függvényt a game_spawn_beasts-ben). */
const GAME_DANGER = ['forest' => [10.8, 12.4], 'mountain' => [12.5, 14.5]];
/** Egy állat életereje és támadása a fajtája átlagának ennyiszerese lehet [legkisebb, legnagyobb]. */
const GAME_BEAST_BUILD = [0.6, 1.5];
/** Egyszerre legfeljebb ennyi állat állhat egy nyolcfős szakasz útjában. */
const GAME_PACK_LIMIT = 5;
/** Ha a sor kitart, egy elesett ekkora eséllyel kerül kórházba (%); a többit a társai ellátják. */
const GAME_WOUND_CHANCE = 50;
const GAME_SQUAD_BREAKS_AT = 0.5;
const GAME_LED_SQUAD_BREAKS_AT = 0.67;
/** A közös XP az állatok XP-jének ennyiszerese. */
const GAME_BATTLE_XP = 1.0;
/** A harci érdem súlyai: részvétel, legyőzött állat, elviselt sebzés. */
const GAME_MERIT = ['present' => 2.0, 'kill' => 6.0, 'taken' => 0.5];

/** Az alakulatvezető támadásbónusza: 5% + intelligenciapontonként 0,5%, legfeljebb 25%. */
function game_leader_bonus(int $intelligence): float
{
    return min(0.25, 0.05 + $intelligence * 0.005);
}

/** Mekkora erővel fogja össze a vezető az alakulatát: a szintje és az intelligenciája harmada. */
function game_leader_score(array $soldier): int
{
    return (int) $soldier['level'] + intdiv((int) $soldier['intelligence'], 3);
}

/** A parancsnok sátrában elért fokozatok. @return array<string,int> */
function game_styles_learned(PDO $pdo): array
{
    $have = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='styles'")->fetchColumn(), true) ?: [];
    $list = [];
    foreach (GAME_STYLE_LEARN as $k => $steps) $list[$k] = min(count($steps), (int) ($have[$k] ?? 0));
    return $list;
}

/** Minden harcmodor fokozata; a leader null, ha nincs kinevezett vezető. 0 = még zárva. @return array<string,int> */
function game_style_tiers(PDO $pdo, ?int $score): array
{
    $tiers = ['acies' => 1] + game_styles_learned($pdo);
    foreach (GAME_STYLE_LEADER as $k => $steps) $tiers[$k] = $score === null ? 0 : count(array_filter($steps, static fn (int $n): bool => $score >= $n));
    return $tiers;
}

/** Egy CSP-nyi munka egy harcmodor következő fokozatán. */
function game_learn_style(PDO $pdo, string $key): string
{
    $steps = GAME_STYLE_LEARN[$key] ?? throw new RuntimeException('Ezt a harcmodort nem a parancsnok fejleszti.');
    $have = game_styles_learned($pdo);
    $n = $have[$key] + 1;
    $rule = $steps[$n] ?? throw new RuntimeException('Ez a harcmodor már a legmagasabb fokozatú.');
    if ((int) $pdo->query('SELECT level FROM commander WHERE id=1')->fetchColumn() < $rule['level']) throw new RuntimeException('Ehhez ' . $rule['level'] . '. szintű parancsnok kell.');
    if (!game_pay_step($pdo, 'style:' . $key, $rule['csp'])) return '';
    $have[$key] = $n;
    game_set_state($pdo, 'styles', json_encode($have));
    return GAME_STYLES[$key]['title'] . ($n === 1 ? ': a csapatod megtanulta.' : ': ' . $n . '. fokozat.') . ' ' . GAME_STYLES[$key]['tiers'][$n]['gain'] . '.';
}

/** Egy katona legnagyobb életereje a csatában; a gear a felszereléséből jövő életerő. */
function game_soldier_hp(array $s, bool $riding, array $unit, float $gear = 0): int
{
    return 20 + (int) round($gear) + 2 * ((int) $s['constitution'] + ($riding ? GAME_MOUNTED['constitution'] : 0)) + 2 * (int) $s['level'] + ($s['trait'] === 'tough' ? 8 : 0) + $unit['hp'];
}

/** A kritikus találat esélye százalékban; a fegyver a felső határon felül számít. */
function game_soldier_crit(array $s, float $weapon): float
{
    return max(0, round(min(30, 5 + intdiv((int) $s['intelligence'], 2)) + ($s['trait'] === 'sharp' ? 6 : 0) + $weapon, 2));
}

/** A szakasz a csatában. @param int[] $ids */
function game_battle_team(PDO $pdo, array $ids, bool $raid = false): array
{
    if (!$ids) return ['tiers' => game_style_tiers($pdo, null), 'units' => [], 'power' => 0, 'wound' => GAME_WOUND_CHANCE, 'breaks' => GAME_SQUAD_BREAKS_AT, 'level' => 1.0, 'leader' => null];
    $powers = array_intersect_key(game_all_powers($pdo), array_flip($ids));
    $in = implode(',', array_map('intval', $ids));
    $rows = $pdo->query("SELECT s.*,l.squad leads,l.focus FROM soldiers s LEFT JOIN squad_leaders l ON l.soldier_id=s.id AND l.squad=s.squad WHERE s.id IN ($in) ORDER BY s.id")->fetchAll(PDO::FETCH_ASSOC);
    $gear = game_soldier_gear_totals($pdo);
    $mounts = game_mounts($pdo);
    $saddle = game_building_level($pdo, 'stable') >= 4 ? GAME_MOUNTED['saddle'] : 0;
    $leader = null;
    // A betörésnél több vezető is itthon lehet: a legokosabb irányít.
    foreach ($rows as $s) if ($s['leads'] !== null && (!$leader || $s['intelligence'] > $leader['intelligence'])) $leader = $s;
    $order = $leader ? GAME_LEADER_ORDERS[$leader['focus']] ?? GAME_LEADER_ORDERS['drill'] : null;
    $boost = (1 + game_commander_totals($pdo)['battle_bonus']) * (1 + ($leader ? game_leader_bonus((int) $leader['intelligence']) + $order['attack'] : 0)) * (game_patron($pdo) === 'burrus' ? 1.05 : 1);
    // A parancsnok képességei és a kutatások (game-talents.php).
    $bonus = game_bonuses($pdo) + array_fill_keys(array_keys(GAME_BONUS_TEXT), 0);
    $boost *= 1 + ($bonus['attack'] + $bonus[$raid ? 'raid' : 'trail']) / 100;
    $stand = $bonus['defense'];
    $here = array_flip(array_map('intval', array_column($rows, 'id')));
    $units = [];
    foreach ($rows as $s) {
        $g = $gear[(int) $s['id']] ?? GAME_NO_GEAR;
        $ranged = $s['combat_role'] === 'ranged';
        $riding = $mounts[(int) $s['id']]['fit'] ?? false;
        // Az eques kimerült ló nélkül gyalog, pedesként harcol; a sima katona a lovától csak attribútumot kap.
        $mounted = $riding && $s['class'] === 'Eques';
        $unit = game_unit($s['class'] === 'Eques' && !$riding ? 'Pedes' : (string) $s['class']);
        $str = (int) $s['strength'] + $g['strength'];
        $dex = (int) $s['dexterity'] + $g['speed'] + ($riding ? GAME_MOUNTED['dexterity'] : 0);
        $con = (int) $s['constitution'] + ($riding ? GAME_MOUNTED['constitution'] : 0); $int = (int) $s['intelligence'];
        $units[] = [
            'id' => (int) $s['id'], 'name' => $s['name'], 'ranged' => $ranged, 'mounted' => $mounted, 'unit' => game_unit_label((string) $s['class'], $riding), 'volleys' => $unit['volleys'], 'pierce' => $unit['pierce'], 'charge' => 0,
            'hp' => game_soldier_hp($s, $riding, $unit, $g['hp'] + $bonus['hp']), 'block' => max(0, min(GAME_BLOCK_MAX, $g['block'] + ($ranged ? 0 : $bonus['block']))),
            'attack' => game_attack(max(0, $str), $dex, $int, $ranged) * game_morale_factor((int) $s['morale']) * $boost * $unit['attack'] * (1 + ($bonus[$ranged ? 'ranged' : 'melee'] + ($mounted ? $bonus['mounted'] : 0)) / 100)
                * (1 + ($s['trait'] === 'brave' ? 0.10 : 0) + GAME_MEDAL_ATTACK * count(array_filter(explode(',', $s['medals']))) + (isset($here[(int) $s['friend_id']]) ? GAME_FRIEND_ATTACK : 0)),
            'defense' => $stand + $g['defense'] + 0.3 * $con + $unit['defense'], 'guard' => $stand + $g['defense'] + $g['guard'] + 0.3 * $con + $unit['defense'],
            'speed' => $dex + ($s['trait'] === 'swift' ? 3 : 0) + $unit['speed'] + ($riding ? $saddle : 0) + $bonus['speed'],
            'crit' => game_soldier_crit($s, $g['crit'] + $bonus['crit']),
        ];
    }
    return ['tiers' => game_style_tiers($pdo, $leader ? game_leader_score($leader) : null),'units' => $units, 'power' => array_sum($powers) / max(1, count($powers)), 'wound' => GAME_WOUND_CHANCE + ($order['wound'] ?? 0) - $bonus['wound'], 'breaks' => min(0.95, ($leader ? GAME_LED_SQUAD_BREAKS_AT : GAME_SQUAD_BREAKS_AT) + $bonus['breaks'] / 100), 'level' => array_sum(array_column($rows, 'level')) / max(1, count($rows)), 'leader' => $leader['name'] ?? null];
}

/** Miért nem választható most ez a harcmodor? Üres szöveg: választható. */
function game_style_blocked(PDO $pdo, string $key, array $team): string
{
    $style = GAME_STYLES[$key] ?? null;
    if (!$style) return 'Ismeretlen harcmodor.';
    if (($team['tiers'][$key] ?? 0) < 1) {
        if (isset(GAME_STYLE_LEARN[$key])) return 'A parancsnok sátrában fejleszthető ki, ' . GAME_STYLE_LEARN[$key][1]['level'] . '. parancsnoki szinttől.';
        return $team['leader'] === null ? 'Kinevezett alakulatvezető kell hozzá.' : $team['leader'] . ' még nem elég erős vezető: legalább ' . GAME_STYLE_LEADER[$key][1] . '-' . (GAME_STYLE_LEADER[$key][1] === 4 ? 'e' : 'ö') . 's vezetői erő kell.';
    }
    if ($style['need'] && game_building_level($pdo, $style['need'][0]) < $style['need'][1]) return 'A Gyakorlótér ' . $style['need'][1] . '. szintjén tanulható meg.';
    if (!$style['men']) return '';
    [$who, $n] = $style['men'];
    $have = count(array_filter($team['units'], static fn (array $u): bool => $who === 'mounted' ? $u['mounted'] : $u['ranged'] === ($who === 'ranged')));
    return $have >= $n ? '' : 'Legalább ' . $n . ' ' . ['melee' => 'közelharcos', 'ranged' => 'lövész', 'mounted' => 'eques'][$who] . ' kell hozzá.';
}

/** A szakasz a választott harcmodorral. */
function game_battle_style(array $team, string $key): array
{
    $style = GAME_STYLES[$key] ?? GAME_STYLES['acies'];
    $style = ($style['tiers'][$team['tiers'][$key] ?? 1] ?? []) + $style;
    foreach ($team['units'] as &$u) {
        $u['attack'] *= $style[$u['ranged'] ? 'ranged' : 'melee'];
        if (!$u['ranged']) { $u['defense'] = max(0, $u['defense'] + $style['defense']); $u['guard'] = max(0, $u['guard'] + $style['guard']); }
        else $u['volleys'] += $style['volleys'];
        if ($style['charge'] && $u['mounted']) { $u['charge'] = $style['charge']; $u['defense'] = max(0, $u['defense'] - 2); $u['guard'] = max(0, $u['guard'] - 2); }
    }
    unset($u);
    $team['front'] = $style['front'];
    $team['hurt'] = $style['hurt'];
    $team['wound'] = max(0, min(100, $team['wound'] + $style['wound']));
    return $team;
}

/** Állatok az ösvényre: egy falka, amelyhez néha más állatok is csapódnak. A $force a falka erejét szorozza, a $lead a vezérállat. @return list<string> a nevük */
function game_spawn_beasts(PDO $pdo, int $step, bool $mountain, float $force = 1.0, ?string $lead = null): array
{
    $types = $pdo->query('SELECT * FROM animal_types' . ($mountain ? " WHERE slug NOT IN ('rabbit','fox')" : ''))->fetchAll(PDO::FETCH_ASSOC);
    if (!$types) return [];
    $danger = static fn (array $t): float => max(0.1, (int) $t['hp'] * (int) $t['attack'] / 100);
    // A falkát olyan állat vezeti, amely egy szakasznak is ellenfél; a nyulak csak a zűrzavart növelik.
    // A falka együttes ereje: hosszabb harcban a sok kicsi is összeadódik, a vastag bőr pedig életerőnek számít.
    $might = static function (array $pack): float {
        $life = array_sum(array_map(static fn (array $t): float => (int) $t['hp'] * 10 / (10 - min(8, ((int) $t['defense'] * 2 + (int) $t['ranged_defense']) / 6)), $pack));
        return $life * array_sum(array_column($pack, 'attack')) / 100 * (1 + 1 / count($pack)) / 2;
    };
    $strong = array_values(array_filter($types, static fn (array $t): bool => $danger($t) >= 0.5)) ?: $types;
    $main = $strong[array_rand($strong)];
    foreach ($types as $t) if ($t['slug'] === $lead) $main = $t;
    [$low, $high] = GAME_DANGER[$mountain ? 'mountain' : 'forest'];
    $size = max(GAME_PACK_FOR['range'][0], min(GAME_PACK_FOR['range'][1], count(game_mission_soldiers($pdo, 'forest_journey', '1')) / GAME_PACK_FOR['men']));
    $limit = (int) ceil(GAME_PACK_LIMIT * $size);
    $target = random_int((int) ($low * 10), (int) ($high * 10)) / 10 * sqrt($force) * $size ** 2;
    $pack = [$main];
    if (random_int(1, 100) <= 45) {
        $other = $types[array_rand($types)];
        $pack[] = $other;
    }
    while (count($pack) < $limit && $might([...$pack, $main]) < $target * 1.3) $pack[] = $main;
    // A példányok termete igazítja ki, ami a darabszámból marad: így egyik állatfajta sem lesz legyőzhetetlen vagy túl gyenge.
    $build = max(GAME_BEAST_BUILD[0], min(GAME_BEAST_BUILD[1], sqrt($target / max(0.1, $might($pack)))));
    usort($pack, static fn (array $a, array $b): int => $danger($b) <=> $danger($a));
    $add = $pdo->prepare('INSERT INTO forest_encounters(journey_step,animal_slug,animal_name,hp,attack,defense,ranged_defense,agility) VALUES(?,?,?,?,?,?,?,?)');
    foreach ($pack as $t) $add->execute([$step, $t['slug'], $t['name'], max(1, (int) round($t['hp'] * $build)), max(1, (int) round($t['attack'] * $build)), $t['defense'], $t['ranged_defense'], $t['agility']]);
    $names = [];
    foreach (array_count_values(array_column($pack, 'name')) as $name => $n) $names[] = ($n > 1 ? $n . ' ' : '') . mb_strtolower($name);
    return $names;
}

/** Az ösvényen álló állatok a szakasz szintjéhez és harcértékéhez igazítva. */
function game_battle_beasts(PDO $pdo, array $team): array
{
    $scale = 1 + GAME_BEAST_SCALE['level'] * max(0, $team['level'] - 1) + GAME_BEAST_SCALE['power'] * max(0, $team['power'] / GAME_BEAST_SCALE['base'] - 1);
    $rows = $pdo->query("SELECT * FROM forest_encounters WHERE status='active' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $packs = array_count_values(array_column($rows, 'animal_name'));
    $seen = [];
    foreach ($rows as &$a) {
        $a['max'] = (int) round((int) $a['hp'] * GAME_BEAST_HP * $scale);
        $n = $seen[$a['animal_name']] = ($seen[$a['animal_name']] ?? 0) + 1;
        if ($packs[$a['animal_name']] > 1) $a['label'] = $a['animal_name'] . ' ' . $n;
    }
    unset($a);
    return array_map(static fn (array $a): array => [
        'id' => (int) $a['id'], 'name' => $a['label'] ?? $a['animal_name'], 'ranged' => false, 'hp' => max(1, (int) round($a['max'] * (float) $a['life'])), 'max' => $a['max'], 'slug' => $a['animal_slug'],
        'attack' => (int) $a['attack'] * GAME_BEAST_ATTACK * $scale, 'defense' => (float) $a['defense'], 'guard' => (float) $a['ranged_defense'], 'speed' => (int) $a['agility'], 'crit' => 8,
    ], $rows);
}

/**
 * Egy roham lejátszása. A left az állatok megmaradt életereje, a broke igaz, ha a szakasz sora felbomlott.
 * @return array{win:bool,broke:bool,left:int[],fallen:int[],deeds:list<array{damage:int,taken:int,kills:int,crits:int}>,rounds:list<array{title:string,lines:string[],team:int,beasts:int}>}
 */
function game_battle_play(array $team, array $beasts, Random\Randomizer $dice, bool $report = false, int $rounds_max = GAME_CLASH_ROUNDS): array
{
    $sides = [$team['units'], $beasts];
    $hp = [array_column($team['units'], 'hp'), array_column($beasts, 'hp')];
    $total = [max(1, array_sum($hp[0])), max(1, array_sum($hp[1]))];
    $limit = max(1, (int) ceil(count($team['units']) * $team['breaks']));
    $fallen = []; $beastsLeft = count($beasts); $rounds = []; $lines = [];
    $deeds = array_fill(0, count($team['units']), ['damage' => 0, 'taken' => 0, 'kills' => 0, 'crits' => 0, 'blocks' => 0]);
    $wall = $team['front'] ?? false;
    $strike = static function (int $side, int $i, float $force = 1.0) use (&$hp, &$deeds, &$fallen, &$beastsLeft, &$lines, $sides, $dice, $report, $wall): void {
        $unit = $sides[$side][$i];
        $foe = 1 - $side;
        $targets = [];
        foreach ($hp[$foe] as $k => $left) if ($left > 0) $targets[] = $k;
        if (!$targets) return;
        // Az elöl álló közelharcosok védik a lövészeket; pajzsfal mögé semmi sem jut be.
        if ($side === 1 && ($wall || $dice->getInt(1, 4) <= 3)) {
            $front = array_values(array_filter($targets, static fn (int $k): bool => !$sides[0][$k]['ranged']));
            if ($front) $targets = $front;
        }
        $k = $targets[$dice->getInt(0, count($targets) - 1)];
        $target = $sides[$foe][$k];
        if ($dice->getInt(1, 100) > max(35, min(95, 70 + 2 * ($unit['speed'] - $target['speed'])))) {
            if ($report) $lines[] = $unit['name'] . ' támadása nem talált (' . $target['name'] . ').';
            return;
        }
        if (($target['block'] ?? 0) > 0 && $dice->getInt(1, 10000) <= $target['block'] * 100) {
            if ($side === 1) $deeds[$k]['blocks']++;
            if ($report) $lines[] = $target['name'] . ' kivédte ' . $unit['name'] . ' csapását.';
            return;
        }
        $crit = $dice->getInt(1, 10000) <= $unit['crit'] * 100;
        $hit = $unit['attack'] * $force * $dice->getInt(80, 120) / 100 * ($crit ? 1.5 : 1);
        $damage = max(1, (int) round(max($hit * GAME_MIN_DAMAGE, $hit - (($unit['pierce'] ?? false) ? 0 : $target[$unit['ranged'] ? 'guard' : 'defense'] / 2))));
        $real = min($damage, $hp[$foe][$k]);
        $hp[$foe][$k] -= $real;
        $down = $hp[$foe][$k] === 0;
        if ($side === 0) { $deeds[$i]['damage'] += $real; $deeds[$i]['kills'] += (int) $down; $deeds[$i]['crits'] += (int) $crit; } else $deeds[$k]['taken'] += $real;
        if ($down) { if ($foe === 0) $fallen[] = $target['id']; else $beastsLeft--; }
        if ($report) $lines[] = $unit['name'] . ' → ' . $target['name'] . ': −' . $damage . ($crit ? ' (kritikus!)' : '') . ($down ? ($foe === 0 ? '. ' . $target['name'] . ' elesett!' : '. Legyőzve!') : '');
    };
    $close = static function (string $title) use (&$rounds, &$lines, &$hp, $total, $report): void {
        if ($report && $lines) $rounds[] = ['title' => $title, 'lines' => $lines, 'team' => (int) round(100 * array_sum($hp[0]) / $total[0]), 'beasts' => (int) round(100 * array_sum($hp[1]) / $total[1])];
        $lines = [];
    };
    for ($v = 1; $v <= 3; $v++) foreach ($team['units'] as $i => $u) if ($u['volleys'] >= $v && $beastsLeft) $strike(0, $i);
    $close('Nyitó lövések');
    foreach ($team['units'] as $i => $u) if ($u['charge'] && $beastsLeft) $strike(0, $i, (float) $u['charge']);
    $close('Lovasroham');
    for ($n = 1; $n <= $rounds_max && $beastsLeft && count($fallen) < $limit; $n++) {
        $order = [];
        foreach ($sides as $side => $units) foreach ($units as $i => $u) if ($hp[$side][$i] > 0) $order[] = [$u['speed'] + $dice->getInt(1, 6), $side, $i];
        usort($order, static fn (array $a, array $b): int => $b[0] <=> $a[0] ?: $a[1] <=> $b[1]);
        foreach ($order as [, $side, $i]) {
            if (!$beastsLeft || count($fallen) >= $limit) break;
            if ($hp[$side][$i] > 0) $strike($side, $i);
        }
        $close($n . '. kör');
    }
    return ['win' => $beastsLeft === 0, 'broke' => $beastsLeft > 0 && count($fallen) >= $limit, 'left' => $hp[1], 'fallen' => $fallen, 'deeds' => $deeds, 'rounds' => $rounds];
}

/** Hányan kaptak ütést úgy, hogy talpon maradtak? */
function game_bruised(array $team, array $result): int
{
    return count(array_filter($team['units'], static fn (array $u, int $i): bool => $result['deeds'][$i]['taken'] > 0 && !in_array($u['id'], $result['fallen'], true), ARRAY_FILTER_USE_BOTH));
}

/** Győzelmi esély és várható veszteség minden harcmodorral. A dobások a helyzetből következnek, így az esély nem ugrál frissítéskor. */
function game_battle_odds(PDO $pdo, array $ids): array
{
    $team = game_battle_team($pdo, $ids);
    $beasts = game_battle_beasts($pdo, $team);
    // A szövetségesek az állatok ereje után állnak be: a jelenlétük könnyebbség, nem nehezítés.
    $own = $team;
    $team = game_joint_team($pdo, $team);
    $all = max(1, array_sum(array_column($beasts, 'hp')));
    $styles = [];
    foreach (array_keys(GAME_STYLES) as $key) {
        $blocked = game_style_blocked($pdo, $key, $own);
        if ($blocked !== '') { $styles[$key] = ['blocked' => $blocked, 'tier' => $team['tiers'][$key] ?? 0]; continue; }
        $ready = game_battle_style($team, $key);
        $dice = new Random\Randomizer(new Random\Engine\Mt19937(crc32(serialize([$ready, $beasts]))));
        $wins = $down = $left = $hurt = 0;
        for ($i = 0; $i < GAME_BATTLE_TRIALS; $i++) {
            $result = game_battle_play($ready, $beasts, $dice);
            $wins += (int) $result['win'];
            $down += count($result['fallen']);
            $hurt += count($result['fallen']) * ($result['broke'] ? 1 : $ready['wound'] / 100) + game_bruised($ready, $result) * $ready['hurt'] / 100;
            $left += array_sum($result['left']) / $all;
        }
        $styles[$key] = ['blocked' => '', 'tier' => $team['tiers'][$key], 'chance' => (int) max(1, min(99, round(100 * $wins / GAME_BATTLE_TRIALS))), 'expected_down' => round($down / GAME_BATTLE_TRIALS, 1), 'hurt' => (int) round(100 * $hurt / GAME_BATTLE_TRIALS / max(1, count($ready['units']))), 'expected_left' => (int) round(100 * $left / GAME_BATTLE_TRIALS)];
    }
    $line = static fn (array $u): array => ['id' => $u['id'], 'name' => $u['name'], 'hp' => $u['hp'], 'attack' => (int) round($u['attack']), 'defense' => (int) round($u['defense']), 'guard' => (int) round($u['guard']), 'crit' => round($u['crit'], 1), 'block' => round($u['block'] ?? 0, 1), 'ranged' => $u['ranged'], 'speed' => round($u['speed'], 1), 'max' => $u['max'] ?? $u['hp'], 'slug' => $u['slug'] ?? '', 'unit' => $u['unit'] ?? ''];
    return $styles['acies'] + [
        'styles' => $styles,
        'team' => array_map($line, $team['units']), 'enemy' => array_map($line, $beasts), 'leader' => $team['leader'], 'breaks' => max(1, (int) ceil(count($team['units']) * $team['breaks'])),
    ];
}

/**
 * A közös XP szétosztása harci érdem szerint. A lefelé kerekítés maradékát a legnagyobb törtrészek kapják.
 * @return list<int> a szakasz tagjainak sorrendjében
 */
function game_share_xp(array $deeds, int $pool): array
{
    $merit = array_map(static fn (array $d): float => GAME_MERIT['present'] + $d['damage'] + $d['kills'] * GAME_MERIT['kill'] + $d['taken'] * GAME_MERIT['taken'], $deeds);
    $total = max(0.001, array_sum($merit));
    $exact = array_map(static fn (float $m): float => $pool * $m / $total, $merit);
    $share = array_map('intval', $exact);
    $rest = array_map(static fn (float $e): float => $e - floor($e), $exact);
    arsort($rest);
    foreach (array_slice(array_keys($rest), 0, max(0, $pool - array_sum($share))) as $i) $share[$i]++;
    return $share;
}

/** A valódi csata: eredmény, tapasztalat, sebesültek, csatajelentés. */
function game_forest_battle(PDO $pdo, array $ids, string $now, string $where = 'az erdőben', string $style = 'acies'): array
{
    $team = game_battle_team($pdo, $ids);
    if (($blocked = game_style_blocked($pdo, $style, $team)) !== '') throw new RuntimeException($blocked);
    $beasts = game_battle_beasts($pdo, $team);
    $team = game_battle_style(game_joint_team($pdo, $team), $style);
    $result = game_battle_play($team, $beasts, new Random\Randomizer(new Random\Engine\Secure()), true);
    // Az állatok XP-je az elvett életerővel arányosan jár, így több rohamban is ugyanannyi jön össze.
    $worth = $pdo->query("SELECT e.id,t.experience FROM forest_encounters e JOIN animal_types t ON t.slug=e.animal_slug WHERE e.status='active'")->fetchAll(PDO::FETCH_KEY_PAIR);
    $xp = 0.0;
    foreach ($beasts as $k => $beast) $xp += (int) ($worth[$beast['id']] ?? 0) * ($beast['hp'] - $result['left'][$k]) / max(1, $beast['max']);
    $pool = max(1, (int) round($xp * GAME_BATTLE_XP));
    $leveled = 0; $fighters = [];
    foreach (game_share_xp($result['deeds'], $pool) as $i => $gain) {
        $unit = $team['units'][$i];
        $leveled += $gain && $unit['id'] > 0 ? game_award_xp($pdo, [$unit['id']], $gain) : 0;
        $fighters[] = ['id' => $unit['id'], 'name' => $unit['name'], 'xp' => $unit['id'] > 0 ? $gain : 0] + $result['deeds'][$i];
    }
    usort($fighters, static fn (array $a, array $b): int => $b['xp'] <=> $a['xp'] ?: $b['damage'] <=> $a['damage']);
    // Győzelemért nem jár morál, azt csak a rendes ellátás adja; a felbomlott sor viszont megviseli a szakaszt.
    $morale = $result['broke'] ? GAME_DEFEAT_MORALE : 0;
    if ($morale) game_change_morale($pdo, $ids, $morale);
    if ($result['win']) game_award_commander_xp($pdo, GAME_COMMANDER_XP['battle']);
    $names = array_column($team['units'], 'name', 'id');
    $wounded = $bruised = [];
    foreach ($result['fallen'] as $id) {
        // A szövetséges sebesültjeit a saját emberei viszik haza.
        if ($id < 0) { $bruised[] = $names[$id]; continue; }
        // Ha a sor kitartott, az elesettek egy részét a társaik azonnal ellátják; ha felbomlott, mindenki kórházba kerül.
        if (!$result['broke'] && random_int(1, 100) > $team['wound']) { $bruised[] = $names[$id]; continue; }
        $serious = $result['broke'] && random_int(0, 1) === 1;
        game_wound_soldier($pdo, $id, $serious, $now);
        $wounded[] = ['name' => $names[$id], 'serious' => $serious];
    }
    // A vakmerő harcmodor ára: az is megsebesülhet, aki talpon maradt.
    if ($team['hurt']) foreach ($team['units'] as $i => $u) if ($u['id'] > 0 && $result['deeds'][$i]['taken'] > 0 && !in_array($u['id'], $result['fallen'], true) && random_int(1, 100) <= $team['hurt']) {
        game_wound_soldier($pdo, $u['id'], false, $now);
        $wounded[] = ['name' => $u['name'], 'serious' => false];
    }
    if ($wounded) game_set_state($pdo, 'stat_wounded', (string) (game_state_int($pdo, 'stat_wounded') + count($wounded)));
    game_after_battle($pdo, array_filter(array_column($fighters, 'kills', 'id'), static fn (int $id): bool => $id > 0, ARRAY_FILTER_USE_KEY), $result['win'], $bruised, $now);
    game_set_state($pdo, 'stat_kills', (string) (game_state_int($pdo, 'stat_kills') + array_sum(array_column($fighters, 'kills'))));
    // A legyőzött állatok eltűnnek, a többi sebzetten marad az ösvényen.
    $state = [];
    foreach ($beasts as $k => $beast) {
        $left = $result['left'][$k];
        if ($left < 1) $pdo->prepare("UPDATE forest_encounters SET status='resolved',result='győzelem',life=0 WHERE id=?")->execute([$beast['id']]);
        else $pdo->prepare('UPDATE forest_encounters SET life=? WHERE id=?')->execute([$left / $beast['max'], $beast['id']]);
        $state[] = ['name' => $beast['name'], 'before' => $beast['hp'], 'left' => $left, 'max' => $beast['max']];
    }
    $report = ['style' => $style, 'win' => $result['win'], 'broke' => $result['broke'], 'beasts' => $state, 'enemies' => array_column($beasts, 'name'), 'rounds' => $result['rounds'], 'wounded' => $wounded, 'bruised' => $bruised, 'xp' => $pool, 'fighters' => $fighters, 'morale' => $morale, 'leveled' => $leveled, 'journey_over' => count($wounded) >= count($ids)];
    if ($wounded) game_log_event($pdo, $now, 'warning', ($result['win'] ? 'Győzelem ' . $where . ', de' : 'Harc ' . $where . ':') . ' kórházba került: ' . implode(', ', array_column($wounded, 'name')) . '.');
    return $report;
}
