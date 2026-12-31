<?php
declare(strict_types=1);

// ================================================================
// KÓRHÁZ, KIKÉPZÉSEK, ISTÁLLÓ ÉS RÓMA KÜLDETÉSEI
// A számok itt állíthatók; a böngésző a game_rules_for_client() útján kapja meg őket.
// ================================================================

/** Gyógyulási idő órákban, kórházi ágyon, orvos nélkül: [könnyű, súlyos]. */
const GAME_WOUND_HOURS = [48, 72];
/** Ágy nélkül ennyiszer tovább tart. */
const GAME_HEAL_WITHOUT_BED = 2;
/** Minden szolgálatban lévő orvos ennyivel rövidíti a hátralévő időt. */
const GAME_DOCTOR_SAVES = 0.15;

/** Különleges kiképzések: ár CSP-ben, időtartam napokban, legkisebb szint. */
const GAME_TRAININGS = [
    'leader' => ['name' => 'Alakulatvezető', 'csp' => 15, 'days' => 3, 'level' => 3],
    'doctor' => ['name' => 'Orvos', 'csp' => 8, 'days' => 2, 'level' => 1],
    'groom' => ['name' => 'Lovász', 'csp' => 6, 'days' => 2, 'level' => 1],
];
/** Az alakulatvezető szintenként ennyi elosztható pontot kap (más katona egyet). */
const GAME_LEADER_POINTS = 2;

/** Egy ló ára ezüstben. */
const GAME_HORSE_BUY = 230;
const GAME_HORSE_SELL = 60;
const GAME_SQUADS_MAX = 8;

/** Róma hetente egyszer pótolja az összes teljesített feladatot (next_quest_day). */
const GAME_QUEST_WEEK = 7;
/** Egyszerre ennyi küldetés lehet folyamatban. */
const GAME_QUEST_LIMIT = 3;
/**
 * Küldetések: a goal határai közül véletlen cél, jutalom = goal × gold ezüst, xp = parancsnoki XP, fame = hírnév fajtája (GAME_FAME).
 * lock: amíg ez a rész zárva van, a küldetés sem fogadható el (GAME_LOCKS).
 */
const GAME_QUESTS = [
    'trip' => ['title' => 'Ismerd meg az erdőt', 'text' => 'Járjatok végig ösvényeket az erdőben vagy a hegyen.', 'unit' => 'végigjárt ösvény', 'goal' => [1, 3], 'gold' => 15, 'xp' => 1, 'fame' => 'task'],
    'hunt' => ['title' => 'Biztonságos utak', 'text' => 'A kereskedők a vadaktól félnek. Győzzetek le állatokat az ösvényeken.', 'unit' => 'legyőzött állat', 'goal' => [3, 7], 'gold' => 8, 'xp' => 2, 'fame' => 'task'],
    'drill' => ['title' => 'Szoros fegyelem', 'text' => 'Gyakoroltass katonákat a Gyakorlótéren.', 'unit' => 'befejezett gyakorlat', 'goal' => [2, 5], 'gold' => 8, 'xp' => 1, 'fame' => 'task'],
    'wood' => ['title' => 'Fát a légiónak', 'text' => 'Küldj szakaszt fát vágni egy felfedezett erdőbe.', 'unit' => 'favágás', 'goal' => [1, 2], 'gold' => 20, 'xp' => 1, 'fame' => 'task'],
    'explore' => ['title' => 'Térképet Rómának', 'text' => 'Deríts fel ismeretlen területeket a világtérképen.', 'unit' => 'új terület', 'goal' => [3, 5], 'gold' => 20, 'xp' => 2, 'fame' => 'quest'],
    'long' => ['title' => 'Az erdő mélyén', 'text' => 'Járjatok végig egy veszélyes, 15 állomásos ösvényt.', 'unit' => 'veszélyes ösvény', 'goal' => [1, 1], 'gold' => 60, 'xp' => 2, 'fame' => 'quest'],
    'horses' => ['title' => 'Lovakat a légióknak', 'text' => 'Szerezz lovakat, és add át őket. A beszolgáltatott lovak elhagyják az istállót.', 'unit' => 'átadható ló', 'goal' => [2, 3], 'gold' => 150, 'xp' => 2, 'fame' => 'quest', 'lock' => 'stable'],
    'campaign' => ['title' => 'Hadba hív a szenátus', 'text' => 'Küldj egységet hadjáratra, szolgáljon legalább egy teljes napot, majd térjen haza.', 'unit' => 'lezárt hadjárat', 'goal' => [1, 1], 'gold' => 90, 'xp' => 3, 'fame' => 'quest', 'lock' => 'campaign'],
];

/** Ezek a feladatok a helyőrségen kívül tartják a katonát. */
const GAME_ROAD_MISSIONS = ['campaign', 'map_expedition', 'forest_journey', 'aid'];

function game_road_sql(): string
{
    return "('" . implode("','", GAME_ROAD_MISSIONS) . "')";
}

// ---------------------------------------------------------------- Sebesültek és kórház

function game_wound_soldier(PDO $pdo, int $id, bool $serious, string $now): void
{
    $pdo->prepare('DELETE FROM soldier_missions WHERE soldier_id=?')->execute([$id]);
    $pdo->prepare('INSERT OR REPLACE INTO wounds(soldier_id,serious,minutes,wounded_at,updated_at) VALUES(?,?,?,?,?)')->execute([$id, (int) $serious, GAME_WOUND_HOURS[(int) $serious] * 60, $now, $now]);
    game_lock_soldiers($pdo, [$id], 'hospital', (string) $id, 'healing', $now);
    if ($serious) game_maybe_scar($pdo, $id, $now);
}

/** @return array{beds:int,doctors:int,speed:float} a speed: egy perc alatt ennyi percnyi gyógyulás */
function game_hospital(PDO $pdo): array
{
    $beds = game_capacity($pdo, 'hospital');
    $doctors = $beds ? (int) $pdo->query("SELECT COUNT(*) FROM garrison_posts WHERE role='doctor' AND unlocked=1 AND soldier_id IS NOT NULL")->fetchColumn() : 0;
    $herbs = game_building_level($pdo, 'hospital') >= GAME_HOSPITAL_HERBS ? 1 - GAME_HERBS : 1;
    return ['beds' => $beds, 'doctors' => $doctors, 'speed' => 1 / ((1 - GAME_DOCTOR_SAVES) ** $doctors * $herbs * (game_officer($pdo, 'medicus') ? GAME_OFFICER_VALUES['heal'] : 1)) * (1 + game_bonus($pdo, 'heal') / 100)];
}

/** Kinyitja az orvosi és lovászhelyeket, amelyekhez a kórház vagy az istálló szintje már elég. */
function game_unlock_posts(PDO $pdo): void
{
    $q = $pdo->prepare('UPDATE garrison_posts SET unlocked=1 WHERE post_key=?');
    foreach ([['hospital', 'hospital-doctor-', GAME_DOCTOR_LEVELS], ['stable', 'stable-hand-', GAME_GROOMS['levels']]] as [$building, $post, $levels]) {
        $level = game_building_level($pdo, $building);
        foreach ($levels as $i => $need) if ($level >= $need) $q->execute([$post . ($i + 1)]);
    }
}

/** A sebesültek érkezési sorrendben; akinek nem jut ágy, lassabban gyógyul. A left a valós hátralévő idő percben. */
function game_wounded(PDO $pdo): array
{
    $h = game_hospital($pdo);
    $list = $pdo->query('SELECT soldier_id,serious,minutes,wounded_at,updated_at FROM wounds ORDER BY wounded_at,soldier_id')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($list as $i => &$w) {
        $w['bed'] = $i < $h['beds'];
        $w['speed'] = $w['bed'] ? $h['speed'] : 1 / GAME_HEAL_WITHOUT_BED;
        $w['left'] = (float) $w['minutes'] / $w['speed'];
    }
    return $list;
}

/** A gyógyulás folyamatos: a megadott időpontig mindenki halad, és aki felépült, visszatér. A felszabaduló ágyat a következő kapja. */
function game_process_healing(PDO $pdo, string $now): void
{
    $end = strtotime($now . ' UTC');
    while ($list = game_wounded($pdo)) {
        $finish = static fn (array $w): float => strtotime($w['updated_at'] . ' UTC') + $w['left'] * 60;
        $until = (int) min($end, ceil(min(array_map($finish, $list))));
        $healed = [];
        foreach ($list as $w) {
            $id = (int) $w['soldier_id'];
            $spent = max(0, $until - strtotime($w['updated_at'] . ' UTC')) / 60;
            $left = (float) $w['minutes'] - $spent * $w['speed'];
            if ($left > 0.02) {
                $pdo->prepare('UPDATE wounds SET minutes=?,updated_at=MAX(updated_at,?) WHERE soldier_id=?')->execute([$left, gmdate('Y-m-d H:i:s', $until), $id]);
                continue;
            }
            $pdo->prepare('DELETE FROM wounds WHERE soldier_id=?')->execute([$id]);
            game_release_mission($pdo, 'hospital', (string) $id);
            $healed[] = $id;
        }
        if (!$healed) return;
        if (game_building_level($pdo, 'hospital') >= GAME_HOSPITAL_BATH) game_change_morale($pdo, $healed, 3);
        $names = $pdo->query('SELECT name FROM soldiers WHERE id IN (' . implode(',', $healed) . ') ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
        game_log_event($pdo, gmdate('Y-m-d H:i:s', $until), 'home', 'Felépült, és visszatért az alakulatához: ' . implode(', ', $names) . '.');
    }
}

// ---------------------------------------------------------------- Alakulatvezető és orvos kiképzése

function game_process_trainings(PDO $pdo, int $day, string $now): void
{
    $q = $pdo->prepare('SELECT t.soldier_id,t.kind,s.name,s.squad FROM trainings t JOIN soldiers s ON s.id=t.soldier_id WHERE t.finish_day<=?');
    $q->execute([$day]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $t) {
        $id = (int) $t['soldier_id'];
        $pdo->prepare('DELETE FROM trainings WHERE soldier_id=?')->execute([$id]);
        game_release_mission($pdo, 'training', (string) $id);
        if ($t['kind'] === 'doctor') {
            $pdo->prepare("INSERT OR REPLACE INTO soldier_specialties(soldier_id,specialty,trained_at) VALUES(?,'doctor',?)")->execute([$id, $now]);
            game_log_event($pdo, $now, 'home', $t['name'] . ' orvos lett. A Kórházban adhatsz neki beosztást.');
            continue;
        }
        if ($t['kind'] === 'groom') {
            $pdo->prepare("INSERT OR REPLACE INTO soldier_specialties(soldier_id,specialty,trained_at) VALUES(?,'stable_hand',?)")->execute([$id, $now]);
            // Ha van üres hely az istállóban, rögtön munkába áll. A seregben közben ugyanúgy szolgál.
            $post = $pdo->prepare("UPDATE garrison_posts SET soldier_id=? WHERE post_key=(SELECT post_key FROM garrison_posts WHERE role='stable_hand' AND unlocked=1 AND soldier_id IS NULL ORDER BY post_key LIMIT 1)");
            $post->execute([$id]);
            game_log_event($pdo, $now, 'home', $t['name'] . ' lovász lett' . ($post->rowCount() ? ', és átvette a lovak gondozását' : '. Az Istállóban adhatsz neki beosztást') . '. A seregben továbbra is szolgál.');
            continue;
        }
        game_make_leader($pdo, $id);
        game_log_event($pdo, $now, 'home', $t['name'] . ' alakulatvezető lett: minden attribútuma +2, és az alakulata mostantól +' . GAME_LEADER_XP . '% tapasztalatot kap.');
    }
}

// ---------------------------------------------------------------- Istálló

/** Ennyi lovat tudnak ellátni az istállóban: lovász nélkül kettőt, minden lovász öttel többet. */
function game_horse_care(PDO $pdo): int
{
    return GAME_GROOMS['free'] + GAME_GROOMS['each'] * (int) $pdo->query("SELECT COUNT(*) FROM garrison_posts WHERE role='stable_hand' AND unlocked=1 AND soldier_id IS NOT NULL")->fetchColumn();
}

/** @return array<int,array<string,mixed>> az itthon lévő, gazdátlan lovak, a leggyengébb elöl */
function game_free_horses(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM horses WHERE soldier_id IS NULL AND id NOT IN (' . GAME_BUSY_HORSES . ') ORDER BY condition,id')->fetchAll(PDO::FETCH_ASSOC);
}

function game_horse_name(PDO $pdo): string
{
    $names = ['Szellő', 'Bajnok', 'Csillag', 'Villám', 'Parázs', 'Holló', 'Sólyom', 'Deres', 'Ráró', 'Táltos', 'Pejkó', 'Szikra', 'Zivatar', 'Bíbor', 'Hajnal'];
    shuffle($names);
    $used = $pdo->query('SELECT name FROM horses')->fetchAll(PDO::FETCH_COLUMN);
    for ($i = 1; ; $i++) foreach ($names as $name) {
        $full = $name . ($i > 1 ? ' ' . $i : '');
        if (!in_array($full, $used, true)) return $full;
    }
}

// ---------------------------------------------------------------- Róma küldetései

/** A számláló, amelyhez a küldetés haladása mérhető. */
function game_quest_counter(PDO $pdo, string $kind): int
{
    return match ($kind) {
        'campaign' => game_state_int($pdo, 'stat_campaigns'),
        'explore' => (int) $pdo->query('SELECT COUNT(*) FROM map_hexes WHERE discovered=1')->fetchColumn(),
        'trip' => game_state_int($pdo, 'stat_trips'),
        'long' => game_state_int($pdo, 'stat_long'),
        'hunt' => game_state_int($pdo, 'stat_kills'),
        'wood' => game_state_int($pdo, 'stat_wood'),
        'drill' => (int) $pdo->query('SELECT COUNT(*) FROM training_log')->fetchColumn(),
        default => 0,
    };
}

/** Hetente egyszer minden teljesített küldetés helyére új érkezik. */
function game_offer_quests(PDO $pdo, int $day): array
{
    $new = [];
    $next = game_state_int($pdo, 'next_quest_day', $day + GAME_QUEST_WEEK);
    $week = $day >= $next;
    game_set_state($pdo, 'next_quest_day', (string) ($week ? $day + GAME_QUEST_WEEK : $next));
    foreach (GAME_QUESTS as $kind => $rule) {
        $q = $pdo->prepare('SELECT status,claimed_day FROM quests WHERE kind=? ORDER BY id DESC LIMIT 1');
        $q->execute([$kind]);
        $last = $q->fetch(PDO::FETCH_ASSOC);
        if ($last && ($last['status'] !== 'claimed' || !$week)) continue;
        $goal = random_int(...$rule['goal']);
        $pdo->prepare("INSERT INTO quests(kind,goal,reward,status,offered_day) VALUES(?,?,?,'offered',?)")->execute([$kind, $goal, $goal * $rule['gold'], $day]);
        $new[] = $rule['title'];
    }
    return $new;
}

function game_quest_progress(PDO $pdo, array $quest): int
{
    if ($quest['status'] !== 'accepted') return 0;
    $value = $quest['kind'] === 'horses' ? count(game_free_horses($pdo)) : game_quest_counter($pdo, $quest['kind']) - (int) $quest['start_value'];
    return max(0, min((int) $quest['goal'], $value));
}

/** @return list<array<string,mixed>> fajtánként a legutóbbi küldetés, a felületnek */
function game_quests(PDO $pdo): array
{
    $list = [];
    $order = array_flip(array_keys(GAME_QUESTS));
    $open = game_unlocked($pdo);
    foreach ($pdo->query('SELECT * FROM quests WHERE id IN (SELECT MAX(id) FROM quests GROUP BY kind) ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $q) {
        $rule = GAME_QUESTS[$q['kind']] ?? null;
        if (!$rule) continue;
        $progress = game_quest_progress($pdo, $q);
        $list[] = $q + ['title' => $rule['title'], 'text' => $rule['text'], 'unit' => $rule['unit'], 'xp' => $rule['xp'], 'fame' => GAME_FAME[$rule['fame']] + game_bonus($pdo, 'fame'), 'levels' => game_quest_offers($pdo, $q['kind'], (int) $q['reward']), 'lock' => isset($rule['lock']) && !in_array($rule['lock'], $open, true) ? $rule['lock'] : null, 'progress' => $progress, 'done' => $q['status'] === 'accepted' && $progress >= (int) $q['goal'], 'next_day' => $q['claimed_day'] === null ? null : game_state_int($pdo, 'next_quest_day')];
    }
    // Elöl a folyamatban lévők, aztán az újak, végül a zártak és a kifizetettek.
    $rank = static fn (array $q): int => $q['done'] ? 0 : ($q['status'] === 'accepted' ? 1 : ($q['status'] === 'claimed' ? 4 : ($q['lock'] ? 3 : 2)));
    usort($list, static fn (array $a, array $b): int => $rank($a) <=> $rank($b) ?: $order[$a['kind']] <=> $order[$b['kind']]);
    return $list;
}

// ---------------------------------------------------------------- v11 -> v12

/** Az új táblák és épületek; új játéknál és frissítésnél is ez fut le. */
function player_game_v12_schema(PDO $pdo): void
{
    $pdo->exec("ALTER TABLE npc_garrisons ADD COLUMN kind TEXT NOT NULL DEFAULT 'fort'");
    $pdo->exec("ALTER TABLE npc_garrisons ADD COLUMN modern_name TEXT NOT NULL DEFAULT ''");
    $pdo->exec('CREATE TABLE wounds(soldier_id INTEGER PRIMARY KEY,serious INTEGER NOT NULL CHECK(serious IN (0,1)),points INTEGER NOT NULL CHECK(points>0),wounded_at TEXT NOT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)');
    $pdo->exec("CREATE TABLE trainings(soldier_id INTEGER PRIMARY KEY,kind TEXT NOT NULL CHECK(kind IN ('leader','doctor')),started_at TEXT NOT NULL,finish_day INTEGER NOT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)");
    $pdo->exec("CREATE TABLE quests(id INTEGER PRIMARY KEY AUTOINCREMENT,kind TEXT NOT NULL,goal INTEGER NOT NULL CHECK(goal>0),reward INTEGER NOT NULL CHECK(reward>=0),status TEXT NOT NULL CHECK(status IN ('offered','accepted','claimed')),start_value INTEGER NOT NULL DEFAULT 0,offered_day INTEGER NOT NULL,claimed_day INTEGER NULL)");
    // A foglalások listája kibővül a kórházzal, a kiképzéssel és a beosztással.
    $pdo->exec("CREATE TABLE soldier_missions_new(soldier_id INTEGER PRIMARY KEY,mission_type TEXT NOT NULL CHECK(mission_type IN ('campaign','map_expedition','forest_journey','recruit_training','hospital','training','post')),mission_ref TEXT NOT NULL,status TEXT NOT NULL CHECK(status IN ('outbound','at_destination','returning','training','healing','working')),origin_squad INTEGER NOT NULL,started_at TEXT NOT NULL,available_at TEXT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE,FOREIGN KEY(origin_squad) REFERENCES squad_names(squad))");
    $pdo->exec('INSERT INTO soldier_missions_new SELECT soldier_id,mission_type,mission_ref,status,origin_squad,started_at,available_at FROM soldier_missions');
    $pdo->exec('DROP TABLE soldier_missions');
    $pdo->exec('ALTER TABLE soldier_missions_new RENAME TO soldier_missions');
    $pdo->exec('CREATE INDEX idx_soldier_missions_ref ON soldier_missions(mission_type,mission_ref)');
}

/** Az új tartalom: istálló, építhető kórház, városok, küldetések. */
function player_game_v12_content(PDO $pdo): void
{
    $horses = (int) $pdo->query('SELECT COUNT(*) FROM horses')->fetchColumn();
    $pdo->prepare("INSERT OR IGNORE INTO game_buildings(building_key,name,level,base_capacity,capacity_per_level,unlocked) VALUES('stable','Istálló',1,?,2,1)")->execute([max(3, $horses)]);
    $pdo->exec("UPDATE game_buildings SET name='Kórház',unlocked=1,base_capacity=6,capacity_per_level=4 WHERE building_key='hospital'");
    player_game_place_settlements($pdo);
    game_offer_quests($pdo, game_state_int($pdo, 'day_counter'));
}

function player_game_migrate_v11_to_v12(PDO $pdo): void
{
    player_game_v12_schema($pdo);
    // Egyetlen helyőrség marad: a 0-s alakulat. A külön „Helyőrség” nevű szakasz katonái ide kerülnek.
    $double = $pdo->query("SELECT squad FROM squad_names WHERE squad>0 AND name='Helyőrség' ORDER BY squad LIMIT 1")->fetchColumn();
    if ($double !== false) {
        $n = (int) $double;
        $busy = $pdo->prepare('SELECT 1 FROM soldiers s JOIN soldier_missions m ON m.soldier_id=s.id WHERE s.squad IN (0,?) UNION SELECT 1 FROM campaign_assignments WHERE squad=?');
        $busy->execute([$n, $n]);
        if ($busy->fetchColumn()) {
            // Úton lévő szakaszt nem vonunk össze, csak új nevet kap.
            $pdo->prepare('UPDATE squad_names SET name=? WHERE squad=?')->execute([$n . '. szakasz', $n]);
        } else {
            foreach (['soldiers' => 'squad', 'map_expeditions' => 'squad', 'journey' => 'squad', 'map_expedition_soldiers' => 'origin_squad'] as $table => $column) $pdo->prepare("UPDATE $table SET $column=0 WHERE $column=?")->execute([$n]);
            $pdo->prepare('DELETE FROM squad_leaders WHERE squad=?')->execute([$n]);
            $pdo->prepare('DELETE FROM squad_names WHERE squad=?')->execute([$n]);
        }
    }
    $pdo->exec("UPDATE squad_names SET name='Helyőrség' WHERE squad=0 AND name='Helyőrségi állomány'");
    player_game_v12_content($pdo);
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([12]);
}
