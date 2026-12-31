<?php
declare(strict_types=1);

// ================================================================
// ÉVSZAKOK ÉS KATONASORSOK
// A számok itt állíthatók; a böngésző a game_rules_for_client() útján kapja meg őket.
// ================================================================

/** need: ennyiszeres az ellátmányigény zsoldnapon. hours, yield: földmunka ideje és termése fejenként. */
const GAME_SEASONS = [
    'winter' => ['name' => 'Tél', 'need' => 1.5, 'hours' => 48, 'yield' => 1, 'text' => 'Hidegben többet esznek a katonák, a tüzekhez hetente rőzse kell, a földmunka pedig kétszer annyi ideig tart.'],
    'spring' => ['name' => 'Tavasz', 'need' => 1.0, 'hours' => 24, 'yield' => 1, 'text' => 'Zsendül a vetés. A föld átlagosan terem.'],
    'summer' => ['name' => 'Nyár', 'need' => 1.0, 'hours' => 24, 'yield' => 2, 'text' => 'Aratás: a földek kétszeres termést adnak. Itt az ideje készletezni.'],
    'autumn' => ['name' => 'Ősz', 'need' => 1.0, 'hours' => 24, 'yield' => 2, 'text' => 'Betakarítás: a földek még kétszeres termést adnak. Töltsétek fel a raktárt ellátmánnyal és rőzsével a télre.'],
];

/** Ebben a korban a katona leszerel, és földet kap. Minden zsoldnap egy év. */
const GAME_RETIRE_AGE = 55;
const GAME_RECRUIT_AGE = [20, 22];
/** Ennyi letelepedett veterán küld hetente egy láda ellátmányt. */
const GAME_VETERANS_PER_CRATE = 4;

/** Jellemvonások. A hatásukat a csata, a munka és az XP-számítás használja. */
const GAME_TRAITS = [
    'brave' => ['Bátor', '+10% támadás'], 'tough' => ['Szívós', '+8 életerő'], 'sharp' => ['Sasszemű', '+6% esély kritikus találatra'], 'swift' => ['Fürge', '+3 gyorsaság a harcban'],
    'loyal' => ['Hűséges', 'feleannyi morált veszít'], 'farmer' => ['Földműves', 'a földeken +1 láda'], 'woodsman' => ['Erdőjáró', 'favágáskor +1 farönk'], 'learner' => ['Tanulékony', '+20% tapasztalat'],
];
/** Kitüntetések: név, miért jár. Mindegyik +3% támadás és egyszeri +10 morál. */
const GAME_MEDALS = [
    'armilla' => ['Armilla (karperec)', '5 legyőzött ellenfél'], 'torques' => ['Torques (nyakperec)', '15 legyőzött ellenfél'], 'phalera' => ['Phalera (mellkorong)', '10 megnyert csata'],
    'civica' => ['Corona civica (tölgykoszorú)', 'megmentette egy bajtársa életét'], 'vallaris' => ['Corona vallaris (sánckorona)', 'a legtöbbet tette a helyőrség védelméért'],
];
const GAME_MEDAL_ATTACK = 0.03;
const GAME_MEDAL_MORALE = 10;
/** Aki a bajtársa mellett harcol, ennyivel jobban támad. */
const GAME_FRIEND_ATTACK = 0.06;
const GAME_FRIEND_CHANCE = 25;
/** Maradandó sebek: név, attribútum, veszteség. Súlyos sebesülésnél ekkora eséllyel, katonánként legfeljebb egyszer. */
const GAME_SCAR_CHANCE = 15;
const GAME_SCARS = ['leg' => ['Sánta láb', 'dexterity', 2], 'arm' => ['Merev kar', 'strength', 2], 'rib' => ['Rosszul forrt borda', 'constitution', 2]];

// ---------------------------------------------------------------- Évszakok

function game_season(int $day): string
{
    return ['winter', 'winter', 'spring', 'spring', 'spring', 'summer', 'summer', 'summer', 'autumn', 'autumn', 'autumn', 'winter'][(int) game_date($day)->format('n') - 1];
}

/** Az aktuális évszak, és hogy mikor mi követi. */
function game_season_info(int $day): array
{
    $key = game_season($day);
    for ($n = 1; game_season($day + $n) === $key; $n++);
    $next = game_season($day + $n);
    return ['key' => $key, 'next' => GAME_SEASONS[$next]['name'], 'next_need' => GAME_SEASONS[$next]['need'], 'next_in' => $n] + GAME_SEASONS[$key];
}

function game_supply_need(int $soldiers, ?int $day = null): int
{
    return (int) ceil($soldiers * ($day === null ? 1 : GAME_SEASONS[game_season($day)]['need']) / GAME_SOLDIERS_PER_SUPPLY);
}

/** A következő zsoldnap ellátmánya; a horreum (a raktár 2. szintje) egy ládát megtakarít. */
function game_payday_need(PDO $pdo): int
{
    $need = game_supply_need((int) $pdo->query('SELECT COUNT(*) FROM soldiers')->fetchColumn(), game_state_int($pdo, 'next_payday_day'));
    return max(1, $need - (int) (game_building_level($pdo, 'warehouse') >= 2) - game_bonus($pdo, 'food'));
}

/** Télen zsoldnaponként ennyi katonára kell egy köteg rőzse a tüzekhez; ha semennyi sincs, ennyi morál vész el. */
const GAME_WINTER_FIRE = ['each' => 3, 'morale' => 6];

/** A következő zsoldnapon elégetett rőzse; télen kívül semmi. */
function game_fire_need(PDO $pdo): int
{
    if (game_season(game_state_int($pdo, 'next_payday_day')) !== 'winter') return 0;
    return (int) ceil((int) $pdo->query('SELECT COUNT(*) FROM soldiers')->fetchColumn() / GAME_WINTER_FIRE['each'] / (game_building_level($pdo, 'warehouse') >= 4 ? 2 : 1));
}

/** A téli hét tüzei: a rőzse elfogy, a hiánya morálba kerül. */
function game_winter_fire(PDO $pdo, string $now): void
{
    if (!$need = game_fire_need($pdo)) return;
    $burned = min($need, (int) $pdo->query("SELECT qty FROM items WHERE slug='brushwood'")->fetchColumn());
    $pdo->prepare("UPDATE items SET qty=qty-? WHERE slug='brushwood'")->execute([$burned]);
    if ($burned === $need) {
        game_log_event($pdo, $now, 'home', 'Téli tüzek: −' . $burned . ' rőzse. A sátrakban meleg volt a héten.');
        return;
    }
    $loss = max(1, (int) round(GAME_WINTER_FIRE['morale'] * ($need - $burned) / $need));
    game_change_morale($pdo, array_map('intval', $pdo->query('SELECT id FROM soldiers')->fetchAll(PDO::FETCH_COLUMN)), -$loss);
    game_log_event($pdo, $now, 'warning', 'Fáznak a katonák: a téli tüzekhez ' . $need . ' rőzse kellett volna, de csak ' . $burned . ' volt. −' . $loss . ' morál.');
}

// ---------------------------------------------------------------- Kitüntetés, bajtársak, sebek

function game_give_medal(PDO $pdo, int $id, string $medal, string $now): bool
{
    $q = $pdo->prepare('SELECT name,medals FROM soldiers WHERE id=?');
    $q->execute([$id]);
    $s = $q->fetch(PDO::FETCH_ASSOC);
    $have = array_filter(explode(',', (string) ($s['medals'] ?? '')));
    if (!$s || in_array($medal, $have, true)) return false;
    $pdo->prepare('UPDATE soldiers SET medals=? WHERE id=?')->execute([implode(',', [...$have, $medal]), $id]);
    game_change_morale($pdo, [$id], GAME_MEDAL_MORALE);
    game_log_event($pdo, $now, 'pay', $s['name'] . ' kitüntetést kapott: ' . GAME_MEDALS[$medal][0] . '. ' . ucfirst(GAME_MEDALS[$medal][1]) . '.');
    return true;
}

/** @return list<string> a katonák közül kik között szövődött új barátság */
function game_make_friends(PDO $pdo, array $ids, string $now): void
{
    if (count($ids) < 2 || random_int(1, 100) > GAME_FRIEND_CHANCE) return;
    $free = $pdo->query('SELECT id,name FROM soldiers WHERE friend_id IS NULL AND id IN (' . implode(',', array_map('intval', $ids)) . ')')->fetchAll(PDO::FETCH_ASSOC);
    if (count($free) < 2) return;
    shuffle($free);
    [$a, $b] = $free;
    $set = $pdo->prepare('UPDATE soldiers SET friend_id=? WHERE id=?');
    $set->execute([$b['id'], $a['id']]);
    $set->execute([$a['id'], $b['id']]);
    game_log_event($pdo, $now, 'home', $a['name'] . ' és ' . $b['name'] . ' bajtársak lettek. Egymás mellett harcolva jobban küzdenek.');
}

/**
 * Csata után: legyőzött ellenfelek és győzelmek számolása, kitüntetések, barátság.
 * @param array<int,int> $kills katona => legyőzött ellenfél  @param string[] $saved a társaik által megmentettek neve
 */
function game_after_battle(PDO $pdo, array $kills, bool $win, array $saved, string $now): void
{
    $count = $pdo->prepare('UPDATE soldiers SET kills=kills+?,wins=wins+? WHERE id=?');
    foreach ($kills as $id => $n) $count->execute([$n, (int) $win, $id]);
    if (!$kills) return;
    $in = implode(',', array_map('intval', array_keys($kills)));
    foreach ($pdo->query("SELECT id,kills,wins FROM soldiers WHERE id IN ($in)")->fetchAll(PDO::FETCH_ASSOC) as $s) {
        if ((int) $s['kills'] >= 5) game_give_medal($pdo, (int) $s['id'], 'armilla', $now);
        if ((int) $s['kills'] >= 15) game_give_medal($pdo, (int) $s['id'], 'torques', $now);
        if ((int) $s['wins'] >= 10) game_give_medal($pdo, (int) $s['id'], 'phalera', $now);
    }
    // A tölgykoszorú ritka: azé, aki a legtöbbet harcolt, amikor egy társát ki kellett menteni.
    $standing = $pdo->query("SELECT id FROM soldiers WHERE id IN ($in) AND id NOT IN (SELECT soldier_id FROM wounds)")->fetchAll(PDO::FETCH_COLUMN);
    $heroes = array_intersect_key($kills, array_flip(array_map('intval', $standing)));
    arsort($heroes);
    if ($saved && $heroes && random_int(1, 100) <= 12) game_give_medal($pdo, (int) array_key_first($heroes), 'civica', $now);
    if ($win) {
        game_make_friends($pdo, array_keys($kills), $now);
        game_weapon_wins($pdo, array_keys($kills), $now);
    }
}

/** Súlyos sebesülés után néha maradandó nyom marad. */
function game_maybe_scar(PDO $pdo, int $id, string $now): void
{
    if (random_int(1, 100) > GAME_SCAR_CHANCE / (game_building_level($pdo, 'hospital') >= GAME_HOSPITAL_TOOLS ? 2 : 1)) return;
    $key = array_rand(GAME_SCARS);
    [$name, $stat, $loss] = GAME_SCARS[$key];
    $q = $pdo->prepare("UPDATE soldiers SET scar=?,$stat=MAX(1,$stat-?) WHERE id=? AND scar=''");
    $q->execute([$key, $loss, $id]);
    if ($q->rowCount() !== 1) return;
    $who = $pdo->query('SELECT name FROM soldiers WHERE id=' . $id)->fetchColumn();
    game_log_event($pdo, $now, 'warning', $who . ' súlyos sebe maradandó nyomot hagy: ' . mb_strtolower($name) . ' (' . GAME_STAT_NAMES[$stat] . ' −' . $loss . ').');
}

// ---------------------------------------------------------------- Leszerelés

/** Aki betöltötte az 55-öt és éppen itthon van, leszerel. A felszerelése a raktárba, a lova az istállóba kerül. */
function game_retire_veterans(PDO $pdo, int $day, string $now): void
{
    $list = $pdo->query('SELECT s.*,m.mission_type busy,m.mission_ref FROM soldiers s LEFT JOIN soldier_missions m ON m.soldier_id=s.id WHERE s.age>=' . GAME_RETIRE_AGE . " AND (m.mission_type IS NULL OR m.mission_type='post') ORDER BY s.id")->fetchAll(PDO::FETCH_ASSOC);
    $mounts = game_mounts($pdo);
    foreach ($list as $s) {
        $id = (int) $s['id'];
        $horse = $mounts[$id] ?? null;
        $legacy = game_weapon_release($pdo, $id, $s['name']);
        $pdo->prepare('UPDATE horses SET soldier_id=NULL WHERE soldier_id=?')->execute([$id]);
        $pdo->prepare('UPDATE garrison_posts SET soldier_id=NULL WHERE soldier_id=?')->execute([$id]);
        if ($s['busy'] === 'post') game_release_mission($pdo, 'post', (string) $s['mission_ref']);
        $pdo->prepare('UPDATE items SET qty=qty+(SELECT SUM(g.qty) FROM soldier_gear g WHERE g.item_id=items.id AND g.soldier_id=?) WHERE id IN (SELECT item_id FROM soldier_gear WHERE soldier_id=?)')->execute([$id, $id]);
        foreach (['soldier_gear', 'squad_leaders', 'map_expedition_soldiers', 'soldier_specialties', 'leader_styles', 'officer_skills'] as $table) $pdo->prepare("DELETE FROM $table WHERE soldier_id=?")->execute([$id]);
        $pdo->prepare('DELETE FROM work_progress WHERE job LIKE ? OR job LIKE ? OR job LIKE ?')->execute(['drill:' . $id . ':%', 'forge:' . $id . ':%', 'training:%:' . $id]);
        $pdo->prepare('UPDATE soldiers SET friend_id=NULL WHERE friend_id=?')->execute([$id]);
        $pdo->prepare('INSERT INTO veterans(name,class,level,kills,wins,medals,day) VALUES(?,?,?,?,?,?,?)')->execute([$s['name'], game_unit_label($s['class'], $horse !== null), $s['level'], $s['kills'], $s['wins'], $s['medals'], $day]);
        $pdo->prepare('DELETE FROM soldiers WHERE id=?')->execute([$id]);
        game_add_prestige($pdo, 'veteran');
        game_log_event($pdo, $now, 'quest', $s['name'] . ' ' . GAME_RETIRE_AGE . ' éves lett, és letelt a szolgálata. Földet és római polgárjogot kapott. A helyére új katonát kell képezni.' . ($horse ? ' Lova, ' . $horse['name'] . ', új gazdára vár az istállóban.' : ''));
        game_mail($pdo, $now, 'story', $s['name'] . ' leszerelt', $s['name'] . ' letöltötte a szolgálatát. Földet és római polgárjogot kapott, a felszerelése visszakerült a raktárba. Helyére új katonát kell képezni.' . $legacy, $legacy ? 'barracks' : 'training');
    }
}

// ---------------------------------------------------------------- v14 -> v15

function player_game_life_schema(PDO $pdo): void
{
    foreach (["trait TEXT NOT NULL DEFAULT ''", 'friend_id INTEGER NULL', "medals TEXT NOT NULL DEFAULT ''", "scar TEXT NOT NULL DEFAULT ''", 'kills INTEGER NOT NULL DEFAULT 0', 'wins INTEGER NOT NULL DEFAULT 0'] as $column) $pdo->exec('ALTER TABLE soldiers ADD COLUMN ' . $column);
    $pdo->exec('ALTER TABLE work_crews ADD COLUMN yield INTEGER NOT NULL DEFAULT 1');
    $pdo->exec("CREATE TABLE veterans(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,class TEXT NOT NULL,level INTEGER NOT NULL,kills INTEGER NOT NULL,wins INTEGER NOT NULL,medals TEXT NOT NULL,day INTEGER NOT NULL)");
}

function player_game_life_content(PDO $pdo): void
{
    $day = game_state_int($pdo, 'day_counter');
    // Egy régi hiba miatt egyes mentésekben a katonák túl gyorsan öregedtek. Ők 20–30 évesen kezdtek, azóta zsoldnaponként egy év telt el.
    $years = intdiv($day, 7);
    $fix = $pdo->prepare('UPDATE soldiers SET age=? WHERE id=?');
    foreach ($pdo->query('SELECT id FROM soldiers WHERE age>' . (30 + $years))->fetchAll(PDO::FETCH_COLUMN) as $id) $fix->execute([min(GAME_RETIRE_AGE - 5, random_int(20, 30) + $years), $id]);
    $trait = $pdo->prepare("UPDATE soldiers SET trait=? WHERE id=? AND trait=''");
    foreach ($pdo->query('SELECT id FROM soldiers')->fetchAll(PDO::FETCH_COLUMN) as $id) $trait->execute([array_rand(GAME_TRAITS), $id]);
    // Az első, évszakhoz igazított zsoldnapra mindenkinek jusson elég.
    $need = game_supply_need((int) $pdo->query('SELECT COUNT(*) FROM soldiers')->fetchColumn(), game_state_int($pdo, 'next_payday_day', $day + 7));
    $pdo->prepare("UPDATE items SET qty=MAX(qty,?) WHERE slug='supplies'")->execute([$need]);
}
