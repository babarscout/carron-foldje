<?php
declare(strict_types=1);

// ================================================================
// RÓMAI CSAPATNEMEK, LOVASOK, HOLMIK ÉS ÉPÜLETKÉPESSÉGEK
// A csapat egy cohors equitata: gyalogosokból és lovasokból álló segédcsapat.
// A számok itt állíthatók; a böngésző a game_rules_for_client() útján kapja meg őket.
// ================================================================

/**
 * role: közelharc vagy távolsági harc. csp, gold: az újonc ára. need: [épület, szint], lead: parancsnoki szint, amelytől képezhető.
 * hp, defense, speed: ennyivel tér el a csatában; attack: szorzó; volleys: nyitó lövések száma; pierce: nem számít a célpont védelme.
 */
const GAME_UNITS = [
    'Pedes' => ['name' => 'Pedes', 'text' => 'Segédcsapati gyalogos lándzsával, karddal és ovális pajzzsal. Az első sorban harcol, és védi a lövészeket.', 'effect' => 'Saját lovat kaphat', 'icon' => '⚔', 'role' => 'melee', 'main' => 'erő', 'csp' => 10, 'gold' => 0, 'need' => null, 'hp' => 0, 'defense' => 0, 'speed' => 0, 'attack' => 1.0, 'volleys' => 0, 'pierce' => false],
    'Sagittarius' => ['name' => 'Sagittarius', 'text' => 'Íjász. A közelharc előtt egyszer ingyen lő, és ritkábban éri támadás.', 'effect' => 'Egy nyitó lövés', 'icon' => '➶', 'role' => 'ranged', 'main' => 'ügyesség', 'csp' => 10, 'gold' => 0, 'need' => null, 'hp' => 0, 'defense' => 0, 'speed' => 0, 'attack' => 1.0, 'volleys' => 1, 'pierce' => false],
    'Funditor' => ['name' => 'Funditor', 'text' => 'Parittyás. Gyengébbet üt, mint az íjász, de kétszer lő a közelharc előtt, és a köve a vastag bőrön is átüt.', 'effect' => 'Két nyitó lövés, a védelem nem számít ellene', 'icon' => '●', 'role' => 'ranged', 'main' => 'ügyesség', 'csp' => 10, 'gold' => 0, 'need' => ['training', 5], 'lead' => 5, 'hp' => 0, 'defense' => 0, 'speed' => 1, 'attack' => 0.75, 'volleys' => 2, 'pierce' => true],
    'Legionarius' => ['name' => 'Legionarius', 'text' => 'Egy légió kikülönített, nehéz fegyverzetű katonája nagy pajzzsal és vassal erősített vérttel. Lassabb, de nagyon kitart.', 'effect' => '+8 életerő, +4 védelem, −2 gyorsaság', 'icon' => '▣', 'role' => 'melee', 'main' => 'erő', 'csp' => 15, 'gold' => 115, 'need' => ['training', 8], 'lead' => 8, 'hp' => 8, 'defense' => 4, 'speed' => -2, 'attack' => 1.0, 'volleys' => 0, 'pierce' => false],
    'Eques' => ['name' => 'Eques', 'text' => 'Igazi lovas: nyeregben tanult harcolni. A képzéséhez egy szabad ló kell az istállóból, amely utána nála marad.', 'effect' => '+25% támadás, +6 életerő, +2 védelem, +4 gyorsaság, és a lova is erősíti', 'icon' => '♞', 'role' => 'melee', 'main' => 'erő', 'csp' => 20, 'gold' => 290, 'need' => ['stable', 2], 'hp' => 6, 'defense' => 2, 'speed' => 4, 'attack' => 1.25, 'volleys' => 0, 'pierce' => false],
];
/** Melyik katona kaphat saját lovat, és hányas istálló kell hozzá. Attól még gyalogos marad; az igazi lovas az Eques. */
const GAME_RIDERS = ['Pedes' => 1, 'Eques' => 1, 'Sagittarius' => 3];
/** Amit a saját ló ad: attribútumpontok. saddle: a négyszarvú nyereg további gyorsasága. scout: ha mindenki lovon ül, ennyivel rövidebb az út. */
const GAME_MOUNTED = ['dexterity' => 2, 'constitution' => 2, 'saddle' => 2, 'scout' => 0.4, 'tire' => 10];

/** Az alakulatvezető alapdolga: az alakulata ennyi százalékkal több XP-t kap. */
const GAME_LEADER_XP = 10;
/** A vezető utasítása az alakulatának: név, leírás. xp: további XP%, attack: támadás, wound: ennyi százalékponttal változik a sebesülés esélye. */
const GAME_LEADER_ORDERS = [
    'drill' => ['name' => 'Oktatás', 'text' => 'Útközben is tanítja a társait: további +5% XP.', 'xp' => 5, 'attack' => 0.0, 'wound' => 0],
    'assault' => ['name' => 'Támadás', 'text' => 'Elöl jár, és magával ragadja a többieket: +5% támadás.', 'xp' => 0, 'attack' => 0.05, 'wound' => 0],
    'care' => ['name' => 'Óvatosság', 'text' => 'Senkit sem hagy magára: az elesettek 10%-kal ritkábban kerülnek kórházba.', 'xp' => 0, 'attack' => 0.0, 'wound' => -10],
];

/** Ennyi holmi lehet egy katonánál összesen, a fegyverét és a vértjét is beleszámolva. */
const GAME_CARRY_MAX = 3;
/** Hátizsákonként ennyivel több tárgyat hoz haza a szakasz minden leletből, favágásból és felderítésből; legfeljebb ennyi hátizsák számít. */
const GAME_BACKPACK = ['extra' => 1, 'max' => 3];
/** Ezekből egy katonánál csak egy lehet. */
const GAME_LOAD_SINGLE = ['backpack', 'cart'];

/** Mit ad egy épület az adott szinten, a férőhelyen felül: név, leírás. */
const GAME_BUILDING_PERKS = [
    'research' => [1 => ['Az első tudósok', 'Egyszerre egy kutatás fut. Egy katonát is beállíthatsz tudósnak.'], 2 => ['Olajmécsesek', 'Este is dolgoznak: minden szint 6%-kal gyorsítja a munkát. Új technológiák nyílnak meg.'], 3 => ['Második asztal', 'Egyszerre két munka futhat. Új technológiák nyílnak meg.'], 4 => ['Görög mesterek', 'Megnyílnak a legnagyobb építészeti és fegyvertechnológiák.'], 5 => ['Museion', 'Egyszerre három munka futhat, és megnyílik a gall háború jegyzeteinek kutatása.']],
    'bath' => [1 => ['Hideg medence', '+1 morál minden teljes zsoldnapon.'], 2 => ['Izzasztókamra', 'A sebesültek 10%-kal gyorsabban gyógyulnak.'], 3 => ['Meleg medence', 'Még +1 morál zsoldnapon.'], 4 => ['Olajos masszázs', 'Még 10%-kal gyorsabb gyógyulás.'], 5 => ['Palaestra', 'Még +1 morál zsoldnapon, és +2 életerő minden katonának.']],
    'sawmill' => [1 => ['Vízikerék', '+20% farönk minden favágásból.'], 2 => ['Kettős fűrészlap', 'Még +15% farönk.'], 3 => ['Szárítópajta', 'Még +15% farönk, és az épületekhez 5%-kal kevesebb kell.'], 4 => ['Úsztatás', 'Még +20% farönk.'], 5 => ['Mesterácsok', 'Még +30% farönk, és az épületekhez további 5%-kal kevesebb kell.']],
    'barracks' => [3 => ['Pugio mindenkinek', 'A közelharcos katona a fegyvere mellé tőrt is viselhet. A három holmijába ez is beleszámít.'], 5 => ['Meleg barakkok', 'Teljes zsoldnapon +1 morál.']],
    'training' => [2 => ['Palus, a gyakorlókaró', 'Az újoncok minden attribútuma eggyel magasabb.'], 3 => ['Gyrus, a lovaglókör', 'Itt gyakorolható be a Lovasroham harcmodor; erős alakulatvezető is kell hozzá.'], 4 => ['Tapasztalt oktatók', 'Alakulatvezetőt képezhetsz, ha van 3. szintű katonád, és harcmodorokra taníthatod. Minden gyakorlat 1 CSP-vel olcsóbb.'], 5 => ['Funditor', 'Parittyást képezhetsz, ha a parancsnok is 5. szintű.'], 6 => ['Campus', 'Az újoncok két nap helyett egy nap alatt elkészülnek.'], 8 => ['Legionarius', 'Nehézgyalogost képezhetsz, ha a parancsnok is 8. szintű.']],
    'stable' => [2 => ['Turma', 'Equest, vagyis igazi lovast képezhetsz a Gyakorlótéren. A lovak naponta 15%-ot pihennek 10% helyett.'], 3 => ['Lovas íjászok', 'A sagittarius is kaphat saját lovat.'], 4 => ['Négyszarvú nyereg', 'A lovasok +2 gyorsasággal harcolnak.'], 5 => ['Zabos vályú', 'Harmadik lovászhely. A lovak naponta 20%-ot pihennek.'], 6 => ['Patapapucs', 'A hipposandalák megvédik a patát: minden út feleannyira fárasztja ki a lovakat.'], 7 => ['Ménesmester', 'Lovat 15%-kal olcsóbban veszel, és másfélszeres áron adsz el.'], 8 => ['Saját ménes', '21 naponta egy fiatal ló születik, ha van neki hely.']],
    'warehouse' => [2 => ['Horreum', 'A szellős magtárban kevesebb romlik meg: zsoldnapon 1 ládával kevesebb ellátmány kell.'], 3 => ['Piaci mérleg', 'A kereskedőnél minden 10%-kal olcsóbb.'], 4 => ['Száraz fáskamra', 'A téli tüzekhez feleannyi rőzse is elég.'], 5 => ['Rakodórámpa', 'A favágás és a bányászat 10%-kal többet hoz.'], 6 => ['Emeletes polcok', '+30 férőhely.'], 7 => ['Pontos számadás', 'A zsold 10%-kal kevesebb pénzbe kerül.'], 8 => ['Rejtekhely', 'Ha a támadók betörnek, a pénzt és az ellátmányt nem találják meg.']],
    'smithy' => [1 => ['Sárga fény', 'Tervrajzból sárga fényű darabok. Az első egyszerű fegyverek, vértek és sapkák is készülhetnek.'], 2 => ['+1', 'Bármely darab +1-re erősíthető. Fapajzs, bőrcsizma és steppelt vért is készülhet.'], 3 => ['Zöld fény', 'Tervrajzból zöld fényű darabok. Vassapka és harci sarló is készülhet.'], 4 => ['+2', 'Erősítés +2-ig. Láncing, vasalt pajzs és orrvédős sisak is készülhet.'], 5 => ['Kék fény', 'Tervrajzból kék fényű darabok. Görbe kard és arcvédős sisak is készülhet.'], 6 => ['+3', 'Erősítés +3-ig. Szúrókard, vaspajzs és mellvértes láncing is készülhet.'], 7 => ['Lila fény', 'Tervrajzból lila fényű darabok. Csatabárd és keresztes vért is készülhet.'], 8 => ['+4', 'Erősítés +4-ig. Lemezvért, Carron sisakja és pajzsa is készülhet.'], 9 => ['Piros fény', 'Tervrajzból piros fényű darabok, a legerősebb szín. Rubinos díszvért és harci kalapács is készülhet.'], 10 => ['+5', 'Erősítés +5-ig: a piros +5 a legjobb, amit ember kovácsolhat. A legendás darabok is készülhetnek.']],
    'hospital' => [1 => ['Első orvos', '+2 ágy, és egy orvos szolgálhat itt.'], 2 => ['Új ágyak', '+2 ágy.'], 3 => ['Második orvos', '+2 ágy, és még egy orvosi hely.'], 4 => ['Új ágyak', '+2 ágy.'], 5 => ['Harmadik orvos', '+2 ágy, és még egy orvosi hely.'], 6 => ['Új ágyak', '+2 ágy.'], 7 => ['Seborvosi műszerek', 'Feleannyi súlyos seb hagy maradandó nyomot.'], 8 => ['Új ágyak', '+2 ágy.'], 9 => ['Gyógynövénykert', 'Az ágyon fekvők 10%-kal gyorsabban gyógyulnak.'], 10 => ['Negyedik orvos', '+2 ágy, és még egy orvosi hely.'], 11 => ['Új ágyak', '+2 ágy.'], 12 => ['Balneum', '+2 ágy. Aki felépül, a fürdő után +3 morállal tér vissza.']],
];
const GAME_BUILDING_MAX = ['research' => 5, 'bath' => 5, 'sawmill' => 5, 'hospital' => 12, 'training' => 8, 'smithy' => 10, 'stable' => 8, 'warehouse' => 8];
/** Az istálló és a raktár képességeinek számai. foal: ennyi naponta születik csikó. */
const GAME_STABLE = ['rest' => [1 => 10, 2 => 15, 5 => 20], 'shoes' => 0.5, 'buy' => 0.85, 'sell' => 1.5, 'foal' => 21];
const GAME_STORE = ['shelves' => 30, 'wage' => 0.9, 'ramp' => 10];

/** Ennyi százalékot pihennek a lovak egy nap alatt. */
function game_horse_rest(PDO $pdo): int
{
    $level = game_building_level($pdo, 'stable');
    $best = 10;
    foreach (GAME_STABLE['rest'] as $from => $rest) if ($level >= $from) $best = $rest;
    return $best + game_bonus($pdo, 'horse');
}

/** A ló ára az istálló szintje szerint: [vétel, eladás]. @return array{0:int,1:int} */
function game_horse_prices(PDO $pdo): array
{
    $master = game_building_level($pdo, 'stable') >= 7;
    return [(int) round(GAME_HORSE_BUY * ($master ? GAME_STABLE['buy'] : 1)), (int) round(GAME_HORSE_SELL * ($master ? GAME_STABLE['sell'] : 1))];
}

/** A saját ménes: 21 naponta egy új ló, ha van hely az istállóban. */
function game_foal_day(PDO $pdo, int $day, string $now): void
{
    if (game_building_level($pdo, 'stable') < 8) return;
    $next = game_state_int($pdo, 'next_foal_day', $day + GAME_STABLE['foal']);
    if ($day >= $next && (int) $pdo->query('SELECT COUNT(*) FROM horses')->fetchColumn() < game_capacity($pdo, 'stable')) {
        $name = game_horse_name($pdo);
        $pdo->prepare('INSERT INTO horses(name,condition) VALUES(?,60)')->execute([$name]);
        game_log_event($pdo, $now, 'home', 'Felcseperedett egy csikó a ménesben: ' . $name . '.');
        $next = $day + GAME_STABLE['foal'];
    }
    game_set_state($pdo, 'next_foal_day', (string) $next);
}
/** Ágyak a kórház szintjei szerint. Új szint felvételéhez a perkeket és a legmagasabb szintet is bővítsd. */
const GAME_HOSPITAL_BEDS = [0, 2, 4, 6, 8, 10, 12, 12, 14, 14, 16, 18, 20];
/** Hányadik szinten nyílik az első, második, harmadik és negyedik orvosi hely, és a lovászhelyek az istállóban. */
const GAME_DOCTOR_LEVELS = [1, 3, 5, 10];
/** free: ennyi ló fér el lovász nélkül; each: ennyivel többet lát el egy lovász; levels: az istálló melyik szintjén nyílik hely. */
const GAME_GROOMS = ['free' => 2, 'each' => 5, 'levels' => [1, 3, 5]];
/** A kórház képességeinek szintje; a gyógynövénykert ennyivel rövidíti a gyógyulást. */
const GAME_HOSPITAL_TOOLS = 7;
const GAME_HOSPITAL_HERBS = 9;
const GAME_HOSPITAL_BATH = 12;
const GAME_HERBS = 0.10;

function game_building_level(PDO $pdo, string $key): int
{
    $q = $pdo->prepare('SELECT level FROM game_buildings WHERE building_key=?');
    $q->execute([$key]);
    return (int) $q->fetchColumn();
}

// ---------------------------------------------------------------- Csapatnemek és lovasok

function game_unit(string $class): array
{
    return GAME_UNITS[$class] ?? GAME_UNITS['Pedes'];
}

/** Ami a katona neve mellett látszik. */
function game_unit_label(string $class, bool $mounted): string
{
    return $mounted && $class !== 'Eques' ? $class . ' lóval' : $class;
}

/** @return array<int,array{id:int,name:string,condition:int,fit:bool}> katona => a saját lova */
function game_mounts(PDO $pdo): array
{
    $list = [];
    foreach ($pdo->query('SELECT id,name,condition,soldier_id FROM horses WHERE soldier_id IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) as $h) $list[(int) $h['soldier_id']] = ['id' => (int) $h['id'], 'name' => $h['name'], 'condition' => (int) $h['condition'], 'fit' => (int) $h['condition'] >= GAME_HORSE_MIN_CONDITION];
    return $list;
}

/** Az induló katonák saját, útra kész lovai. @param int[] $ids @return int[] */
function game_own_horses(PDO $pdo, array $ids): array
{
    $list = [];
    foreach (game_mounts($pdo) as $soldier => $h) if ($h['fit'] && in_array($soldier, $ids, true)) $list[] = $h['id'];
    return $list;
}

function game_give_horse(PDO $pdo, array $soldier, int $horse): string
{
    $rule = GAME_RIDERS[$soldier['class']] ?? null;
    if (!$rule) throw new RuntimeException('A ' . mb_strtolower($soldier['class']) . ' gyalog harcol, nem kaphat saját lovat.');
    if (game_building_level($pdo, 'stable') < $rule) throw new RuntimeException('Ehhez ' . $rule . '. szintű istálló kell.');
    if (isset(game_mounts($pdo)[(int) $soldier['id']])) throw new RuntimeException($soldier['name'] . ' már kapott lovat.');
    foreach (game_free_horses($pdo) as $h) if ((int) $h['id'] === $horse) {
        $pdo->prepare('UPDATE horses SET soldier_id=? WHERE id=? AND soldier_id IS NULL')->execute([$soldier['id'], $horse]);
        return $soldier['name'] . ' megkapta ' . $h['name'] . ' kantárát: +' . GAME_MOUNTED['dexterity'] . ' ügyesség, +' . GAME_MOUNTED['constitution'] . ' alkat. A ló a leszereléséig az övé.';
    }
    throw new RuntimeException('Ez a ló nincs itthon, vagy már van gazdája.');
}

/** A lovas szakasz gyorsabban felderít. @param int[] $ids */
function game_scout_hours(PDO $pdo, array $ids, int $hours): int
{
    $hours *= 1 - min(50, game_bonus($pdo, 'scout')) / 100;
    return max(1, (int) ceil(round($hours * (1 - GAME_MOUNTED['scout'] * count(game_own_horses($pdo, $ids)) / max(1, count($ids))), 3)));
}

/**
 * Új katona véletlen névvel, jellemmel, attribútumokkal. Az Eques a megadott lovat kapja meg.
 * @return array{id:int,name:string,trait:string}
 */
function game_new_soldier(PDO $pdo, string $class, int $squad = 0, int $level = 1, int $bonus = 0, ?int $horse = null): array
{
    // A nevek egyediek: ha mind foglalt, sorszámmal folytatódnak (pl. „Silvanus 2”).
    $names = ['Gnaeus', 'Marcellus', 'Octavius', 'Silvanus', 'Valens', 'Crispus', 'Drusus', 'Fabius', 'Hilarus', 'Linus', 'Nerva', 'Priscus', 'Regulus', 'Severus', 'Varro'];
    shuffle($names);
    $taken = array_map('mb_strtolower', $pdo->query('SELECT name FROM soldiers')->fetchAll(PDO::FETCH_COLUMN));
    $name = '';
    for ($i = 1; $name === ''; $i++) foreach ($names as $n) {
        $full = $n . ($i > 1 ? ' ' . $i : '');
        if (!in_array(mb_strtolower($full), $taken, true)) { $name = $full; break; }
    }
    $class = isset(GAME_UNITS[$class]) ? $class : 'Pedes';
    $trait = array_rand(GAME_TRAITS);
    $stat = static fn (): int => random_int(1, 5) + $bonus;
    $pdo->prepare('INSERT INTO soldiers(squad,name,class,age,strength,dexterity,constitution,intelligence,combat_role,trait,level) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$squad, $name, $class, random_int(...GAME_RECRUIT_AGE), $stat(), $stat(), $stat(), $stat(), GAME_UNITS[$class]['role'], $trait, $level]);
    $id = (int) $pdo->lastInsertId();
    if ($class === 'Eques' && $horse) $pdo->prepare('UPDATE horses SET soldier_id=? WHERE id=? AND soldier_id IS NULL')->execute([$id, $horse]);
    return ['id' => $id, 'name' => $name, 'trait' => $trait];
}

// ---------------------------------------------------------------- Alakulatvezetők

/** Annyi vezető lehet, ahány alakulat; a Helyőrség is annak számít. */
function game_leader_limit(PDO $pdo): int
{
    return (int) $pdo->query('SELECT COUNT(*) FROM squad_names')->fetchColumn();
}

/** A kiképzett és a most tanuló vezetők. */
function game_leader_count(PDO $pdo): int
{
    return (int) $pdo->query("SELECT (SELECT COUNT(*) FROM soldiers WHERE leader=1)+(SELECT COUNT(*) FROM trainings WHERE kind='leader')")->fetchColumn();
}

/** Kiképzett vezető lesz belőle, és ha az alakulatának még nincs vezetője, átveszi a vezetést. */
function game_make_leader(PDO $pdo, int $id): void
{
    $pdo->prepare('UPDATE soldiers SET leader=1,strength=MIN(100,strength+2),dexterity=MIN(100,dexterity+2),constitution=MIN(100,constitution+2),intelligence=MIN(100,intelligence+2) WHERE id=?')->execute([$id]);
    $pdo->prepare('INSERT OR IGNORE INTO squad_leaders(squad,soldier_id) SELECT squad,id FROM soldiers WHERE id=?')->execute([$id]);
    game_inherit_styles($pdo, $id);
}

/** Miért nem kerülhet ez a vezető az alakulatba? Üres szöveg: nincs akadálya. */
function game_leader_clash(PDO $pdo, int $squad): string
{
    $name = $pdo->query('SELECT s.name FROM squad_leaders l JOIN soldiers s ON s.id=l.soldier_id WHERE l.squad=' . $squad)->fetchColumn();
    if ($name !== false) return 'Ennek az alakulatnak már van vezetője: ' . $name . '. Két vezető nem szolgálhat egy alakulatban.';
    $name = $pdo->query("SELECT s.name FROM trainings t JOIN soldiers s ON s.id=t.soldier_id WHERE t.kind='leader' AND s.squad=" . $squad)->fetchColumn();
    return $name === false ? '' : 'Ennek az alakulatnak már tanul egy vezetője: ' . $name . '.';
}

// ---------------------------------------------------------------- v18 -> v19

/** A vezető utasítása az alakulatának. */
function player_game_v19_schema(PDO $pdo): void
{
    $pdo->exec("ALTER TABLE squad_leaders ADD COLUMN focus TEXT NOT NULL DEFAULT 'drill'");
}

/** Régi mentés: ami már megépült, megmarad; a még ki nem használt lakatok az új feltételekhez igazodnak. */
function player_game_migrate_v18_to_v19(PDO $pdo): void
{
    player_game_v19_schema($pdo);
    $day = game_state_int($pdo, 'day_counter');
    // Akinek van teljesített küldetése, az már másnap megkapja az első heti csomagot.
    $paid = (bool) $pdo->query("SELECT 1 FROM quests WHERE status='claimed' LIMIT 1")->fetchColumn();
    game_set_state($pdo, 'next_quest_day', (string) ($day + ($paid ? 1 : GAME_QUEST_WEEK)));
    $raids = (bool) $pdo->query('SELECT 1 FROM raids LIMIT 1')->fetchColumn();
    if (!$raids) game_set_state($pdo, 'next_raid_day', (string) max(GAME_RAID_DEMO['day'], $day + 1));
    $level = (int) $pdo->query('SELECT level FROM commander WHERE id=1')->fetchColumn();
    $close = [];
    if ($level < GAME_LOCKS['recruit']['level'] && $pdo->query('SELECT status FROM recruit_training WHERE id=1')->fetchColumn() === 'idle') $close[] = 'recruit';
    if (!$raids && game_state_int($pdo, 'palisade') === 0) $close[] = 'palisade';
    if (!game_leader_count($pdo)) $close[] = 'leader';
    game_set_state($pdo, 'unlocked', json_encode(array_values(array_diff(game_unlocked($pdo), $close))));
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([19]);
}

// ---------------------------------------------------------------- Ami a katonáknál van

/** @return array<int,int> katonánként a nála lévő holmik száma */
function game_loads(PDO $pdo): array
{
    // A sisak és a pajzs viselet, nem teher.
    return array_map('intval', $pdo->query("SELECT s.id,COALESCE(SUM(CASE WHEN i.category IN ('helmet','shield') THEN 0 ELSE g.qty END),0) FROM soldiers s LEFT JOIN soldier_gear g ON g.soldier_id=s.id LEFT JOIN items i ON i.id=g.item_id GROUP BY s.id")->fetchAll(PDO::FETCH_KEY_PAIR));
}

/** Ennyi fér még a katonához ebből a tárgyból. */
function game_load_room(int $load, string $slug, int $has): int
{
    if (in_array($slug, GAME_LOAD_SINGLE, true)) return $has < 1 && $load < GAME_CARRY_MAX ? 1 : 0;
    return max(0, GAME_CARRY_MAX - $load);
}

/** Ennyivel több tárgyat hoz haza a szakasz a hátizsákjaival. @param int[] $ids */
function game_backpack_extra(PDO $pdo, array $ids): int
{
    return GAME_BACKPACK['extra'] * min(GAME_BACKPACK['max'], game_carried($pdo, $ids)['backpack'] ?? 0);
}

/** Holmit ad a katonának vagy vesz el tőle; a raktárhoz nem nyúl. */
function game_load_change(PDO $pdo, int $soldier, string $slug, int $delta): void
{
    $q = $pdo->prepare('SELECT g.id,g.qty FROM soldier_gear g JOIN items i ON i.id=g.item_id WHERE g.soldier_id=? AND i.slug=? ORDER BY g.id LIMIT 1');
    $q->execute([$soldier, $slug]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if ($delta > 0) {
        if (game_load_room(game_loads($pdo)[$soldier], $slug, (int) ($row['qty'] ?? 0)) < $delta) throw new RuntimeException(in_array($slug, GAME_LOAD_SINGLE, true) && $row ? 'Ebből egy katonánál csak egy lehet.' : 'Egy katonánál legfeljebb ' . GAME_CARRY_MAX . ' holmi lehet, a fegyverét és a vértjét is beleszámolva. Előbb vegyél el tőle valamit.');
        if ($row) $pdo->prepare('UPDATE soldier_gear SET qty=qty+? WHERE id=?')->execute([$delta, $row['id']]);
        else $pdo->prepare('INSERT INTO soldier_gear(soldier_id,item_id,qty) SELECT ?,id,? FROM items WHERE slug=?')->execute([$soldier, $delta, $slug]);
        return;
    }
    if (!$row || (int) $row['qty'] < -$delta) throw new RuntimeException('Ebből nincs ennyi a katonánál.');
    if ((int) $row['qty'] === -$delta) $pdo->prepare('DELETE FROM soldier_gear WHERE id=?')->execute([$row['id']]);
    else $pdo->prepare('UPDATE soldier_gear SET qty=qty+? WHERE id=?')->execute([$delta, $row['id']]);
}
/** Szétosztja a tárgyat a katonák közt: mindig az kapja, akinél a legkevesebb holmi van. @param int[] $ids @return int ennyi fért el náluk */
function game_load_spread(PDO $pdo, array $ids, string $slug, int $count): int
{
    for ($done = 0; $done < $count; $done++) {
        $loads = array_intersect_key(game_loads($pdo), array_flip($ids));
        asort($loads);
        $q = $pdo->prepare('SELECT g.soldier_id,g.qty FROM soldier_gear g JOIN items i ON i.id=g.item_id WHERE i.slug=?');
        $q->execute([$slug]);
        $has = $q->fetchAll(PDO::FETCH_KEY_PAIR);
        $to = null;
        foreach ($loads as $id => $l) if (game_load_room($l, $slug, (int) ($has[$id] ?? 0)) > 0) { $to = $id; break; }
        if ($to === null) break;
        game_load_change($pdo, $to, $slug, 1);
    }
    return $done;
}

/** Az úton elfogyott holmi. @param int[] $ids */
function game_load_consume(PDO $pdo, array $ids, string $slug, int $count): void
{
    foreach ($ids as $id) {
        if ($count < 1) return;
        $q = $pdo->prepare('SELECT g.id,g.qty FROM soldier_gear g JOIN items i ON i.id=g.item_id WHERE g.soldier_id=? AND i.slug=?');
        $q->execute([$id, $slug]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $g) {
            $n = min($count, (int) $g['qty']);
            $count -= $n;
            if ($n === (int) $g['qty']) $pdo->prepare('DELETE FROM soldier_gear WHERE id=?')->execute([$g['id']]);
            else $pdo->prepare('UPDATE soldier_gear SET qty=qty-? WHERE id=?')->execute([$n, $g['id']]);
        }
    }
}

// ---------------------------------------------------------------- v17 -> v18

/** A rajzolt SVG tárgyképek helyére festett képek kerülnek. */
function player_game_migrate_v17_to_v18(PDO $pdo): void
{
    foreach (['supplies', 'wheel', 'cart', 'helmet', 'shield'] as $slug) $pdo->prepare('UPDATE items SET image=? WHERE slug=? AND image=?')->execute(['item_' . $slug . '.webp', $slug, 'item_' . $slug . '.svg']);
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([18]);
}

// ---------------------------------------------------------------- v16 -> v17

/** Akinél háromnál több holmi van, annak a fölöslege a raktárba kerül; a fegyver, a vért és a cipő marad nála elsőként. */
function player_game_migrate_v16_to_v17(PDO $pdo): void
{
    $worn = "CASE WHEN i.slug IN ('" . implode("','", array_keys(GAME_PACK_ITEMS)) . "') THEN 1 ELSE 0 END";
    $count = [];
    foreach ($pdo->query("SELECT g.id,g.soldier_id,g.item_id,g.qty FROM soldier_gear g JOIN items i ON i.id=g.item_id ORDER BY g.soldier_id,$worn,g.id")->fetchAll(PDO::FETCH_ASSOC) as $g) {
        $used = $count[$g['soldier_id']] ?? 0;
        $keep = min((int) $g['qty'], max(0, GAME_CARRY_MAX - $used));
        $count[$g['soldier_id']] = $used + $keep;
        if ($keep === (int) $g['qty']) continue;
        if ($keep) $pdo->prepare('UPDATE soldier_gear SET qty=? WHERE id=?')->execute([$keep, $g['id']]);
        else $pdo->prepare('DELETE FROM soldier_gear WHERE id=?')->execute([$g['id']]);
        $pdo->prepare('UPDATE items SET qty=qty+? WHERE id=?')->execute([(int) $g['qty'] - $keep, $g['item_id']]);
    }
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([17]);
}

// ---------------------------------------------------------------- v15 -> v16

function player_game_v16_schema(PDO $pdo): void
{
    $pdo->exec('ALTER TABLE horses ADD COLUMN soldier_id INTEGER NULL REFERENCES soldiers(id) ON DELETE SET NULL');
    $pdo->exec('CREATE UNIQUE INDEX idx_horses_rider ON horses(soldier_id) WHERE soldier_id IS NOT NULL');
    $pdo->exec('CREATE TABLE relics(relic_key TEXT PRIMARY KEY,found_day INTEGER NOT NULL,origin TEXT NOT NULL,slot INTEGER UNIQUE NULL CHECK(slot BETWEEN 1 AND 3))');
}

function player_game_v16_content(PDO $pdo): void
{
    $pdo->exec("INSERT OR IGNORE INTO game_buildings(building_key,name,level,base_capacity,capacity_per_level,unlocked) VALUES('training','Gyakorlótér',1,0,0,1)");
    foreach (['Kardos' => 'Pedes', 'Íjász' => 'Sagittarius'] as $old => $new) foreach (['soldiers', 'veterans'] as $table) $pdo->prepare("UPDATE $table SET class=? WHERE class=?")->execute([$new, $old]);
    // Ismeretlen régi megnevezés a harci szerepe szerint kap csapatnemet.
    $known = "'" . implode("','", array_keys(GAME_UNITS)) . "'";
    $pdo->exec("UPDATE soldiers SET class=CASE WHEN combat_role='ranged' THEN 'Sagittarius' ELSE 'Pedes' END WHERE class NOT IN ($known)");
    foreach (['melee' => 'Pedes', 'ranged' => 'Sagittarius'] as $old => $new) {
        $pdo->prepare('UPDATE recruit_training SET recruit_role=? WHERE recruit_role=?')->execute([$new, $old]);
        $pdo->prepare('UPDATE OR REPLACE work_progress SET job=? WHERE job=?')->execute(['recruit:' . $new, 'recruit:' . $old]);
    }
    // A szakaszok málhája a katonákhoz kerül; amit nem bírnak el, vissza a raktárba.
    foreach ($pdo->query('SELECT p.squad,i.slug,p.qty FROM squad_pack p JOIN items i ON i.id=p.item_id WHERE p.qty>0 ORDER BY i.slug')->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $ids = array_map('intval', $pdo->query('SELECT id FROM soldiers WHERE squad=' . (int) $p['squad'])->fetchAll(PDO::FETCH_COLUMN));
        $left = (int) $p['qty'] - ($ids ? game_load_spread($pdo, $ids, $p['slug'], (int) $p['qty']) : 0);
        $pdo->prepare('UPDATE items SET qty=qty+? WHERE slug=?')->execute([$left, $p['slug']]);
    }
    $pdo->exec('DELETE FROM squad_pack');
}

function player_game_migrate_v15_to_v16(PDO $pdo): void
{
    player_game_v16_schema($pdo);
    player_game_v16_content($pdo);
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([16]);
}
