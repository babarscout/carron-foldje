<?php
declare(strict_types=1);

// ================================================================
// BARBÁR NÉPEK ÉS HARCOSOK
// Mindig a közeli nép tör be: Galliában a germánok, Britanniában a kelták, Afrikában a sivatagi törzsek.
// Az alapértékek itt vannak. A tulajdonos a Fejlesztői fülön felülírhatja őket; az átírt értékek a data/items.json
// fájlba kerülnek („barb_” kezdetű kulccsal, a tárgyak mellé), és minden játékosnál azonnal érvényesek.
// ================================================================

/** near: ezekben a provinciákban ez a nép a támadó (a név eleje számít). Ami egyikben sincs benne, ott a germánok jönnek. */
const GAME_PEOPLES = [
    'german' => ['name' => 'Germánok', 'near' => ['Gallia', 'Germania', 'Raetia', 'Noricum'], 'text' => 'A Rajna túlpartjáról jönnek. Erősek közelharcban, sok bennük a düh, és kevés a vért.'],
    'celt' => ['name' => 'Kelták', 'near' => ['Britannia'], 'text' => 'Britannia törzsei. Gyorsak, jól kritizálnak, és a parittyásaik messziről is veszélyesek.'],
    'mountain' => ['name' => 'Hegyi szörnyek', 'near' => [], 'text' => 'A hegyek járataiban laknak, és sosem törnek be. Fajtánként legalább két és félszer olyan erősek, mint egy átlagos erdei állat.'],
    'african' => ['name' => 'Afrikaiak', 'near' => ['Africa', 'Mauretania', 'Aegyptus', 'Creta et Cyrenaica'], 'text' => 'A sivatag és a hegyek törzsei. Fürgék, és több köztük az íjász meg a dárdavető.'],
];

/**
 * Harcosok. stats: életerő, támadás, védelem közelharc ellen, védelem lövések ellen, gyorsaság, kritikus (%), messziről támad-e.
 * Az életerő és a támadás a játékos katonáinak erejével együtt nő. chief: vezér, csapatonként egy jön belőle.
 */
const GAME_BARBARIANS = [
    'ger_chief' => ['people' => 'german', 'name' => 'Germán törzsfő', 'chief' => true, 'stats' => [51, 16.5, 3, 6, 4, 8, false], 'text' => 'Szarvas sisakot visel, és kürttel irányítja a rohamot. A csapat legerősebb harcosa.'],
    'ger_axe' => ['people' => 'german', 'name' => 'Bárdos', 'stats' => [34, 11, 3, 2, 4, 8, false], 'text' => 'Kerek pajzs, kétélű bárd. A törzs derékhada, nincs nagy gyengéje.'],
    'ger_berserker' => ['people' => 'german', 'name' => 'Medvebőrös', 'stats' => [32, 12, 4, 0, 4, 10, false], 'text' => 'Dühöngő harcos medvebőrben. Nagyot üt, de pajzsa nincs: messziről kell lelőni.'],
    'ger_hunter' => ['people' => 'german', 'name' => 'Vadász', 'stats' => [31, 11.5, 0, 2, 4, 9, true], 'text' => 'Az erdő íjásza. Messziről lő, közelről könnyű ellenfél.'],
    'ger_maiden' => ['people' => 'german', 'name' => 'Pajzsos harcosnő', 'stats' => [33, 10.5, 1, 8, 4, 8, false], 'text' => 'Karddal és festett pajzzsal harcol. A nyilat felfogja, közelharcban sebezhetőbb.'],
    'ger_priest' => ['people' => 'german', 'name' => 'Öreg pap', 'stats' => [39, 10, 4, 4, 3, 6, false], 'text' => 'A koponyás bot őrzője. Lassú, de sok csatát túlélt, és nehéz ledönteni.'],

    'celt_chief' => ['people' => 'celt', 'name' => 'Kelta törzsfő', 'chief' => true, 'stats' => [52, 16, 4, 5, 3, 8, false], 'text' => 'Bronzsisak, kockás köpeny és vadkanfejes jogar. Megfontolt, szívós vezér.'],
    'celt_queen' => ['people' => 'celt', 'name' => 'Harcos királynő', 'chief' => true, 'stats' => [46, 17, 2, 6, 5, 11, false], 'text' => 'Kékre festett arccal, lándzsával vezeti a népét. Gyors, és nagyot üt.'],
    'celt_sword' => ['people' => 'celt', 'name' => 'Kelta kardforgató', 'stats' => [34, 12, 2, 1, 4, 9, false], 'text' => 'Félmeztelenül, hosszú karddal harcol. Erős a csapása, de vértje nincs.'],
    'celt_spear' => ['people' => 'celt', 'name' => 'Briton lándzsás', 'stats' => [34, 11, 2, 6, 4, 8, false], 'text' => 'Festett bőrű harcos szögletes pajzzsal. A lövések ellen jól véd.'],
    'celt_slinger' => ['people' => 'celt', 'name' => 'Kelta parittyás', 'stats' => [28, 10.5, 0, 3, 6, 8, true], 'text' => 'Könnyű lábú felderítő. Messziről hajítja a követ, és nehéz eltalálni.'],
    'celt_druid' => ['people' => 'celt', 'name' => 'Druida', 'stats' => [38, 9.5, 4, 3, 3, 7, false], 'text' => 'Tölgylomb-koszorú, sarló és fagyöngy. Nem gyors, de nehezen esik el.'],

    // Hegyi szörnyek: a hegyi ösvények ellenfelei. xp: a legyőzésükért járó közös tapasztalat.
    'goblin' => ['people' => 'mountain', 'name' => 'Goblin', 'image' => 'foe_goblin.webp', 'xp' => 24, 'stats' => [84, 21, 3, 3, 7, 8, false], 'text' => 'Kicsi, gonosz és sosem jár egyedül. Homokot szór a szemedbe, aztán a térdedre üt.'],
    'goblin_thief' => ['people' => 'mountain', 'name' => 'Goblin tolvaj', 'image' => 'foe_goblin_thief.webp', 'xp' => 28, 'stats' => [78, 22, 1, 5, 10, 14, false], 'text' => 'Mérgezett tőrrel dolgozik, és mindig ő lép előbb.'],
    'goblin_guard' => ['people' => 'mountain', 'name' => 'Goblin pajzsos', 'image' => 'foe_goblin_guard.webp', 'xp' => 34, 'stats' => [110, 19, 4, 11, 5, 6, false], 'text' => 'Lopott római pajzs mögé bújik. Lőni szinte hiába, közelről kell megtörni.'],
    'goblin_king' => ['people' => 'mountain', 'name' => 'Goblinkirály', 'image' => 'foe_goblin_king.webp', 'xp' => 90, 'chief' => true, 'stats' => [168, 25, 5, 6, 4, 10, false], 'text' => 'A csarnok ura. Ha elordítja magát, a goblinok felbátorodnak, az emberekbe pedig belebújik a félelem.'],
    'orc' => ['people' => 'mountain', 'name' => 'Bárdos ork', 'image' => 'foe_orc.webp', 'xp' => 70, 'stats' => [142, 26, 4, 7, 3, 9, false], 'text' => 'Két ember magas, és a bárdja két embert ér egy csapással. Lassú: ellene megéri kivárni.'],

    'afr_chief' => ['people' => 'african', 'name' => 'Berber törzsfő', 'chief' => true, 'stats' => [48, 16.5, 3, 6, 4, 9, false], 'text' => 'Görbe karddal és díszes pajzzsal vezeti a hegyi törzseket.'],
    'afr_garamas' => ['people' => 'african', 'name' => 'Garamas harcos', 'stats' => [36, 11.5, 3, 6, 3, 8, false], 'text' => 'Kendőbe burkolt sivatagi lándzsás, nagy bőrpajzzsal. A csapat fala.'],
    'afr_numidian' => ['people' => 'african', 'name' => 'Numida lovas', 'stats' => [32, 11.5, 2, 2, 5, 8, false], 'text' => 'Lóhoz szokott, fürge harcos. A palánk előtt leszáll, és dárdával támad.'],
    'afr_mauri' => ['people' => 'african', 'name' => 'Maurus dárdavető', 'stats' => [30, 10.5, 1, 1, 5, 8, true], 'text' => 'Egész nyaláb dárdát hoz magával, és futtában hajítja el őket.'],
    'afr_nubian' => ['people' => 'african', 'name' => 'Núbiai íjász', 'stats' => [30, 12, 0, 1, 4, 10, true], 'text' => 'A kusita királyság mesterlövésze. Messziről ő a legveszélyesebb, közelről gyenge.'],
];

/** Hadrendek: ki vezeti őket, és a harcosok milyen sorrendben ismétlődnek. A szöveg elárulja, mire készüljetek. */
const GAME_RAID_LINES = [
    'mixed' => ['chief' => 'ger_chief', 'kinds' => ['ger_axe', 'ger_maiden', 'ger_berserker', 'ger_hunter', 'ger_axe'], 'text' => 'Vegyes csapat: van köztük bárdos, pajzsos és vadász is.'],
    'shields' => ['chief' => 'ger_chief', 'kinds' => ['ger_maiden', 'ger_axe', 'ger_maiden', 'ger_hunter', 'ger_maiden'], 'text' => 'Sok a pajzsos. A lövések ellen jól védettek, közelharcban sebezhetőbbek.'],
    'axes' => ['chief' => 'ger_chief', 'kinds' => ['ger_axe', 'ger_berserker', 'ger_axe', 'ger_axe', 'ger_hunter'], 'text' => 'Bárdosok és dühöngő medvebőrösök. A lövészeitek sokat érnek ellenük.'],
    'bows' => ['chief' => 'ger_chief', 'kinds' => ['ger_hunter', 'ger_axe', 'ger_hunter', 'ger_maiden', 'ger_priest'], 'text' => 'Sok az íjászuk. A pajzs most aranyat ér.'],
    'riders' => ['chief' => 'ger_chief', 'kinds' => ['ger_maiden', 'ger_axe', 'ger_hunter', 'ger_maiden', 'ger_berserker'], 'text' => 'Lovon jönnek, de a palánk előtt leszállnak. Fürge, gyors kezű csapat.'],
    'pirates' => ['chief' => 'ger_chief', 'kinds' => ['ger_axe', 'ger_axe', 'ger_maiden', 'ger_hunter', 'ger_axe'], 'text' => 'Bárddal és pajzzsal harcolnak, összeszokott csapat.'],
    'wild' => ['chief' => 'ger_chief', 'kinds' => ['ger_berserker', 'ger_hunter', 'ger_berserker', 'ger_priest', 'ger_berserker'], 'text' => 'Állatbőrbe öltözött harcosok. A medvebőrösöket messziről érdemes lőni.'],
    'veterans' => ['chief' => 'ger_chief', 'kinds' => ['ger_priest', 'ger_axe', 'ger_maiden', 'ger_priest', 'ger_hunter'], 'text' => 'Sokat látott, vén harcosok a papjaikkal. Lassúak, de nehéz legyőzni őket.'],

    'celts' => ['chief' => 'celt_chief', 'kinds' => ['celt_sword', 'celt_spear', 'celt_slinger', 'celt_spear', 'celt_druid'], 'text' => 'Kelta vegyes csapat: kardforgatók, lándzsások, parittyások és egy druida.'],
    'celt_swords' => ['chief' => 'celt_chief', 'kinds' => ['celt_sword', 'celt_spear', 'celt_sword', 'celt_sword', 'celt_slinger'], 'text' => 'Hosszú kardos harcosok vért nélkül. A lövészeitek sokat érnek ellenük.'],
    'celt_queen' => ['chief' => 'celt_queen', 'kinds' => ['celt_spear', 'celt_sword', 'celt_spear', 'celt_slinger', 'celt_druid'], 'text' => 'A királynőjük vezeti őket. Pajzsos lándzsások: közelharcban sebezhetőbbek.'],
    'celt_slings' => ['chief' => 'celt_chief', 'kinds' => ['celt_slinger', 'celt_spear', 'celt_slinger', 'celt_sword', 'celt_druid'], 'text' => 'Sok a parittyásuk. A pajzs most aranyat ér.'],

    'africans' => ['chief' => 'afr_chief', 'kinds' => ['afr_garamas', 'afr_numidian', 'afr_mauri', 'afr_garamas', 'afr_nubian'], 'text' => 'Sivatagi vegyes csapat: lándzsások, lovasok, dárdavetők és íjászok.'],
    'afr_riders' => ['chief' => 'afr_chief', 'kinds' => ['afr_numidian', 'afr_garamas', 'afr_numidian', 'afr_mauri', 'afr_numidian'], 'text' => 'Fürge lovasok, a palánk előtt leszállnak. Nehéz eltalálni őket.'],
    'afr_bows' => ['chief' => 'afr_chief', 'kinds' => ['afr_nubian', 'afr_garamas', 'afr_mauri', 'afr_garamas', 'afr_numidian'], 'text' => 'Sok a lövészük. A pajzs most aranyat ér.'],
    'afr_shields' => ['chief' => 'afr_chief', 'kinds' => ['afr_garamas', 'afr_garamas', 'afr_numidian', 'afr_garamas', 'afr_nubian'], 'text' => 'Nagy pajzsos sivatagi harcosok. Közelharcban sebezhetőbbek.'],
];

/** Törzsek és a hadrendjük. */
const GAME_RAID_TRIBES = [
    'Chattus portyázók' => 'veterans', 'Cheruscus harcosok' => 'mixed', 'Tencter lovasok' => 'riders', 'Usipus fosztogatók' => 'axes', 'Chaucus kalózok' => 'pirates', 'Bructer hadinép' => 'shields',
    'Marsus bárdosok' => 'axes', 'Sugamber martalócok' => 'mixed', 'Frisius partjárók' => 'bows', 'Angrivarius erdőjárók' => 'wild', 'Chamavus portya' => 'bows', 'Ampsivarius menekültek' => 'mixed',
    'Hermundur pajzsosok' => 'shields', 'Mattiacus lázadók' => 'veterans', 'Suebus vándorok' => 'riders', 'Marcomann harcosok' => 'shields', 'Quad lovasok' => 'riders', 'Canninefas hajósok' => 'pirates',
    'Longobard medvebőrösök' => 'wild', 'Semno farkasbőrösök' => 'wild',
    'Silur hegylakók' => 'celt_swords', 'Ordovix harcosok' => 'celts', 'Brigans hadinép' => 'celt_queen', 'Icenus felkelők' => 'celt_queen', 'Trinobans portyázók' => 'celts', 'Catuvellaun kardosok' => 'celt_swords', 'Durotrix parittyások' => 'celt_slings', 'Dumnonius partjárók' => 'celt_slings',
    'Garamas sivatagjárók' => 'afr_shields', 'Numida lovasok' => 'afr_riders', 'Maurus dárdavetők' => 'afr_bows', 'Gaetulus fosztogatók' => 'africans', 'Núbiai íjászok' => 'afr_bows', 'Musulamius lázadók' => 'africans', 'Nasamon homokjárók' => 'afr_riders', 'Berber hegylakók' => 'afr_shields',
];
/** A magányos portyázó, aki az első betörést hozza. */
const GAME_RAID_SCOUT = 'ger_axe';
/** A harcosok értékei: [név, legkisebb, legnagyobb]. */
const GAME_BARB_STATS = ['hp' => ['Életerő', 1, 500], 'attack' => ['Támadás', 1, 100], 'defense' => ['Védelem közelharc ellen', 0, 60], 'guard' => ['Védelem lövések ellen', 0, 60], 'speed' => ['Gyorsaság', 0, 30], 'crit' => ['Kritikus találat (%)', 0, 100]];

/** Egy harcos érvényes adatai: az itteni alap, rajta a tulajdonos átírásai. @return array{key:string,people:string,name:string,image:string,chief:bool,hp:float,attack:float,defense:float,guard:float,speed:float,crit:float,ranged:bool,text:string} */
function game_barbarian(string $key): array
{
    $b = GAME_BARBARIANS[$key];
    $own = game_items_custom()['barb_' . $key] ?? [];
    $stats = ($own['stats'] ?? []) + array_combine([...array_keys(GAME_BARB_STATS), 'ranged'], $b['stats']);
    return ['key' => $key, 'people' => $b['people'], 'name' => $own['name'] ?? $b['name'], 'image' => $b['image'] ?? 'raider_' . $key . '.webp', 'chief' => $b['chief'] ?? false, 'text' => $own['text'] ?? $b['text']] + $stats;
}

/** Egy törzs hadrendje; a régi mentések ismeretlen nevű csapata vegyes. */
function game_raid_line(string $tribe): array
{
    return GAME_RAID_LINES[GAME_RAID_TRIBES[$tribe] ?? 'mixed'];
}

function game_tribe_people(string $tribe): string
{
    return GAME_BARBARIANS[game_raid_line($tribe)['chief']]['people'];
}

/** Melyik nép él egy provincia közelében? */
function game_province_people(string $province): string
{
    foreach (GAME_PEOPLES as $key => $p) foreach ($p['near'] as $start) if (str_starts_with($province, $start)) return $key;
    return 'german';
}

/** A helyőrségetek környékén élő nép törzsei. @return list<string> */
function game_near_tribes(PDO $pdo): array
{
    $h = $pdo->query('SELECT q,r FROM map_hexes WHERE is_home=1')->fetch(PDO::FETCH_ASSOC);
    $people = game_province_people($h ? (string) (game_empire_provinces()[game_empire_province((int) $h['q'], (int) $h['r'])][0] ?? '') : '');
    return array_values(array_filter(array_keys(GAME_RAID_TRIBES), static fn (string $t): bool => game_tribe_people($t) === $people));
}

/** Egy harcos a csatához. scale: a játékos erejéhez mért szorzó; weak: ennyivel gyengébb a csapása (a palánk miatt). */
function game_barbarian_unit(string $key, int $id, string $name, float $scale, float $weak = 0, float $hp = 1, float $attack = 1): array
{
    $b = game_barbarian($key);
    $hp = (int) max(1, round($b['hp'] * $scale * $hp));
    return ['id' => $id, 'name' => $name, 'ranged' => (bool) $b['ranged'], 'hp' => $hp, 'max' => $hp, 'slug' => $key, 'attack' => $b['attack'] * $scale * $attack * (1 - $weak), 'defense' => (float) $b['defense'], 'guard' => (float) $b['guard'], 'speed' => (int) round($b['speed']), 'crit' => (float) $b['crit']] + game_foe_arts($key);
}

/** Egy barbár csapat, élén a vezérrel. */
function game_raid_foes(int $strength, float $scale, string $tribe, float $weak = 0): array
{
    $line = game_raid_line($tribe);
    $foes = [];
    for ($i = 1; $i <= $strength; $i++) {
        $key = $i === 1 ? $line['chief'] : $line['kinds'][($i - 2) % count($line['kinds'])];
        $foes[] = game_barbarian_unit($key, $i, game_barbarian($key)['name'] . ($i === 1 ? '' : ' ' . ($i - 1)), $scale, $weak);
    }
    return $foes;
}

/** Egy csapat fajtánként összeszámolva, képpel, a felületnek. left: a csata utáni életerők, ha már lezajlott. */
function game_raid_band(array $foes, ?array $left = null): array
{
    $band = [];
    foreach ($foes as $i => $f) {
        $b = game_barbarian($f['slug']);
        $band[$f['slug']] ??= ['name' => $b['name'], 'image' => $b['image'], 'chief' => $b['chief'], 'ranged' => $f['ranged'], 'text' => $b['text'], 'hp' => $f['max'], 'attack' => (int) round($f['attack']), 'defense' => round($f['defense'], 1), 'guard' => round($f['guard'], 1), 'count' => 0, 'down' => 0];
        $band[$f['slug']]['count']++;
        if ($left !== null && $left[$i] < 1) $band[$f['slug']]['down']++;
    }
    return array_values($band);
}

/** A népek a játékosnak: név, leírás, a harcosaik képe és a provinciák, ahol velük találkoznak. */
function game_peoples_view(): array
{
    $list = [];
    foreach (GAME_PEOPLES as $key => $p) $list[$key] = ['name' => $p['name'], 'text' => $p['text'], 'near' => $p['near'], 'faces' => array_values(array_map(static fn (string $k): string => GAME_BARBARIANS[$k]['image'] ?? 'raider_' . $k . '.webp', array_keys(array_filter(GAME_BARBARIANS, static fn (array $b): bool => $b['people'] === $key))))];
    return $list;
}

/** A Fejlesztői fül harcosai: a mostani és az eredeti értékek, meg a törzsek, amelyekben szerepelnek. */
function game_barbarians_view(): array
{
    $list = [];
    foreach (array_keys(GAME_BARBARIANS) as $key) {
        $tribes = array_keys(array_filter(GAME_RAID_TRIBES, static fn (string $l): bool => in_array($key, [GAME_RAID_LINES[$l]['chief'], ...GAME_RAID_LINES[$l]['kinds']], true)));
        $list[$key] = game_barbarian($key) + game_foe_arts($key) + ['trail' => GAME_BARBARIANS[$key]['people'] === 'mountain'] + ['base' => array_combine([...array_keys(GAME_BARB_STATS), 'ranged'], GAME_BARBARIANS[$key]['stats']), 'tribes' => $tribes];
    }
    return $list;
}

/** Egy harcos mentése a Fejlesztői fülről. A jogosultságot a hívó ellenőrzi. @param array<string,string> $in */
function game_save_barbarian(string $key, array $in): string
{
    if (!isset(GAME_BARBARIANS[$key])) throw new RuntimeException('Ilyen harcos nincs.');
    $name = mb_substr(trim($in['name'] ?? ''), 0, 40);
    if ($name === '') throw new RuntimeException('A harcosnak kell név.');
    $stats = [];
    foreach (GAME_BARB_STATS as $k => [$label, $min, $max]) {
        $v = str_replace(',', '.', trim($in[$k] ?? ''));
        if (!is_numeric($v) || (float) $v < $min || (float) $v > $max) throw new RuntimeException($label . ': ' . $min . ' és ' . $max . ' közötti számot írj be.');
        $stats[$k] = round((float) $v, 1);
    }
    $stats['ranged'] = ($in['ranged'] ?? '') === '1';
    game_items_save('barb_' . $key, ['name' => $name, 'stats' => $stats, 'text' => mb_substr(trim($in['text'] ?? ''), 0, 400), 'note' => mb_substr($in['note'] ?? '', 0, 2000)]);
    return $name . ' mentve. Az új értékek minden játékosnál élnek, a már úton lévő csapatoknál is.';
}

/** Az eredeti értékek visszaállítása; az „A kódba” szöveg megmarad. */
function game_reset_barbarian(string $key): string
{
    if (!isset(GAME_BARBARIANS[$key])) throw new RuntimeException('Ilyen harcos nincs.');
    $note = game_items_custom()['barb_' . $key]['note'] ?? '';
    game_items_save('barb_' . $key, $note !== '' ? ['note' => $note] : null);
    return GAME_BARBARIANS[$key]['name'] . ': visszaálltak az eredeti értékek.';
}

/** Próba a Fejlesztői fülnek: egy nép minden hadrendje az itthon lévő katonáitok ellen, egyenlő létszámmal, palánk nélkül. Semmit sem változtat meg. */
function game_barbarian_trial(PDO $pdo, string $people): array
{
    if (!isset(GAME_PEOPLES[$people])) throw new RuntimeException('Ilyen nép nincs.');
    $ids = array_slice(game_defenders($pdo), 0, 24);
    if (count($ids) < 2) throw new RuntimeException('A próbához legalább két szabad katona kell itthon.');
    if ($people === 'mountain') return game_monster_trial($pdo, $ids);
    $team = game_battle_team($pdo, $ids, true);
    $scale = game_raid_scale($pdo);
    $list = [];
    foreach (GAME_RAID_LINES as $key => $line) {
        if (GAME_BARBARIANS[$line['chief']]['people'] !== $people) continue;
        $tribes = array_keys(GAME_RAID_TRIBES, $key, true);
        $foes = game_raid_foes(count($ids), $scale, $tribes[0]);
        $dice = new Random\Randomizer(new Random\Engine\Mt19937(crc32(serialize([$team, $foes]))));
        $won = $down = 0;
        for ($i = 0; $i < 80; $i++) {
            $x = game_battle_play($team, $foes, $dice, false, GAME_RAIDS['rounds']);
            $won += (int) $x['win'];
            $down += count($x['fallen']);
        }
        $list[] = ['tribes' => $tribes, 'chance' => (int) round($won / 0.8), 'down' => round($down / 80, 1)];
    }
    return ['men' => count($ids), 'lines' => $list];
}

/** Próba a hegyi utak őreivel: a nyolc legerősebb itthon lévő katona ellen, arcvonalban, a vezető döntéseivel. A próba végén minden visszaáll. */
function game_monster_trial(PDO $pdo, array $ids): array
{
    $power = game_all_powers($pdo);
    usort($ids, static fn (int $a, int $b): int => $power[$b] <=> $power[$a]);
    $ids = array_slice($ids, 0, 8);
    $list = [];
    $pdo->exec('SAVEPOINT monster_trial');
    try {
        $team = game_battle_team($pdo, $ids);
        foreach (GAME_MOUNTAIN_ROUTES as $kind => $rule) {
            $won = $down = 0;
            for ($i = 0; $i < 6; $i++) {
                $pdo->exec("UPDATE forest_encounters SET status='resolved' WHERE status='active'");
                game_spawn_monsters($pdo, 1, $kind, (float) ($rule['guard'] ?? GAME_ROUTES[$kind]['guard']), true, count($ids));
                $foes = game_battle_beasts($pdo, $team);
                $dice = new Random\Randomizer(new Random\Engine\Secure());
                for ($n = 0; $n < 20; $n++) {
                    $x = game_battle_play(game_battle_style($team, 'acies', $foes), $foes, $dice);
                    $won += (int) $x['win'];
                    $down += count($x['fallen']);
                }
            }
            $list[] = ['tribes' => [['short' => 'A rövid út', 'mid' => 'A közepes út', 'long' => 'A hosszú út'][$kind] . ' őrei'], 'chance' => (int) round($won / 1.2), 'down' => round($down / 120, 1)];
        }
    } finally {
        $pdo->exec('ROLLBACK TO monster_trial');
        $pdo->exec('RELEASE monster_trial');
    }
    return ['men' => count($ids), 'lines' => $list];
}
