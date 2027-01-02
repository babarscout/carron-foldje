<?php
declare(strict_types=1);

// ================================================================
// JÁTÉKSZABÁLYOK ÉS EGYENSÚLY
// Az árak, jutalmak, menetidők és harci képletek egyetlen helyen. A böngésző
// is ezeket kapja meg (game_rules_for_client), így a képernyőn mindig az a szám
// látszik, amivel a szerver számol. Egyensúlyozáshoz elég ezt a fájlt átírni.
// ================================================================

// ---------------------------------------------------------------- Pénz
// Minden ár, jutalom és készlet ezüstben értendő; a game_state „gold” sora és a táblák gold oszlopai is.
// A képernyőn a száz ezüst egy arany. Aki új árat ír ide, ezüstben adja meg.
const GAME_SILVER_PER_GOLD = 100;

/** Összeg szavakkal: 230 → „2 arany 30 ezüst”. */
function game_money(int $silver): string
{
    $gold = intdiv(abs($silver), GAME_SILVER_PER_GOLD);
    $rest = abs($silver) % GAME_SILVER_PER_GOLD;
    return ($silver < 0 ? '−' : '') . implode(' ', array_filter([$gold ? $gold . ' arany' : '', $rest || !$gold ? $rest . ' ezüst' : '']));
}

/** Provinciák: menetidő napokban, napi bevétel katonánként ezüstben, és a szakasz kötelező használati tárgyai (tárgy => darab). */
const GAME_PROVINCES = [
    'Germania Superior' => ['open' => true, 'map' => 'Germania Superior', 'days' => 2, 'pay' => 5, 'needs' => ['backpack' => 1, 'rope' => 1, 'brushwood' => 2], 'text' => 'A Rajna felső folyása. A chattusok tavasszal betörtek, a határ mentén minden őrszem számít.'],
    'Hispania' => ['open' => true, 'map' => 'Hispania Tarraconensis', 'days' => 3, 'pay' => 6, 'needs' => ['backpack' => 2, 'rope' => 2, 'brushwood' => 2], 'text' => 'A Pireneusokon túl. Az ezüst- és aranybányák útjait kell őrizni.'],
    'Britannia' => ['open' => false, 'map' => 'Britannia', 'days' => 3, 'pay' => 8, 'needs' => ['backpack' => 2, 'rope' => 2, 'brushwood' => 3], 'text' => 'Hét éve új provincia. A hegyekben a silurok még harcolnak.'],
    'Raetia' => ['open' => false, 'map' => 'Raetia', 'days' => 3, 'pay' => 6, 'needs' => ['backpack' => 2, 'rope' => 3, 'brushwood' => 2], 'text' => 'Az Alpok hágói és a Duna forrásvidéke.'],
    'Pannonia' => ['open' => false, 'map' => 'Pannonia Superior', 'days' => 4, 'pay' => 6, 'needs' => ['backpack' => 2, 'rope' => 1, 'brushwood' => 3]],
    'Dalmatia' => ['open' => false, 'map' => 'Dalmatia', 'days' => 4, 'pay' => 7, 'needs' => ['backpack' => 2, 'rope' => 2, 'brushwood' => 2, 'wheel' => 1]],
    'Italia' => ['open' => false, 'map' => 'Italia', 'days' => 4, 'pay' => 7, 'needs' => ['backpack' => 2, 'rope' => 2, 'brushwood' => 2]],
    'Moesia' => ['open' => false, 'map' => 'Moesia Superior', 'days' => 5, 'pay' => 8, 'needs' => ['backpack' => 3, 'rope' => 2, 'brushwood' => 2, 'cart' => 1]],
    'Africa' => ['open' => false, 'map' => 'Africa Proconsularis', 'days' => 6, 'pay' => 10, 'needs' => ['backpack' => 3, 'rope' => 2, 'cart' => 1], 'text' => 'Róma éléskamrája a tenger túlpartján. A gabonahajókat a sivatagi törzsektől is óvni kell.'],
    'Syria' => ['open' => false, 'map' => 'Syria', 'days' => 8, 'pay' => 12, 'needs' => ['backpack' => 4, 'rope' => 2, 'cart' => 1], 'text' => 'A birodalom keleti kapuja, a parthusok szomszédságában.'],
];
const GAME_PROVINCE_DEFAULT = ['days' => 3, 'pay' => 6, 'needs' => ['backpack' => 1, 'rope' => 1, 'brushwood' => 2]];
/** Az egyedül induló katona bárhová ennyivel mehet, így egy fegyver is marad nála. */
const GAME_SINGLE_NEEDS = ['backpack' => 1, 'brushwood' => 1];
/** Ennyi szolgálati nap után a hadjárati jutalom már nem nő tovább. */
const GAME_CAMPAIGN_MAX_SERVICE = 5;
const GAME_CAMPAIGN_XP_PER_DAY = 2;

/** Fejlődés: az n. szintről a következőhöz n × ennyi XP kell. Nagyobb szám = lassabb fejlődés. */
const GAME_SOLDIER_XP_STEP = 60;
const GAME_COMMANDER_XP_STEP = 60;
const GAME_EXPLORE_XP = 2;
/** A parancsnok XP-je: csatagyőzelem, küldetés (alapérték), vezetett hadjárat szolgálati naponként, felderített hexa, befejezett gyakorlat. Az ösvényeké: GAME_ROUTES. */
const GAME_COMMANDER_XP = ['battle' => 1, 'quest' => 2, 'campaign_day' => 1, 'explore' => 1, 'drill' => 1];
/** Minden, a hadjárattal tartó ló ennyivel növeli a bevételt. */
const GAME_CAMPAIGN_HORSE_BONUS = 0.10;

/** Piac: tárgyazonosító => [vételár, eladási ár] ezüstben. 0 = nem vehető meg, illetve nem adható el. Csak áru van itt: fegyver, vért és más felszerelés nem adható-vehető. Az ellátmány a vándorkereskedőé (GAME_MERCHANT_GOODS). */
const GAME_PRICES = [
    'log' => [35, 5], 'brushwood' => [12, 1], 'rope' => [45, 5], 'backpack' => [70, 10], 'wheel' => [105, 15], 'cart' => [400, 60], 'iron_ore' => [70, 10], 'coal' => [35, 5],
];
/** Íjat csak ez a csapatnem viselhet. */
const GAME_BOW_CLASS = 'Sagittarius';
/** Ezt a fegyvert lövész is viselheti; minden más fegyver csak közelharci katonáé. */
const GAME_ANY_ROLE_WEAPONS = ['dagger'];

/** Használati tárgyak, amelyek az erdei úton segítenek, ha a szakasz egyik katonájánál ott vannak. */
const GAME_PERKS = ['backpack' => 'A szakasz eggyel több tárgyat hoz haza minden leletből, favágásból és felderítésből', 'rope' => 'Erdei úton ingyenes a kitérés'];

/** Gyakorlatok: név, attribútum, alapköltség CSP-ben, szükséges harci szerep (null = bárki). */
const GAME_DRILLS = [
    'melee' => ['name' => 'Közelharci gyakorlat', 'stat' => 'strength', 'cost' => 2, 'role' => 'melee'],
    'archery' => ['name' => 'Íjászat', 'stat' => 'dexterity', 'cost' => 2, 'role' => 'ranged'],
    'running' => ['name' => 'Futás és állóképesség', 'stat' => 'constitution', 'cost' => 2, 'role' => null],
    'tactics' => ['name' => 'Harci taktika', 'stat' => 'intelligence', 'cost' => 3, 'role' => null],
];
const GAME_STAT_NAMES = ['strength' => 'Erő', 'dexterity' => 'Ügyesség', 'constitution' => 'Alkat', 'intelligence' => 'Intelligencia'];
const GAME_STAT_MAX = 100;
/** Ennyi támadást ad egy pont a fő attribútumból (közelharcos: erő, lövész: ügyesség), a másikból és az intelligenciából. */
const GAME_ATTACK = ['main' => 1.0, 'other' => 0.1, 'mind' => 0.2];

/** Épületfejlesztés szintenkénti költsége. */
const GAME_BUILDING_COSTS = ['barracks' => ['log' => 5, 'csp' => 5], 'training' => ['log' => 4, 'csp' => 5], 'warehouse' => ['log' => 3, 'csp' => 4], 'stable' => ['log' => 4, 'csp' => 5], 'smithy' => ['log' => 3, 'csp' => 4], 'hospital' => ['log' => 2, 'csp' => 3], 'research' => ['log' => 3, 'csp' => 4]];

const GAME_ENVOY_CSP = 2;
const GAME_CSP_PER_DAY = 30;
const GAME_CSP_MAX = 120;
/** Heti zsold katonánként, ezüstben. */
const GAME_WAGE_PER_SOLDIER = 8;
const GAME_PAYDAY_EVERY = 7;
const GAME_CAMPFIRE_BRUSHWOOD = 10;
/** A morál ritka kincs: teljes zsoldnap és hetente egy tábortűz adja, csata és hadjárat nem. */
const GAME_CAMPFIRE_MORALE = 2;
const GAME_CAMPFIRE_EVERY = 7;
const GAME_PAYDAY_MORALE = 3;
const GAME_DEFEAT_MORALE = -5;
const GAME_HORSE_MIN_CONDITION = 30;
/** Erdei és hegyi úton egy állomás leletének esélye százalékban: gyalog, az első lóval, minden további lóval, legfeljebb. */
const GAME_FIND_CHANCE = ['foot' => 45, 'first' => 15, 'more' => 5, 'max' => 75];

// ---------------------------------------------------------------- Alapműveletek

function game_set_state(PDO $pdo, string $key, string $value): void
{
    $pdo->prepare('INSERT INTO game_state(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v')->execute([$key, $value]);
}

function game_state_int(PDO $pdo, string $key, int $default = 0): int
{
    $q = $pdo->prepare('SELECT v FROM game_state WHERE k=?');
    $q->execute([$key]);
    $value = $q->fetchColumn();
    return $value === false ? $default : (int) $value;
}

/** Eggyel növel egy számlálót (stat_...). */
function game_count(PDO $pdo, string $key, int $by = 1): void
{
    game_set_state($pdo, $key, (string) (game_state_int($pdo, $key) + $by));
}

/** Levonás egyetlen utasítással, így két egyszerre érkező kérés sem költheti el kétszer ugyanazt. */
function game_spend(PDO $pdo, string $key, int $amount, string $error, string $why = ''): void
{
    if (game_free_work()) return;
    $q = $pdo->prepare('UPDATE game_state SET v=CAST(v AS INTEGER)-? WHERE k=? AND CAST(v AS INTEGER)>=?');
    $q->execute([$amount, $key, $amount]);
    if ($q->rowCount() !== 1) throw new RuntimeException($error);
    if ($key === 'gold') game_note_flow($pdo, 'gold', -$amount, $why);
}

/** Fizetés ezüstben; ha kevés a pénz, az üzenet megmondja, mennyi kell. why: ez áll a napi összefoglalóban. */
function game_pay(PDO $pdo, int $silver, string $why): void
{
    game_spend($pdo, 'gold', $silver, 'Nincs elég pénzed: ' . game_money($silver) . ' kell.', $why);
}

/** Bevétel vagy veszteség ezüstben. why: ez áll a napi összefoglalóban. */
function game_add_gold(PDO $pdo, int $amount, string $why): void
{
    $had = game_state_int($pdo, 'gold');
    $now = max(0, $had + $amount);
    game_set_state($pdo, 'gold', (string) $now);
    game_note_flow($pdo, 'gold', $now - $had, $why);
}

/** Feljegyzi, miért változott a pénz (gold) vagy az ellátmány (supplies). A napi összefoglaló okonként összeadva mutatja, és utána tiszta lappal indul. */
function game_note_flow(PDO $pdo, string $what, int $n, string $why): void
{
    if (!$n || $why === '') return;
    $flow = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='flow'")->fetchColumn(), true) ?: [];
    $flow[$what][$why] = ($flow[$what][$why] ?? 0) + $n;
    game_set_state($pdo, 'flow', json_encode($flow, JSON_UNESCAPED_UNICODE));
}

/** Napló: az idő múlásával történt események, hogy visszatéréskor lásd, mi történt. */
function game_log_event(PDO $pdo, string $at, string $kind, string $message): void
{
    $pdo->prepare('INSERT INTO game_events(at,kind,message) VALUES(?,?,?)')->execute([$at, $kind, $message]);
    $pdo->exec('DELETE FROM game_events WHERE id<=(SELECT MAX(id) FROM game_events)-60');
}

function game_capacity(PDO $pdo, string $building): int
{
    if ($building === 'hospital') return GAME_HOSPITAL_BEDS[game_building_level($pdo, 'hospital')] ?? max(GAME_HOSPITAL_BEDS);
    // Lovász nélkül hiába van több hely az istállóban.
    if ($building === 'stable') return min(game_building_places($pdo, 'stable'), game_horse_care($pdo));
    return game_building_places($pdo, $building);
}

/** Az épület helyei a szintje szerint. */
function game_building_places(PDO $pdo, string $building): int
{
    $q = $pdo->prepare('SELECT CASE WHEN level>0 THEN base_capacity+(level-1)*capacity_per_level ELSE 0 END FROM game_buildings WHERE building_key=?');
    $q->execute([$building]);
    return (int) $q->fetchColumn() + ($building === 'warehouse' && game_building_level($pdo, 'warehouse') >= 6 ? GAME_STORE['shelves'] : 0) + ($building === 'warehouse' ? game_bonus($pdo, 'store') + game_rack_space($pdo) : 0);
}

/** Tárgy a raktárba, legfeljebb a szabad helyig. A ténylegesen berakott darabszámot adja vissza. */
function game_store_item(PDO $pdo, string $slug, int $qty): int
{
    $free = game_capacity($pdo, 'warehouse') - (int) $pdo->query('SELECT COALESCE(SUM(qty),0) FROM items')->fetchColumn();
    $qty = max(0, min($qty, $free));
    if ($qty > 0) $pdo->prepare('UPDATE items SET qty=qty+? WHERE slug=?')->execute([$qty, $slug]);
    return $qty;
}

function game_change_relation(PDO $pdo, int $relationId, int $delta): void
{
    $pdo->prepare('UPDATE diplomacy_relations SET score=MAX(-100,MIN(100,score+?)) WHERE id=?')->execute([$delta, $relationId]);
}

/** @param int[] $soldierIds */
function game_change_morale(PDO $pdo, array $soldierIds, int $delta): void
{
    // A hűséges katona feleannyi morált veszít.
    $q = $pdo->prepare("UPDATE soldiers SET morale=MAX(0,MIN(100,morale+CASE WHEN trait='loyal' THEN ? ELSE ? END)) WHERE id=?");
    foreach ($soldierIds as $id) $q->execute([$delta < 0 ? intdiv($delta, 2) : $delta, $delta, (int) $id]);
}

// ---------------------------------------------------------------- Tapasztalat

/** Szintlépés: az n. szinthez n × $perLevel XP kell; minden szint egy elosztható pontot ad. */
function game_level_up(int $level, int $xp, int $perLevel): array
{
    $gained = 0;
    while ($xp >= $level * $perLevel) {
        $xp -= $level * $perLevel;
        $level++;
        $gained++;
    }
    return [$level, $xp, $gained];
}

/** @param int[] $soldierIds @return int a szintet lépett katonák száma */
function game_award_xp(PDO $pdo, array $soldierIds, int $xp): int
{
    $read = $pdo->prepare('SELECT s.level,s.experience,s.leader,s.trait,l.focus FROM soldiers s LEFT JOIN squad_leaders l ON l.squad=s.squad WHERE s.id=?');
    $write = $pdo->prepare('UPDATE soldiers SET level=?,experience=?,unspent_points=unspent_points+? WHERE id=?');
    $leveled = 0;
    $example = game_bonus($pdo, 'xp');
    foreach ($soldierIds as $id) {
        $read->execute([(int) $id]);
        $row = $read->fetch(PDO::FETCH_ASSOC);
        if (!$row) continue;
        // Tanulékony katona +20%; vezetett alakulatban az alapbónusz és a vezető utasítása is számít.
        $more = $example + ($row['trait'] === 'learner' ? 20 : 0) + ($row['focus'] === null ? 0 : GAME_LEADER_XP + (GAME_LEADER_ORDERS[$row['focus']]['xp'] ?? 0));
        [$level, $rest, $gained] = game_level_up((int) $row['level'], (int) $row['experience'] + $xp + ($more ? intdiv($xp * $more + random_int(0, 99), 100) : 0), GAME_SOLDIER_XP_STEP);
        // A kiképzett vezető jobban fejleszthető: szintenként több pontot kap.
        $write->execute([$level, $rest, $gained * ((int) $row['leader'] ? GAME_LEADER_POINTS : 1), (int) $id]);
        if ($gained > 0) $leveled++;
    }
    return $leveled;
}

function game_award_commander_xp(PDO $pdo, int $xp): void
{
    $row = $pdo->query('SELECT level,experience FROM commander WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    $xp = game_chance_round($xp * (1 + game_bonus($pdo, 'learn') / 100));
    $level = (int) $row['level'];
    $rest = (int) $row['experience'] + $xp;
    $gained = 0;
    while ($rest >= game_commander_need($level)) {
        $rest -= game_commander_need($level++);
        $gained++;
    }
    $pdo->prepare('UPDATE commander SET level=?,experience=?,unspent_points=unspent_points+? WHERE id=1')->execute([$level, $rest, $gained]);
}

// ---------------------------------------------------------------- Felszerelés és harcérték

/** Akinél nincs semmilyen felszerelés. */
const GAME_NO_GEAR = ['strength' => 0, 'defense' => 0, 'speed' => 0, 'hp' => 0, 'crit' => 0, 'block' => 0, 'guard' => 0];

/**
 * A tárgyak bónuszai: game_item_stats (game-items.php).
 * @return array<int,array{strength:float,defense:float,speed:float,hp:float,crit:float,block:float,type:string}> tárgyazonosító szerint
 */
function game_item_bonuses(PDO $pdo): array
{
    $result = [];
    foreach ($pdo->query('SELECT id,slug,category FROM items')->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $result[(int) $item['id']] = game_item_stats($item['slug']) + ['type' => ['weapon' => 'fegyver', 'bow' => 'íj', 'armor' => 'vért', 'boots' => 'cipő', 'helmet' => 'sisak', 'shield' => 'pajzs', 'ring' => 'gyűrű'][$item['category']] ?? 'tárgy'];
    }
    return $result;
}

/** A parancsnok felszerelési helyei, ahová a tárgy való. */
function game_item_slots(string $category, string $slug): array
{
    $category = strtolower($category);
    if ($slot = ['weapon' => 'main_hand', 'bow' => 'main_hand', 'armor' => 'body', 'boots' => 'feet', 'helmet' => 'head', 'shield' => 'off_hand', 'ring' => 'ring'][$category] ?? null) return [$slot];
    $has = static fn (string ...$words): bool => (bool) array_filter($words, static fn (string $w): bool => str_contains($category, $w) || str_contains($slug, $w));
    if (in_array($slug, ['log', 'brushwood', 'supplies', 'wheel', 'cart', 'iron_ore', 'coal', 'gem', 'ruby'], true)) return []; // a nyersanyag nem felszerelés
    $slots = [];
    if ($has('head', 'helmet', 'sisak')) $slots[] = 'head';
    if ($has('weapon')) $slots[] = 'main_hand';
    if ($has('shield', 'pajzs')) $slots[] = 'off_hand';
    if ($has('armor', 'leather')) $slots[] = 'body';
    if ($has('boot')) $slots[] = 'feet';
    if ($category === 'ring' || $slug === 'ring') $slots[] = 'ring';
    return $slots ?: ['accessory'];
}

/** Adható-e katonának: fegyver, íj, vért, cipő, sisak, pajzs vagy a málhába való holmi. */
function game_soldier_can_carry(array $item): bool
{
    return in_array($item['category'], ['weapon', 'bow', 'armor', 'boots', 'helmet', 'shield'], true) || isset(GAME_PACK_ITEMS[$item['slug']]);
}

/** Van-e ilyen tárgy a megadott katonák valamelyikénél? */
function game_squad_has(PDO $pdo, array $soldierIds, string $slug): bool
{
    if (!$soldierIds) return false;
    $in = implode(',', array_map('intval', $soldierIds));
    $q = $pdo->prepare("SELECT 1 FROM soldier_gear sg JOIN items i ON i.id=sg.item_id WHERE i.slug=? AND sg.soldier_id IN ($in) LIMIT 1");
    $q->execute([$slug]);
    return (bool) $q->fetchColumn();
}

/** Morálszorzó: 0 → ×0,75; 50 → ×1; 100 → ×1,25. */
function game_morale_factor(int $morale): float
{
    return 0.75 + max(0, min(100, $morale)) / 200;
}

/** Támadó érték az attribútumokból: a lövészé szinte csak az ügyességtől, a közelharcosé az erőtől függ. */
function game_attack(float $strength, float $dexterity, float $intelligence, bool $ranged): float
{
    [$main, $other] = $ranged ? [$dexterity, $strength] : [$strength, $dexterity];
    return 4 + GAME_ATTACK['main'] * $main + GAME_ATTACK['other'] * $other + GAME_ATTACK['mind'] * $intelligence;
}

/** Küldhető-e már hadjárat ebbe a provinciába? A később nyíló provinciák neve a provinces_open állapotba kerül. */
function game_province_open(PDO $pdo, string $name): bool
{
    $later = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='provinces_open'")->fetchColumn(), true) ?: [];
    return (GAME_PROVINCES[$name]['open'] ?? false) || in_array($name, $later, true);
}

/**
 * Egy katona harcértéke. A közelharcosnál az erő, a lövésznél az ügyesség számít a legtöbbet; a csapatnem és a saját ló is benne van.
 * @param array<string,mixed> $soldier @param array<string,float> $gear
 */
function game_soldier_power(array $soldier, array $gear, bool $mounted = false): int
{
    $ranged = $soldier['combat_role'] === 'ranged';
    $strength = (int) $soldier['strength'] + $gear['strength'];
    // A ló attribútumot ad; a kimerült ló gazdája gyalog, az eques is csak pedesként harcol.
    $unit = game_unit($soldier['class'] === 'Eques' && !$mounted ? 'Pedes' : (string) ($soldier['class'] ?? ''));
    $dexterity = (int) $soldier['dexterity'] + $gear['speed'] + ($mounted ? GAME_MOUNTED['dexterity'] : 0);
    $base = 5 + $strength * ($ranged ? 0.5 : 2.5) + $dexterity * ($ranged ? 2.5 : 0.5) + (int) $soldier['constitution'] + ($mounted ? GAME_MOUNTED['constitution'] : 0) + (int) $soldier['intelligence'] + $gear['defense'] * 2 + $gear['hp'] * 0.5 + $gear['crit'] * 0.2 + $gear['block'] * 0.4 + $unit['defense'] * 2 + intdiv($unit['hp'], 2);
    return (int) round(max(1, $base) * max(1, $unit['attack']) * game_morale_factor((int) $soldier['morale']));
}

/** @return array<int,array<string,float>> katonánként a viselt tárgyak összes bónusza (GAME_NO_GEAR kulcsai) */
function game_soldier_gear_totals(PDO $pdo): array
{
    $bonuses = game_item_bonuses($pdo);
    $gear = [];
    foreach ($pdo->query('SELECT soldier_id,item_id FROM soldier_gear')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $bonus = $bonuses[(int) $row['item_id']] ?? null;
        $sum = $gear[(int) $row['soldier_id']] ?? GAME_NO_GEAR;
        foreach (array_keys(GAME_ITEM_STATS) as $k) $sum[$k] = round($sum[$k] + ($bonus[$k] ?? 0), 2);
        // A pajzs a nyilak ellen még többet ér, mint a kard ellen.
        if (($bonus['type'] ?? '') === 'pajzs') $sum['guard'] += GAME_SHIELD_GUARD;
        $gear[(int) $row['soldier_id']] = $sum;
    }
    return $gear;
}

/** @return array<int,int> katonaazonosító => harcérték */
function game_all_powers(PDO $pdo): array
{
    $gear = game_soldier_gear_totals($pdo);
    $powers = [];
    $mounts = game_mounts($pdo);
    foreach ($pdo->query('SELECT * FROM soldiers')->fetchAll(PDO::FETCH_ASSOC) as $soldier) {
        $powers[(int) $soldier['id']] = game_soldier_power($soldier, $gear[(int) $soldier['id']] ?? GAME_NO_GEAR, $mounts[(int) $soldier['id']]['fit'] ?? false);
    }
    return $powers;
}

/** A parancsnok attribútumai a viselt tárgyakkal és relikviákkal együtt, és amit ezek érnek. */
function game_commander_totals(PDO $pdo): array
{
    $c = $pdo->query('SELECT strength,dexterity,constitution,intelligence FROM commander WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    $total = array_map('intval', $c);
    $bonuses = game_item_bonuses($pdo);
    foreach ($pdo->query('SELECT item_id FROM commander_equipment')->fetchAll(PDO::FETCH_COLUMN) as $itemId) {
        $b = $bonuses[(int) $itemId] ?? ['strength' => 0, 'defense' => 0, 'speed' => 0];
        $total['strength'] += $b['strength'];
        $total['constitution'] += $b['defense'];
        $total['dexterity'] += $b['speed'];
    }
    foreach ($pdo->query('SELECT strength,defense FROM commander_relics')->fetchAll(PDO::FETCH_ASSOC) as $relic) {
        $total['strength'] += (int) $relic['strength'];
        $total['constitution'] += (int) $relic['defense'];
    }
    $relics = game_relic_effects($pdo);
    foreach (['strength', 'dexterity', 'intelligence'] as $k) $total[$k] += $relics[$k];
    $total = array_map(static fn (float $v): float => round($v, 1), $total);
    return $total + [
        'loot_bonus' => 0.10 + min(0.25, $total['strength'] * 0.005) + $relics['loot'] / 100,
        'battle_bonus' => min(0.25, $total['dexterity'] * 0.005) + $relics['battle'] / 100,
        'xp_bonus' => min(1.0, $total['constitution'] * 0.01),
        'envoy_bonus' => round(max(0, min(100, $total['intelligence'])) / 10, 1),
    ];
}

// ---------------------------------------------------------------- Térkép és hadjárat

function game_hex_distance(int $q1, int $r1, int $q2, int $r2): int
{
    return max(abs($q1 - $q2), abs($r1 - $r2), abs(($q1 + $r1) - ($q2 + $r2)));
}

/** A felderítés menetideje egy irányba: a közeli mezők 12 óra, távolabb hexánként +1 óra. */
function game_explore_hours(int $distance): int
{
    return 12 + max(0, $distance - 3);
}

/** Teljes szolgálati napok a célállomáson, a jutalmazott legfeljebb 5 napig. */
function game_service_days(?string $arrivalAt, string $until): int
{
    if (!$arrivalAt) return 0;
    $seconds = strtotime($until . ' UTC') - strtotime($arrivalAt . ' UTC');
    return max(0, min(GAME_CAMPAIGN_MAX_SERVICE, intdiv($seconds, 86400)));
}

/** @return array{gold:int,xp:int} a hadjárat teljes jutalma; az XP katonánként értendő */
function game_campaign_reward(PDO $pdo, string $province, int $soldiers, int $serviceDays, int $horses, bool $commander, int $allies = 0): array
{
    $pay = (GAME_PROVINCES[$province] ?? GAME_PROVINCE_DEFAULT)['pay'];
    $lead = $commander ? game_commander_totals($pdo) : ['loot_bonus' => 0, 'xp_bonus' => 0];
    return [
        // Annyi ló számít, ahány málhás ló elférne az egységgel, akkor is, ha mindenki lovon ül. A szövetségesek keresetéből csak egy rész a tiétek.
        'gold' => (int) floor(($soldiers + $allies * GAME_JOINT['ours']) * $pay * $serviceDays * (1 + game_bonus($pdo, 'loot') / 100 + min($horses, game_horse_limit($soldiers)) * GAME_CAMPAIGN_HORSE_BONUS + $lead['loot_bonus'] + game_rank($pdo)['loot']) + 0.0001),
        'xp' => (int) floor(GAME_CAMPAIGN_XP_PER_DAY * $serviceDays * (1 + $lead['xp_bonus']) + 0.0001),
    ];
}

/** Egy gyakorlat ára: 10 attribútumpontonként eggyel drágább. A kiképzett vezető és a Gyakorlótér 4. szintje egyet-egyet elenged. */
function game_drill_cost(string $drill, int $currentValue, int $less = 0): int
{
    return max(1, GAME_DRILLS[$drill]['cost'] + intdiv(max(0, $currentValue), 10) - $less);
}

/** Lelet esélye állomásonként, a szakasszal tartó lovak száma szerint. */
function game_find_chance(int $horses): int
{
    return min(GAME_FIND_CHANCE['max'], GAME_FIND_CHANCE['foot'] + ($horses ? GAME_FIND_CHANCE['first'] + ($horses - 1) * GAME_FIND_CHANCE['more'] : 0));
}

function game_rules_for_client(): array
{
    return [
        'army' => ['xp' => GAME_ARMY_XP, 'talent' => GAME_TALENT_ARMY, 'tech' => GAME_TECH_ARMY, 'dig' => GAME_DIG, 'design' => GAME_DESIGN, 'shapes' => GAME_SHAPES, 'supply' => GAME_SUPPLY_LINE, 'width' => GAME_WIDTH],
        'doctrines' => GAME_DOCTRINES, 'focuses' => GAME_FOCUSES, 'decrees' => GAME_DECREES, 'decreeSlots' => GAME_DECREE_SLOTS, 'spy' => GAME_SPY,
        'camp' => ['fame' => GAME_FAME['camp']] + GAME_CAMP, 'duties' => GAME_DUTIES, 'dutyWays' => GAME_DUTY_WAYS, 'duty' => GAME_DUTY, 'named' => GAME_NAMED, 'routeSeasons' => GAME_ROUTE_SEASONS,
        'mine' => GAME_MINE, 'mineable' => GAME_MINE_PLACES, 'styleSteps' => GAME_STYLE_STEPS, 'fight' => ['forestXp' => GAME_FOREST_XP, 'special' => GAME_SPECIAL, 'discipline' => GAME_DISCIPLINE, 'effects' => GAME_EFFECTS, 'damage' => GAME_DAMAGE, 'armor' => GAME_ARMOR_VS, 'specials' => GAME_STYLE_SPECIALS, 'tricks' => GAME_FOE_SPECIALS, 'arts' => array_map(static fn (array $a): array => array_slice($a, 0, 3), GAME_FOE_ARTS)], 'shieldGuard' => GAME_SHIELD_GUARD,
        'find' => GAME_FIND_CHANCE, 'clashRounds' => GAME_CLASH_ROUNDS, 'clashAgain' => GAME_CLASH_AGAIN_CSP,
        'provinces' => GAME_PROVINCES, 'provinceDefault' => GAME_PROVINCE_DEFAULT, 'maxService' => GAME_CAMPAIGN_MAX_SERVICE,
        'retireAge' => GAME_RETIRE_AGE, 'recruitAge' => GAME_RECRUIT_AGE, 'veteransPerCrate' => GAME_VETERANS_PER_CRATE, 'seasons' => GAME_SEASONS, 'traits' => GAME_TRAITS, 'medals' => GAME_MEDALS, 'medalAttack' => GAME_MEDAL_ATTACK, 'friendAttack' => GAME_FRIEND_ATTACK, 'scars' => GAME_SCARS,
        'attack' => GAME_ATTACK, 'smith' => game_smith_rules(), 'works' => GAME_WORKS, 'winterFire' => GAME_WINTER_FIRE, 'hospitalBeds' => GAME_HOSPITAL_BEDS, 'doctorLevels' => GAME_DOCTOR_LEVELS, 'herbs' => GAME_HERBS, 'grooms' => GAME_GROOMS,
        'merchant' => GAME_MERCHANT, 'palisade' => GAME_PALISADE, 'tactics' => GAME_TACTICS, 'virtues' => GAME_COMMANDER_VIRTUES, 'treaties' => GAME_TREATIES, 'treatyCsp' => GAME_TREATY_CSP, 'passageRange' => GAME_PASSAGE_RANGE, 'aidDays' => GAME_AID_DAYS, 'requests' => GAME_REQUESTS,
        'ranks' => GAME_RANKS, 'promotionCsp' => GAME_PROMOTION_CSP, 'patrons' => GAME_PATRONS, 'patronChange' => GAME_PATRON_CHANGE, 'fame' => GAME_FAME,
        'drills' => GAME_DRILLS, 'statMax' => GAME_STAT_MAX, 'buildings' => GAME_BUILDING_COSTS,
        'units' => GAME_UNITS, 'riders' => GAME_RIDERS, 'mounted' => GAME_MOUNTED, 'carryMax' => GAME_CARRY_MAX, 'backpack' => GAME_BACKPACK, 'singleNeeds' => GAME_SINGLE_NEEDS, 'loadSingle' => GAME_LOAD_SINGLE, 'buildingPerks' => GAME_BUILDING_PERKS, 'buildingMax' => GAME_BUILDING_MAX, 'styles' => GAME_STYLES, 'relicSlots' => GAME_RELIC_SLOTS,
        'talents' => GAME_TALENTS, 'talentPoints' => GAME_TALENT_POINTS, 'bonusText' => GAME_BONUS_TEXT, 'research' => GAME_RESEARCH, 'researchRules' => GAME_RESEARCH_RULES, 'gates' => GAME_RESEARCH_GATES, 'fits' => GAME_FITS, 'talentReset' => GAME_TALENT_RESET, 'officers' => GAME_OFFICERS, 'joint' => GAME_JOINT, 'questMen' => GAME_QUEST_MEN, 'sagaLevel' => GAME_SAGA_RULES['level'],
        'envoyCsp' => GAME_ENVOY_CSP, 'cspPerDay' => GAME_CSP_PER_DAY, 'cspMax' => GAME_CSP_MAX,
        'wage' => GAME_WAGE_PER_SOLDIER, 'campfireBrushwood' => GAME_CAMPFIRE_BRUSHWOOD, 'campfireMorale' => GAME_CAMPFIRE_MORALE,
        'horseMin' => GAME_HORSE_MIN_CONDITION, 'horseBonus' => GAME_CAMPAIGN_HORSE_BONUS, 'perks' => GAME_PERKS, 'anyRoleWeapons' => GAME_ANY_ROLE_WEAPONS, 'bowClass' => GAME_BOW_CLASS,
        'paydayEvery' => GAME_PAYDAY_EVERY, 'trainings' => GAME_TRAININGS, 'leaderPoints' => GAME_LEADER_POINTS, 'leaderXp' => GAME_LEADER_XP, 'leaderOrders' => GAME_LEADER_ORDERS, 'raidDemo' => GAME_RAID_DEMO, 'peoples' => game_peoples_view(), 'barbStats' => GAME_BARB_STATS, 'guard' => GAME_GUARD, 'horseBuy' => GAME_HORSE_BUY, 'horseSell' => GAME_HORSE_SELL,
        'squadsMax' => GAME_SQUADS_MAX, 'heal' => ['light' => GAME_WOUND_HOURS[0], 'serious' => GAME_WOUND_HOURS[1], 'none' => GAME_HEAL_WITHOUT_BED, 'doctor' => GAME_DOCTOR_SAVES],
        'soldierXpStep' => GAME_SOLDIER_XP_STEP, 'exploreXp' => GAME_EXPLORE_XP, 'campfireEvery' => GAME_CAMPFIRE_EVERY, 'paydayMorale' => GAME_PAYDAY_MORALE,
        'perSupply' => GAME_SOLDIERS_PER_SUPPLY, 'field' => GAME_FIELD, 'woodcut' => GAME_WOODCUT, 'crafts' => GAME_CRAFTS, 'racks' => GAME_RACKS, 'rackMax' => GAME_RACK_MAX, 'packItems' => GAME_PACK_ITEMS, 'gifts' => game_gift_slugs(), 'questLimit' => GAME_QUEST_LIMIT, 'digCsp' => GAME_JOURNEY_EVENTS['dig_csp'],
    ];
}
