<?php
declare(strict_types=1);

// ================================================================
// HARC KÖRRŐL KÖRRE
// Minden csata ezzel a motorral zajlik: az ösvényeken, a betöréseknél és a betörők táboránál is.
//  1. Nyitó lövések és lovasroham, a harcmodor szerint.
//  2. Minden körben mindkét fél választ egy szándékot (GAME_INTENTS). Négy szándék körbeveri egymást:
//     erős → védekező → gyors → ellentámadás → erős. A jobb választás többet üt (GAME_INTENT_EDGE).
//  3. Kezdeményezés: gyorsaság, a fegyver és a vért súlya, a szándék és 1–6 szerencse. A nagyobb lép előbb.
//  4. Találat: 70% + 2% minden gyorsaságpont-különbségért (30–95%), a szándék és a félelem módosítja. Utána blokkolás, kritikus találat.
//  5. Sebzés: támadás ±20%, mínusz a célpont védelmének fele. A védelem annyit ér, amennyit a vért az adott fegyver ellen (GAME_ARMOR_VS).
//  6. Állapothatások (GAME_EFFECTS): vérzés, méreg, kábulat, gyengeség, félelem.
//  7. A kör végén hatnak a sebek, és visszatér az erőnlét egy része. A különleges képesség sok erőnlétbe kerül.
// Az ösvényeken a játékos körönként maga dönt, vagy a vezetőre bízza. Betörésnél mindig a vezető dönt.
// ================================================================

/** Erőnlét: ennyivel indul egy csapat, ennyi jön vissza körönként, és ennyi lehet legfeljebb. */
const GAME_STAMINA = ['start' => 3, 'back' => 1, 'max' => 6];
/**
 * Szándékok. cost: erőnlét; gain: ennyivel több jön vissza; hit: találati esély (%); dmg: sebzésszorzó; def: saját védelem;
 * init: kezdeményezés; block: blokkolás (%); beats: melyik ellen jobb.
 */
const GAME_INTENTS = [
    'quick' => ['name' => 'Gyors támadás', 'icon' => '»', 'cost' => 0, 'gain' => 0, 'hit' => 8, 'dmg' => 0.9, 'def' => 0, 'init' => 5, 'block' => 0, 'beats' => 'counter', 'text' => 'Előbb üttök és pontosabban, de kisebbet.'],
    'strong' => ['name' => 'Erős támadás', 'icon' => '⚒', 'cost' => 2, 'gain' => 0, 'hit' => -6, 'dmg' => 1.35, 'def' => -2, 'init' => -4, 'block' => 0, 'beats' => 'defend', 'text' => 'Lassú, de nagy csapások. Közben ti is nyitottabbak vagytok.'],
    'defend' => ['name' => 'Védekező állás', 'icon' => '▣', 'cost' => 0, 'gain' => 1, 'hit' => 0, 'dmg' => 0.8, 'def' => 6, 'init' => 0, 'block' => 12, 'beats' => 'quick', 'text' => 'Pajzs mögül harcoltok. Kevesebb sebet kaptok, és gyűlik az erőnlét.'],
    'counter' => ['name' => 'Ellentámadás', 'icon' => '↺', 'cost' => 1, 'gain' => 0, 'hit' => 0, 'dmg' => 0.8, 'def' => 2, 'init' => -2, 'block' => 4, 'beats' => 'strong', 'text' => 'Kivártok: aki közelről rátok támad, azonnal visszakapja.'],
    'special' => ['name' => 'Különleges képesség', 'icon' => '★', 'cost' => 4, 'gain' => 0, 'hit' => 0, 'dmg' => 1.0, 'def' => 0, 'init' => 0, 'block' => 0, 'beats' => '', 'text' => 'A harcmodor saját fogása. Ritkán van rá elég erőnlét.'],
];
/** A jobban választó fél sebzése ennyiszeres, a másiké ennyiszeres. */
const GAME_INTENT_EDGE = ['good' => 1.3, 'bad' => 0.8];
/** Visszacsapás ellentámadáskor: a rendes ütés ekkora része, erős támadás ellen ekkora. */
const GAME_COUNTER_FORCE = ['base' => 0.6, 'strong' => 1.1];

/** Állapothatások. rounds: ennyi körig tart; hp: körönként a teljes életerő ekkora része vész el. */
const GAME_EFFECTS = [
    'bleed' => ['name' => 'vérzés', 'icon' => '♦', 'rounds' => 2, 'hp' => 0.06, 'text' => 'két körön át az életerő 6%-át veszi el'],
    'poison' => ['name' => 'méreg', 'icon' => '☣', 'rounds' => 3, 'hp' => 0.04, 'text' => 'három körön át 4% életerő, és 10%-kal gyengébb ütés'],
    'stun' => ['name' => 'kábulat', 'icon' => '✶', 'rounds' => 1, 'hp' => 0, 'text' => 'kimarad a következő támadása'],
    'weak' => ['name' => 'gyengeség', 'icon' => '↓', 'rounds' => 2, 'hp' => 0, 'text' => 'két körön át 25%-kal gyengébb ütés'],
    'fear' => ['name' => 'félelem', 'icon' => '☠', 'rounds' => 2, 'hp' => 0, 'text' => 'két körön át 12%-kal ritkábban talál'],
];
const GAME_WEAK_HIT = ['weak' => 0.75, 'poison' => 0.9];
const GAME_FEAR_HIT = 12;

/** Fegyverek hatása. A vágó fegyver sebet ejt, a zúzó kábít, a szúró a láncszemek közt is átmegy. */
const GAME_DAMAGE = [
    'cut' => ['name' => 'vágó', 'icon' => '⚔', 'fx' => ['bleed' => 14]],
    'pierce' => ['name' => 'szúró', 'icon' => '†', 'fx' => ['bleed' => 7]],
    'blunt' => ['name' => 'zúzó', 'icon' => '⚒', 'fx' => ['stun' => 9]],
];
/** Mennyit ér a célpont védelme az egyes fegyverek ellen? */
const GAME_ARMOR_VS = [
    'cloth' => ['name' => 'vászon', 'init' => 1, 'cut' => 0.9, 'pierce' => 1.0, 'blunt' => 1.1],
    'leather' => ['name' => 'bőr', 'init' => 0, 'cut' => 1.0, 'pierce' => 0.95, 'blunt' => 1.1],
    'hide' => ['name' => 'vastag bunda', 'init' => 0, 'cut' => 1.1, 'pierce' => 0.85, 'blunt' => 1.15],
    'mail' => ['name' => 'láncszövet', 'init' => -1, 'cut' => 1.3, 'pierce' => 0.8, 'blunt' => 0.95],
    'plate' => ['name' => 'lemez', 'init' => -2, 'cut' => 1.35, 'pierce' => 1.2, 'blunt' => 0.65],
];
/** Fegyverfajták: milyen sebet ejt, és mennyit változtat a kezdeményezésen. */
const GAME_WEAPON_ARTS = [
    'short_sword' => ['pierce', 1], 'dagger' => ['pierce', 2], 'rapier' => ['pierce', 2], 'blade_staff' => ['pierce', 1],
    'hatchet' => ['cut', 0], 'machete' => ['cut', 1], 'bush_knife' => ['cut', 1], 'sickle' => ['cut', 1], 'scimitar' => ['cut', 1], 'broad_sword' => ['cut', 0], 'battle_axe' => ['cut', -1],
    'club' => ['blunt', 0], 'flanged_mace' => ['blunt', -1], 'mace' => ['blunt', -1], 'augur_staff' => ['blunt', 1], 'flail' => ['blunt', -1], 'warhammer' => ['blunt', -2], 'war_mace' => ['blunt', -2],
];
const GAME_ARMOR_ARTS = [
    'tunic' => 'cloth', 'jerkin' => 'leather', 'leather' => 'leather', 'gambeson' => 'leather', 'chain_shirt' => 'mail', 'chainmail' => 'mail', 'breastplate' => 'mail', 'knight_armor' => 'mail',
    'plate' => 'plate', 'ornate_plate' => 'plate', 'royal_plate' => 'plate',
];

/**
 * A harcmodorok különleges képessége. A többi mező a szándék alapértékeit írja felül.
 * melee, ranged: ki mennyit üt; fx: hatás esélye minden találatkor; heal: mindenki ennyi életerőt kap vissza; through: a védelem ekkora része marad; twice: a lövészek kétszer lőnek;
 * leader: a legnagyobb ellenfélre mennek; riders: csak az equesek ütnek ekkorát.
 */
const GAME_STYLE_SPECIALS = [
    'acies' => ['name' => 'Sorváltás', 'text' => 'A friss sor előrelép: mindenki visszakapja az életereje 12%-át, és elmúlnak a rajta lévő hatások.', 'heal' => 0.12, 'dmg' => 0.9],
    'testudo' => ['name' => 'Pajzslökés', 'text' => 'Az egész fal előretör: a közelharcosok ütése 45% eséllyel kábít, és közben +4 védelmük van.', 'dmg' => 0.85, 'def' => 4, 'fx' => ['stun' => 45], 'only' => 'melee'],
    'imber' => ['name' => 'Össztűz', 'text' => 'Minden lövész kétszer lő, az első sor fedezi őket.', 'twice' => true, 'melee' => 0.6, 'ranged' => 1.05, 'def' => 1],
    'cuneus' => ['name' => 'Áttörés', 'text' => 'Az ék a legnagyobb ellenfélre zúdul: +40% sebzés, a védelmének csak a fele számít, és megrémülhet.', 'dmg' => 1.4, 'def' => -2, 'through' => 0.5, 'leader' => true, 'fx' => ['fear' => 40], 'only' => 'melee'],
    'impetus' => ['name' => 'Második roham', 'text' => 'Az equesek újra nekilendülnek: 80%-kal nagyobbat ütnek, és 35% eséllyel kábítanak.', 'riders' => 1.8, 'fx' => ['stun' => 35], 'init' => 4],
];
/** Az ellenség különleges képességei; a legerősebb élő harcosuké számít. */
const GAME_FOE_SPECIALS = [
    'howl' => ['name' => 'Bekerítés', 'text' => 'Körbejárják a sort, így a lövészeket is elérik.', 'dmg' => 1.15, 'hit' => 5, 'around' => true, 'fx' => ['bleed' => 25]],
    'gore' => ['name' => 'Öklelés', 'text' => 'Fejjel rontanak a pajzsoknak: nagyot ütnek és kábítanak.', 'dmg' => 1.45, 'hit' => -5, 'fx' => ['stun' => 30]],
    'dash' => ['name' => 'Cikázás', 'text' => 'Nehéz őket eltalálni.', 'dmg' => 0.8, 'def' => 4, 'init' => 6],
    'dirty' => ['name' => 'Piszkos trükk', 'text' => 'Mérgezett penge és szembe szórt homok, a lövészeket is elérik.', 'dmg' => 0.95, 'around' => true, 'fx' => ['poison' => 45, 'fear' => 15]],
    'wall' => ['name' => 'Pajzssor', 'text' => 'Összezárnak, és a pajzsukkal löknek.', 'dmg' => 0.85, 'def' => 5, 'fx' => ['stun' => 25]],
    'throne' => ['name' => 'Királyi parancs', 'text' => 'A király ordít: a goblinok erőre kapnak, a katonákba belebújik a félelem.', 'dmg' => 1.1, 'heal' => 0.1, 'shout' => ['fear' => 45]],
    'sweep' => ['name' => 'Bárdforgatás', 'text' => 'Hatalmas ívben vág: minden csapása két embert ér.', 'dmg' => 0.95, 'sweep' => true, 'fx' => ['weak' => 25]],
    'horn' => ['name' => 'Csatakürt', 'text' => 'A vezér kürtje újabb rohamra szólít: a harcosok erőre kapnak.', 'dmg' => 1.25, 'heal' => 0.06, 'init' => 2],
    'rage' => ['name' => 'Medvedüh', 'text' => 'Őrjöngve támadnak, és félelmet keltenek.', 'dmg' => 1.4, 'def' => -3, 'fx' => ['fear' => 25]],
    'volley' => ['name' => 'Záporozó lövések', 'text' => 'A lövészeik kétszer lőnek.', 'twice' => true, 'melee' => 0.8],
];
/** Az ellenfelek harci tudása: milyen a fegyverük, a vértjük, a képességük, milyen hatást okoznak, és milyen eséllyel melyik szándékot választják [gyors, erős, védekező, ellentámadás]. */
const GAME_FOE_ARTS = [
    'wolf' => ['cut', 'hide', 'howl', ['bleed' => 10], [45, 25, 10, 20]], 'boar' => ['blunt', 'hide', 'gore', ['stun' => 6], [15, 55, 20, 10]], 'fox' => ['cut', 'cloth', 'dash', [], [60, 10, 10, 20]], 'rabbit' => ['blunt', 'cloth', 'dash', [], [50, 5, 40, 5]],
    'goblin' => ['cut', 'cloth', 'dirty', ['bleed' => 6], [45, 25, 10, 20]], 'goblin_thief' => ['pierce', 'cloth', 'dirty', ['poison' => 22], [55, 15, 5, 25]], 'goblin_guard' => ['blunt', 'leather', 'wall', ['stun' => 6], [15, 15, 45, 25]],
    'goblin_king' => ['blunt', 'mail', 'throne', ['weak' => 15], [20, 35, 20, 25]], 'orc' => ['cut', 'leather', 'sweep', ['bleed' => 12, 'weak' => 8], [10, 60, 10, 20]],
    'ger_chief' => ['pierce', 'leather', 'horn', [], [30, 30, 20, 20]], 'ger_axe' => ['cut', 'leather', 'horn', [], [25, 40, 20, 15]], 'ger_berserker' => ['blunt', 'cloth', 'rage', [], [30, 55, 5, 10]], 'ger_hunter' => ['pierce', 'leather', 'volley', [], [50, 20, 20, 10]], 'ger_maiden' => ['cut', 'leather', 'wall', [], [30, 15, 30, 25]], 'ger_priest' => ['blunt', 'cloth', 'horn', ['fear' => 10], [20, 20, 35, 25]],
    'celt_chief' => ['blunt', 'leather', 'horn', [], [20, 35, 25, 20]], 'celt_queen' => ['pierce', 'leather', 'horn', [], [40, 25, 10, 25]], 'celt_sword' => ['cut', 'cloth', 'rage', [], [30, 50, 5, 15]], 'celt_spear' => ['pierce', 'leather', 'wall', [], [25, 15, 35, 25]], 'celt_slinger' => ['blunt', 'cloth', 'volley', [], [55, 15, 20, 10]], 'celt_druid' => ['cut', 'cloth', 'horn', ['poison' => 10], [20, 20, 35, 25]],
    'afr_chief' => ['cut', 'cloth', 'horn', [], [35, 25, 15, 25]], 'afr_garamas' => ['pierce', 'leather', 'wall', [], [15, 20, 40, 25]], 'afr_numidian' => ['pierce', 'cloth', 'howl', [], [55, 20, 5, 20]], 'afr_mauri' => ['pierce', 'cloth', 'volley', [], [50, 25, 15, 10]], 'afr_nubian' => ['pierce', 'cloth', 'volley', [], [40, 35, 15, 10]],
];
/** Az ellenség szándékát a vezető ekkora eséllyel olvassa ki helyesen (%): alap, vezető nélkül, intelligenciapontonként, legfeljebb. */
const GAME_READ = ['base' => 55, 'alone' => 45, 'mind' => 2, 'max' => 90];
/** Ha a vezetőre bízzák a csatát, ekkora eséllyel (%) lép arra, amit lát; különben a megszokott módon támad. */
const GAME_AUTO_ANSWER = 55;

/** Minden katona fegyverének és vértjének hatása a harcban. @return array<int,array{dmg:string,armor:string,init:int}> */
function game_soldier_arts(PDO $pdo): array
{
    $list = [];
    foreach (game_main_weapons($pdo) as $id => $base) [$list[$id]['dmg'], $list[$id]['init']] = GAME_WEAPON_ARTS[$base] ?? ['cut', 0];
    foreach ($pdo->query("SELECT g.soldier_id,i.slug FROM soldier_gear g JOIN items i ON i.id=g.item_id")->fetchAll(PDO::FETCH_NUM) as [$id, $slug]) {
        if ($art = GAME_ARMOR_ARTS[game_gear($slug)['base'] ?? ''] ?? null) $list[(int) $id]['armor'] = $art;
    }
    return $list;
}

/** Egy ellenfél harci tudása a csatához. */
function game_foe_arts(string $slug): array
{
    [$dmg, $armor, $trick, $fx] = GAME_FOE_ARTS[$slug] ?? ['cut', 'leather', 'horn', []];
    return ['dmg' => $dmg, 'armor' => $armor, 'init' => 0, 'fx' => $fx, 'trick' => $trick];
}

/** Egy csata kezdete: a két fél felsorakozik, lezajlanak a nyitó lövések és a lovasroham. */
function game_battle_open(array $team, array $foes, Random\Randomizer $dice, bool $report = false, int $rounds_max = GAME_CLASH_ROUNDS): array
{
    $extra = ['mounted' => false, 'dmg' => 'cut', 'armor' => 'cloth', 'init' => 0, 'fx' => [], 'trick' => '', 'block' => 0, 'pierce' => false, 'volleys' => 0, 'charge' => 0, 'wall' => 0];
    foreach ([&$team['units'], &$foes] as &$list) {
        foreach ($list as &$u) {
            $u += $extra;
            $u['max'] ??= $u['hp'];
            $u['init'] += GAME_ARMOR_VS[$u['armor']]['init'];
            foreach (GAME_DAMAGE[$u['dmg']]['fx'] as $k => $n) $u['fx'][$k] = ($u['fx'][$k] ?? 0) + $n;
        }
        unset($u);
    }
    unset($list);
    $style = $team['style'] ?? 'acies';
    $f = [
        'sides' => [$team['units'], $foes], 'hp' => [array_column($team['units'], 'hp'), array_column($foes, 'hp')],
        'limit' => max(1, (int) ceil(count($team['units']) * $team['breaks'])), 'fallen' => [], 'beasts' => count($foes),
        'width' => $team['width'] ?? 0, 'line' => [array_keys($team['units']), array_keys($foes)],
        'deeds' => array_fill(0, count($team['units']), ['damage' => 0, 'taken' => 0, 'kills' => 0, 'crits' => 0, 'blocks' => 0]),
        'front' => $team['front'] ?? false, 'style' => $style, 'big' => $team['big'] ?? 1.0, 'fx' => [array_fill(0, count($team['units']), []), array_fill(0, count($foes), [])],
        'stamina' => [GAME_STAMINA['start'] + ($style === 'acies' ? 1 : 0), GAME_STAMINA['start']], 'round' => 0, 'last' => $rounds_max, 'rounds' => [], 'lines' => [],
        'mods' => [GAME_INTENTS['quick'], GAME_INTENTS['quick']], 'read' => $team['read'] ?? GAME_READ['alone'], 'plan' => 'quick', 'sign' => 'quick',
    ];
    $f['total'] = [max(1, array_sum($f['hp'][0])), max(1, array_sum($f['hp'][1]))];
    foreach ([0, 1] as $s) $f['mods'][$s] = ['hit' => 0, 'dmg' => 1.0, 'def' => 0, 'block' => 0, 'intent' => ''] + $f['mods'][$s];
    for ($v = 1; $v <= 3; $v++) foreach ($f['sides'][0] as $i => $u) if ($u['volleys'] >= $v && $f['beasts'] && game_battle_in_line($f, 0, $i)) game_battle_strike($f, 0, $i, 1.0, $dice, $report);
    game_battle_close($f, 'Nyitó lövések', $report);
    foreach ($f['sides'][0] as $i => $u) if ($u['charge'] && $f['beasts']) game_battle_strike($f, 0, $i, (float) $u['charge'], $dice, $report);
    game_battle_close($f, 'Lovasroham', $report);
    game_battle_plan($f, $dice);
    return $f;
}

function game_battle_close(array &$f, string $title, bool $report, array $extra = []): void
{
    if ($report && $f['lines']) $f['rounds'][] = ['title' => $title, 'lines' => $f['lines'], 'team' => (int) round(100 * array_sum($f['hp'][0]) / $f['total'][0]), 'beasts' => (int) round(100 * array_sum($f['hp'][1]) / $f['total'][1])] + $extra;
    $f['lines'] = [];
}

/**
 * Szűk helyen nem fér el mindenki. Elöl width közelharcos áll, mögöttük fele ennyi lövész lő ki a réseken; ha kevés a közelharcos, lövész áll a helyükre.
 * A többi tartalékban vár: nem üt, és őt sem érik el. Ha elöl valaki elesik, a következő lép a helyére. @return list<int>
 */
function game_battle_line(array $f, int $side): array
{
    $melee = $ranged = [];
    foreach ($f['line'][$side] as $i) if ($f['hp'][$side][$i] > 0) { if ($f['sides'][$side][$i]['ranged']) $ranged[] = $i; else $melee[] = $i; }
    $room = $f['width'] - count($melee);
    return [...array_slice($melee, 0, $f['width']), ...array_slice($ranged, 0, intdiv($f['width'] + 1, 2) + max(0, $room))];
}

function game_battle_in_line(array $f, int $side, int $i): bool
{
    return empty($f['width']) || in_array($i, game_battle_line($f, $side), true);
}

/** A kör végén a súlyosan sebzett első sorbeli helyet cserél egy pihent társával. */
function game_battle_relieve(array &$f, bool $report): void
{
    $line = game_battle_line($f, 0);
    $rest = array_values(array_filter(array_diff($f['line'][0], $line), static fn (int $i): bool => $f['hp'][0][$i] > 0));
    foreach ($line as $i) {
        $share = static fn (int $k): float => $f['hp'][0][$k] / $f['sides'][0][$k]['max'];
        if ($share($i) >= 0.4) continue;
        foreach ($rest as $n => $k) {
            if ($f['sides'][0][$k]['ranged'] !== $f['sides'][0][$i]['ranged'] || $share($k) < 0.6) continue;
            $a = array_search($i, $f['line'][0], true); $b = array_search($k, $f['line'][0], true);
            [$f['line'][0][$a], $f['line'][0][$b]] = [$k, $i];
            unset($rest[$n]);
            if ($report) $f['lines'][] = '⇄ ' . $f['sides'][0][$i]['name'] . ' hátralép, a helyére ' . $f['sides'][0][$k]['name'] . ' áll.';
            break;
        }
    }
}

/** Vége van-e a csatának? */
function game_battle_over(array $f): bool
{
    return !$f['beasts'] || count($f['fallen']) >= $f['limit'] || $f['round'] >= $f['last'];
}

/** Az ellenség legerősebb élő harcosának képessége. */
function game_battle_trick(array $f): string
{
    $best = -1; $trick = '';
    foreach ($f['hp'][1] as $k => $left) if ($left > 0 && $f['sides'][1][$k]['trick'] !== '' && ($m = $f['sides'][1][$k]['max'] * $f['sides'][1][$k]['attack']) > $best) { $best = $m; $trick = $f['sides'][1][$k]['trick']; }
    return $trick;
}

/** Az ellenség eldönti, mire készül a következő körben, és a vezető megpróbálja kiolvasni. */
function game_battle_plan(array &$f, Random\Randomizer $dice): void
{
    $weights = [0, 0, 0, 0];
    foreach ($f['hp'][1] as $k => $left) if ($left > 0) foreach (GAME_FOE_ARTS[$f['sides'][1][$k]['slug'] ?? ''][4] ?? [30, 30, 20, 20] as $i => $w) $weights[$i] += $w * $f['sides'][1][$k]['max'];
    $keys = ['quick', 'strong', 'defend', 'counter'];
    if ($f['stamina'][1] < GAME_INTENTS['strong']['cost']) $weights[1] = 0;
    if ($f['stamina'][1] < GAME_INTENTS['counter']['cost']) $weights[3] = 0;
    $plan = 'quick';
    if ($f['stamina'][1] >= GAME_INTENTS['special']['cost'] && game_battle_trick($f) !== '' && $dice->getInt(1, 100) <= 60) $plan = 'special';
    else {
        $roll = $dice->getInt(1, max(1, (int) array_sum($weights)));
        foreach ($weights as $i => $w) { $roll -= $w; if ($roll <= 0) { $plan = $keys[$i]; break; } }
    }
    $f['plan'] = $f['sign'] = $plan;
    if ($dice->getInt(1, 100) > $f['read']) {
        $others = array_values(array_diff($keys, [$plan]));
        $f['sign'] = $others[$dice->getInt(0, 2)];
    }
}

/** A vezető döntése, ha rábízzák a csatát. */
function game_battle_auto(array $f, Random\Randomizer $dice): string
{
    $can = static fn (string $k): bool => $f['stamina'][0] >= GAME_INTENTS[$k]['cost'];
    if ($can('special') && $dice->getInt(1, 100) <= 60) {
        // Sorváltásnak csak akkor van értelme, ha már vannak sebesültek.
        if ($f['style'] !== 'acies' || array_sum($f['hp'][0]) < 0.8 * $f['total'][0]) return 'special';
    }
    $answer = ['quick' => 'defend', 'strong' => 'counter', 'defend' => 'strong', 'counter' => 'quick', 'special' => 'defend'][$f['sign']];
    if ($dice->getInt(1, 100) <= GAME_AUTO_ANSWER && $can($answer)) return $answer;
    return $can('strong') && $dice->getInt(0, 1) ? 'strong' : 'quick';
}

/** Egy fél szándéka számokban, a másik fél szándékához mérve. */
function game_intent_mods(string $intent, string $other, array $special): array
{
    $m = ($intent === 'special' ? $special : []) + GAME_INTENTS[$intent] + ['melee' => 1.0, 'ranged' => 1.0, 'fx' => []];
    if (GAME_INTENTS[$intent]['beats'] === $other) $m['dmg'] *= GAME_INTENT_EDGE['good'];
    elseif (GAME_INTENTS[$other]['beats'] === $intent) $m['dmg'] *= GAME_INTENT_EDGE['bad'];
    $m['intent'] = $intent;
    return $m;
}

/** Egy csapás. back: visszacsapás, erre már nem jár újabb. aim: ezt a célpontot üti. */
function game_battle_strike(array &$f, int $side, int $i, float $force, Random\Randomizer $dice, bool $report, bool $back = false, int $aim = -1, int $not = -1): int
{
    $unit = $f['sides'][$side][$i];
    $foe = 1 - $side;
    $mod = $f['mods'][$side]; $their = $f['mods'][$foe];
    if ($aim >= 0) $k = $aim;
    else {
        $targets = [];
        foreach ($f['hp'][$foe] as $k => $left) if ($left > 0 && $k !== $not) $targets[] = $k;
        if (!$targets) return -1;
        if (!empty($f['width']) && ($near = array_values(array_intersect($targets, game_battle_line($f, $foe))))) $targets = $near;
        // Az elöl álló közelharcosok védik a lövészeket; pajzsfal mögé semmi sem jut be, hacsak körbe nem kerítenek.
        if ($side === 1 && empty($mod['around']) && ($f['front'] || $dice->getInt(1, 4) <= 3)) {
            $front = [];
            foreach ($targets as $k) if (!$f['sides'][0][$k]['ranged']) $front[] = $k;
            if ($front) $targets = $front;
        }
        if (!empty($mod['leader']) && !$unit['ranged']) usort($targets, static fn (int $a, int $b): int => $f['sides'][$foe][$b]['max'] <=> $f['sides'][$foe][$a]['max']);
        $k = !empty($mod['leader']) && !$unit['ranged'] ? $targets[0] : $targets[$dice->getInt(0, count($targets) - 1)];
    }
    $target = $f['sides'][$foe][$k];
    $mine = $f['fx'][$side][$i];
    $hit = 70 + 2 * ($unit['speed'] - $target['speed']) + $mod['hit'] - (isset($mine['fear']) ? GAME_FEAR_HIT : 0);
    if ($dice->getInt(1, 100) > max(30, min(95, $hit))) {
        if ($report) $f['lines'][] = $unit['name'] . ($back ? ' visszacsapása' : ' támadása') . ' nem talált (' . $target['name'] . ').';
        return $k;
    }
    $block = $target['block'] + ($target['ranged'] ? 0 : $their['block']);
    if ($block > 0 && !isset($f['fx'][$foe][$k]['stun']) && $dice->getInt(1, 10000) <= min(GAME_BLOCK_MAX, $block) * 100) {
        if ($side === 1) $f['deeds'][$k]['blocks']++;
        if ($report) $f['lines'][] = $target['name'] . ' kivédte ' . $unit['name'] . ' csapását.';
        return $k;
    }
    $crit = $dice->getInt(1, 10000) <= $unit['crit'] * 100;
    foreach (GAME_WEAK_HIT as $e => $x) if (isset($mine[$e])) $force *= $x;
    if ($mod['intent'] !== '') $force *= $mod[$unit['ranged'] ? 'ranged' : 'melee'] * ($unit['mounted'] && !empty($mod['riders']) ? $mod['riders'] : 1);
    // Az ék a nagy ellenfelek ellen ér a legtöbbet.
    if ($side === 0 && $f['big'] > 1 && !$unit['ranged'] && !empty($target['big'])) $force *= $f['big'];
    $hitting = $unit['attack'] * $force * $mod['dmg'] * $dice->getInt(80, 120) / 100 * ($crit ? 1.5 : 1);
    // A pajzsfalat a zúzó csapás bontja meg, a védekező állást az erős támadás.
    $guard = $target[$unit['ranged'] ? 'guard' : 'defense'] - ($unit['dmg'] === 'blunt' ? $target['wall'] / 2 : 0);
    $guard += $their['def'] > 0 && $mod['intent'] === 'strong' ? 0 : $their['def'];
    $guard = $unit['pierce'] ? 0 : max(0, $guard) * GAME_ARMOR_VS[$target['armor']][$unit['dmg']] * ($unit['ranged'] ? 1 : ($mod['through'] ?? 1));
    $damage = max(1, (int) round(max($hitting * GAME_MIN_DAMAGE, $hitting - $guard / 2)));
    $down = game_battle_hurt($f, $foe, $k, $damage, $side === 0 ? $i : null);
    if ($side === 0 && $crit) $f['deeds'][$i]['crits']++;
    $got = '';
    if (!$down) {
        $fx = $unit['fx'];
        if (empty($mod['only']) || $mod['only'] === ($unit['ranged'] ? 'ranged' : 'melee')) if (empty($mod['riders']) || $unit['mounted']) foreach ($mod['fx'] ?? [] as $e => $n) $fx[$e] = ($fx[$e] ?? 0) + $n;
        foreach ($fx as $e => $n) if ($dice->getInt(1, 100) <= ($their['intent'] === 'defend' ? $n / 2 : $n) * ($back ? 0.5 : 1)) {
            $f['fx'][$foe][$k][$e] = GAME_EFFECTS[$e]['rounds'];
            $got .= ', ' . GAME_EFFECTS[$e]['name'];
        }
    }
    if ($report) $f['lines'][] = $unit['name'] . ($back ? ' visszacsap: ' : ' → ') . $target['name'] . ': −' . $damage . ($crit ? ' (kritikus!)' : '') . $got . ($down ? ($foe === 0 ? '. ' . $target['name'] . ' elesett!' : '. Legyőzve!') : '');
    return $k;
}

/** Életerőt vesz el. Igaz, ha a célpont elesett. by: melyik katonának jár érte az érdem. */
function game_battle_hurt(array &$f, int $side, int $k, int $damage, ?int $by): bool
{
    $real = min($damage, $f['hp'][$side][$k]);
    $f['hp'][$side][$k] -= $real;
    $down = $f['hp'][$side][$k] === 0;
    if ($by !== null) { $f['deeds'][$by]['damage'] += $real; $f['deeds'][$by]['kills'] += (int) $down; }
    if ($side === 0) $f['deeds'][$k]['taken'] += $real;
    if ($down) { if ($side === 0) $f['fallen'][] = $f['sides'][0][$k]['id']; else $f['beasts']--; }
    return $down;
}

/** Egy kör: a két szándék, a csapások a kezdeményezés sorrendjében, a hatások és az erőnlét. */
function game_battle_round(array &$f, string $intent, Random\Randomizer $dice, bool $report = false): void
{
    if (!isset(GAME_INTENTS[$intent]) || $f['stamina'][0] < GAME_INTENTS[$intent]['cost']) $intent = 'quick';
    $plan = $f['plan'];
    $f['round']++;
    $trick = $plan === 'special' ? game_battle_trick($f) : '';
    if ($plan === 'special' && $trick === '') $plan = 'quick';
    $specials = [GAME_STYLE_SPECIALS[$f['style']] ?? GAME_STYLE_SPECIALS['acies'], GAME_FOE_SPECIALS[$trick] ?? []];
    $f['mods'] = [game_intent_mods($intent, $plan, $specials[0]), game_intent_mods($plan, $intent, $specials[1])];
    foreach ([$intent, $plan] as $s => $key) {
        $f['stamina'][$s] = min(GAME_STAMINA['max'], $f['stamina'][$s] - GAME_INTENTS[$key]['cost'] + GAME_INTENTS[$key]['gain'] + GAME_STAMINA['back']);
        if ($key !== 'special') continue;
        if ($report) $f['lines'][] = '★ ' . ($s ? 'Az ellenség' : 'A szakasz') . ' képessége: ' . $specials[$s]['name'] . '. ' . $specials[$s]['text'];
        foreach ($f['hp'][$s] as $k => $left) if ($left > 0 && !empty($specials[$s]['heal'])) {
            $f['hp'][$s][$k] = min(max($left, (int) $f['sides'][$s][$k]['hp']), $left + (int) round($f['sides'][$s][$k]['max'] * $specials[$s]['heal']));
            if ($s === 0) $f['fx'][0][$k] = [];
        }
        foreach ($specials[$s]['shout'] ?? [] as $e => $n) foreach ($f['hp'][1 - $s] as $k => $left) if ($left > 0 && $dice->getInt(1, 100) <= $n) $f['fx'][1 - $s][$k][$e] = GAME_EFFECTS[$e]['rounds'];
    }
    $order = [];
    $lines = empty($f['width']) ? null : [game_battle_line($f, 0), game_battle_line($f, 1)];
    foreach ($f['sides'] as $side => $units) foreach ($units as $i => $u) if ($f['hp'][$side][$i] > 0 && (!$lines || in_array($i, $lines[$side], true))) $order[] = [$u['speed'] + $u['init'] + $f['mods'][$side]['init'] + $dice->getInt(1, 6), $side, $i];
    usort($order, static fn (array $a, array $b): int => $b[0] <=> $a[0] ?: $a[1] <=> $b[1]);
    $answered = [];
    foreach ($order as [, $side, $i]) {
        if (!$f['beasts'] || count($f['fallen']) >= $f['limit']) break;
        if ($f['hp'][$side][$i] < 1) continue;
        $u = $f['sides'][$side][$i];
        if (isset($f['fx'][$side][$i]['stun'])) {
            unset($f['fx'][$side][$i]['stun']);
            if ($report) $f['lines'][] = $u['name'] . ' kábult, kimarad a támadása.';
            continue;
        }
        $m = $f['mods'][$side];
        $k = game_battle_strike($f, $side, $i, 1.0, $dice, $report);
        if (!empty($m['twice']) && $u['ranged'] && $f['beasts']) game_battle_strike($f, $side, $i, 1.0, $dice, $report);
        if (!empty($m['sweep']) && $k >= 0) game_battle_strike($f, $side, $i, 0.7, $dice, $report, false, -1, $k);
        // Ellentámadás: a megtámadott közelharcos körönként egyszer azonnal visszaüt.
        $foe = 1 - $side;
        if ($k >= 0 && $f['mods'][$foe]['intent'] === 'counter' && !$u['ranged'] && $f['hp'][$foe][$k] > 0 && $f['hp'][$side][$i] > 0 && !$f['sides'][$foe][$k]['ranged'] && !isset($answered[$foe . ':' . $k]) && !isset($f['fx'][$foe][$k]['stun'])) {
            $answered[$foe . ':' . $k] = true;
            game_battle_strike($f, $foe, $k, GAME_COUNTER_FORCE[$m['intent'] === 'strong' ? 'strong' : 'base'] / GAME_INTENTS['counter']['dmg'], $dice, $report, true, $i);
        }
    }
    foreach ([0, 1] as $side) foreach ($f['fx'][$side] as $k => $list) {
        if (!$list || $f['hp'][$side][$k] < 1) continue;
        foreach ($list as $e => $n) {
            if (GAME_EFFECTS[$e]['hp'] && $f['hp'][$side][$k] > 0) {
                $loss = max(1, (int) round($f['sides'][$side][$k]['max'] * GAME_EFFECTS[$e]['hp']));
                $down = game_battle_hurt($f, $side, $k, $loss, null);
                if ($report) $f['lines'][] = GAME_EFFECTS[$e]['icon'] . ' ' . $f['sides'][$side][$k]['name'] . ': ' . GAME_EFFECTS[$e]['name'] . ', −' . $loss . ($down ? '. ' . ($side ? 'Legyőzve!' : 'Elesett!') : '');
            }
            // A kábulat addig tart, amíg ki nem marad miatta egy támadás.
            if ($e === 'stun') continue;
            if ($n <= 1) unset($f['fx'][$side][$k][$e]); else $f['fx'][$side][$k][$e] = $n - 1;
        }
    }
    if (!empty($f['width'])) game_battle_relieve($f, $report);
    game_battle_close($f, $f['round'] . '. kör', $report, ['ours' => $intent, 'theirs' => $plan, 'name' => [$intent === 'special' ? $specials[0]['name'] : GAME_INTENTS[$intent]['name'], $plan === 'special' ? $specials[1]['name'] : GAME_INTENTS[$plan]['name']], 'edge' => GAME_INTENTS[$intent]['beats'] === $plan ? 1 : (GAME_INTENTS[$plan]['beats'] === $intent ? -1 : 0)]);
    if (!game_battle_over($f)) game_battle_plan($f, $dice);
}

/** A csata végeredménye. A left az ellenség megmaradt életereje, a broke igaz, ha a szakasz sora felbomlott. */
function game_battle_result(array $f): array
{
    return ['win' => $f['beasts'] === 0, 'broke' => $f['beasts'] > 0 && count($f['fallen']) >= $f['limit'], 'left' => $f['hp'][1], 'fallen' => $f['fallen'], 'deeds' => $f['deeds'], 'rounds' => $f['rounds']];
}

/**
 * Egy teljes csata, amelyben végig a vezető dönt.
 * @return array{win:bool,broke:bool,left:int[],fallen:int[],deeds:list<array{damage:int,taken:int,kills:int,crits:int}>,rounds:list<array<string,mixed>>}
 */
function game_battle_play(array $team, array $beasts, Random\Randomizer $dice, bool $report = false, int $rounds_max = GAME_CLASH_ROUNDS): array
{
    $f = game_battle_open($team, $beasts, $dice, $report, $rounds_max);
    while (!game_battle_over($f)) game_battle_round($f, game_battle_auto($f, $dice), $dice, $report);
    return game_battle_result($f);
}

// ---------------------------------------------------------------- A megkezdett csata az ösvényen

function game_fight(PDO $pdo): ?array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='fight'")->fetchColumn(), true) ?: null;
}

function game_save_fight(PDO $pdo, ?array $f): void
{
    game_set_state($pdo, 'fight', $f ? json_encode($f, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) : '');
}

/** A folyamatban lévő csata a felületnek. Az ellenség valódi terve nem megy ki, csak amit a vezető lát. */
function game_fight_view(PDO $pdo): ?array
{
    if (!$f = game_fight($pdo)) return null;
    $lines = empty($f['width']) ? null : [game_battle_line($f, 0), game_battle_line($f, 1)];
    $side = static fn (int $s): array => array_map(static fn (array $u, int $i): array => ['wait' => $lines && $f['hp'][$s][$i] > 0 && !in_array($i, $lines[$s], true), 'id' => $u['id'], 'name' => $u['name'], 'slug' => $u['slug'] ?? '', 'unit' => $u['unit'] ?? '', 'ranged' => $u['ranged'], 'hp' => $f['hp'][$s][$i], 'max' => $u['max'], 'start' => $u['hp'], 'dmg' => $u['dmg'], 'armor' => $u['armor'], 'fx' => (object) $f['fx'][$s][$i]], $f['sides'][$s], array_keys($f['sides'][$s]));
    $trick = game_battle_trick($f);
    return ['width' => $f['width'] ?? 0, 'style' => $f['style'], 'round' => $f['round'], 'last' => $f['last'], 'stamina' => $f['stamina'], 'sign' => $f['sign'], 'sure' => $f['read'], 'leader' => $f['leader'] ?? null, 'team' => $side(0), 'enemy' => $side(1), 'limit' => $f['limit'], 'down' => count($f['fallen']), 'trick' => $trick, 'rounds' => $f['rounds']];
}
