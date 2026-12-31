<?php
declare(strict_types=1);

// ================================================================
// KÖZÖS ÚT EGY SZOMSZÉDDAL
// Jó kapcsolatnál egy ismert helyőrség harcosokat ad egy hadjáratra vagy egy veszélyes ösvényre, és részt kér a zsákmányból.
// Az ösvényen a harcosaik végig veletek harcolnak. Hadjáraton ők is zsoldot gyűjtenek, ennek egy része a tiétek.
// ================================================================

/**
 * score: szükséges kapcsolat; campaign, trip: ennyi harcost adnak; ours: a hadjáraton az ő keresetükből ennyi a tiétek;
 * theirs: az ösvény pénzéből ennyi az övék; rest: ennyi nap múlva jönnek újra; relation: ennyivel javul a viszony, ha sikerült;
 * broken: ennyivel romlik, ha az út félbeszakad; strength: a harcosaik ereje a szakaszod átlagához képest.
 */
const GAME_JOINT = ['score' => 25, 'campaign' => 4, 'trip' => 3, 'ours' => 0.4, 'theirs' => 0.3, 'rest' => 7, 'relation' => 5, 'broken' => -2, 'strength' => 0.9];

/** @return array<int,int> kapcsolat => ettől a naptól jönnek újra */
function game_joint_rest(PDO $pdo): array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='ally_rest'")->fetchColumn(), true) ?: [];
}

function game_joint_men(PDO $pdo, string $kind, string $trait): int
{
    return GAME_JOINT[$kind] + (int) ($trait === 'rider') + (int) game_talent($pdo, 'brothers');
}

/** Ki jönne most, és kinél hiányzik még valami? @return list<array{id:int,name:string,score:int,wait:int,busy:bool,campaign:int,trip:int}> */
function game_joint_view(PDO $pdo): array
{
    $rest = game_joint_rest($pdo);
    $day = game_state_int($pdo, 'day_counter');
    $busy = array_map('intval', $pdo->query('SELECT ally_id FROM campaign_assignments WHERE ally_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN));
    if ($trip = game_joint_trip($pdo)) $busy[] = $trip['id'];
    $list = [];
    foreach ($pdo->query("SELECT g.relation_id id,g.name,g.trait,d.score FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r JOIN diplomacy_relations d ON d.id=g.relation_id WHERE h.discovered=1 AND g.kind<>'capital' ORDER BY d.score DESC,g.name")->fetchAll(PDO::FETCH_ASSOC) as $g) {
        $id = (int) $g['id'];
        $list[] = ['id' => $id, 'name' => $g['name'], 'score' => (int) $g['score'], 'wait' => max(0, ($rest[$id] ?? 0) - $day), 'busy' => in_array($id, $busy, true), 'campaign' => game_joint_men($pdo, 'campaign', $g['trait']), 'trip' => game_joint_men($pdo, 'trip', $g['trait'])];
    }
    return $list;
}

/** Megkéri a szomszédot. kind: campaign vagy trip. @return array{id:int,name:string,men:int} */
function game_joint_ask(PDO $pdo, int $relation, string $kind): array
{
    game_require_open($pdo, 'diplomacy');
    foreach (game_joint_view($pdo) as $g) {
        if ($g['id'] !== $relation) continue;
        if ($g['score'] < GAME_JOINT['score']) throw new RuntimeException($g['name'] . ' csak legalább +' . GAME_JOINT['score'] . ' kapcsolatnál küld harcosokat.');
        if ($g['busy']) throw new RuntimeException($g['name'] . ' harcosai már egy másik közös úton vannak.');
        if ($g['wait']) throw new RuntimeException($g['name'] . ' harcosai még pihennek, ' . $g['wait'] . ' nap múlva tudnak újra jönni.');
        $rest = array_filter(game_joint_rest($pdo), static fn (int $d): bool => $d > game_state_int($pdo, 'day_counter'));
        $rest[$relation] = game_state_int($pdo, 'day_counter') + GAME_JOINT['rest'];
        game_set_state($pdo, 'ally_rest', json_encode($rest));
        return ['id' => $relation, 'name' => $g['name'], 'men' => $g[$kind]];
    }
    throw new RuntimeException('Ezt a helyőrséget még nem ismeritek.');
}

/** A mostani ösvényen veletek tartó szomszéd. @return array{id:int,name:string,men:int}|null */
function game_joint_trip(PDO $pdo): ?array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='journey_ally'")->fetchColumn(), true) ?: null;
}

/** Az ösvényen a szomszéd harcosai is beállnak a sorba. A saját katonáid azonosítója pozitív, az övék negatív. */
function game_joint_team(PDO $pdo, array $team): array
{
    $ally = game_joint_trip($pdo);
    if (!$ally || !$team['units']) return $team;
    $mean = static fn (string $k): float => array_sum(array_column($team['units'], $k)) / count($team['units']) * GAME_JOINT['strength'];
    [$hp, $attack, $defense, $guard, $speed] = [(int) round($mean('hp')), $mean('attack'), $mean('defense'), $mean('guard'), $mean('speed')];
    for ($i = 1; $i <= $ally['men']; $i++) {
        $ranged = $i % 3 === 0;
        $team['units'][] = ['id' => -$i, 'name' => $ally['name'] . ' harcosa ' . $i, 'ranged' => $ranged, 'mounted' => false, 'unit' => 'Szövetséges', 'volleys' => (int) $ranged, 'pierce' => false, 'charge' => 0, 'hp' => $hp, 'block' => 0, 'attack' => $attack, 'defense' => $defense, 'guard' => $guard, 'speed' => $speed, 'crit' => 6.0];
    }
    return $team;
}

/** A közös ösvény vége. won: végigjártátok. @return array{name:string,gold:int}|null az ő részük a pénzből */
function game_joint_trip_end(PDO $pdo, bool $won, int $gold = 0): ?array
{
    $ally = game_joint_trip($pdo);
    game_set_state($pdo, 'journey_ally', '');
    if (!$ally) return null;
    game_change_relation($pdo, $ally['id'], GAME_JOINT[$won ? 'relation' : 'broken']);
    if (!$won) game_log_event($pdo, game_simulated_time($pdo), 'diplomacy', $ally['name'] . ' harcosai üres kézzel mentek haza a félbehagyott útról. Kapcsolat: ' . GAME_JOINT['broken'] . '.');
    return ['name' => $ally['name'], 'gold' => (int) round($gold * GAME_JOINT['theirs'])];
}
