<?php
declare(strict_types=1);

// ================================================================
// HARCMODOROK TANULÁSA
// Minden kiképzett alakulatvezető maga tanulja meg őket a Gyakorlótéren, napokig tartó gyakorlással.
// CSP-be nem kerül. A csatában az a harcmodor választható, amelyet a szakasz vezetője ismer.
// ================================================================

/** Fokozatonként: lead = szükséges vezetői erő (game_leader_score), days = ennyi napig gyakorol, közben nem vethető be. */
const GAME_STYLE_STEPS = [
    'testudo' => [1 => ['lead' => 4, 'days' => 2], 2 => ['lead' => 7, 'days' => 3], 3 => ['lead' => 10, 'days' => 5]],
    'imber' => [1 => ['lead' => 4, 'days' => 2], 2 => ['lead' => 7, 'days' => 3], 3 => ['lead' => 10, 'days' => 5]],
    'cuneus' => [1 => ['lead' => 4, 'days' => 2], 2 => ['lead' => 7, 'days' => 3], 3 => ['lead' => 11, 'days' => 5]],
    'impetus' => [1 => ['lead' => 5, 'days' => 3], 2 => ['lead' => 8, 'days' => 4], 3 => ['lead' => 12, 'days' => 6]],
];

/** Amit a vezetők már tudnak. @return array<int,array<string,int>> katona => harcmodor => fokozat */
function game_leader_styles(PDO $pdo): array
{
    $list = [];
    foreach ($pdo->query('SELECT soldier_id,style,tier FROM leader_styles')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (isset(GAME_STYLE_STEPS[$r['style']])) $list[(int) $r['soldier_id']][$r['style']] = min(count(GAME_STYLE_STEPS[$r['style']]), (int) $r['tier']);
    }
    return $list;
}

/** Minden harcmodor fokozata egy vezetőnél; null, ha a szakasznak nincs vezetője. 0 = nem ismeri. @return array<string,int> */
function game_style_tiers(PDO $pdo, ?int $leader): array
{
    return ['acies' => 1] + ($leader === null ? [] : game_leader_styles($pdo)[$leader] ?? []) + array_fill_keys(array_keys(GAME_STYLE_STEPS), 0);
}

function game_set_leader_style(PDO $pdo, int $id, string $key, int $tier): void
{
    $pdo->prepare('INSERT INTO leader_styles(soldier_id,style,tier) VALUES(?,?,?) ON CONFLICT(soldier_id,style) DO UPDATE SET tier=MAX(tier,excluded.tier)')->execute([$id, $key, $tier]);
}

/** Az itthon lévő vezető gyakorolni kezdi a harcmodor következő fokozatát; admin módban azonnal megtanulja. */
function game_start_style(PDO $pdo, array $soldier, string $key): string
{
    $steps = GAME_STYLE_STEPS[$key] ?? throw new RuntimeException('Ismeretlen harcmodor.');
    $id = (int) $soldier['id'];
    if ((int) $soldier['leader'] !== 1) throw new RuntimeException('Harcmodort csak kiképzett alakulatvezető tanulhat.');
    $tier = game_style_tiers($pdo, $id)[$key] + 1;
    $rule = $steps[$tier] ?? throw new RuntimeException($soldier['name'] . ' ezt a harcmodort már a legmagasabb fokozaton ismeri.');
    $need = GAME_STYLES[$key]['need'];
    if ($need && game_building_level($pdo, $need[0]) < $need[1]) throw new RuntimeException('Ehhez a Gyakorlótér ' . $need[1] . '. szintje kell.');
    $lead = game_leader_score($soldier);
    if ($lead < $rule['lead']) throw new RuntimeException('Ehhez ' . $rule['lead'] . ' vezetői erő kell, ' . $soldier['name'] . ' ereje most ' . $lead . '.');
    if (game_free_work()) {
        game_set_leader_style($pdo, $id, $key, $tier);
        return $soldier['name'] . ' megtanulta: ' . GAME_STYLES[$key]['title'] . ', ' . $tier . '. fokozat.';
    }
    $now = game_simulated_time($pdo);
    $pdo->prepare('INSERT INTO style_lessons(soldier_id,style,tier,started_at,finish_day) VALUES(?,?,?,?,?)')->execute([$id, $key, $tier, $now, game_state_int($pdo, 'day_counter') + $rule['days']]);
    game_lock_soldiers($pdo, [$id], 'training', (string) $id, 'training', $now);
    return $soldier['name'] . ' gyakorolni kezdte: ' . GAME_STYLES[$key]['title'] . '. ' . $rule['days'] . ' nap múlva végez.';
}

/** Naponta: aki végzett a gyakorlással, visszatér az alakulatához. */
function game_process_styles(PDO $pdo, int $day, string $now): void
{
    $q = $pdo->prepare('SELECT l.*,s.name FROM style_lessons l JOIN soldiers s ON s.id=l.soldier_id WHERE l.finish_day<=?');
    $q->execute([$day]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $id = (int) $l['soldier_id'];
        game_set_leader_style($pdo, $id, $l['style'], (int) $l['tier']);
        $pdo->prepare('DELETE FROM style_lessons WHERE soldier_id=?')->execute([$id]);
        game_release_mission($pdo, 'training', (string) $id);
        game_log_event($pdo, $now, 'home', $l['name'] . ' begyakorolta: ' . GAME_STYLES[$l['style']]['title'] . ', ' . $l['tier'] . '. fokozat. ' . GAME_STYLES[$l['style']]['tiers'][(int) $l['tier']]['gain'] . '.');
    }
}

/** A régi mentésben a parancsnok által tanított harcmodorokat az első vezető örökli, ha addig nem volt vezető. */
function game_inherit_styles(PDO $pdo, int $id): void
{
    foreach (json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='styles'")->fetchColumn(), true) ?: [] as $key => $tier) {
        if ((int) $tier > 0 && isset(GAME_STYLE_STEPS[$key])) game_set_leader_style($pdo, $id, $key, (int) $tier);
    }
    game_set_state($pdo, 'styles', '{}');
}

// ---------------------------------------------------------------- v24 -> v25

function player_game_v25_schema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE leader_styles(soldier_id INTEGER NOT NULL,style TEXT NOT NULL,tier INTEGER NOT NULL,PRIMARY KEY(soldier_id,style))');
    $pdo->exec('CREATE TABLE style_lessons(soldier_id INTEGER PRIMARY KEY,style TEXT NOT NULL,tier INTEGER NOT NULL,started_at TEXT NOT NULL,finish_day INTEGER NOT NULL)');
}

/** Régi mentés: a mostani vezetők megtartják mindazt, amit eddig használhattak. */
function player_game_migrate_v24_to_v25(PDO $pdo): void
{
    player_game_v25_schema($pdo);
    $old = (string) $pdo->query("SELECT v FROM game_state WHERE k='styles'")->fetchColumn();
    foreach ($pdo->query('SELECT * FROM soldiers WHERE leader=1')->fetchAll(PDO::FETCH_ASSOC) as $s) {
        game_set_state($pdo, 'styles', $old);
        game_inherit_styles($pdo, (int) $s['id']);
        // A Rohamot és a Lovasrohamot eddig a vezető ereje magától megnyitotta.
        foreach (['cuneus', 'impetus'] as $key) {
            $tier = count(array_filter(GAME_STYLE_STEPS[$key], static fn (array $r): bool => game_leader_score($s) >= $r['lead']));
            if ($tier) game_set_leader_style($pdo, (int) $s['id'], $key, $tier);
        }
    }
    // A harcmodorokra megkezdett befizetés visszajár.
    $paid = (int) $pdo->query("SELECT COALESCE(SUM(paid),0) FROM work_progress WHERE job LIKE 'style:%'")->fetchColumn();
    $pdo->exec("DELETE FROM work_progress WHERE job LIKE 'style:%'");
    if ($paid) game_set_state($pdo, 'csp', (string) (game_state_int($pdo, 'csp') + $paid));
    $pdo->exec("UPDATE letters SET body=REPLACE(body,'a Parancsnoki sátor Karrier fülén','a parancsnok karakterlapján') WHERE page='career'");
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([25]);
}
