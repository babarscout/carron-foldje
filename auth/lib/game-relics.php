<?php
declare(strict_types=1);

// ================================================================
// RELIKVIÁK
// Ritka emlékek: veszélyes ösvényről, visszavert betörésből vagy egy provinciából. Mindegyikből egy van,
// és egyszerre legfeljebb három állhat a parancsnok házi oltárán (lararium). Csak az oltáron lévők hatnak.
// ================================================================

const GAME_RELIC_SLOTS = 3;
/** Esély százalékban: veszélyes ösvény végén, visszavert betörésnél, hadjáraton szolgálati naponként; led: ha a parancsnok vezeti. */
const GAME_RELIC_CHANCE = ['long' => 6, 'raid' => 12, 'day' => 4, 'led' => 5];

/** from: forest, mountain, raid vagy a provincia neve. effect: strength, dexterity, intelligence, battle, loot, raid (%), find (%), payday (morál). */
const GAME_RELICS = [
    'tusk' => ['name' => 'A nagy kan agyara', 'from' => 'forest', 'text' => 'Az öreg vadkané volt, amelyről a környék vadászai csak suttogva beszéltek.', 'effect' => ['battle' => 3]],
    'sickle' => ['name' => 'Druida sarlója', 'from' => 'forest', 'text' => 'Egy kidőlt tölgy odvában feküdt. A druidákat Claudius császár betiltotta, a szent ligeteik üresen állnak.', 'effect' => ['intelligence' => 3]],
    'lamp' => ['name' => 'Bányászok mécsese', 'from' => 'mountain', 'text' => 'Évtizedek óta hevert a mélyben, mégis elsőre meggyulladt.', 'effect' => ['find' => 6]],
    'torques' => ['name' => 'Törzsfő nyakperece', 'from' => 'raid', 'text' => 'Csavart arany. A gazdája utolsóként hátrált meg a palánk alól.', 'effect' => ['strength' => 3]],
    'framea' => ['name' => 'Törött framea', 'from' => 'raid', 'text' => 'Germán lándzsa, a kapuba törve. A katonák nem engedték eldobni.', 'effect' => ['raid' => 5]],
    'jupiter' => ['name' => 'Iuppiter szobrocskája', 'from' => 'Italia', 'text' => 'Kis bronz a Capitolium lábától. Zsoldnapon mindenki megérinti.', 'effect' => ['payday' => 1]],
    'amber' => ['name' => 'Borostyán az északi útról', 'from' => 'Pannonia', 'text' => 'Carnuntumnál ér a Dunához a Borostyánút. Ebben a darabban egy méh alszik.', 'effect' => ['dexterity' => 3]],
    'nugget' => ['name' => 'Dalmát aranyrög', 'from' => 'Dalmatia', 'text' => 'Egy hegyi patakból való. A bányafelügyelő félrenézett.', 'effect' => ['loot' => 5]],
    'epona' => ['name' => 'Epona szobrocskája', 'from' => 'Germania Superior', 'text' => 'A lovak istennője, két csikó közt ülve. A rajnai lovasok minden istállóban tartanak egyet.', 'effect' => ['dexterity' => 2]],
    'silver' => ['name' => 'Ezüströg Hispaniából', 'from' => 'Hispania', 'text' => 'Egy bányász adta hálából, amiért épségben a tengerhez értek.', 'effect' => ['loot' => 4]],
    'falx' => ['name' => 'Dák falx pengéje', 'from' => 'Moesia', 'text' => 'Befelé görbülő penge, amely a pajzson is átüt. Az Al-Dunán túlról hozták.', 'effect' => ['battle' => 4]],
];

/** Az oltáron lévő relikviák összes hatása. @return array<string,int> */
function game_relic_effects(PDO $pdo): array
{
    $sum = array_fill_keys(['strength', 'dexterity', 'intelligence', 'battle', 'loot', 'raid', 'find', 'payday'], 0);
    foreach ($pdo->query('SELECT relic_key FROM relics WHERE slot IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $k) foreach (GAME_RELICS[$k]['effect'] ?? [] as $e => $n) $sum[$e] += $n;
    return $sum;
}

/** Ha a szerencse is úgy akarja, előkerül egy még hiányzó relikvia a megadott helyről. */
function game_relic_roll(PDO $pdo, string $from, int $chance, string $origin, string $now): ?array
{
    if (random_int(1, 100) > $chance) return null;
    $have = $pdo->query('SELECT relic_key FROM relics')->fetchAll(PDO::FETCH_COLUMN);
    $free = array_keys(array_filter(GAME_RELICS, static fn (array $r, string $k): bool => $r['from'] === $from && !in_array($k, $have, true), ARRAY_FILTER_USE_BOTH));
    if (!$free) return null;
    $key = $free[array_rand($free)];
    $used = $pdo->query('SELECT slot FROM relics WHERE slot IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
    $slot = array_values(array_diff(range(1, GAME_RELIC_SLOTS), array_map('intval', $used)))[0] ?? null;
    $pdo->prepare('INSERT INTO relics(relic_key,found_day,origin,slot) VALUES(?,?,?,?)')->execute([$key, game_state_int($pdo, 'day_counter'), $origin, $slot]);
    $news = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='relic_news'")->fetchColumn(), true) ?: [];
    game_set_state($pdo, 'relic_news', json_encode([...$news, $key]));
    game_log_event($pdo, $now, 'quest', 'Relikviát szereztetek: ' . GAME_RELICS[$key]['name'] . ' (' . $origin . ').');
    game_mail($pdo, $now, 'story', 'Relikvia: ' . GAME_RELICS[$key]['name'], GAME_RELICS[$key]['text'] . ' ' . $origin . '.', 'relics');
    $pdo->exec('UPDATE letters SET popped=1 WHERE id=(SELECT MAX(id) FROM letters)');
    game_life_note($pdo, 'relic', 'Ritka emlék került hozzád: ' . GAME_RELICS[$key]['name'] . '. ' . $origin . '.');
    return ['key' => $key] + GAME_RELICS[$key];
}

/** Oltárra teszi vagy leveszi. */
function game_relic_place(PDO $pdo, string $key): string
{
    $q = $pdo->prepare('SELECT slot FROM relics WHERE relic_key=?');
    $q->execute([$key]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row || !isset(GAME_RELICS[$key])) throw new RuntimeException('Ez a relikvia még nincs meg.');
    if ($row['slot'] !== null) {
        $pdo->prepare('UPDATE relics SET slot=NULL WHERE relic_key=?')->execute([$key]);
        return GAME_RELICS[$key]['name'] . ' a ládába került. Ott nem hat.';
    }
    $used = array_map('intval', $pdo->query('SELECT slot FROM relics WHERE slot IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN));
    $free = array_values(array_diff(range(1, GAME_RELIC_SLOTS), $used));
    if (!$free) throw new RuntimeException('Az oltáron csak ' . GAME_RELIC_SLOTS . ' relikvia fér el. Előbb vegyél le egyet.');
    $pdo->prepare('UPDATE relics SET slot=? WHERE relic_key=?')->execute([$free[0], $key]);
    return GAME_RELICS[$key]['name'] . ' az oltárra került.';
}

/** A még hiányzókról csak az látszik, honnan származhatnak. @return list<array<string,mixed>> */
function game_relics_view(PDO $pdo): array
{
    $own = [];
    foreach ($pdo->query('SELECT * FROM relics')->fetchAll(PDO::FETCH_ASSOC) as $r) $own[$r['relic_key']] = $r;
    $list = [];
    foreach (GAME_RELICS as $k => $r) $list[] = isset($own[$k]) ? ['key' => $k, 'found' => true, 'slot' => $own[$k]['slot'], 'origin' => $own[$k]['origin'], 'date' => game_date_text((int) $own[$k]['found_day'])] + $r : ['key' => $k, 'found' => false, 'from' => $r['from']];
    return $list;
}
