<?php
declare(strict_types=1);

// ================================================================
// A TISZTEK SAJÁT FELADATAI
// Egy kinevezett tiszt időnként elindulhat a maga ügyében. Amíg oda van, a beosztása előnye szünetel.
// Az óvatos út biztosabb, a merész többet hoz.
// ================================================================

/** days: ennyi napig tart, chance: alapesély (%), each: a tiszt minden intelligenciapontja ennyit ad hozzá, max: a legnagyobb esély. */
const GAME_DUTY_WAYS = [
    'safe' => ['name' => 'Óvatosan', 'days' => 1, 'chance' => 65, 'each' => 3, 'max' => 95],
    'bold' => ['name' => 'Merészen', 'days' => 2, 'chance' => 30, 'each' => 4, 'max' => 85],
];
/** rest: ennyi nap pihenő két feladat között. */
const GAME_DUTY = ['csp' => 3, 'rest' => 7, 'xp' => 12];
/** value: [óvatos, merész] eredmény; az egysége: morál, XP fejenként, gyógyulási óra, ezüst. */
const GAME_DUTIES = [
    'signifer' => ['title' => 'Az elveszett jelvény', 'text' => 'Egy régi csatában elveszett egy cohors jelvénye. Azt beszélik, egy falusi pajtában őrzik.', 'value' => [3, 7], 'gain' => '+%d morál mindenkinek', 'done' => 'megtalálta az elveszett jelvényt'],
    'optio' => ['title' => 'Éjszakai menetgyakorlat', 'text' => 'Kiviszi az itthon lévőket egy hosszú éjszakai menetre, teljes málhával.', 'value' => [5, 12], 'gain' => '+%d XP minden itthon lévő katonának', 'done' => 'sikeres menetgyakorlatot tartott'],
    'medicus' => ['title' => 'Gyógyfüvek a hegyoldalból', 'text' => 'Ritka füvekért megy, amelyekkel a sebesültek hamarabb lábra állnak.', 'value' => [18, 48], 'gain' => 'minden sebesült %d órával hamarabb felépül', 'done' => 'gyógyfüvekkel tért haza'],
    'quaestor' => ['title' => 'Az elveszett adó', 'text' => 'Egy falu adója sosem ért ide. A számvevő utánajár, ki tette zsebre.', 'value' => [60, 160], 'gain' => '+%d ezüst a kasszába', 'done' => 'előkerítette az elveszett adót'],
];

/** @return array{run:array<string,array{until:int,way:string}>,rest:array<string,int>} */
function game_duty_state(PDO $pdo): array
{
    return (json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='duties'")->fetchColumn(), true) ?: []) + ['run' => [], 'rest' => []];
}

function game_duty_chance(string $way, int $intelligence): int
{
    $w = GAME_DUTY_WAYS[$way];
    return min($w['max'], $w['chance'] + $w['each'] * $intelligence);
}

function game_duty_start(PDO $pdo, string $key, string $way): string
{
    if (!isset(GAME_DUTIES[$key], GAME_DUTY_WAYS[$way])) throw new RuntimeException('Ilyen feladat nincs.');
    $id = game_officers($pdo)[$key] ?? throw new RuntimeException('Ez a beosztás most üres.');
    $s = game_duty_state($pdo);
    $day = game_state_int($pdo, 'day_counter');
    if (isset($s['run'][$key])) throw new RuntimeException('Már úton van.');
    if (($wait = ($s['rest'][$key] ?? 0) - $day) > 0) throw new RuntimeException('Most pihen. ' . $wait . ' nap múlva küldheted újra.');
    if ($key === 'medicus' && !$pdo->query('SELECT 1 FROM wounds LIMIT 1')->fetchColumn()) throw new RuntimeException('Most nincs sebesült, akinek a füvek kellenének.');
    game_spend($pdo, 'csp', GAME_DUTY['csp'], 'Nincs elég CSP: ' . GAME_DUTY['csp'] . ' kell.');
    $s['run'][$key] = ['until' => $day + GAME_DUTY_WAYS[$way]['days'], 'way' => $way];
    game_set_state($pdo, 'duties', json_encode($s));
    return $pdo->query('SELECT name FROM soldiers WHERE id=' . $id)->fetchColumn() . ' elindult: ' . GAME_DUTIES[$key]['title'] . '.';
}

/** Naponta: aki végzett, beszámol. */
function game_duty_day(PDO $pdo, int $day, string $now): void
{
    $s = game_duty_state($pdo);
    $officers = game_officers($pdo);
    foreach ($s['run'] as $key => $run) {
        // Aki közben leszerelt, annak a feladata elmarad.
        if (!isset($officers[$key])) { unset($s['run'][$key]); continue; }
        if ($day < $run['until']) continue;
        unset($s['run'][$key]);
        $s['rest'][$key] = $day + GAME_DUTY['rest'];
        $man = $pdo->query('SELECT id,name,intelligence FROM soldiers WHERE id=' . $officers[$key])->fetch(PDO::FETCH_ASSOC);
        $d = GAME_DUTIES[$key];
        if (random_int(1, 100) > game_duty_chance($run['way'], (int) $man['intelligence'])) {
            game_log_event($pdo, $now, 'home', $man['name'] . ' (' . mb_strtolower(GAME_OFFICERS[$key]['name']) . ') üres kézzel tért haza: ' . $d['title'] . '.');
            continue;
        }
        $n = $d['value'][$run['way'] === 'bold' ? 1 : 0];
        if ($key === 'signifer') game_change_morale($pdo, array_map('intval', $pdo->query('SELECT id FROM soldiers')->fetchAll(PDO::FETCH_COLUMN)), $n);
        elseif ($key === 'optio') game_award_xp($pdo, game_defenders($pdo), $n);
        // Aki ettől meggyógyul, a következő órában már kiléphet a kórházból.
        elseif ($key === 'medicus') $pdo->exec('UPDATE wounds SET minutes=MAX(1,minutes-' . $n * 60 . ')');
        else game_add_gold($pdo, $n, 'A quaestor feladata');
        game_award_xp($pdo, [(int) $man['id']], GAME_DUTY['xp']);
        game_log_event($pdo, $now, 'home', $man['name'] . ' (' . mb_strtolower(GAME_OFFICERS[$key]['name']) . ') ' . $d['done'] . ': ' . sprintf($d['gain'], $n) . '.');
    }
    game_set_state($pdo, 'duties', json_encode($s));
}

/** A felületnek. @return array<string,array<string,mixed>> */
function game_duties_view(PDO $pdo): array
{
    $s = game_duty_state($pdo);
    $day = game_state_int($pdo, 'day_counter');
    $list = [];
    foreach (game_officers($pdo) as $key => $id) {
        $wit = (int) $pdo->query('SELECT intelligence FROM soldiers WHERE id=' . $id)->fetchColumn();
        $ways = [];
        foreach (array_keys(GAME_DUTY_WAYS) as $i => $way) $ways[$way] = ['chance' => game_duty_chance($way, $wit), 'gain' => sprintf(GAME_DUTIES[$key]['gain'], GAME_DUTIES[$key]['value'][$i])];
        $list[$key] = ['until' => $s['run'][$key]['until'] ?? null, 'wait' => max(0, ($s['rest'][$key] ?? 0) - $day), 'ways' => $ways];
    }
    return $list;
}
