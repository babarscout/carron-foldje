<?php
declare(strict_types=1);

// ================================================================
// CSATÁK ELŐKÉSZÍTÉSE ÉS LEZÁRÁSA
// Itt áll össze a két sereg, a harcmodor hatása, a kiírt esély, és itt kerül a mentésbe az eredmény.
// Magát a harcot (körök, szándékok, találat, vértek, állapothatások) a game-combat.php játssza le.
//  - Vereség, ha a szakasz fele elesett. Kinevezett vezetővel csak kétharmadnál bomlik fel a sor.
//  - Tapasztalat: a közös XP-ből mindenki annyit kap, amennyit harcolt (bevitt sebzés, elviselt sebzés fele, legyőzött ellenfelek).
//  - Az elesettek egy része kórházba kerül (GAME_WOUND_CHANCE); a harcmodor és a vezető utasítása ezt módosítja.
//  - Egy összecsapás legfeljebb GAME_CLASH_ROUNDS kör. Ha az ellenség kitart, sebzetten marad az ösvényen, és újra megtámadható.
// ================================================================
const GAME_BATTLE_TRIALS = 110;
/**
 * Harcmodorok az ösvényeken. Az Arcvonalat mindenki ismeri, a többit az alakulatvezetők tanulják meg
 * a Gyakorlótéren (GAME_STYLE_STEPS, game-styles.php). A tiers sorai fokozatonként
 * írják felül az alapértékeket; gain: amit a fokozat ad, szavakkal. guard: a közelharcosok távolsági védelme.
 * wound: ennyi százalékponttal változik, hogy egy elesett kórházba kerül-e. hurt: aki ütést kapott, de talpon maradt, ekkora eséllyel (%) könnyen megsebesül. melee, ranged: támadásszorzó; defense: a közelharcosok védelme; volleys: ennyivel több nyitó lövés;
 * front: az állatok csak az első sort érik el; charge: a lovasok ekkora erejű nyitó rohama; need: [épület, szint]; men: [milyen katona, hány] kell hozzá.
 */
const GAME_STYLES = [
    'acies' => ['name' => 'Acies', 'title' => 'Arcvonal', 'text' => 'Zárt sor, elöl a gyalogosok, mögöttük a lövészek. Eggyel több erőnléttel indul, így előbb jön a különleges képesség.', 'best' => 'Ha nem tudod, mire számíts, vagy hosszú harcra készülsz.', 'melee' => 1.0, 'ranged' => 1.0, 'defense' => 0, 'guard' => 0, 'volleys' => 0, 'front' => false, 'charge' => 0, 'big' => 1.0, 'wound' => 0, 'hurt' => 0, 'need' => null, 'men' => null, 'tiers' => []],
    'testudo' => ['name' => 'Testudo', 'title' => 'Pajzsfal', 'text' => 'Összezárt pajzsok: az első sort nehezebb megsebezni, és a lövészeket csak bekerítéssel érik el. Gyengébben üt, ezért lassabb a győzelem.', 'best' => 'Sok kicsi, gyors ellenfél és lövészek ellen. A zúzó fegyver megbontja: vaddisznó, buzogány.', 'melee' => 0.88, 'ranged' => 1.0, 'defense' => 4, 'guard' => 6, 'volleys' => 0, 'front' => true, 'charge' => 0, 'big' => 1.0, 'wound' => -8, 'hurt' => 0, 'need' => null, 'men' => ['melee', 2], 'tiers' => [
        1 => ['gain' => '+4 védelem, nyilak ellen +6; 8%-kal ritkább kórház; −12% támadás'],
        2 => ['defense' => 6, 'guard' => 9, 'wound' => -15, 'melee' => 0.91, 'gain' => '+6 védelem, nyilak ellen +9; 15%-kal ritkább kórház; −9% támadás'],
        3 => ['defense' => 8, 'guard' => 13, 'wound' => -22, 'melee' => 0.95, 'gain' => '+8 védelem, nyilak ellen +13; 22%-kal ritkább kórház; csak −5% támadás']]],
    'imber' => ['name' => 'Imber sagittarum', 'title' => 'Nyílzápor', 'text' => 'A lövészek eggyel többször lőnek, mielőtt az ellenség odaér. Az első sor ritkább, ezért sebezhetőbb.', 'best' => 'Lassú vagy lövések ellen gyenge ellenfélre, sok lövésszel. A gyors ellenség előbb odaér, mint a második lövés.', 'melee' => 0.94, 'ranged' => 1.05, 'defense' => -2, 'guard' => 0, 'volleys' => 1, 'front' => false, 'charge' => 0, 'big' => 1.0, 'wound' => 0, 'hurt' => 0, 'need' => null, 'men' => ['ranged', 2], 'tiers' => [
        1 => ['gain' => '+1 nyitó lövés, +5% lövés; az első sornak −2 védelem és −6% támadás'],
        2 => ['ranged' => 1.14, 'gain' => '+1 nyitó lövés, +14% lövés; az első sornak −2 védelem és −6% támadás'],
        3 => ['ranged' => 1.24, 'defense' => -1, 'gain' => '+1 nyitó lövés, +24% lövés; az első sornak csak −1 védelem és −6% támadás']]],
    'cuneus' => ['name' => 'Cuneus', 'title' => 'Roham', 'text' => 'Ék alakban, a vezető mögött törtök a legerősebb ellenfélre. Az is megsebesülhet, aki ütést kap, és talpon marad.', 'best' => 'Kevés, de nagy ellenfél ellen: ork, goblinkirály, vadkan. Ha feleannyian vannak, mint ti, vagy többen, bekerítik az éket.', 'melee' => 1.06, 'ranged' => 0.95, 'defense' => -2, 'guard' => -2, 'volleys' => 0, 'front' => false, 'charge' => 0, 'big' => 1.15, 'wound' => 0, 'hurt' => 16, 'need' => null, 'men' => ['melee', 3], 'tiers' => [
        1 => ['gain' => '+6% közelharci támadás, nagy ellenfél ellen további +15%; −2 védelem; 16% könnyű seb'],
        2 => ['melee' => 1.12, 'big' => 1.25, 'hurt' => 12, 'gain' => '+12% közelharci támadás, nagy ellenfél ellen további +25%; −2 védelem; 12% könnyű seb'],
        3 => ['melee' => 1.2, 'big' => 1.35, 'hurt' => 8, 'defense' => -1, 'guard' => -1, 'gain' => '+20% közelharci támadás, nagy ellenfél ellen további +35%; csak −1 védelem; 8% könnyű seb']]],
    'impetus' => ['name' => 'Impetus equitum', 'title' => 'Lovasroham', 'text' => 'Az equesek a közelharc előtt berontanak. Utána −2 védelemmel harcolnak, és az is megsebesülhet, aki ütést kap, de talpon marad.', 'best' => 'Nyílt terepen, lassú ellenfélre. A hegy járataiban nincs hely a lovaknak.', 'melee' => 1.0, 'ranged' => 1.0, 'defense' => 0, 'guard' => 0, 'volleys' => 0, 'front' => false, 'charge' => 1.4, 'big' => 1.0, 'wound' => 0, 'hurt' => 12, 'need' => ['training', 3], 'men' => ['mounted', 2], 'tiers' => [
        1 => ['gain' => 'minden eques egy 40%-kal erősebb nyitó csapása; 12% könnyű seb'],
        2 => ['charge' => 1.8, 'hurt' => 10, 'gain' => 'minden eques egy 80%-kal erősebb nyitó csapása; 10% könnyű seb'],
        3 => ['charge' => 2.3, 'hurt' => 6, 'gain' => 'minden eques egy 130%-kal erősebb nyitó csapása; 6% könnyű seb']]],
];
/** Ennél gyorsabb, illetve lassabb ellenség számít gyorsnak és lassúnak (átlagos gyorsaság). */
const GAME_FOE_PACE = ['fast' => 7.0, 'slow' => 4.5];
/** Nagy ellenfelek: ellenük az ék többet üt. */
const GAME_FOE_BIG = ['boar', 'orc', 'goblin_king'];
/** Ennyi ellenfél jut egy katonára, ha már bekerítik az éket. */
const GAME_FOE_CROWD = 0.5;
/** A támadás ekkora része mindig átüt a védelmen. */
const GAME_MIN_DAMAGE = 0.2;
/** Ennyivel több a pajzsos katona védelme a lövések ellen. */
const GAME_SHIELD_GUARD = 3;

/** Egy roham ennyi körig tart; utána a két fél szétválik. */
const GAME_CLASH_ROUNDS = 6;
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
const GAME_DANGER = ['forest' => [10.8, 12.4], 'mountain' => [27.0, 31.0]];
/** Egy állat életereje és támadása a fajtája átlagának ennyiszerese lehet [legkisebb, legnagyobb]. */
const GAME_BEAST_BUILD = [0.6, 1.5];
/** A hegyi szörnyek ennél nem lehetnek satnyábbak: így fajtánként is legalább 2,5-szer olyan erősek, mint az állatok. */
const GAME_MONSTER_BUILD = [0.77, 1.5];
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
    $named = game_named_wielders($pdo);
    $arts = game_soldier_arts($pdo);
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
                * (1 + ($s['trait'] === 'brave' ? 0.10 : 0) + GAME_MEDAL_ATTACK * count(array_filter(explode(',', $s['medals']))) + (isset($here[(int) $s['friend_id']]) ? GAME_FRIEND_ATTACK : 0) + (isset($named[(int) $s['id']]) ? GAME_NAMED['attack'] : 0)),
            'defense' => $stand + $g['defense'] + 0.3 * $con + $unit['defense'], 'guard' => $stand + $g['defense'] + $g['guard'] + 0.3 * $con + $unit['defense'],
            'speed' => $dex + ($s['trait'] === 'swift' ? 3 : 0) + $unit['speed'] + ($riding ? $saddle : 0) + $bonus['speed'],
            'crit' => game_soldier_crit($s, $g['crit'] + $bonus['crit']),
            // A lövészek a közelharcban is a saját lőfegyverükkel harcolnak: az íj szúr, a parittya zúz.
            'dmg' => $ranged ? ($s['class'] === 'Funditor' ? 'blunt' : 'pierce') : ($arts[(int) $s['id']]['dmg'] ?? 'pierce'), 'armor' => $arts[(int) $s['id']]['armor'] ?? 'cloth', 'init' => $ranged ? 0 : ($arts[(int) $s['id']]['init'] ?? 0),
        ];
    }
    return ['leader_id' => (int) ($leader['id'] ?? 0), 'read' => $leader ? min(GAME_READ['max'], GAME_READ['base'] + GAME_READ['mind'] * (int) $leader['intelligence']) : GAME_READ['alone'], 'tiers' => game_style_tiers($pdo, $leader ? (int) $leader['id'] : null),'units' => $units, 'power' => array_sum($powers) / max(1, count($powers)), 'wound' => GAME_WOUND_CHANCE + ($order['wound'] ?? 0) - $bonus['wound'], 'breaks' => min(0.95, ($leader ? GAME_LED_SQUAD_BREAKS_AT : GAME_SQUAD_BREAKS_AT) + $bonus['breaks'] / 100), 'level' => array_sum(array_column($rows, 'level')) / max(1, count($rows)), 'leader' => $leader['name'] ?? null];
}

/** Miért nem választható most ez a harcmodor? Üres szöveg: választható. */
function game_style_blocked(PDO $pdo, string $key, array $team, bool $mountain = false): string
{
    $style = GAME_STYLES[$key] ?? null;
    if (!$style) return 'Ismeretlen harcmodor.';
    if ($mountain && $key === 'impetus') return 'A hegy járataiban nincs hely a lovaknak.';
    if (($team['tiers'][$key] ?? 0) < 1) {
        return $team['leader'] === null ? 'Kinevezett alakulatvezető kell hozzá.' : $team['leader'] . ' még nem tanulta meg. A Gyakorlótéren begyakorolhatja.';
    }
    if ($style['need'] && game_building_level($pdo, $style['need'][0]) < $style['need'][1]) return 'A Gyakorlótér ' . $style['need'][1] . '. szintjén tanulható meg.';
    if (!$style['men']) return '';
    [$who, $n] = $style['men'];
    $have = count(array_filter($team['units'], static fn (array $u): bool => $who === 'mounted' ? $u['mounted'] : $u['ranged'] === ($who === 'ranged')));
    return $have >= $n ? '' : 'Legalább ' . $n . ' ' . ['melee' => 'közelharcos', 'ranged' => 'lövész', 'mounted' => 'eques'][$who] . ' kell hozzá.';
}

/** Mennyire illik a harcmodor ehhez az ellenséghez? score: 1 jó, −1 rossz, 0 semleges. @return array{score:int,text:string} */
function game_style_fit(string $key, array $team, array $foes): array
{
    if (!$foes || !$team['units']) return ['score' => 0, 'text' => ''];
    $pace = array_sum(array_column($foes, 'speed')) / count($foes);
    $all = max(1, array_sum(array_column($foes, 'max')));
    $share = static fn (callable $is): float => array_sum(array_map(static fn (array $u): int => $is($u) ? $u['max'] : 0, $foes)) / $all;
    $many = count($foes) >= count($team['units']) * GAME_FOE_CROWD;
    if ($key === 'testudo') return $share(static fn (array $u): bool => ($u['dmg'] ?? '') === 'blunt') >= 0.5 ? ['score' => -1, 'text' => 'Zúzó csapásokkal támadnak: a pajzsfal előnye felére csökken.'] : ($pace >= GAME_FOE_PACE['fast'] || $many ? ['score' => 1, 'text' => 'Gyorsak vagy sokan vannak: a fal még +3 védelmet ad, és nem üt gyengébben.'] : ['score' => 0, 'text' => '']);
    if ($key === 'imber' && $share(static fn (array $u): bool => $u['guard'] - $u['defense'] >= 4) >= 0.4) return ['score' => -1, 'text' => 'Pajzs mögé bújnak: a plusz nyitó lövés kárba vész.'];
    if ($key === 'imber') return $pace >= GAME_FOE_PACE['fast'] ? ['score' => -1, 'text' => 'Túl gyorsak: a plusz nyitó lövésre nem marad idő, és nehéz célozni.'] : ($pace <= GAME_FOE_PACE['slow'] || $share(static fn (array $u): bool => $u['defense'] - $u['guard'] >= 2) >= 0.5 ? ['score' => 1, 'text' => 'Jó célpontok: a lövészek még 10%-kal többet sebeznek.'] : ['score' => 0, 'text' => '']);
    if ($key === 'cuneus') return $many ? ['score' => -1, 'text' => 'Túl sokan vannak: az éket bekerítik, további −3 védelem, és elveszik a lendülete.'] : ($share(static fn (array $u): bool => !empty($u['big'])) >= 0.35 ? ['score' => 1, 'text' => 'Van köztük nagy ellenfél, az ék rá zúdul.'] : ['score' => 0, 'text' => '']);
    if ($key === 'impetus') return $pace >= GAME_FOE_PACE['fast'] ? ['score' => -1, 'text' => 'Kitérnek a lovak elől: a roham 25%-kal gyengébb.'] : ($pace <= GAME_FOE_PACE['slow'] ? ['score' => 1, 'text' => 'Lassúak, a roham telibe kapja őket: +20%.'] : ['score' => 0, 'text' => '']);
    return ['score' => 0, 'text' => ''];
}

/** A szakasz a választott harcmodorral, az ellenséghez mérve. */
function game_battle_style(array $team, string $key, array $foes = []): array
{
    $style = GAME_STYLES[$key] ?? GAME_STYLES['acies'];
    $style = ($style['tiers'][$team['tiers'][$key] ?? 1] ?? []) + $style;
    $fit = game_style_fit($key, $team, $foes)['score'];
    if ($key === 'testudo' && $fit > 0) { $style['defense'] += 3; $style['guard'] += 3; $style['melee'] = max(1.0, $style['melee']); }
    if ($key === 'imber') { if ($fit < 0) { $style['volleys'] = 0; $style['ranged'] = 1 + ($style['ranged'] - 1) / 2; } elseif ($fit > 0) $style['ranged'] *= 1.1; }
    if ($key === 'cuneus' && $fit < 0) { $style['defense'] -= 3; $style['guard'] -= 3; $style['melee'] = min(1.0, $style['melee']); }
    if ($key === 'impetus') $style['charge'] *= [-1 => 0.75, 0 => 1.0, 1 => 1.2][$fit];
    foreach ($team['units'] as &$u) {
        $u['attack'] *= $style[$u['ranged'] ? 'ranged' : 'melee'];
        if (!$u['ranged']) { $u['defense'] = max(0, $u['defense'] + $style['defense']); $u['guard'] = max(0, $u['guard'] + $style['guard']); if ($key === 'testudo') $u['wall'] = $style['defense']; }
        else $u['volleys'] += $style['volleys'];
        if ($style['charge'] && $u['mounted']) { $u['charge'] = $style['charge']; $u['defense'] = max(0, $u['defense'] - 2); $u['guard'] = max(0, $u['guard'] - 2); }
    }
    unset($u);
    $team['front'] = $style['front'];
    $team['big'] = $style['big'];
    $team['hurt'] = $style['hurt'];
    $team['style'] = $key;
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

/** Szörnyek a hegyi ösvényre: az út hosszához tartozó csapat. end: az út végét őrzők. @return list<string> a nevük */
function game_spawn_monsters(PDO $pdo, int $step, string $kind, float $force, bool $end, ?int $men = null): array
{
    $list = GAME_MOUNTAIN_ROUTES[$kind][$end ? 'guards' : 'pack'];
    if ($end && $kind === 'mid' && random_int(0, 1)) $list = ['goblin_guard', 'goblin_guard', 'goblin', 'goblin_thief'];
    $might = static function (array $pack): float {
        $life = array_sum(array_map(static fn (array $t): float => $t['hp'] * 10 / (10 - min(8, ($t['defense'] * 2 + $t['guard']) / 6)), $pack));
        // Ugyanaz a mérték, mint az állatoknál: azok csatabeli értéke az alapjuk GAME_BEAST_HP-szorosa és GAME_BEAST_ATTACK-szorosa.
        return $life / GAME_BEAST_HP * array_sum(array_column($pack, 'attack')) / GAME_BEAST_ATTACK / 100 * (1 + 1 / count($pack)) / 2;
    };
    // A szűk járatban nem mindenki harcol egyszerre: a tartalék csak részben számít, ezért a szörnyek is ehhez igazodnak.
    $men ??= count(game_mission_soldiers($pdo, 'forest_journey', '1'));
    $front = (int) (GAME_WIDTH['mountain'] * 1.5);
    $fight = (min($men, $front) + GAME_WIDTH['reserve'] * max(0, $men - $front)) / max(1, $men);
    $size = max(GAME_PACK_FOR['range'][0], min(GAME_PACK_FOR['range'][1], $men / GAME_PACK_FOR['men']));
    [$low, $high] = GAME_DANGER['mountain'];
    $target = random_int((int) ($low * 10), (int) ($high * 10)) / 10 * sqrt($force) * ($size * $fight) ** 2;
    $pack = [];
    for ($i = 0; $i < max(2, (int) round(GAME_MOUNTAIN_ROUTES[$kind]['count'][$end ? 1 : 0] * $size)); $i++) {
        // A király és az ork egyedül is sokat ér: belőlük csak egy jön, a helyüket goblinok veszik át.
        $key = $list[$i % count($list)];
        if ($i >= count($list) && in_array($key, ['goblin_king', 'orc'], true)) $key = 'goblin';
        $next = [...$pack, game_barbarian($key)];
        $pack = $next;
    }
    $build = max(GAME_MONSTER_BUILD[0], min(GAME_MONSTER_BUILD[1], sqrt($target / max(0.1, $might($pack)))));
    $add = $pdo->prepare('INSERT INTO forest_encounters(journey_step,animal_slug,animal_name,hp,attack,defense,ranged_defense,agility) VALUES(?,?,?,?,?,?,?,?)');
    foreach ($pack as $t) $add->execute([$step, $t['key'], $t['name'], max(1, (int) round($t['hp'] * $build)), max(1, (int) round($t['attack'] * $build)), (int) round($t['defense']), (int) round($t['guard']), (int) round($t['speed'])]);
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
        // A hegyi szörnyek értékei már a csatához vannak szabva, az állatoké a Fejlesztői fül alapértékei.
        $a['max'] = (int) round((int) $a['hp'] * (isset(GAME_BARBARIANS[$a['animal_slug']]) ? 1 : GAME_BEAST_HP) * $scale);
        $n = $seen[$a['animal_name']] = ($seen[$a['animal_name']] ?? 0) + 1;
        if ($packs[$a['animal_name']] > 1) $a['label'] = $a['animal_name'] . ' ' . $n;
    }
    unset($a);
    return array_map(static fn (array $a): array => [
        'id' => (int) $a['id'], 'name' => $a['label'] ?? $a['animal_name'], 'ranged' => false, 'hp' => max(1, (int) round($a['max'] * (float) $a['life'])), 'max' => $a['max'], 'slug' => $a['animal_slug'], 'big' => in_array($a['animal_slug'], GAME_FOE_BIG, true),
        'attack' => (int) $a['attack'] * (isset(GAME_BARBARIANS[$a['animal_slug']]) ? 1 : GAME_BEAST_ATTACK) * $scale, 'defense' => (float) $a['defense'], 'guard' => (float) $a['ranged_defense'], 'speed' => (int) $a['agility'], 'crit' => isset(GAME_BARBARIANS[$a['animal_slug']]) ? game_barbarian($a['animal_slug'])['crit'] : 8,
    ] + game_foe_arts($a['animal_slug']), $rows);
}
/** Hányan kaptak ütést úgy, hogy talpon maradtak? */
function game_bruised(array $team, array $result): int
{
    return count(array_filter($team['units'], static fn (array $u, int $i): bool => $result['deeds'][$i]['taken'] > 0 && !in_array($u['id'], $result['fallen'], true), ARRAY_FILTER_USE_BOTH));
}

/** Győzelmi esély és várható veszteség minden harcmodorral. A dobások a helyzetből következnek, így az esély nem ugrál frissítéskor. */
function game_battle_odds(PDO $pdo, array $ids, bool $mountain = false): array
{
    $team = game_battle_team($pdo, $ids);
    $beasts = game_battle_beasts($pdo, $team);
    // A szövetségesek az állatok ereje után állnak be: a jelenlétük könnyebbség, nem nehezítés.
    $own = $team;
    $team = game_trail_team($pdo, $team, $mountain);
    $field = $team['field'];
    $team = game_joint_team($pdo, $team);
    $all = max(1, array_sum(array_column($beasts, 'hp')));
    $styles = [];
    foreach (array_keys(GAME_STYLES) as $key) {
        $blocked = game_style_blocked($pdo, $key, $own, $mountain);
        $fit = game_style_fit($key, $team, $beasts);
        if ($blocked !== '') { $styles[$key] = ['blocked' => $blocked, 'fit' => $fit, 'tier' => $team['tiers'][$key] ?? 0]; continue; }
        $ready = game_battle_style($team, $key, $beasts);
        $dice = new Random\Randomizer(new Random\Engine\Mt19937(crc32(serialize([$ready, $beasts]))));
        $wins = $down = $left = $hurt = 0;
        for ($i = 0; $i < GAME_BATTLE_TRIALS; $i++) {
            $result = game_battle_play($ready, $beasts, $dice);
            $wins += (int) $result['win'];
            $down += count($result['fallen']);
            $hurt += count($result['fallen']) * ($result['broke'] ? 1 : $ready['wound'] / 100) + game_bruised($ready, $result) * $ready['hurt'] / 100;
            $left += array_sum($result['left']) / $all;
        }
        $styles[$key] = ['blocked' => '', 'fit' => $fit, 'tier' => $team['tiers'][$key], 'chance' => (int) max(1, min(99, round(100 * $wins / GAME_BATTLE_TRIALS))), 'expected_down' => round($down / GAME_BATTLE_TRIALS, 1), 'hurt' => (int) round(100 * $hurt / GAME_BATTLE_TRIALS / max(1, count($ready['units']))), 'expected_left' => (int) round(100 * $left / GAME_BATTLE_TRIALS)];
    }
    $line = static fn (array $u): array => ['id' => $u['id'], 'name' => $u['name'], 'hp' => $u['hp'], 'attack' => (int) round($u['attack']), 'defense' => (int) round($u['defense']), 'guard' => (int) round($u['guard']), 'crit' => round($u['crit'], 1), 'block' => round($u['block'] ?? 0, 1), 'ranged' => $u['ranged'], 'speed' => round($u['speed'], 1), 'max' => $u['max'] ?? $u['hp'], 'slug' => $u['slug'] ?? '', 'unit' => $u['unit'] ?? ''];
    return $styles['acies'] + [
        'styles' => $styles, 'field' => $field,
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

/** Megkezdi az összecsapást az ösvényen: a két sereg felállt, a nyitó lövések lezajlottak. */
function game_fight_open(PDO $pdo, array $ids, string $style, bool $mountain): array
{
    $team = game_battle_team($pdo, $ids);
    if (($blocked = game_style_blocked($pdo, $style, $team, $mountain)) !== '') throw new RuntimeException($blocked);
    $beasts = game_battle_beasts($pdo, $team);
    $team = game_battle_style(game_joint_team($pdo, game_trail_team($pdo, $team, $mountain)), $style, $beasts);
    return game_battle_open($team, $beasts, new Random\Randomizer(new Random\Engine\Secure()), true) + ['ids' => $ids, 'wound' => $team['wound'], 'hurt' => $team['hurt'], 'leader' => $team['leader'], 'leader_id' => $team['leader_id'], 'mountain' => $mountain];
}

/** A vezető fejezi be a csatát. */
function game_fight_finish(array &$f): void
{
    $dice = new Random\Randomizer(new Random\Engine\Secure());
    while (!game_battle_over($f)) game_battle_round($f, game_battle_auto($f, $dice), $dice, true);
}

/** Visszavonulás: az ellenség még egyszer odacsap a hátrálóknak, aztán szétválnak. */
function game_fight_retreat(array &$f): void
{
    $dice = new Random\Randomizer(new Random\Engine\Secure());
    $f['mods'] = [game_intent_mods('defend', 'quick', []), game_intent_mods('quick', 'defend', [])];
    foreach (array_keys($f['sides'][1]) as $k) if ($f['hp'][1][$k] > 0 && game_battle_in_line($f, 1, $k) && count($f['fallen']) < $f['limit']) game_battle_strike($f, 1, $k, 0.7, $dice, true);
    game_battle_close($f, 'Visszavonulás', true);
}

/** A csata lezárása: tapasztalat, sebesültek, csatajelentés. */
function game_fight_settle(PDO $pdo, array $f, string $now): array
{
    $result = game_battle_result($f);
    $beasts = $f['sides'][1];
    $ids = $f['ids'];
    $style = $f['style'];
    $where = $f['mountain'] ? 'a hegyen' : 'az erdőben';
    $team = ['units' => $f['sides'][0], 'wound' => $f['wound'], 'hurt' => $f['hurt']];
    if ($result['win'] && $style !== 'acies' && $f['leader_id']) $pdo->prepare('UPDATE leader_styles SET wins=wins+1 WHERE soldier_id=? AND style=?')->execute([$f['leader_id'], $style]);
    // Az állatok XP-je az elvett életerővel arányosan jár, így több rohamban is ugyanannyi jön össze.
    $worth = $pdo->query("SELECT e.id,COALESCE(t.experience,0) xp,e.animal_slug FROM forest_encounters e LEFT JOIN animal_types t ON t.slug=e.animal_slug WHERE e.status='active'")->fetchAll(PDO::FETCH_ASSOC);
    $worth = array_map(static fn (array $r): int => (int) (GAME_BARBARIANS[$r['animal_slug']]['xp'] ?? $r['xp']), array_column($worth, null, 'id'));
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
    $army = game_add_army_xp($pdo, GAME_ARMY_XP[$result['win'] ? ($f['mountain'] ? 'mountain' : 'forest') : 'loss']);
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
        if ($left < 1) {
            $pdo->prepare("UPDATE forest_encounters SET status='resolved',result='győzelem',life=0 WHERE id=?")->execute([$beast['id']]);
            $slug = $pdo->query('SELECT animal_slug FROM forest_encounters WHERE id=' . (int) $beast['id'])->fetchColumn();
            if (in_array($slug, ['wolf', 'boar'], true)) game_count($pdo, 'stat_' . $slug);
        }
        else $pdo->prepare('UPDATE forest_encounters SET life=? WHERE id=?')->execute([$left / $beast['max'], $beast['id']]);
        $state[] = ['name' => $beast['name'], 'before' => $beast['hp'], 'left' => $left, 'max' => $beast['max']];
    }
    $report = ['style' => $style, 'win' => $result['win'], 'broke' => $result['broke'], 'mountain' => $f['mountain'], 'beasts' => $state, 'enemies' => array_column($beasts, 'name'), 'rounds' => $result['rounds'], 'wounded' => $wounded, 'bruised' => $bruised, 'xp' => $pool, 'fighters' => $fighters, 'army' => $army, 'morale' => $morale, 'leveled' => $leveled, 'journey_over' => count($wounded) >= count($ids)];
    if ($wounded) game_log_event($pdo, $now, 'warning', ($result['win'] ? 'Győzelem ' . $where . ', de' : 'Harc ' . $where . ':') . ' kórházba került: ' . implode(', ', array_column($wounded, 'name')) . '.');
    return $report;
}
