<?php
declare(strict_types=1);

// ================================================================
// SZAKKÉPZETT KATONÁK: ORVOS, LOVÁSZ, TUDÓS, ÉS A TISZTEK BETANÍTÁSA
// Minden képzés a Gyakorlótér Kiképzés fülén indul. A képzések ára és ideje: GAME_TRAININGS (game-garrison.php),
// a tisztek hatása: GAME_OFFICERS (game-talents.php). Egy katonának egy szakmája lehet (orvos, lovász vagy tudós).
// Tiszti beosztásra csak kiképzett alakulatvezető tanulhat, és ő több beosztást is megtanulhat.
// ================================================================

/** Képzés => a soldier_specialties szakmája. */
const GAME_SPECIALTIES = ['doctor' => 'doctor', 'groom' => 'stable_hand', 'scholar' => 'scholar'];

/** @return list<int> akiknek ez a szakmája */
function game_specialists(PDO $pdo, string $specialty): array
{
    $q = $pdo->prepare('SELECT soldier_id FROM soldier_specialties WHERE specialty=? ORDER BY soldier_id');
    $q->execute([$specialty]);
    return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
}

/** @return array<int,list<string>> katona => a megtanult tiszti beosztások */
function game_officer_skills(PDO $pdo): array
{
    $list = [];
    foreach ($pdo->query('SELECT soldier_id,officer FROM officer_skills ORDER BY soldier_id,officer')->fetchAll(PDO::FETCH_NUM) as [$id, $key]) $list[(int) $id][] = $key;
    return $list;
}

/** Elkezdheti-e ezt a képzést? Hibát dob, ha nem. A katona legyen itthon és szabad; ezt a hívó ellenőrzi. */
function game_training_check(PDO $pdo, string $kind, array $s): void
{
    $rule = GAME_TRAININGS[$kind] ?? throw new RuntimeException('Ismeretlen kiképzés.');
    if (isset(GAME_LOCKS[$rule['lock']])) game_require_open($pdo, $rule['lock']);
    if ((int) $s['level'] < $rule['level']) throw new RuntimeException('Ehhez legalább ' . $rule['level'] . '. szintű katona kell.');
    $one = static fn (string $sql): mixed => $pdo->query($sql)->fetchColumn();
    if ($kind === 'leader') {
        if ((int) $s['leader'] === 1) throw new RuntimeException($s['name'] . ' már kiképzett vezető.');
        if ($one('SELECT 1 FROM squad_leaders WHERE squad=' . (int) $s['squad'])) throw new RuntimeException('Ennek az alakulatnak már van vezetője.');
        if ($one("SELECT 1 FROM trainings t JOIN soldiers x ON x.id=t.soldier_id WHERE t.kind='leader' AND x.squad=" . (int) $s['squad'])) throw new RuntimeException('Ehhez az alakulathoz már tanul egy vezető.');
        if (game_leader_count($pdo) >= game_leader_limit($pdo)) throw new RuntimeException('Minden alakulatodnak jut már kiképzett vezető. Új szakasz alapítása után képezhetsz többet.');
        return;
    }
    if (isset(GAME_OFFICERS[$kind])) {
        if ((int) $s['leader'] !== 1) throw new RuntimeException('Tisztnek csak kiképzett alakulatvezető tanulhat.');
        if (in_array($kind, game_officer_skills($pdo)[(int) $s['id']] ?? [], true)) throw new RuntimeException($s['name'] . ' ezt a beosztást már kitanulta.');
        $need = GAME_OFFICERS[$kind]['level'];
        if ((int) $one('SELECT level FROM commander WHERE id=1') < $need) throw new RuntimeException('Ehhez ' . $need . '. szintű parancsnok kell.');
        return;
    }
    if ($one('SELECT 1 FROM soldier_specialties WHERE soldier_id=' . (int) $s['id'])) throw new RuntimeException($s['name'] . ' már szakképzett.');
    if ($kind === 'groom' && game_building_level($pdo, 'stable') < 1) throw new RuntimeException('Előbb építsétek fel az istállót.');
    if ($kind === 'scholar' && game_building_level($pdo, 'research') < 1) throw new RuntimeException('Előbb építsétek fel a Kutatósátrat.');
}

/** Naponta: aki végzett a képzéssel, megkapja a szakmáját, és visszatér az alakulatához. */
function game_process_trainings(PDO $pdo, int $day, string $now): void
{
    $q = $pdo->prepare('SELECT t.soldier_id,t.kind,s.name FROM trainings t JOIN soldiers s ON s.id=t.soldier_id WHERE t.finish_day<=? ORDER BY t.finish_day,t.soldier_id');
    $q->execute([$day]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $t) {
        $id = (int) $t['soldier_id'];
        $pdo->prepare('DELETE FROM trainings WHERE soldier_id=?')->execute([$id]);
        game_release_mission($pdo, 'training', (string) $id);
        if ($t['kind'] === 'leader') {
            game_make_leader($pdo, $id);
            game_log_event($pdo, $now, 'home', $t['name'] . ' alakulatvezető lett: minden attribútuma +2, és az alakulata mostantól +' . GAME_LEADER_XP . '% tapasztalatot kap.');
            continue;
        }
        if (isset(GAME_OFFICERS[$t['kind']])) {
            $pdo->prepare('INSERT OR IGNORE INTO officer_skills(soldier_id,officer,trained_at) VALUES(?,?,?)')->execute([$id, $t['kind'], $now]);
            game_log_event($pdo, $now, 'home', $t['name'] . ' kitanulta ezt a beosztást: ' . mb_strtolower(GAME_OFFICERS[$t['kind']]['name']) . '. A Tisztikar oldalon nevezheted ki.');
            continue;
        }
        $specialty = GAME_SPECIALTIES[$t['kind']];
        $pdo->prepare('INSERT OR REPLACE INTO soldier_specialties(soldier_id,specialty,trained_at) VALUES(?,?,?)')->execute([$id, $specialty, $now]);
        if ($t['kind'] === 'groom') {
            // Ha van üres hely az istállóban, rögtön munkába áll. A seregben közben ugyanúgy szolgál.
            $post = $pdo->prepare("UPDATE garrison_posts SET soldier_id=? WHERE post_key=(SELECT post_key FROM garrison_posts WHERE role='stable_hand' AND unlocked=1 AND soldier_id IS NULL ORDER BY post_key LIMIT 1)");
            $post->execute([$id]);
            game_log_event($pdo, $now, 'home', $t['name'] . ' lovász lett' . ($post->rowCount() ? ', és átvette a lovak gondozását' : '. Az Istállóban adhatsz neki beosztást') . '. A seregben továbbra is szolgál.');
            continue;
        }
        game_log_event($pdo, $now, 'home', $t['name'] . ($t['kind'] === 'doctor' ? ' orvos lett. A Kórházban adhatsz neki beosztást.' : ' tudós lett. A Kutatósátorban adhatsz neki munkát.'));
    }
}

// ---------------------------------------------------------------- Tisztek kinevezése

/** A tiszt leteszi az alakulata vezetését, és a táborban marad. A katona legyen itthon és szabad; ezt a hívó ellenőrzi. */
function game_appoint_officer(PDO $pdo, string $key, array $soldier): string
{
    $o = GAME_OFFICERS[$key] ?? throw new RuntimeException('Ilyen tiszti beosztás nincs.');
    if ((int) $pdo->query('SELECT level FROM commander WHERE id=1')->fetchColumn() < $o['level']) throw new RuntimeException('Ehhez ' . $o['level'] . '. szintű parancsnok kell.');
    if (game_officer($pdo, $key)) throw new RuntimeException('Ez a beosztás már foglalt.');
    $id = (int) $soldier['id'];
    if ((int) $soldier['leader'] !== 1) throw new RuntimeException('Tiszt csak kiképzett alakulatvezetőből lehet.');
    if (!in_array($key, game_officer_skills($pdo)[$id] ?? [], true)) throw new RuntimeException($soldier['name'] . ' ezt a beosztást még nem tanulta ki. A Gyakorlótér Kiképzés fülén taníthatod meg rá.');
    $lead = $pdo->prepare('DELETE FROM squad_leaders WHERE soldier_id=?');
    $lead->execute([$id]);
    game_lock_soldiers($pdo, [$id], 'post', 'officer-' . $key, 'working', game_simulated_time($pdo));
    game_life_note($pdo, 'rank', $soldier['name'] . ' tiszti beosztást kapott: ' . $o['title'] . ' (' . mb_strtolower($o['name']) . ').');
    return $soldier['name'] . ' mostantól ' . mb_strtolower($o['name']) . '. ' . $o['gain'] . ($lead->rowCount() ? ' Az alakulata vezetését letette: képezz a helyére új vezetőt.' : '');
}

/** A felmentett tiszt újra alakulatvezető: a sajátjáé, vagy ha annak már van, egy vezető nélkülié. */
function game_dismiss_officer(PDO $pdo, string $key): string
{
    $id = game_officers($pdo)[$key] ?? throw new RuntimeException('Ez a beosztás most üres.');
    if (!game_officer($pdo, $key)) throw new RuntimeException('Most a saját feladatán van. Várd meg, amíg hazaér.');
    game_release_mission($pdo, 'post', 'officer-' . $key);
    $s = $pdo->query('SELECT id,name,squad FROM soldiers WHERE id=' . $id)->fetch(PDO::FETCH_ASSOC);
    $free = $pdo->query("SELECT n.squad,n.name FROM squad_names n WHERE n.squad NOT IN (SELECT squad FROM squad_leaders) AND n.squad NOT IN (SELECT x.squad FROM trainings t JOIN soldiers x ON x.id=t.soldier_id WHERE t.kind='leader') AND NOT EXISTS(SELECT 1 FROM soldiers x JOIN soldier_missions m ON m.soldier_id=x.id WHERE x.squad=n.squad AND m.mission_type IN " . game_road_sql() . ') ORDER BY n.squad=' . (int) $s['squad'] . ' DESC,n.squad=0,n.squad LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    if (!$free) return $s['name'] . ' visszatért az alakulatához. Most minden alakulatnak van vezetője, vagy úton van, ezért egyelőre sima harcosként szolgál. A Laktanyában később bármelyik vezető nélküli alakulat élére állíthatod.';
    $pdo->prepare('UPDATE soldiers SET squad=? WHERE id=?')->execute([(int) $free['squad'], $id]);
    $pdo->prepare('INSERT INTO squad_leaders(squad,soldier_id) VALUES(?,?)')->execute([(int) $free['squad'], $id]);
    return $s['name'] . ' letette a tiszti beosztását, és újra alakulatot vezet: ' . $free['name'] . '.';
}

// ---------------------------------------------------------------- v25 -> v26

/** Tudósképzés, a tisztek tudása, és a drágakő; új játéknál és frissítésnél is ez fut le. */
function player_game_v26_schema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE officer_skills(soldier_id INTEGER NOT NULL,officer TEXT NOT NULL,trained_at TEXT NOT NULL,PRIMARY KEY(soldier_id,officer),FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)');
    $pdo->exec('CREATE TABLE trainings_new(soldier_id INTEGER PRIMARY KEY,kind TEXT NOT NULL,started_at TEXT NOT NULL,finish_day INTEGER NOT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)');
    $pdo->exec('INSERT INTO trainings_new SELECT soldier_id,kind,started_at,finish_day FROM trainings');
    $pdo->exec('DROP TABLE trainings');
    $pdo->exec('ALTER TABLE trainings_new RENAME TO trainings');
    $pdo->exec('CREATE TABLE soldier_specialties_new(soldier_id INTEGER PRIMARY KEY,specialty TEXT NOT NULL,trained_at TEXT NOT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)');
    $pdo->exec('INSERT INTO soldier_specialties_new SELECT soldier_id,specialty,trained_at FROM soldier_specialties');
    $pdo->exec('DROP TABLE soldier_specialties');
    $pdo->exec('ALTER TABLE soldier_specialties_new RENAME TO soldier_specialties');
}

function player_game_v26_content(PDO $pdo): void
{
    game_add_item($pdo, 'gem', 'Ametiszt', 'resource', 'item_gem.webp', 'tárgy', [0, 0, 0]);
}

function player_game_migrate_v25_to_v26(PDO $pdo): void
{
    player_game_v26_schema($pdo);
    player_game_v26_content($pdo);
    $now = game_simulated_time($pdo);
    $gold = $csp = 0;
    // A fürdőház és a fűrésztelep megszűnt: amit beléjük tettél, visszajár.
    foreach (['bath' => [4, 6], 'sawmill' => [3, 5]] as $key => [$log, $cost]) {
        for ($i = 0, $n = game_building_level($pdo, $key); $i < $n; $i++) {
            $pdo->prepare("UPDATE items SET qty=qty+? WHERE slug='log'")->execute([$log * max(1, $i)]);
            $csp += $cost * max(1, $i);
        }
    }
    $pdo->exec("DELETE FROM game_buildings WHERE building_key IN ('bath','sawmill')");
    $s = game_research_state($pdo);
    $price = ['sawmill' => [60, 6], 'hypocaust' => [160, 10]];
    foreach ([...$s['done'], ...array_column($s['run'], 'key')] as $key) if (isset($price[$key])) { $gold += $price[$key][0]; $csp += $price[$key][1]; }
    $s['done'] = array_values(array_filter($s['done'], static fn (string $k): bool => !isset($price[$k])));
    // A tárgyfajtáknak nincs többé tervrajzuk: a futó rajzolás ára is visszajár.
    foreach ($s['run'] as $r) if (isset(GAME_PLAN_ITEMS[$r['plan'] ?? ''])) $gold += (int) ($r['gold'] ?? 0);
    $s['run'] = array_values(array_filter($s['run'], static fn (array $r): bool => !isset($price[$r['key']]) && !isset(GAME_PLAN_ITEMS[$r['plan'] ?? ''])));
    game_set_state($pdo, 'research', json_encode($s));
    $jobs = ["job IN ('build:bath','build:sawmill','study:sawmill','study:hypocaust')", ...array_map(static fn (string $k): string => "job='study:page:$k'", array_keys(GAME_PLAN_ITEMS))];
    $csp += (int) $pdo->query('SELECT COALESCE(SUM(paid),0) FROM work_progress WHERE ' . implode(' OR ', $jobs))->fetchColumn();
    $pdo->exec('DELETE FROM work_progress WHERE ' . implode(' OR ', $jobs));
    // Aki egy új tárgyfajta rajzát összegyűjtötte, megkapja az első darabot, így később is készíthet ilyet. A félkész rajzokért pénz jár.
    $have = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='plans'")->fetchColumn(), true) ?: [];
    $owned = game_gear_owned($pdo);
    $got = [];
    foreach (GAME_PLAN_ITEMS as $base => $pages) {
        $n = (int) ($have[$base] ?? 0);
        unset($have[$base]);
        if ($n < 1 || in_array($base, $owned, true)) continue;
        if ($n < $pages) { $gold += 60 * $n; continue; }
        $pdo->prepare('UPDATE items SET qty=qty+1 WHERE slug=?')->execute([$base]);
        $got[] = mb_strtolower(GAME_SMITH_BASES[$base]['tab']);
    }
    game_set_state($pdo, 'plans', json_encode((object) $have));
    $log = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='plan_log'")->fetchColumn(), true);
    if (is_array($log)) {
        $log['list'] = array_values(array_filter($log['list'] ?? [], static fn (array $x): bool => isset(game_plan_list()[$x['plan']])));
        game_set_state($pdo, 'plan_log', json_encode($log));
    }
    // Aki már szolgál, annak nem kell újra tanulnia.
    if ($x = game_scholar($pdo)) $pdo->prepare("INSERT OR REPLACE INTO soldier_specialties(soldier_id,specialty,trained_at) VALUES(?,'scholar',?)")->execute([(int) $x['id'], $now]);
    foreach (game_officers($pdo) as $key => $id) {
        $pdo->prepare('INSERT OR IGNORE INTO officer_skills(soldier_id,officer,trained_at) VALUES(?,?,?)')->execute([$id, $key, $now]);
        $pdo->prepare('UPDATE soldiers SET leader=1 WHERE id=?')->execute([$id]);
    }
    if ($gold) game_add_gold($pdo, $gold, 'Változások a táborban');
    if ($csp) game_set_state($pdo, 'csp', (string) (game_state_int($pdo, 'csp') + $csp));
    if ($got || $gold || $csp) game_mail($pdo, $now, 'story', 'Változások a táborban', trim(($got ? 'A kovács a kész tervrajzaitokból elkészítette az első darabokat: ' . implode(', ', $got) . '. A raktárban találod őket. ' : '') . ($gold ? 'Ami pénzt megszűnt munkákra vagy félkész tárgyrajzokra költöttél, visszakaptad: ' . game_money($gold) . '. ' : '') . ($csp ? 'A befizetett CSP is visszajött: ' . $csp . '.' : '')), 'store');
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([26]);
}
