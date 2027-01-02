<?php
declare(strict_types=1);

// ================================================================
// A BETÖRŐK TÁBORA
// A visszavert csapat maradéka tábort ver a területeteken. Néhány napig megtámadható: a zsákmánya a tiétek,
// és ha szétveritek, a következő betörés is később jön. Ha békén hagyjátok, hamarabb térnek vissza.
// ================================================================

/** days: ennyi napig marad. share: a betörők ekkora része gyűlik össze, min és max között. crew: legfeljebb ennyi katona támadhat. later, sooner: ennyi nappal később vagy hamarabb jön a következő betörés. gold: ezüst elesett harcosonként. */
const GAME_CAMP = ['days' => 5, 'share' => 0.5, 'min' => 4, 'max' => 11, 'crew' => 16, 'csp' => 3, 'hours' => 10, 'per_hex' => 2, 'rounds' => 10, 'trials' => 80, 'later' => 3, 'sooner' => 2, 'gold' => 10, 'xp' => 7];

function game_camp(PDO $pdo): ?array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='raider_camp'")->fetchColumn(), true) ?: null;
}

function game_save_camp(PDO $pdo, ?array $camp): void
{
    game_set_state($pdo, 'raider_camp', $camp ? json_encode($camp, JSON_UNESCAPED_UNICODE) : '');
}

/** Egy visszavert betörés után: a menekülők egy közeli mezőn vernek tábort. Igaz, ha volt nekik hely. */
function game_camp_pitch(PDO $pdo, array $raid): bool
{
    if (game_camp($pdo)) return false;
    $home = $pdo->query('SELECT q,r FROM map_hexes WHERE is_home=1')->fetch(PDO::FETCH_ASSOC);
    $ground = game_home_ground($pdo);
    $best = [];
    foreach ($pdo->query("SELECT q,r,terrain FROM map_hexes h WHERE discovered=1 AND is_home=0 AND site='' AND terrain IN ('plains','forest') AND NOT EXISTS(SELECT 1 FROM work_crews w WHERE w.q=h.q AND w.r=h.r)")->fetchAll(PDO::FETCH_ASSOC) as $h) {
        if (!isset($ground[$h['q'] . ':' . $h['r']])) continue;
        $far = game_hex_distance((int) $home['q'], (int) $home['r'], (int) $h['q'], (int) $h['r']);
        // Legszívesebben a tábortól néhány hexára, füves mezőn állnak meg.
        $best[($far < 2 ? 2 : 0) + ($far > 6 ? 1 : 0) + ($h['terrain'] === 'forest' ? 1 : 0)][] = [(int) $h['q'], (int) $h['r']];
    }
    if (!$best) return false;
    ksort($best);
    $list = reset($best);
    [$q, $r] = $list[array_rand($list)];
    $strength = max(GAME_CAMP['min'], min(GAME_CAMP['max'], (int) round((int) $raid['strength'] * GAME_CAMP['share'])));
    game_save_camp($pdo, ['q' => $q, 'r' => $r, 'tribe' => $raid['tribe'], 'strength' => $strength, 'level' => (float) $raid['level'], 'until' => game_state_int($pdo, 'day_counter') + GAME_CAMP['days']]);
    return true;
}

/** Naponta: aki elég ideig zavartalan volt, továbbáll. */
function game_camp_day(PDO $pdo, int $day, string $now): void
{
    $c = game_camp($pdo);
    if (!$c || $day < $c['until']) return;
    game_save_camp($pdo, null);
    if (!game_raid_current($pdo)) game_set_state($pdo, 'next_raid_day', (string) max($day + 2, game_state_int($pdo, 'next_raid_day') - GAME_CAMP['sooner']));
    game_log_event($pdo, $now, 'warning', $c['tribe'] . ' felszedte a táborát, és elvonult. Mivel békén hagytátok őket, hamarabb jöhet a következő betörés.');
}

/** @param int[] $ids @return array{0:array,1:array} a támadó csapat és a tábor védői */
function game_camp_sides(PDO $pdo, array $camp, array $ids): array
{
    $team = game_field_team($pdo, game_battle_team($pdo, $ids, true), $camp, false, false);
    return [$team, game_raid_foes((int) $camp['strength'], (float) $camp['level'], $camp['tribe'])];
}

/** A tábor a felületnek. */
function game_camp_view(PDO $pdo): ?array
{
    if (!$c = game_camp($pdo)) return null;
    $home = $pdo->query('SELECT q,r FROM map_hexes WHERE is_home=1')->fetch(PDO::FETCH_ASSOC);
    return $c + ['left' => max(0, $c['until'] - game_state_int($pdo, 'day_counter')), 'hours' => GAME_CAMP['hours'] + GAME_CAMP['per_hex'] * game_hex_distance((int) $home['q'], (int) $home['r'], (int) $c['q'], (int) $c['r']), 'note' => game_raid_line($c['tribe'])['text'], 'foes' => game_raid_band(game_raid_foes((int) $c['strength'], (float) $c['level'], $c['tribe']))];
}

/** @param int[] $ids @return array{chance:int,down:float} */
function game_camp_odds(PDO $pdo, array $ids): array
{
    $camp = game_camp($pdo) ?? throw new RuntimeException('A betörők már továbbálltak.');
    if (!$ids) return ['chance' => 0, 'down' => 0];
    [$team, $foes] = game_camp_sides($pdo, $camp, $ids);
    $dice = new Random\Randomizer(new Random\Engine\Mt19937(crc32(serialize([$team, $foes]))));
    $won = $down = 0;
    for ($i = 0; $i < GAME_CAMP['trials']; $i++) {
        $x = game_battle_play($team, $foes, $dice, false, GAME_CAMP['rounds']);
        $won += (int) $x['win'];
        $down += count($x['fallen']);
    }
    return ['field' => $team['field'], 'chance' => (int) max(1, min(99, round(100 * $won / GAME_CAMP['trials']))), 'down' => round($down / GAME_CAMP['trials'], 1)];
}

/** Rajtaütés a táboron. A katonák legyenek itthon és szabadok; ezt a hívó ellenőrzi. @param int[] $ids @return array{report:array,message:string} */
function game_camp_attack(PDO $pdo, array $ids, int $squad): array
{
    $camp = game_camp($pdo) ?? throw new RuntimeException('A betörők már továbbálltak.');
    if (!$ids || count($ids) > GAME_CAMP['crew']) throw new RuntimeException('A tábor ellen legfeljebb ' . GAME_CAMP['crew'] . ' katonát küldhetsz.');
    $crew = $pdo->prepare('SELECT 1 FROM work_crews WHERE q=? AND r=?');
    $crew->execute([$camp['q'], $camp['r']]);
    if ($crew->fetchColumn()) throw new RuntimeException('Az előző csapat még ott van. Várjátok meg, amíg hazaér.');
    game_spend($pdo, 'csp', GAME_CAMP['csp'], 'Nincs elég CSP: ' . GAME_CAMP['csp'] . ' kell.');
    $now = game_simulated_time($pdo);
    [$team, $foes] = game_camp_sides($pdo, $camp, $ids);
    $x = game_battle_play($team, $foes, new Random\Randomizer(new Random\Engine\Secure()), true, GAME_CAMP['rounds']);
    $slain = count(array_filter($x['left'], static fn (int $hp): bool => $hp < 1));
    $kills = $fighters = $wounded = $bruised = [];
    foreach (game_share_xp($x['deeds'], max(1, $slain * GAME_CAMP['xp'])) as $i => $gain) {
        $u = $team['units'][$i];
        game_award_xp($pdo, [$u['id']], $gain);
        $kills[$u['id']] = $x['deeds'][$i]['kills'];
        $fighters[] = ['id' => $u['id'], 'name' => $u['name'], 'xp' => $gain] + $x['deeds'][$i];
    }
    usort($fighters, static fn (array $a, array $b): int => $b['damage'] + $b['taken'] <=> $a['damage'] + $a['taken']);
    $names = array_column($team['units'], 'name', 'id');
    // Előbb mindenki úton van hazafelé, aztán a sebesülteket a kórház veszi át.
    $home = $pdo->query('SELECT q,r FROM map_hexes WHERE is_home=1')->fetch(PDO::FETCH_ASSOC);
    $hours = GAME_CAMP['hours'] + GAME_CAMP['per_hex'] * game_hex_distance((int) $home['q'], (int) $home['r'], (int) $camp['q'], (int) $camp['r']);
    $hurt = [];
    foreach ($x['fallen'] as $id) {
        if (!$x['broke'] && random_int(1, 100) > $team['wound']) { $bruised[] = $names[$id]; continue; }
        $hurt[$id] = $x['broke'] && random_int(0, 1) === 1;
        $wounded[] = ['name' => $names[$id], 'serious' => $hurt[$id]];
    }
    if ($rest = array_values(array_diff($ids, array_keys($hurt)))) game_start_work($pdo, 'camp', (int) $camp['q'], (int) $camp['r'], $rest, $hours, $squad);
    foreach ($hurt as $id => $serious) game_wound_soldier($pdo, $id, $serious, $now);
    game_after_battle($pdo, $kills, $x['win'], $bruised, $now);
    game_award_commander_xp($pdo, GAME_COMMANDER_XP['battle']);
    $lines = [];
    if ($gold = $slain * GAME_CAMP['gold']) { game_add_gold($pdo, $gold, 'Zsákmány a betörők táborából'); $lines[] = '+' . game_money($gold) . ' zsákmány'; }
    if ($army = game_add_army_xp($pdo, GAME_ARMY_XP[$x['win'] ? 'camp' : 'camp_lost'])) $lines[] = '+' . $army . ' hadsereg-tapasztalat';
    if ($x['win']) {
        game_save_camp($pdo, null);
        foreach (['supplies' => [1, 3], 'iron_ore' => [1, 2], 'rope' => [0, 1]] as $slug => $range) if (($n = random_int(...$range)) && $got = game_store_item($pdo, $slug, $n)) $lines[] = '+' . $got . ' ' . mb_strtolower((string) $pdo->query("SELECT name FROM items WHERE slug='$slug'")->fetchColumn());
        if ($page = game_plan_find($pdo, GAME_PLAN_SOURCES['raid'], 'a betörők tábora')) $lines[] = 'tervlap: ' . $page['name'] . ' (' . $page['have'] . '/' . $page['pages'] . ')';
        $lines[] = '+' . game_add_prestige($pdo, 'camp') . ' hírnév Rómában';
        game_set_state($pdo, 'next_raid_day', (string) (game_state_int($pdo, 'next_raid_day') + GAME_CAMP['later']));
        $lines[] = 'a következő betörés ' . GAME_CAMP['later'] . ' nappal később jön';
        game_life_note($pdo, 'battle', 'Szétverted a betörők táborát: ' . $camp['tribe'] . '.');
    } else game_save_camp($pdo, ['strength' => max(1, (int) $camp['strength'] - $slain)] + $camp);
    game_log_event($pdo, $now, $x['win'] ? 'pay' : 'warning', ($x['win'] ? 'Szétvertétek a betörők táborát! ' : 'A betörők tábora kitartott. ') . $camp['tribe'] . ': ' . $slain . ' elesett' . ($lines ? ', ' . implode(', ', $lines) : '') . '.' . ($wounded ? ' Kórházba került: ' . implode(', ', array_column($wounded, 'name')) . '.' : ''));
    return ['message' => '', 'report' => ['camp' => true, 'demo' => false, 'won' => $x['win'], 'broke' => $x['broke'], 'fled' => false, 'tribe' => $camp['tribe'], 'strength' => (int) $camp['strength'], 'foes' => game_raid_band($foes, $x['left']), 'slain' => $slain, 'lines' => $lines, 'fighters' => $fighters, 'wounded' => $wounded, 'bruised' => $bruised, 'allies' => [], 'rounds' => $x['rounds'], 'hours' => $hours]];
}
