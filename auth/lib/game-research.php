<?php
declare(strict_types=1);

// ================================================================
// KUTATÓSÁTOR
// A technológiákat előbb ki kell kutatni: épületszinteket, új épületeket, fegyverkiegészítőket és saját tervlapokat nyitnak meg.
// Egy kutatás ára: pénz és alapanyag az első CSP-nél, a CSP egyesével, utána a sátor magától dolgozik rajta a megadott óráig.
// Állapot a game_state 'research' sorában: done = kész technológiák, run = futó munkák [key, until, started, plan?].
// Új technológiához egy sor kell a GAME_RESEARCH-ben; ha épületszintet zár, egy sor a GAME_RESEARCH_GATES-ben is.
// ================================================================

/** draft: egy saját tervlap ára színfokozatonként. faster: a sátor szintenként ennyi %-kal gyorsabb. slots: ennyi munka fut egyszerre a sátor szintjei szerint. */
const GAME_RESEARCH_RULES = ['faster' => 6, 'slots' => [1 => 1, 3 => 2, 5 => 3], 'scholar' => 2, 'scholar_max' => 40, 'draft' => ['gold' => 60, 'csp' => 4, 'hours' => 30]];
/** A különleges épületek hatása szintenként; a képességekkel és kutatásokkal együtt adódik össze (game_bonus). */
const GAME_BUILDING_GAINS = [
    'bath' => [1 => ['payday' => 1], 2 => ['heal' => 10], 3 => ['payday' => 1], 4 => ['heal' => 10], 5 => ['payday' => 1, 'hp' => 2]],
    'sawmill' => [1 => ['wood' => 20], 2 => ['wood' => 15], 3 => ['wood' => 15, 'build' => 5], 4 => ['wood' => 20], 5 => ['wood' => 30, 'build' => 5]],
];
/** Az épületek szintjei, amelyekhez technológia kell: épület => [ettől a szinttől => technológia]. */
const GAME_RESEARCH_GATES = [
    'sawmill' => [1 => 'sawmill'], 'bath' => [1 => 'hypocaust'],
    'warehouse' => [4 => 'joinery', 7 => 'cement'], 'barracks' => [8 => 'joinery'], 'smithy' => [6 => 'bellows', 8 => 'steel'],
    'stable' => [4 => 'fodder', 7 => 'breeding'], 'training' => [6 => 'manual'], 'hospital' => [8 => 'scalpel', 11 => 'galen'],
    'palisade' => [4 => 'scaffold'], 'tower' => [3 => 'scaffold'], 'catapult' => [1 => 'torsion'],
];
/** Kiegészítők: egy darabra egy kerülhet. group: mire való; tag: a tárgy nevében; stats: amennyivel többet ad. level: a műhely szintje. */
const GAME_FITS = [
    'edge' => ['name' => 'Fenőköves él', 'tag' => 'élezett', 'group' => 'weapon', 'stats' => ['strength' => 2], 'level' => 1, 'items' => ['iron_ore' => 1], 'gold' => 40, 'csp' => 3],
    'grip' => ['name' => 'Ólmozott markolat', 'tag' => 'ólmozott', 'group' => 'weapon', 'stats' => ['speed' => 1, 'crit' => 4], 'level' => 3, 'items' => ['iron_ore' => 2, 'rope' => 1], 'gold' => 90, 'csp' => 5],
    'teeth' => ['name' => 'Fogazott penge', 'tag' => 'fogazott', 'group' => 'weapon', 'stats' => ['strength' => 4, 'crit' => 3], 'level' => 6, 'items' => ['iron_ore' => 5, 'coal' => 4], 'gold' => 220, 'csp' => 9],
    'padding' => ['name' => 'Gyapjúbélés', 'tag' => 'bélelt', 'group' => 'armor', 'stats' => ['hp' => 6], 'level' => 1, 'items' => ['rope' => 1], 'gold' => 50, 'csp' => 3],
    'scales' => ['name' => 'Lemezerősítés', 'tag' => 'lemezelt', 'group' => 'armor', 'stats' => ['defense' => 3, 'hp' => 6], 'level' => 6, 'items' => ['iron_ore' => 6, 'coal' => 4], 'gold' => 240, 'csp' => 9],
    'rim' => ['name' => 'Vasalt perem', 'tag' => 'peremes', 'group' => 'shield', 'stats' => ['defense' => 1, 'block' => 5], 'level' => 3, 'items' => ['iron_ore' => 3, 'coal' => 1], 'gold' => 90, 'csp' => 5],
    'crest' => ['name' => 'Lószőr taréj', 'tag' => 'tarajos', 'group' => 'helmet', 'stats' => ['defense' => 1, 'hp' => 4], 'level' => 3, 'items' => ['iron_ore' => 1, 'rope' => 1], 'gold' => 80, 'csp' => 4],
    'nails' => ['name' => 'Szöges talp', 'tag' => 'szöges talpú', 'group' => 'boots', 'stats' => ['defense' => 1, 'speed' => 2], 'level' => 2, 'items' => ['iron_ore' => 2], 'gold' => 70, 'csp' => 4],
];
/**
 * at: [oszlop, sor]; level: a Kutatósátor szükséges szintje; need: előzmény (egy is elég, all: mind kell); gain: állandó hatás (game_bonus);
 * fit: ezt a kiegészítőt nyitja meg; opens: mit nyit meg, szövegesen.
 */
const GAME_RESEARCH = [
    'build' => ['name' => 'Építészet', 'text' => 'Új épületek és magasabb szintek.', 'list' => [
        'joinery' => ['name' => 'Ácskötések', 'text' => 'Fecskefark és csap: szög nélkül is tart.', 'icon' => 'saw', 'at' => [3, 1], 'level' => 1, 'need' => [], 'hours' => 12, 'csp' => 4, 'gold' => 30, 'items' => ['log' => 2], 'gain' => ['build' => 5], 'opens' => 'A Raktár a 4. szinttől, a Laktanya a 8. szinttől tovább fejleszthető.'],
        'sawmill' => ['name' => 'Fűrésztelep', 'text' => 'Két ember helyett a víz húzza a fűrészt.', 'icon' => 'axe', 'at' => [2, 2], 'level' => 1, 'need' => ['joinery'], 'hours' => 24, 'csp' => 6, 'gold' => 60, 'items' => ['log' => 3, 'iron_ore' => 1], 'opens' => 'Új épület az Építőudvarban: a Fűrésztelep, amely minden favágásból több fát ad.'],
        'scaffold' => ['name' => 'Állványzat', 'text' => 'Magasabbra csak az épít, aki fel is tud mászni.', 'icon' => 'tower', 'at' => [4, 2], 'level' => 1, 'need' => ['joinery'], 'hours' => 20, 'csp' => 6, 'gold' => 50, 'items' => ['log' => 3, 'rope' => 1], 'opens' => 'A Palánk a 4., az Őrtornyok a 3. szinttől tovább építhetők.'],
        'cement' => ['name' => 'Római beton', 'text' => 'Mész, vulkáni hamu, víz. Víz alatt is megköt.', 'icon' => 'wall', 'at' => [3, 3], 'level' => 2, 'need' => ['sawmill', 'scaffold'], 'hours' => 36, 'csp' => 9, 'gold' => 120, 'items' => ['coal' => 3], 'gain' => ['store' => 10], 'opens' => 'A Raktár a 7. szinttől tovább fejleszthető.'],
        'hypocaust' => ['name' => 'Padlófűtés', 'text' => 'A meleg levegő a padló alatt jár.', 'icon' => 'flame', 'at' => [2, 4], 'level' => 2, 'need' => ['cement'], 'hours' => 40, 'csp' => 10, 'gold' => 160, 'items' => ['log' => 2, 'coal' => 3], 'opens' => 'Új épület az Építőudvarban: a Fürdőház. Jobb kedv zsoldnapon, gyorsabb gyógyulás.'],
        'torsion' => ['name' => 'Csavart ínköteg', 'text' => 'Az erő nem a fában van, hanem a kötélben.', 'icon' => 'bow', 'at' => [4, 4], 'level' => 3, 'need' => ['scaffold', 'cement'], 'hours' => 48, 'csp' => 12, 'gold' => 200, 'items' => ['rope' => 3, 'iron_ore' => 2], 'opens' => 'Megépíthető a Katapult.'],
        'aqueduct' => ['name' => 'Vízvezeték', 'text' => 'Mérföldekről hozza a tiszta vizet, csak a lejtés hajtja.', 'icon' => 'column', 'at' => [3, 5], 'level' => 4, 'need' => ['hypocaust', 'torsion'], 'all' => true, 'hours' => 72, 'csp' => 16, 'gold' => 350, 'items' => ['log' => 4, 'iron_ore' => 3], 'gain' => ['payday' => 1, 'heal' => 10, 'field' => 1], 'opens' => ''],
    ]],
    'arms' => ['name' => 'Fegyverművesség', 'text' => 'Kiegészítők fegyverre, vértre, pajzsra, sisakra és cipőre.', 'list' => [
        'whetstone' => ['name' => 'Fenőkő', 'text' => 'Vízzel, türelemmel, mindig egy irányba.', 'icon' => 'swords', 'at' => [3, 1], 'level' => 1, 'need' => [], 'hours' => 10, 'csp' => 4, 'gold' => 30, 'items' => ['iron_ore' => 1], 'fit' => 'edge', 'opens' => ''],
        'bellows' => ['name' => 'Bőrfújtató', 'text' => 'Két fújtató felváltva: a láng sosem lankad.', 'icon' => 'flame', 'at' => [2, 2], 'level' => 1, 'need' => ['whetstone'], 'hours' => 24, 'csp' => 7, 'gold' => 80, 'items' => ['coal' => 2, 'rope' => 1], 'opens' => 'A Kovácsműhely a 6. szinttől tovább fejleszthető.'],
        'quilting' => ['name' => 'Steppelés', 'text' => 'Három réteg gyapjú, sűrű öltésekkel.', 'icon' => 'heart', 'at' => [4, 2], 'level' => 1, 'need' => ['whetstone'], 'hours' => 16, 'csp' => 5, 'gold' => 40, 'items' => ['rope' => 1], 'fit' => 'padding', 'opens' => ''],
        'rimwork' => ['name' => 'Peremvasalás', 'text' => 'A pajzs széle kapja a legtöbbet.', 'icon' => 'shield', 'at' => [1, 3], 'level' => 2, 'need' => ['bellows'], 'hours' => 24, 'csp' => 7, 'gold' => 90, 'items' => ['iron_ore' => 2, 'coal' => 1], 'fit' => 'rim', 'opens' => ''],
        'balance' => ['name' => 'Súlypontszámítás', 'text' => 'Egy ujjnyi ólom a markolatban, és a penge repül.', 'icon' => 'scales', 'at' => [3, 3], 'level' => 2, 'need' => ['bellows', 'quilting'], 'hours' => 30, 'csp' => 8, 'gold' => 110, 'items' => ['iron_ore' => 2], 'fit' => 'grip', 'opens' => ''],
        'hobnails' => ['name' => 'Bakancsszegek', 'text' => 'Nyolcvan szeg egy talpban. A sár sem fog ki rajtuk.', 'icon' => 'boot', 'at' => [5, 3], 'level' => 2, 'need' => ['quilting'], 'hours' => 20, 'csp' => 6, 'gold' => 70, 'items' => ['iron_ore' => 2], 'fit' => 'nails', 'opens' => ''],
        'steel' => ['name' => 'Noricumi acél', 'text' => 'Az alpesi érc titka a lassú tűz.', 'icon' => 'hammer', 'at' => [2, 4], 'level' => 3, 'need' => ['rimwork', 'balance'], 'hours' => 48, 'csp' => 12, 'gold' => 220, 'items' => ['iron_ore' => 4, 'coal' => 4], 'gain' => ['smithgold' => 6], 'opens' => 'A Kovácsműhely a 8. szinttől tovább fejleszthető.'],
        'plume' => ['name' => 'Taréjtartó', 'text' => 'Messziről látszik, ki vezeti a sort, és a csapás is lecsúszik róla.', 'icon' => 'eagle', 'at' => [4, 4], 'level' => 3, 'need' => ['balance', 'hobnails'], 'hours' => 30, 'csp' => 8, 'gold' => 130, 'items' => ['iron_ore' => 2, 'rope' => 1], 'fit' => 'crest', 'opens' => ''],
        'serration' => ['name' => 'Fogazás', 'text' => 'Csúnya seb, gyors vég.', 'icon' => 'bolt', 'at' => [2, 5], 'level' => 4, 'need' => ['steel'], 'hours' => 60, 'csp' => 14, 'gold' => 300, 'items' => ['iron_ore' => 5, 'coal' => 4], 'fit' => 'teeth', 'opens' => ''],
        'lamellar' => ['name' => 'Pikkelypáncél', 'text' => 'Száz kis lemez, egymás fölé varrva.', 'icon' => 'wall', 'at' => [4, 5], 'level' => 4, 'need' => ['steel', 'plume'], 'hours' => 60, 'csp' => 14, 'gold' => 300, 'items' => ['iron_ore' => 6, 'coal' => 4], 'fit' => 'scales', 'opens' => ''],
    ]],
    'life' => ['name' => 'Orvoslás és ellátás', 'text' => 'Egészséges emberek, erős lovak, tele kamra.', 'list' => [
        'herbs' => ['name' => 'Gyógyfüvek', 'text' => 'Fűzfakéreg lázra, méz a sebre.', 'icon' => 'leaf', 'at' => [3, 1], 'level' => 1, 'need' => [], 'hours' => 12, 'csp' => 4, 'gold' => 30, 'items' => [], 'gain' => ['heal' => 8], 'opens' => ''],
        'scalpel' => ['name' => 'Sebészkés', 'text' => 'Bronz nyél, acél él, forró víz.', 'icon' => 'cross', 'at' => [2, 2], 'level' => 1, 'need' => ['herbs'], 'hours' => 24, 'csp' => 6, 'gold' => 70, 'items' => ['iron_ore' => 1, 'coal' => 1], 'gain' => ['wound' => 3], 'opens' => 'A Kórház a 8. szinttől tovább fejleszthető.'],
        'fodder' => ['name' => 'Kevert takarmány', 'text' => 'Zab, árpa, egy marék só.', 'icon' => 'horse', 'at' => [4, 2], 'level' => 1, 'need' => ['herbs'], 'hours' => 20, 'csp' => 5, 'gold' => 50, 'items' => ['supplies' => 1], 'gain' => ['horse' => 5], 'opens' => 'Az Istálló a 4. szinttől tovább fejleszthető.'],
        'splint' => ['name' => 'Sín és kötés', 'text' => 'A törött kar is újra pajzsot tart.', 'icon' => 'hands', 'at' => [1, 3], 'level' => 2, 'need' => ['scalpel'], 'hours' => 30, 'csp' => 7, 'gold' => 90, 'items' => ['log' => 1, 'rope' => 1], 'gain' => ['wound' => 5], 'opens' => ''],
        'salting' => ['name' => 'Sózás', 'text' => 'A tengerparti só télen aranyat ér.', 'icon' => 'ham', 'at' => [3, 3], 'level' => 2, 'need' => ['scalpel', 'fodder'], 'hours' => 30, 'csp' => 7, 'gold' => 100, 'items' => ['supplies' => 2], 'gain' => ['food' => 1], 'opens' => ''],
        'galen' => ['name' => 'A görög orvos könyvei', 'text' => 'A test titkai tekercsekbe írva.', 'icon' => 'book', 'at' => [2, 4], 'level' => 3, 'need' => ['splint', 'salting'], 'hours' => 48, 'csp' => 11, 'gold' => 200, 'items' => [], 'gain' => ['heal' => 10], 'opens' => 'A Kórház a 11. szinttől tovább fejleszthető.'],
        'breeding' => ['name' => 'Nemesítés', 'text' => 'Hispán mén, gall kanca.', 'icon' => 'horse', 'at' => [4, 4], 'level' => 3, 'need' => ['fodder', 'salting'], 'hours' => 48, 'csp' => 11, 'gold' => 200, 'items' => ['supplies' => 2], 'gain' => ['mounted' => 4], 'opens' => 'Az Istálló a 7. szinttől tovább fejleszthető.'],
        'hygiene' => ['name' => 'Tábori rend', 'text' => 'Latrina a szél alatt, kút a szél felől.', 'icon' => 'sun', 'at' => [3, 5], 'level' => 4, 'need' => ['galen', 'breeding'], 'all' => true, 'hours' => 72, 'csp' => 15, 'gold' => 320, 'items' => ['log' => 3], 'gain' => ['hp' => 4, 'heal' => 10], 'opens' => ''],
    ]],
    'lore' => ['name' => 'Rajz és hadtudomány', 'text' => 'Saját tervrajzok, jobb kiképzés, új képességpontok.', 'list' => [
        'desk' => ['name' => 'Rajzolóasztal', 'text' => 'Körző, vonalzó, és egy csendes sarok.', 'icon' => 'quill', 'at' => [3, 1], 'level' => 1, 'need' => [], 'hours' => 14, 'csp' => 5, 'gold' => 40, 'items' => ['log' => 1], 'opens' => 'Megnyílik a Rajzasztal: a megkezdett tervrajzaitokhoz magatok is kidolgozhatjátok a hiányzó lapokat.'],
        'manual' => ['name' => 'Gyakorlókönyv', 'text' => 'Ábrákkal, mert nem mindenki tud olvasni.', 'icon' => 'book', 'at' => [2, 2], 'level' => 1, 'need' => ['desk'], 'hours' => 24, 'csp' => 6, 'gold' => 60, 'items' => [], 'gain' => ['xp' => 5], 'opens' => 'A Gyakorlótér a 6. szinttől tovább fejleszthető.'],
        'reverse' => ['name' => 'Visszafejtés', 'text' => 'Szétszedni könnyű. Összerakni tanulságos.', 'icon' => 'gear', 'at' => [4, 2], 'level' => 2, 'need' => ['desk'], 'hours' => 36, 'csp' => 8, 'gold' => 120, 'items' => ['iron_ore' => 2], 'opens' => 'A Rajzasztalon teljesen új tervrajzot is kezdhettek azokhoz a tárgyakhoz, amelyekből van nálatok.'],
        'signals' => ['name' => 'Kürtjelek', 'text' => 'Egy hosszú, két rövid: zárd a sort.', 'icon' => 'trumpet', 'at' => [1, 3], 'level' => 2, 'need' => ['manual'], 'hours' => 30, 'csp' => 7, 'gold' => 90, 'items' => [], 'gain' => ['breaks' => 5], 'opens' => ''],
        'archive' => ['name' => 'Levéltár', 'text' => 'Minden rajznak helye van, és minden helynek neve.', 'icon' => 'scroll', 'at' => [3, 3], 'level' => 2, 'need' => ['manual', 'reverse'], 'hours' => 36, 'csp' => 8, 'gold' => 120, 'items' => ['log' => 2], 'gain' => ['plan' => 20], 'opens' => ''],
        'strategy' => ['name' => 'Hadmérnöki iskola', 'text' => 'Homokasztal, fabábuk, hosszú esték.', 'icon' => 'map', 'at' => [5, 3], 'level' => 2, 'need' => ['reverse'], 'hours' => 48, 'csp' => 10, 'gold' => 150, 'items' => [], 'gain' => ['points' => 1], 'opens' => ''],
        'beacons' => ['name' => 'Jelzőtüzek', 'text' => 'Dombról dombra száll a hír, gyorsabban, mint a ló.', 'icon' => 'tower', 'at' => [2, 4], 'level' => 3, 'need' => ['signals', 'archive'], 'hours' => 40, 'csp' => 10, 'gold' => 160, 'items' => ['log' => 3], 'gain' => ['warning' => 24, 'raid' => 4], 'opens' => ''],
        'copyists' => ['name' => 'Másolóműhely', 'text' => 'Hat írnok, egy felolvasó.', 'icon' => 'letter', 'at' => [4, 4], 'level' => 3, 'need' => ['archive', 'strategy'], 'hours' => 48, 'csp' => 11, 'gold' => 200, 'items' => [], 'gain' => ['draft' => 30], 'opens' => ''],
        'commentary' => ['name' => 'A gall háború jegyzetei', 'text' => 'Caesar saját kezű feljegyzései, a végén néhány üres lappal.', 'icon' => 'laurel', 'at' => [3, 5], 'level' => 5, 'need' => ['beacons', 'copyists'], 'all' => true, 'hours' => 96, 'csp' => 20, 'gold' => 500, 'items' => [], 'gain' => ['points' => 3, 'attack' => 3], 'opens' => ''],
    ]],
];

/** @return array<string,array<string,mixed>> minden technológia egy listában */
function game_research_list(): array
{
    static $all = null;
    return $all ??= array_merge(...array_column(GAME_RESEARCH, 'list'));
}

/** @return array{done:list<string>,run:list<array{key:string,until:string,started:string,plan?:string}>} */
function game_research_state(PDO $pdo): array
{
    return (json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='research'")->fetchColumn(), true) ?: []) + ['done' => [], 'run' => []];
}

function game_researched(PDO $pdo, string $key): bool
{
    return in_array($key, game_research_state($pdo)['done'], true);
}

/** Melyik technológia hiányzik ehhez a szinthez? Üres szöveg: egyik sem. Amibe már CSP-t fektettél, az befejezhető. */
function game_research_gate(PDO $pdo, string $building, int $level): string
{
    if (game_step_paid($pdo, 'build:' . (isset(GAME_WORKS[$building]) ? 'work_' : '') . $building) > 0) return '';
    foreach (GAME_RESEARCH_GATES[$building] ?? [] as $from => $key) if ($level >= $from && !game_researched($pdo, $key)) return $key;
    return '';
}

function game_require_research(PDO $pdo, string $building, int $level): void
{
    if (($key = game_research_gate($pdo, $building, $level)) !== '') throw new RuntimeException('Ehhez előbb ki kell kutatni a Kutatósátorban: ' . game_research_list()[$key]['name'] . '.');
}

function game_research_slots(int $level): int
{
    $n = 0;
    foreach (GAME_RESEARCH_RULES['slots'] as $from => $slots) if ($level >= $from) $n = $slots;
    return $n;
}

/** A sátorban dolgozó tudós, vagy null. */
function game_scholar(PDO $pdo): ?array
{
    return $pdo->query("SELECT s.* FROM soldiers s JOIN soldier_missions m ON m.soldier_id=s.id WHERE m.mission_type='post' AND m.mission_ref='scholar'")->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Ennyi időbe telik most egy munka: a sátor szintje, a tudós esze és a képességek rövidítik. */
function game_research_factor(PDO $pdo, bool $draft = false): float
{
    $scholar = game_scholar($pdo);
    $k = (1 - GAME_RESEARCH_RULES['faster'] / 100 * max(0, game_building_level($pdo, 'research') - 1)) * (1 - min(60, game_bonus($pdo, 'studytime')) / 100)
        * (1 - ($scholar ? min(GAME_RESEARCH_RULES['scholar_max'], GAME_RESEARCH_RULES['scholar'] * (int) $scholar['intelligence']) : 0) / 100);
    return $draft ? $k * (1 - game_bonus($pdo, 'draft') / 100) : $k;
}

function game_research_need(PDO $pdo, int $level): void
{
    if (game_building_level($pdo, 'research') < $level) throw new RuntimeException('Ehhez ' . $level . '. szintű Kutatósátor kell.');
}

/** A munka elindul; admin módban azonnal kész. */
function game_research_run(PDO $pdo, array $s, array $job, int $hours, string $name): string
{
    $now = game_simulated_time($pdo);
    $left = game_free_work() ? 0 : max(1, (int) round($hours));
    $s['run'][] = $job + ['started' => $now, 'until' => (new DateTimeImmutable($now, new DateTimeZone('UTC')))->modify('+' . $left . ' hours')->format('Y-m-d H:i:s')];
    game_set_state($pdo, 'research', json_encode($s));
    if ($left) return 'Elkezdődött: ' . $name . '. ' . $left . ' óra múlva készül el, addig a sátor magától dolgozik rajta.';
    game_process_research($pdo, $now);
    return 'Elkészült: ' . $name . '.';
}

/** Egy CSP egy technológiára. Üres szöveg: még kell bele. */
function game_study(PDO $pdo, string $key): string
{
    $t = game_research_list()[$key] ?? throw new RuntimeException('Ilyen kutatás nincs.');
    game_research_need($pdo, $t['level']);
    $s = game_research_state($pdo);
    if (in_array($key, $s['done'], true)) throw new RuntimeException('Ezt már kikutattátok.');
    if (in_array($key, array_column($s['run'], 'key'), true)) throw new RuntimeException('Ezen már dolgoznak.');
    if (($why = game_tree_blocked(game_research_list(), $t, $s['done'])) !== '') throw new RuntimeException($why);
    game_research_room($pdo, $s);
    $job = 'study:' . $key;
    if (game_step_paid($pdo, $job) === 0) game_pay($pdo, (int) ceil($t['gold'] * (1 - game_bonus($pdo, 'studygold') / 100)));
    game_take_materials($pdo, $job, $t['items']);
    if (!game_pay_step($pdo, $job, $t['csp'])) return '';
    return game_research_run($pdo, $s, ['key' => $key], (int) round($t['hours'] * game_research_factor($pdo)), $t['name']);
}

function game_research_room(PDO $pdo, array $s): void
{
    $slots = game_research_slots(game_building_level($pdo, 'research'));
    if (count($s['run']) >= $slots) throw new RuntimeException('A sátorban most ' . $slots . ' munka fut egyszerre, több nem fér. Várd meg, amíg elkészül.');
}

/** A Rajzasztalon most kidolgozható lapok: tervrajz => [pénz, CSP, óra]. @return array<string,array{gold:int,csp:int,hours:int}> */
function game_drafts(PDO $pdo): array
{
    if (!game_researched($pdo, 'desk') || !game_is_open($pdo, 'smithy')) return [];
    $have = game_plans($pdo);
    $owned = game_researched($pdo, 'reverse') ? game_gear_owned($pdo) : [];
    $reach = game_building_level($pdo, 'smithy') + 2;
    $r = GAME_RESEARCH_RULES['draft'];
    $factor = game_research_factor($pdo, true);
    $cheap = 1 - game_bonus($pdo, 'draft') / 100;
    $list = [];
    $add = static function (string $plan) use (&$list, $r, $factor, $cheap): void {
        $c = game_plan_info($plan)['color'];
        $step = $c === '' ? 1 : 1 + (int) array_search($c, array_keys(GAME_SMITH_COLORS), true);
        $list[$plan] = ['gold' => (int) ceil($r['gold'] * $step * $cheap), 'csp' => $r['csp'] + $step - 1, 'hours' => max(1, (int) round(($r['hours'] + 10 * ($step - 1)) * $factor))];
    };
    foreach ($have as $plan => $n) if ($n < game_plan_info($plan)['pages']) $add($plan);
    // Visszafejtés: a nálatok lévő tárgyak következő, még meg sem kezdett színe.
    foreach ($owned as $base) foreach (GAME_SMITH_COLORS as $c => $rule) {
        $plan = $base . '_' . $c;
        if (($have[$plan] ?? 0) >= game_plan_info($plan)['pages']) continue;
        if (!isset($have[$plan]) && $rule['level'] <= $reach) $add($plan);
        break;
    }
    return $list;
}

/** Egy CSP egy saját tervlapra. */
function game_draft(PDO $pdo, string $plan): string
{
    $s = game_research_state($pdo);
    if (in_array($plan, array_column($s['run'], 'plan'), true)) throw new RuntimeException('Ezen a rajzon már dolgoznak.');
    $d = game_drafts($pdo)[$plan] ?? throw new RuntimeException('Ezt a rajzot most nem tudjátok kidolgozni.');
    game_research_need($pdo, 1);
    game_research_room($pdo, $s);
    if (game_step_paid($pdo, 'study:page:' . $plan) === 0) game_pay($pdo, $d['gold']);
    if (!game_pay_step($pdo, 'study:page:' . $plan, $d['csp'])) return '';
    return game_research_run($pdo, $s, ['key' => 'page', 'plan' => $plan, 'gold' => $d['gold']], $d['hours'], 'egy lap ehhez: ' . game_plan_info($plan)['name']);
}

/** A lejárt munkák elkészülnek, és levél jön róluk. */
function game_process_research(PDO $pdo, string $now): void
{
    $s = game_research_state($pdo);
    $ready = array_values(array_filter($s['run'], static fn (array $r): bool => $r['until'] <= $now));
    if (!$ready) return;
    $s['run'] = array_values(array_filter($s['run'], static fn (array $r): bool => $r['until'] > $now));
    foreach ($ready as $r) if ($r['key'] !== 'page') $s['done'][] = $r['key'];
    game_set_state($pdo, 'research', json_encode($s));
    foreach ($ready as $r) {
        if ($r['key'] === 'page') {
            $p = game_plan_info($r['plan']);
            if ((game_plans($pdo)[$r['plan']] ?? 0) >= $p['pages']) {
                game_add_gold($pdo, (int) ($r['gold'] ?? 0));
                game_mail($pdo, $r['until'], 'research', 'Feleslegessé vált rajz', 'Mire a tudósok végeztek, máshonnan is megkaptátok az utolsó lapot ehhez: ' . $p['name'] . '. Az árát visszakaptad: ' . game_money((int) ($r['gold'] ?? 0)) . '.', 'research');
                continue;
            }
            $got = game_plan_add($pdo, $r['plan'], 'a saját Rajzasztalotok');
            game_mail($pdo, $r['until'], 'research', 'Elkészült egy tervlap', $got['text'], 'smithy');
            continue;
        }
        $t = game_research_list()[$r['key']];
        $gain = [];
        foreach ($t['gain'] ?? [] as $k => $n) $gain[] = str_replace('{n}', (string) $n, GAME_BONUS_TEXT[$k]) . '.';
        if (isset($t['fit'])) $gain[] = 'Új kiegészítő a Kovácsműhelyben: ' . GAME_FITS[$t['fit']]['name'] . '. ' . game_fit_text($t['fit']) . '.';
        if ($t['opens'] !== '') $gain[] = $t['opens'];
        game_log_event($pdo, $r['until'], 'quest', 'Elkészült kutatás: ' . $t['name'] . '.');
        game_mail($pdo, $r['until'], 'research', 'Kikutattátok: ' . $t['name'], $t['text'] . ' ' . implode(' ', $gain), isset($t['fit']) ? 'smithy' : (isset(($t['gain'] ?? [])['points']) ? 'command' : (str_contains($t['opens'], 'ajzasztal') ? 'research' : ($t['opens'] !== '' ? 'buildings' : 'research'))));
    }
}

/** Egy kiegészítő hatása szövegként. */
function game_fit_text(string $fit): string
{
    $list = [];
    foreach (GAME_FITS[$fit]['stats'] as $k => $n) $list[] = '+' . $n . (in_array($k, ['crit', 'block'], true) ? '% ' : ' ') . GAME_ITEM_STATS[$k];
    return implode(', ', $list);
}

/** Kikutatták-e már ezt a kiegészítőt? */
function game_fit_known(PDO $pdo, string $fit): bool
{
    foreach (game_research_list() as $key => $t) if (($t['fit'] ?? '') === $fit) return game_researched($pdo, $key);
    return false;
}

/** Napi apróságok: ajándék a kapunál, éjszakai ötlet. */
function game_bonus_day(PDO $pdo, string $now): void
{
    if (random_int(1, 100) <= game_bonus($pdo, 'gift')) {
        [$slug, $n, $what] = [['log', 2, 'két farönk'], ['supplies', 1, 'egy láda ellátmány'], ['iron_ore', 1, 'egy darab vasérc'], ['rope', 1, 'egy tekercs kötél'], ['coal', 2, 'két kosár faszén']][random_int(0, 4)];
        if (game_store_item($pdo, $slug, $n)) game_log_event($pdo, $now, 'home', 'Egy régi vendég ajándékot hagyott a kapunál: ' . $what . '.');
    }
    if (random_int(1, 100) <= game_bonus($pdo, 'insight') && $page = game_plan_find($pdo, 100, 'éjszakai ötlet')) game_mail($pdo, $now, 'research', 'Isteni szikra', 'Éjjel felriadtál, és azonnal lerajzoltad, amit álmodtál. ' . $page['text'], 'smithy');
}

/** A felületnek: állapot, futó munkák, rajzasztal, tudós. */
function game_research_view(PDO $pdo): array
{
    $s = game_research_state($pdo);
    return ['done' => $s['done'], 'run' => $s['run'], 'slots' => game_research_slots(game_building_level($pdo, 'research')), 'factor' => game_research_factor($pdo), 'drafts' => (object) game_drafts($pdo), 'scholar' => ($x = game_scholar($pdo)) ? (int) $x['id'] : 0];
}

function game_appoint_scholar(PDO $pdo, array $soldier): string
{
    game_research_need($pdo, 1);
    if (game_scholar($pdo)) throw new RuntimeException('Már dolgozik egy tudós a sátorban.');
    $q = $pdo->prepare('SELECT 1 FROM squad_leaders WHERE soldier_id=?');
    $q->execute([$soldier['id']]);
    if ($q->fetchColumn()) throw new RuntimeException($soldier['name'] . ' egy alakulatot vezet, rá ott van szükség.');
    game_lock_soldiers($pdo, [(int) $soldier['id']], 'post', 'scholar', 'working', game_simulated_time($pdo));
    return $soldier['name'] . ' mostantól a Kutatósátorban dolgozik.';
}

function game_dismiss_scholar(PDO $pdo): string
{
    $s = game_scholar($pdo) ?? throw new RuntimeException('Most senki sem dolgozik a sátorban.');
    game_release_mission($pdo, 'post', 'scholar');
    return $s['name'] . ' visszatért az alakulatához.';
}
