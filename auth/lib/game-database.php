<?php
declare(strict_types=1);

require_once __DIR__ . '/game-items.php';
require_once __DIR__ . '/game-rules.php';
require_once __DIR__ . '/game-missions.php';
require_once __DIR__ . '/game-economy.php';
require_once __DIR__ . '/game-gallia.php';
require_once __DIR__ . '/game-places.php';
require_once __DIR__ . '/game-garrison.php';
require_once __DIR__ . '/game-battle.php';
require_once __DIR__ . '/game-combat.php';
require_once __DIR__ . '/game-styles.php';
require_once __DIR__ . '/game-training.php';
require_once __DIR__ . '/game-camp.php';
require_once __DIR__ . '/game-duties.php';
require_once __DIR__ . '/game-legacy.php';
require_once __DIR__ . '/game-supply.php';
require_once __DIR__ . '/game-rumors.php';
require_once __DIR__ . '/game-news.php';
require_once __DIR__ . '/game-steps.php';
require_once __DIR__ . '/game-life.php';
require_once __DIR__ . '/game-trade.php';
require_once __DIR__ . '/game-barbarians.php';
require_once __DIR__ . '/game-raids.php';
require_once __DIR__ . '/game-allies.php';
require_once __DIR__ . '/game-career.php';
require_once __DIR__ . '/game-lifepath.php';
require_once __DIR__ . '/game-journey.php';
require_once __DIR__ . '/game-unlocks.php';
require_once __DIR__ . '/game-routes.php';
require_once __DIR__ . '/game-units.php';
require_once __DIR__ . '/game-relics.php';
require_once __DIR__ . '/game-offers.php';
require_once __DIR__ . '/game-forge.php';
require_once __DIR__ . '/game-plans.php';
require_once __DIR__ . '/game-mountain.php';
require_once __DIR__ . '/game-talents.php';
require_once __DIR__ . '/game-research.php';
require_once __DIR__ . '/game-mail.php';
require_once __DIR__ . '/game-joint.php';
require_once __DIR__ . '/game-quests.php';
require_once __DIR__ . '/game-army.php';
require_once __DIR__ . '/game-realm.php';

const PLAYER_GAME_SCHEMA_VERSION = 28;

function player_game_directory(): string
{
    return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'player_games';
}

function player_game_path(string $gameKey): string
{
    if (!preg_match('/^[a-f0-9]{32}$/D', $gameKey)) {
        throw new InvalidArgumentException('Érvénytelen játékadatbázis-azonosító.');
    }
    return player_game_directory() . DIRECTORY_SEPARATOR . $gameKey . '.sqlite';
}

/** Csak sémát hoz létre; kezdőadatot a player_game_seed() ír külön lépésben. */
function player_game_initialize_schema(PDO $pdo): void
{
    $schema = [
        "CREATE TABLE game_schema_migrations(version INTEGER PRIMARY KEY, applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE soldiers(id INTEGER PRIMARY KEY AUTOINCREMENT,squad INTEGER NOT NULL,name TEXT NOT NULL,class TEXT NOT NULL,strength INTEGER DEFAULT 1,defense INTEGER DEFAULT 1,endurance INTEGER DEFAULT 1,speed INTEGER DEFAULT 1,discipline INTEGER DEFAULT 1,experience INTEGER DEFAULT 0,weapon_id INTEGER NULL,armor_id INTEGER NULL,boots_id INTEGER NULL,age INTEGER NOT NULL DEFAULT 20,level INTEGER NOT NULL DEFAULT 1,dexterity INTEGER NOT NULL DEFAULT 5,constitution INTEGER NOT NULL DEFAULT 5,intelligence INTEGER NOT NULL DEFAULT 5,unspent_points INTEGER NOT NULL DEFAULT 0,combat_role TEXT NOT NULL DEFAULT 'melee',leader INTEGER NOT NULL DEFAULT 0,morale INTEGER NOT NULL DEFAULT 50 CHECK(morale BETWEEN 0 AND 100))",
        "CREATE UNIQUE INDEX idx_soldiers_unique_name ON soldiers(name COLLATE NOCASE)",
        "CREATE TABLE items(id INTEGER PRIMARY KEY AUTOINCREMENT,slug TEXT UNIQUE NOT NULL,name TEXT NOT NULL,category TEXT NOT NULL,image TEXT,qty INTEGER DEFAULT 0,attack INTEGER DEFAULT 0,defense INTEGER DEFAULT 0,durability INTEGER DEFAULT 100,max_durability INTEGER DEFAULT 100)",
        "CREATE TABLE horses(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,condition INTEGER DEFAULT 100)",
        "CREATE TABLE game_state(k TEXT PRIMARY KEY,v TEXT NOT NULL)",
        "CREATE TABLE game_buildings(building_key TEXT PRIMARY KEY,name TEXT NOT NULL,level INTEGER NOT NULL CHECK(level>=0),base_capacity INTEGER NOT NULL CHECK(base_capacity>=0),capacity_per_level INTEGER NOT NULL CHECK(capacity_per_level>=0),unlocked INTEGER NOT NULL DEFAULT 1 CHECK(unlocked IN (0,1)))",
        "CREATE TABLE soldier_specialties(soldier_id INTEGER PRIMARY KEY,specialty TEXT NOT NULL CHECK(specialty IN ('guard','doctor','stable_hand')),trained_at TEXT NOT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)",
        "CREATE TABLE specialist_training(soldier_id INTEGER PRIMARY KEY,specialty TEXT NOT NULL CHECK(specialty IN ('guard','doctor','stable_hand')),started_at TEXT NOT NULL,finish_day INTEGER NOT NULL,status TEXT NOT NULL DEFAULT 'training' CHECK(status IN ('training','completed')),FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)",
        "CREATE TABLE garrison_posts(post_key TEXT PRIMARY KEY,role TEXT NOT NULL CHECK(role IN ('guard','doctor','stable_hand')),label TEXT NOT NULL,unlocked INTEGER NOT NULL DEFAULT 1 CHECK(unlocked IN (0,1)),soldier_id INTEGER UNIQUE NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE SET NULL)",
        "CREATE TABLE journey(id INTEGER PRIMARY KEY CHECK(id=1),step INTEGER NOT NULL DEFAULT 0,status TEXT NOT NULL DEFAULT 'not_started',squad INTEGER NOT NULL DEFAULT 1,horse_id INTEGER NULL)",
        "CREATE TABLE squad_names(squad INTEGER PRIMARY KEY,name TEXT NOT NULL)",
        "CREATE TABLE developer_items(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,group_name TEXT NOT NULL,primary_code TEXT NOT NULL,secondary_code TEXT DEFAULT '',strength INTEGER DEFAULT 0,defense INTEGER DEFAULT 0,speed INTEGER DEFAULT 0,durability INTEGER DEFAULT 100,description TEXT DEFAULT '')",
        "CREATE TABLE commander(id INTEGER PRIMARY KEY CHECK(id=1),name TEXT NOT NULL,age INTEGER NOT NULL,strength INTEGER DEFAULT 5,defense INTEGER DEFAULT 5,endurance INTEGER DEFAULT 5,speed INTEGER DEFAULT 5,discipline INTEGER DEFAULT 5,leadership INTEGER DEFAULT 5,level INTEGER DEFAULT 1,dexterity INTEGER NOT NULL DEFAULT 10,agility INTEGER NOT NULL DEFAULT 10,constitution INTEGER NOT NULL DEFAULT 10,charisma INTEGER NOT NULL DEFAULT 10,intelligence INTEGER NOT NULL DEFAULT 10,experience INTEGER NOT NULL DEFAULT 0,unspent_points INTEGER NOT NULL DEFAULT 0)",
        "CREATE TABLE commander_relics(id INTEGER PRIMARY KEY AUTOINCREMENT,slot INTEGER UNIQUE NOT NULL,relic_name TEXT NOT NULL,description TEXT DEFAULT '',strength INTEGER DEFAULT 0,defense INTEGER DEFAULT 0)",
        "CREATE TABLE commander_gear(item_id INTEGER PRIMARY KEY,qty INTEGER NOT NULL CHECK(qty>0),FOREIGN KEY(item_id) REFERENCES items(id) ON DELETE CASCADE)",
        "CREATE TABLE commander_equipment(slot TEXT PRIMARY KEY CHECK(slot IN ('head','main_hand','off_hand','body','feet','ring','accessory')),item_id INTEGER NOT NULL,FOREIGN KEY(item_id) REFERENCES items(id))",
        "CREATE TABLE map_hexes(q INTEGER NOT NULL,r INTEGER NOT NULL,terrain TEXT NOT NULL CHECK(terrain IN ('plains','forest','mountain','garrison')),discovered INTEGER NOT NULL DEFAULT 0 CHECK(discovered IN (0,1)),is_home INTEGER NOT NULL DEFAULT 0 CHECK(is_home IN (0,1)),npc_name TEXT NOT NULL DEFAULT '',place_name TEXT NOT NULL DEFAULT '',PRIMARY KEY(q,r))",
        "CREATE TABLE map_expeditions(q INTEGER NOT NULL,r INTEGER NOT NULL,squad INTEGER NOT NULL,started_at TEXT NOT NULL,arrival_at TEXT NOT NULL,return_started_at TEXT NULL,return_at TEXT NULL,status TEXT NOT NULL DEFAULT 'outbound' CHECK(status IN ('outbound','returning','completed')),PRIMARY KEY(q,r),FOREIGN KEY(q,r) REFERENCES map_hexes(q,r),FOREIGN KEY(squad) REFERENCES squad_names(squad))",
        "CREATE UNIQUE INDEX idx_map_expedition_active_squad ON map_expeditions(squad) WHERE status IN ('outbound','returning')",
        "CREATE TABLE map_expedition_soldiers(q INTEGER NOT NULL,r INTEGER NOT NULL,soldier_id INTEGER NOT NULL,origin_squad INTEGER NOT NULL,PRIMARY KEY(q,r,soldier_id),FOREIGN KEY(q,r) REFERENCES map_expeditions(q,r) ON DELETE CASCADE,FOREIGN KEY(soldier_id) REFERENCES soldiers(id),FOREIGN KEY(origin_squad) REFERENCES squad_names(squad))",
        "CREATE TABLE soldier_missions(soldier_id INTEGER PRIMARY KEY,mission_type TEXT NOT NULL CHECK(mission_type IN ('campaign','map_expedition','forest_journey','recruit_training')),mission_ref TEXT NOT NULL,status TEXT NOT NULL CHECK(status IN ('outbound','at_destination','returning','training')),origin_squad INTEGER NOT NULL,started_at TEXT NOT NULL,available_at TEXT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE,FOREIGN KEY(origin_squad) REFERENCES squad_names(squad))",
        "CREATE INDEX idx_soldier_missions_ref ON soldier_missions(mission_type,mission_ref)",
        "CREATE TABLE simulation_requests(day INTEGER PRIMARY KEY,request_id TEXT NOT NULL UNIQUE,processed_at TEXT NOT NULL)",
        "CREATE TABLE npc_garrisons(q INTEGER NOT NULL,r INTEGER NOT NULL,name TEXT NOT NULL,commander_name TEXT NOT NULL,troop_count INTEGER NOT NULL CHECK(troop_count>=0),relation_id INTEGER NOT NULL,PRIMARY KEY(q,r),FOREIGN KEY(q,r) REFERENCES map_hexes(q,r),FOREIGN KEY(relation_id) REFERENCES diplomacy_relations(id))",
        "CREATE TABLE provinces(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT UNIQUE NOT NULL,description TEXT DEFAULT '')",
        "CREATE TABLE campaign_assignments(id INTEGER PRIMARY KEY AUTOINCREMENT,province_id INTEGER NOT NULL,soldier_id INTEGER NULL,squad INTEGER NULL,horse_id INTEGER NULL,created_at TEXT DEFAULT CURRENT_TIMESTAMP,return_at TEXT NULL,return_days INTEGER NOT NULL DEFAULT 0,commander_id INTEGER NULL,arrival_at TEXT NULL,status TEXT NOT NULL DEFAULT 'outbound' CHECK(status IN ('outbound','at_destination','returning')),FOREIGN KEY(province_id) REFERENCES provinces(id),FOREIGN KEY(soldier_id) REFERENCES soldiers(id),FOREIGN KEY(horse_id) REFERENCES horses(id))",
        "CREATE TABLE diplomacy_relations(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT UNIQUE NOT NULL,score INTEGER NOT NULL DEFAULT 0)",
        "CREATE TABLE horse_assignments(horse_id INTEGER PRIMARY KEY,mission TEXT NOT NULL,FOREIGN KEY(horse_id) REFERENCES horses(id))",
        "CREATE TABLE animal_types(id INTEGER PRIMARY KEY AUTOINCREMENT,slug TEXT UNIQUE NOT NULL,name TEXT NOT NULL,attack INTEGER NOT NULL DEFAULT 3,defense INTEGER NOT NULL DEFAULT 2,hp INTEGER NOT NULL DEFAULT 20,agility INTEGER NOT NULL DEFAULT 3,experience INTEGER NOT NULL DEFAULT 5)",
        "CREATE TABLE forest_encounters(id INTEGER PRIMARY KEY AUTOINCREMENT,journey_step INTEGER NOT NULL,animal_slug TEXT NOT NULL,animal_name TEXT NOT NULL,hp INTEGER NOT NULL,attack INTEGER NOT NULL,defense INTEGER NOT NULL,agility INTEGER NOT NULL,status TEXT NOT NULL DEFAULT 'active',result TEXT DEFAULT '',created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE training_log(id INTEGER PRIMARY KEY AUTOINCREMENT,squad INTEGER NOT NULL,drill TEXT NOT NULL,stat TEXT NOT NULL,cost INTEGER NOT NULL,created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE diplomacy_messages(id INTEGER PRIMARY KEY AUTOINCREMENT,relation_id INTEGER NOT NULL,day TEXT NOT NULL,kind TEXT NOT NULL,message TEXT NOT NULL,loan_amount INTEGER DEFAULT 0,repay_amount INTEGER DEFAULT 0,repay_days INTEGER DEFAULT 0,status TEXT NOT NULL DEFAULT 'new',FOREIGN KEY(relation_id) REFERENCES diplomacy_relations(id),UNIQUE(relation_id,day))",
        "CREATE TABLE recruit_training(id INTEGER PRIMARY KEY CHECK(id=1),started_at TEXT NULL,finish_at TEXT NULL,squad_a INTEGER NULL,squad_b INTEGER NULL,status TEXT NOT NULL DEFAULT 'idle',finish_day INTEGER NULL,instructor_a INTEGER NULL,instructor_b INTEGER NULL)",
        "CREATE TABLE squad_leaders(squad INTEGER PRIMARY KEY,soldier_id INTEGER NOT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id))",
        "CREATE TABLE soldier_gear(id INTEGER PRIMARY KEY AUTOINCREMENT,soldier_id INTEGER NOT NULL,item_id INTEGER NOT NULL,qty INTEGER NOT NULL DEFAULT 1,FOREIGN KEY(soldier_id) REFERENCES soldiers(id),FOREIGN KEY(item_id) REFERENCES items(id))",
    ];
    foreach ($schema as $sql) {
        $pdo->exec($sql);
    }
    player_game_v9_tables($pdo);
    player_game_v12_schema($pdo);
    player_game_v13_schema($pdo);
    player_game_v14_schema($pdo);
    player_game_v15_schema($pdo);
    player_game_v16_schema($pdo);
    player_game_v19_schema($pdo);
    player_game_v20_schema($pdo);
    player_game_v22_schema($pdo);
    player_game_v23_schema($pdo);
    player_game_v24_schema($pdo);
    player_game_v25_schema($pdo);
    player_game_v26_schema($pdo);
    player_game_v27_schema($pdo);
    player_game_v28_schema($pdo);
    $q = $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (:version)');
    $q->execute(['version' => PLAYER_GAME_SCHEMA_VERSION]);
}

/** Az új játékos kezdőadatait kizárólag új, üres adatbázisba seedeli. */
function player_game_seed(PDO $pdo): void
{
    $pdo->prepare("INSERT INTO game_state(k,v) VALUES('gold','200'),('csp','40'),('last_csp_date',date('now','localtime')),('registered_at',date('now','localtime')),('day_counter','0'),('sim_time',strftime('%Y-%m-%d %H:%M:%S','now')),('inventory_capacity','100')")->execute();
    $pdo->exec("INSERT INTO game_state(k,v) VALUES('next_payday_day','7')");
    $pdo->exec("INSERT INTO journey(id,step,status,squad) VALUES(1,0,'not_started',1)");
    $pdo->exec("INSERT INTO squad_names(squad,name) VALUES(0,'Helyőrség'),(1,'Első szakasz'),(2,'Második szakasz')");
    $pdo->exec("INSERT INTO game_buildings(building_key,name,level,base_capacity,capacity_per_level,unlocked) VALUES('barracks','Laktanya',1,20,5,1),('warehouse','Raktár',1,100,10,1),('hospital','Kórházi sátor',0,0,0,0)");
    player_game_seed_posts($pdo);
    $pdo->exec("INSERT INTO commander(id,name,age) VALUES(1,'Aurelius Valerius'," . random_int(20, 30) . ")");
    $pdo->exec("INSERT INTO provinces(name,description) VALUES('Italia','A birodalom központi tartománya.'),('Pannonia','A Duna menti határvidék.'),('Dalmatia','Hegyvidéki és tengerparti tartomány.'),('Moesia','Keleti határvidéki provincia.')");
    $pdo->exec("INSERT INTO diplomacy_relations(name,score) VALUES('Északi szomszéd',0),('Keleti szomszéd',0),('Déli szomszéd',0)");
    $pdo->exec("INSERT INTO recruit_training(id,status) VALUES(1,'idle')");

    $devItems = [
        ['Rövid kard','Fegyverek','fegyver','kard',3,1,1],
        ['Bőr felszerelés','Vértek','vért','bőr',0,2,0],
        ['Cipő','Cipők','cipő','bőr',0,0,1],
        ['Kötél','Tárgyak','tárgy','kötél',0,0,0],
        ['Bőr hátizsák','Tárgyak','tárgy','hátizsák',0,0,0],
        ['Rőzse','Tárgyak','tárgy','rőzse',0,0,0],
        ['Farönk','Tárgyak','tárgy','fa',0,0,0],
    ];
    $q = $pdo->prepare('INSERT INTO developer_items(name,group_name,primary_code,secondary_code,strength,defense,speed) VALUES(?,?,?,?,?,?,?)');
    foreach ($devItems as $row) $q->execute($row);

    $animals = [['wolf','Farkas',7,4,34,8,12],['boar','Vaddisznó',9,7,48,3,15],['fox','Róka',4,3,22,9,8],['rabbit','Nyúl',1,1,10,5,3]];
    $q = $pdo->prepare('INSERT INTO animal_types(slug,name,attack,defense,hp,agility,experience) VALUES(?,?,?,?,?,?,?)');
    foreach ($animals as $row) $q->execute($row);

    $items = [
        ['short_sword','Rövid kard','weapon','weapon_short_sword.png',10],
        ['leather','Bőr felszerelés','armor','item_leather.png',10],
        ['boots','Cipő','boots','item_boots.png',10],
        ['brushwood','Rőzse','resource','item_brushwood.png',30],
        ['log','Farönk','resource','item_log.png',10],
        ['rope','Kötél','resource','item_rope.png',5],
        ['backpack','Bőr hátizsák','resource','item_backpack.png',2],
    ];
    $q = $pdo->prepare('INSERT INTO items(slug,name,category,image,qty,durability,max_durability) VALUES(?,?,?,?,?,100,100)');
    foreach ($items as $row) $q->execute($row);

    $names = ['Marcus','Lucius','Gaius','Titus','Decimus','Publius','Quintus','Aulus','Flavius','Julius','Sextus','Caius','Tiberius','Servius','Brutus','Cassius'];
    $q = $pdo->prepare('INSERT INTO soldiers(squad,name,class,age,level,strength,dexterity,constitution,intelligence,combat_role) VALUES(?,?,?,?,1,?,?,?,?,?)');
    foreach ($names as $i => $name) {
        $class = ($i % 8 < 6) ? 'Pedes' : 'Sagittarius';
        $role = $class === 'Pedes' ? 'melee' : 'ranged';
        $q->execute([$i < 8 ? 1 : 2, $name, $class, random_int(20, 30), random_int(1, 5), random_int(1, 5), random_int(1, 5), random_int(1, 5), $role]);
    }
    player_game_seed_map($pdo);
    player_game_seed_npc_garrison($pdo);
    player_game_v9_content($pdo);
    player_game_v12_content($pdo);
    player_game_v13_content($pdo);
    player_game_v15_content($pdo);
    player_game_v16_content($pdo);
    game_commander_items($pdo);
    player_game_v20_content($pdo);
    player_game_v22_content($pdo);
    player_game_v23_content($pdo);
    player_game_v24_content($pdo);
    player_game_v26_content($pdo);
    game_digest_seen($pdo);
    game_set_state($pdo, 'plans', '{}');
    game_set_state($pdo, 'plans_rest', '');
    // Az istállót a játékos építi fel; akkor érkezik bele az első két ló.
    $pdo->exec("UPDATE game_buildings SET level=0 WHERE building_key='stable'");
    game_set_state($pdo, 'unlocked', '[]');
    game_set_state($pdo, 'lock_set', '38');
}

/** A személyes térkép alapállapota: a birodalom minden szárazföldi hexája. */
function player_game_seed_map(PDO $pdo): void
{
    $hasPlaceName = false;
    foreach ($pdo->query('PRAGMA table_info(map_hexes)') as $column) if ($column['name'] === 'place_name') $hasPlaceName = true;
    $insert = $pdo->prepare($hasPlaceName
        ? 'INSERT INTO map_hexes(q,r,terrain,discovered,is_home,npc_name,place_name) VALUES(?,?,?,?,?,?,?)'
        : 'INSERT INTO map_hexes(q,r,terrain,discovered,is_home,npc_name) VALUES(?,?,?,?,?,?)');
    foreach (game_empire_hexes() as $r => $row) {
        foreach (array_keys($row) as $q) {
            $terrain = game_gallia_terrain($q, $r);
            $discovered = 0;
            $isHome = 0;
            $npcName = '';
            if ($q === 50 && $r === 50) {
                $terrain = 'garrison';
                $discovered = 1;
                $isHome = 1;
            } elseif ($q === 51 && $r === 50) {
                $terrain = 'forest';
                $discovered = 1;
            } elseif ($q === 49 && $r === 50) {
                $terrain = 'plains';
                $discovered = 1;
            } elseif (in_array([$q, $r], [[51,49],[50,49],[49,51],[50,51]], true)) {
                $terrain = 'plains';
                $discovered = 1;
            } elseif ($q === 53 && $r === 50) {
                $terrain = 'garrison';
                $npcName = 'Semleges helyőrség';
            }
            if ($terrain === 'garrison' && !$isHome) $discovered = 1;
            $placeName = $terrain === 'forest' ? player_game_roman_name('forest') : ($terrain === 'garrison' ? ($isHome ? 'Castrum Valerium' : player_game_roman_name('garrison')) : '');
            if ($terrain === 'garrison' && !$isHome) $npcName = $placeName;
            $insert->execute($hasPlaceName
                ? [$q, $r, $terrain, $discovered, $isHome, $npcName, $placeName]
                : [$q, $r, $terrain, $discovered, $isHome, $npcName]);
        }
    }
}

function player_game_seed_npc_garrison(PDO $pdo): void
{
    $garrison = $pdo->query('SELECT npc_name,place_name FROM map_hexes WHERE q=53 AND r=50')->fetch(PDO::FETCH_ASSOC) ?: [];
    $name = (string)($garrison['npc_name'] ?? '') ?: player_game_roman_name('garrison');
    $pdo->prepare('UPDATE map_hexes SET npc_name=?,place_name=?,discovered=1 WHERE q=53 AND r=50')->execute([$name,$name]);
    $commander = player_game_roman_name('commander');
    $pdo->prepare('INSERT INTO diplomacy_relations(name,score) VALUES(?,0)')->execute([$name]);
    $relationId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO npc_garrisons(q,r,name,commander_name,troop_count,relation_id) VALUES(53,50,?,?,12,?)')->execute([$name, $commander, $relationId]);
}

function player_game_roman_name(string $kind): string
{
    $first = ['Aurelia','Valeria','Flavia','Cassia','Octavia','Claudia','Cornelia','Livia','Julia','Marcia','Tullia','Sabina','Vibia','Licinia','Calpurnia','Domitia','Aemilia','Fabia','Antonia','Verginia','Rutilia','Sempronia','Pompeia','Neria'];
    $second = ['Aquila','Drusa','Felix','Longina','Mansueta','Nerva','Optata','Priscus','Quietus','Rufina','Severa','Tertia','Urbana','Vindex','Crispa','Laeta','Maxima','Nobilis','Pia','Celsa','Fausta','Justa','Varinia','Lucilla'];
    if ($kind === 'commander') return $first[random_int(0, count($first)-1)] . ' ' . $second[random_int(0, count($second)-1)];
    return ($kind === 'forest' ? 'Silva ' : 'Castrum ') . $first[random_int(0, count($first)-1)] . ' ' . $second[random_int(0, count($second)-1)];
}

/** Versionált, megőrző átállás a közös katona-foglalásokra és a szimulált időre. */
function player_game_migrate_v3_to_v4(PDO $pdo): void
{
    $hasColumn = static function (string $table, string $column) use ($pdo): bool {
        foreach ($pdo->query('PRAGMA table_info(' . $table . ')') as $info) {
            if ($info['name'] === $column) return true;
        }
        return false;
    };

    $pdo->exec("INSERT INTO game_state(k,v) VALUES('sim_time',strftime('%Y-%m-%d %H:%M:%S','now')) ON CONFLICT(k) DO NOTHING");
    if (!$hasColumn('campaign_assignments', 'arrival_at')) {
        $pdo->exec('ALTER TABLE campaign_assignments ADD COLUMN arrival_at TEXT NULL');
    }
    if (!$hasColumn('campaign_assignments', 'status')) {
        $pdo->exec("ALTER TABLE campaign_assignments ADD COLUMN status TEXT NOT NULL DEFAULT 'outbound'");
    }
    $simTime = game_simulated_time($pdo);
    $campaigns = $pdo->query('SELECT id,return_at,return_days FROM campaign_assignments ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($campaigns as $campaign) {
        if ($campaign['return_at'] !== null) {
            $remaining = max(0, (int) (strtotime((string) $campaign['return_at']) ?: time()) - time());
            $newReturn = (new DateTimeImmutable($simTime, new DateTimeZone('UTC')))->modify('+' . $remaining . ' seconds')->format('Y-m-d H:i:s');
            $pdo->prepare("UPDATE campaign_assignments SET status='returning',return_at=?,arrival_at=? WHERE id=?")->execute([$newReturn, $simTime, (int) $campaign['id']]);
        } else {
            $arrival = (new DateTimeImmutable($simTime, new DateTimeZone('UTC')))->modify('+' . max(1, (int) $campaign['return_days']) . ' days')->format('Y-m-d H:i:s');
            $pdo->prepare("UPDATE campaign_assignments SET status='outbound',arrival_at=? WHERE id=?")->execute([$arrival, (int) $campaign['id']]);
        }
    }
    if (!$hasColumn('recruit_training', 'instructor_a')) {
        $pdo->exec('ALTER TABLE recruit_training ADD COLUMN instructor_a INTEGER NULL');
    }
    if (!$hasColumn('recruit_training', 'instructor_b')) {
        $pdo->exec('ALTER TABLE recruit_training ADD COLUMN instructor_b INTEGER NULL');
    }

    $pdo->exec('DROP INDEX IF EXISTS idx_map_expedition_active_squad');
    $pdo->exec('ALTER TABLE map_expeditions RENAME TO map_expeditions_v3');
    $pdo->exec("CREATE TABLE map_expeditions(q INTEGER NOT NULL,r INTEGER NOT NULL,squad INTEGER NOT NULL,started_at TEXT NOT NULL,arrival_at TEXT NOT NULL,return_started_at TEXT NULL,return_at TEXT NULL,status TEXT NOT NULL DEFAULT 'outbound' CHECK(status IN ('outbound','returning','completed')),PRIMARY KEY(q,r),FOREIGN KEY(q,r) REFERENCES map_hexes(q,r),FOREIGN KEY(squad) REFERENCES squad_names(squad))");
    $pdo->exec("INSERT INTO map_expeditions(q,r,squad,started_at,arrival_at,status) SELECT q,r,squad,started_at,finish_at,CASE WHEN status='completed' THEN 'completed' ELSE 'outbound' END FROM map_expeditions_v3");
    $pdo->exec('DROP TABLE map_expeditions_v3');
    $pdo->exec("CREATE UNIQUE INDEX idx_map_expedition_active_squad ON map_expeditions(squad) WHERE status IN ('outbound','returning')");
    $pdo->exec("CREATE TABLE map_expedition_soldiers(q INTEGER NOT NULL,r INTEGER NOT NULL,soldier_id INTEGER NOT NULL,origin_squad INTEGER NOT NULL,PRIMARY KEY(q,r,soldier_id),FOREIGN KEY(q,r) REFERENCES map_expeditions(q,r) ON DELETE CASCADE,FOREIGN KEY(soldier_id) REFERENCES soldiers(id),FOREIGN KEY(origin_squad) REFERENCES squad_names(squad))");
    $pdo->exec("CREATE TABLE soldier_missions(soldier_id INTEGER PRIMARY KEY,mission_type TEXT NOT NULL CHECK(mission_type IN ('campaign','map_expedition','forest_journey','recruit_training')),mission_ref TEXT NOT NULL,status TEXT NOT NULL CHECK(status IN ('outbound','at_destination','returning','training')),origin_squad INTEGER NOT NULL,started_at TEXT NOT NULL,available_at TEXT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE,FOREIGN KEY(origin_squad) REFERENCES squad_names(squad))");
    $pdo->exec('CREATE INDEX idx_soldier_missions_ref ON soldier_missions(mission_type,mission_ref)');
    $pdo->exec('CREATE TABLE simulation_requests(day INTEGER PRIMARY KEY,request_id TEXT NOT NULL UNIQUE,processed_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE npc_garrisons(q INTEGER NOT NULL,r INTEGER NOT NULL,name TEXT NOT NULL,commander_name TEXT NOT NULL,troop_count INTEGER NOT NULL CHECK(troop_count>=0),relation_id INTEGER NOT NULL,PRIMARY KEY(q,r),FOREIGN KEY(q,r) REFERENCES map_hexes(q,r),FOREIGN KEY(relation_id) REFERENCES diplomacy_relations(id))');

    // The existing seed ring is retained at the home coordinate and corrected to five plains plus one forest.
    $home = $pdo->query('SELECT q,r FROM map_hexes WHERE is_home=1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    if ($home) {
        $hq = (int) $home['q']; $hr = (int) $home['r'];
        $neighbors = [[1,0],[1,-1],[0,-1],[-1,0],[-1,1],[0,1]];
        $plain = $pdo->prepare("UPDATE map_hexes SET terrain='plains',discovered=1,npc_name='' WHERE q=? AND r=? AND is_home=0");
        foreach ($neighbors as [$dq,$dr]) $plain->execute([$hq+$dq,$hr+$dr]);
        $forest = $pdo->prepare("UPDATE map_hexes SET terrain='forest',discovered=1,npc_name='' WHERE q=? AND r=? AND is_home=0");
        $forest->execute([$hq+1,$hr]);

        $targetQ = $hq + 3; $targetR = $hr;
        if ($targetQ > 99) { $targetQ = $hq - 3; }
        if ($targetQ < 0) { $targetQ = $hq; $targetR = $hr + 3; }
        if ($targetR > 99) { $targetR = $hr - 3; }
        $oldNeighbor = $pdo->prepare("UPDATE map_hexes SET terrain='plains',npc_name='' WHERE terrain='garrison' AND is_home=0 AND MAX(ABS(q-?),ABS(r-?),ABS((q+r)-(?+?)))=1");
        $oldNeighbor->execute([$hq,$hr,$hq,$hr]);
        $pdo->prepare("UPDATE map_hexes SET terrain='garrison',discovered=0,is_home=0,npc_name='Semleges helyőrség' WHERE q=? AND r=? AND is_home=0")->execute([$targetQ,$targetR]);

        $pdo->exec("INSERT INTO diplomacy_relations(name,score) VALUES('Semleges helyőrség',0) ON CONFLICT(name) DO NOTHING");
        $relation = $pdo->query("SELECT id FROM diplomacy_relations WHERE name='Semleges helyőrség'")->fetchColumn();
        $pdo->prepare("INSERT INTO npc_garrisons(q,r,name,commander_name,troop_count,relation_id) VALUES(?,?, 'Semleges helyőrség','Ismeretlen parancsnok',12,?) ON CONFLICT(q,r) DO UPDATE SET name=excluded.name,commander_name=excluded.commander_name,troop_count=excluded.troop_count,relation_id=excluded.relation_id")->execute([$targetQ,$targetR,$relation]);
    }

    $pdo->exec("INSERT OR IGNORE INTO map_expedition_soldiers(q,r,soldier_id,origin_squad) SELECT e.q,e.r,s.id,s.squad FROM map_expeditions e JOIN soldiers s ON s.squad=e.squad WHERE e.status IN ('outbound','returning')");
    $pdo->exec("INSERT OR IGNORE INTO soldier_missions(soldier_id,mission_type,mission_ref,status,origin_squad,started_at,available_at) SELECT ms.soldier_id,'map_expedition',CAST(ms.q AS TEXT)||':'||CAST(ms.r AS TEXT),CASE WHEN e.status='returning' THEN 'returning' ELSE 'outbound' END,ms.origin_squad,e.started_at,e.return_at FROM map_expedition_soldiers ms JOIN map_expeditions e ON e.q=ms.q AND e.r=ms.r WHERE e.status IN ('outbound','returning')");
    $pdo->exec("INSERT OR IGNORE INTO soldier_missions(soldier_id,mission_type,mission_ref,status,origin_squad,started_at,available_at) SELECT s.id,'campaign',CAST(c.id AS TEXT),CASE WHEN c.return_at IS NULL THEN 'outbound' ELSE 'returning' END,s.squad,c.created_at,c.return_at FROM campaign_assignments c JOIN soldiers s ON (c.soldier_id=s.id OR c.squad=s.squad)");
    $pdo->exec("INSERT OR IGNORE INTO soldier_missions(soldier_id,mission_type,mission_ref,status,origin_squad,started_at) SELECT s.id,'forest_journey','1','outbound',s.squad,datetime('now') FROM journey j JOIN soldiers s ON s.squad=j.squad WHERE j.id=1 AND j.status='active'");
    $pdo->exec("INSERT OR IGNORE INTO soldier_missions(soldier_id,mission_type,mission_ref,status,origin_squad,started_at) SELECT s.id,'recruit_training','1','training',s.squad,COALESCE((SELECT started_at FROM recruit_training WHERE id=1),datetime('now')) FROM soldiers s WHERE EXISTS(SELECT 1 FROM recruit_training r WHERE r.id=1 AND r.status='training' AND s.squad IN (r.squad_a,r.squad_b))");
}
/** v4 -> v5: named map locations, morale, payroll marker and commander equipment slots. */
function player_game_migrate_v4_to_v5(PDO $pdo): void
{
    $hasColumn = static function (string $table, string $column) use ($pdo): bool {
        foreach ($pdo->query('PRAGMA table_info(' . $table . ')') as $info) if ($info['name'] === $column) return true;
        return false;
    };
    if (!$hasColumn('soldiers', 'morale')) $pdo->exec('ALTER TABLE soldiers ADD COLUMN morale INTEGER NOT NULL DEFAULT 50 CHECK(morale BETWEEN 0 AND 100)');
    if (!$hasColumn('map_hexes', 'place_name')) $pdo->exec("ALTER TABLE map_hexes ADD COLUMN place_name TEXT NOT NULL DEFAULT ''");
    $pdo->exec("CREATE TABLE IF NOT EXISTS commander_equipment(slot TEXT PRIMARY KEY CHECK(slot IN ('head','main_hand','off_hand','body','feet','ring','accessory')),item_id INTEGER NOT NULL,FOREIGN KEY(item_id) REFERENCES items(id))");
    $pdo->prepare("INSERT INTO game_state(k,v) VALUES('last_pay_week',?) ON CONFLICT(k) DO NOTHING")->execute([(new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('o-W')]);

    $forests = $pdo->query("SELECT q,r FROM map_hexes WHERE terrain='forest' AND place_name=''")->fetchAll(PDO::FETCH_ASSOC);
    $place = $pdo->prepare('UPDATE map_hexes SET place_name=? WHERE q=? AND r=?');
    foreach ($forests as $row) $place->execute([player_game_roman_name('forest'), (int)$row['q'], (int)$row['r']]);
    $pdo->exec("UPDATE map_hexes SET place_name='Castrum Valerium' WHERE is_home=1 AND place_name=''");

    $home = $pdo->query('SELECT q,r FROM map_hexes WHERE is_home=1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    if ($home) {
        $hq=(int)$home['q']; $hr=(int)$home['r'];
        $targetQ=$hq+3; $targetR=$hr;
        if ($targetQ>99) $targetQ=$hq-3;
        if ($targetQ<0) {$targetQ=$hq;$targetR=$hr+3;}
        if ($targetR>99) $targetR=$hr-3;
        $existing=$pdo->prepare('SELECT name,commander_name,relation_id FROM npc_garrisons WHERE q=? AND r=?');
        $existing->execute([$targetQ,$targetR]); $garrison=$existing->fetch(PDO::FETCH_ASSOC);
        if (!$garrison) {
            $name=player_game_roman_name('garrison'); $commander=player_game_roman_name('commander');
            $pdo->prepare('INSERT INTO diplomacy_relations(name,score) VALUES(?,0) ON CONFLICT(name) DO NOTHING')->execute([$name]);
            $relation=$pdo->prepare('SELECT id FROM diplomacy_relations WHERE name=?');$relation->execute([$name]);$relationId=(int)$relation->fetchColumn();
            $pdo->prepare('INSERT INTO npc_garrisons(q,r,name,commander_name,troop_count,relation_id) VALUES(?,?,?,?,12,?)')->execute([$targetQ,$targetR,$name,$commander,$relationId]);
        } else {
            $name=(string)$garrison['name']; $commander=(string)$garrison['commander_name']; $relationId=(int)$garrison['relation_id'];
            if ($name==='' || $name==='Semleges helyőrség') $name=player_game_roman_name('garrison');
            if ($commander==='' || $commander==='Ismeretlen parancsnok') $commander=player_game_roman_name('commander');
            $pdo->prepare('UPDATE npc_garrisons SET name=?,commander_name=? WHERE q=? AND r=?')->execute([$name,$commander,$targetQ,$targetR]);
            $pdo->prepare('UPDATE diplomacy_relations SET name=? WHERE id=?')->execute([$name,$relationId]);
        }
        $pdo->prepare("UPDATE map_hexes SET terrain='garrison',discovered=1,is_home=0,npc_name=?,place_name=? WHERE q=? AND r=?")->execute([$name,$name,$targetQ,$targetR]);
    }

    $simTime=(string)$pdo->query("SELECT v FROM game_state WHERE k='sim_time'")->fetchColumn();
    $arrival=(new DateTimeImmutable($simTime,new DateTimeZone('UTC')))->modify('+12 hours')->format('Y-m-d H:i:s');
    $return=(new DateTimeImmutable($simTime,new DateTimeZone('UTC')))->modify('+24 hours')->format('Y-m-d H:i:s');
    $pdo->prepare("UPDATE map_expeditions SET arrival_at=?,return_at=?,return_started_at=CASE WHEN status='returning' THEN COALESCE(return_started_at,?) ELSE return_started_at END WHERE status IN ('outbound','returning')")->execute([$arrival,$return,$simTime]);
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([5]);
}

/** v5 -> v6: CSP név, helyőrségi állomány és fejleszthető kapacitásépületek. */
function player_game_migrate_v5_to_v6(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS game_buildings(building_key TEXT PRIMARY KEY,name TEXT NOT NULL,level INTEGER NOT NULL CHECK(level>=0),base_capacity INTEGER NOT NULL CHECK(base_capacity>=0),capacity_per_level INTEGER NOT NULL CHECK(capacity_per_level>=0),unlocked INTEGER NOT NULL DEFAULT 1 CHECK(unlocked IN (0,1)))");
    $pdo->exec("INSERT INTO game_buildings(building_key,name,level,base_capacity,capacity_per_level,unlocked) VALUES('barracks','Laktanya',1,20,5,1),('warehouse','Raktár',1,100,10,1),('hospital','Kórházi sátor',0,0,0,0) ON CONFLICT(building_key) DO NOTHING");
    $pdo->exec("INSERT INTO squad_names(squad,name) VALUES(0,'Helyőrségi állomány') ON CONFLICT(squad) DO NOTHING");
    $pdo->exec("INSERT OR IGNORE INTO game_state(k,v) SELECT 'csp',v FROM game_state WHERE k='cp'");
    $pdo->exec("DELETE FROM game_state WHERE k='cp'");
    $pdo->exec("INSERT OR IGNORE INTO game_state(k,v) SELECT 'last_csp_date',v FROM game_state WHERE k='last_cp_date'");
    $pdo->exec("DELETE FROM game_state WHERE k='last_cp_date'");
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([6]);
}

/** v6 -> v7: javítja és idempotensen lezárja a CSP-kulcs átnevezését. */
function player_game_migrate_v6_to_v7(PDO $pdo): void
{
    $pdo->exec("INSERT OR IGNORE INTO game_state(k,v) SELECT 'csp',v FROM game_state WHERE k='cp'");
    $pdo->exec("DELETE FROM game_state WHERE k='cp'");
    $pdo->exec("INSERT OR IGNORE INTO game_state(k,v) SELECT 'last_csp_date',v FROM game_state WHERE k='last_cp_date'");
    $pdo->exec("DELETE FROM game_state WHERE k='last_cp_date'");
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([7]);
}

function player_game_seed_posts(PDO $pdo): void
{
    $q=$pdo->prepare('INSERT INTO garrison_posts(post_key,role,label,unlocked) VALUES(?,?,?,?)');
    for($i=1;$i<=4;$i++)$q->execute(['tower-'.$i,'guard','Őrtorony '.$i,1]);
    $q->execute(['stable-hand-1','stable_hand','Istállós',1]);
    $q->execute(['hospital-doctor-1','doctor','Kórházi orvos 1',0]);
    $q->execute(['hospital-doctor-2','doctor','Kórházi orvos 2',0]);
}

/** v7 -> v8: szakemberképzés és külön helyőrségi beosztáshelyek. */
function player_game_migrate_v7_to_v8(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS soldier_specialties(soldier_id INTEGER PRIMARY KEY,specialty TEXT NOT NULL CHECK(specialty IN ('guard','doctor','stable_hand')),trained_at TEXT NOT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS specialist_training(soldier_id INTEGER PRIMARY KEY,specialty TEXT NOT NULL CHECK(specialty IN ('guard','doctor','stable_hand')),started_at TEXT NOT NULL,finish_day INTEGER NOT NULL,status TEXT NOT NULL DEFAULT 'training' CHECK(status IN ('training','completed')),FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS garrison_posts(post_key TEXT PRIMARY KEY,role TEXT NOT NULL CHECK(role IN ('guard','doctor','stable_hand')),label TEXT NOT NULL,unlocked INTEGER NOT NULL DEFAULT 1 CHECK(unlocked IN (0,1)),soldier_id INTEGER UNIQUE NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE SET NULL)");
    player_game_seed_posts($pdo);
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([8]);
}

/** A game_key kizárólag szerveroldali fiókrekordból érkezhet. */
/** v9 táblák: eseménynapló, hadjárati szolgálati napok, újonc típusa, napi követjárás. */
function player_game_v9_tables(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE game_events(id INTEGER PRIMARY KEY AUTOINCREMENT,at TEXT NOT NULL,kind TEXT NOT NULL,message TEXT NOT NULL)');
    $pdo->exec('ALTER TABLE campaign_assignments ADD COLUMN service_days INTEGER NOT NULL DEFAULT 0');
    $pdo->exec("ALTER TABLE recruit_training ADD COLUMN recruit_role TEXT NOT NULL DEFAULT 'melee'");
    $pdo->exec('ALTER TABLE diplomacy_relations ADD COLUMN last_envoy_day INTEGER NOT NULL DEFAULT -1');
}

/** v9 tartalom: a kereskedő új tárgyai és felfedezhető helyőrségek a térképen. */
function player_game_v9_content(PDO $pdo): void
{
    $new = [
        ['dagger','Tőr','weapon','weapon_dagger.png','Fegyverek','fegyver','tőr',2,0,1],
        ['battle_axe','Csatabárd','weapon','weapon_battle_axe.png','Fegyverek','fegyver','bárd',6,0,0],
        ['chainmail','Láncing','armor','armor_chainmail.png','Vértek','vért','lánc',0,5,0],
    ];
    $item = $pdo->prepare('INSERT OR IGNORE INTO items(slug,name,category,image,qty) VALUES(?,?,?,?,0)');
    $dev = $pdo->prepare('INSERT INTO developer_items(name,group_name,primary_code,secondary_code,strength,defense,speed) SELECT ?,?,?,?,?,?,? WHERE NOT EXISTS(SELECT 1 FROM developer_items WHERE name=?)');
    foreach ($new as [$slug, $name, $category, $image, $group, $primary, $secondary, $strength, $defense, $speed]) {
        $item->execute([$slug, $name, $category, $image]);
        $dev->execute([$name, $group, $primary, $secondary, $strength, $defense, $speed, $name]);
    }

    // A három régi szomszéd a saját égtáján kap helyet, a többi helyőrség véletlenszerűen, egyre távolabb.
    $free = $pdo->query("SELECT q,r FROM map_hexes WHERE discovered=0 AND terrain<>'garrison'")->fetchAll(PDO::FETCH_NUM);
    $free = array_filter($free, static fn (array $h): bool => game_empire_province((int) $h[0], (int) $h[1]) > 0);
    $taken = array_map(static fn (array $h): array => [(int) $h[0], (int) $h[1]], $pdo->query("SELECT q,r FROM map_hexes WHERE terrain='garrison'")->fetchAll(PDO::FETCH_NUM));
    $distance = static fn (int $q, int $r, int $q2, int $r2): int => max(abs($q - $q2), abs($r - $r2), abs(($q + $r) - ($q2 + $r2)));
    $place = static function (callable $score, ?string $relation, int $troops) use ($pdo, &$free, &$taken, $distance): void {
        $best = null; $bestScore = PHP_INT_MAX;
        foreach ($free as $key => [$q, $r]) {
            $q = (int) $q; $r = (int) $r;
            $value = $score($q, $r);
            if ($value === null || $value >= $bestScore) continue;
            foreach ($taken as [$tq, $tr]) if ($distance($q, $r, $tq, $tr) < 3) continue 2;
            $best = $key; $bestScore = $value;
        }
        if ($best === null) return;
        [$q, $r] = [(int) $free[$best][0], (int) $free[$best][1]];
        unset($free[$best]);
        $taken[] = [$q, $r];
        $used = $pdo->prepare('SELECT 1 FROM diplomacy_relations WHERE name=? UNION SELECT 1 FROM npc_garrisons WHERE name=?');
        $n = 1;
        do {
            $name = player_game_roman_name('garrison') . ($n > 40 ? ' ' . ($n - 39) : '');
            $used->execute([$name, $name]);
            $n++;
        } while ($used->fetchColumn());
        $id = false;
        if ($relation !== null) {
            $q1 = $pdo->prepare('SELECT id FROM diplomacy_relations WHERE name=? AND id NOT IN (SELECT relation_id FROM npc_garrisons)');
            $q1->execute([$relation]);
            $id = $q1->fetchColumn();
        }
        if ($id === false) {
            $pdo->prepare('INSERT INTO diplomacy_relations(name,score) VALUES(?,0)')->execute([$name]);
            $id = $pdo->lastInsertId();
        }
        $pdo->prepare("UPDATE map_hexes SET terrain='garrison',npc_name=?,place_name=? WHERE q=? AND r=?")->execute([$name, $name, $q, $r]);
        $pdo->prepare('INSERT INTO npc_garrisons(q,r,name,commander_name,troop_count,relation_id) VALUES(?,?,?,?,?,?)')->execute([$q, $r, $name, player_game_roman_name('commander'), $troops, (int) $id]);
    };
    foreach (['Északi szomszéd' => [52, 46], 'Keleti szomszéd' => [57, 49], 'Déli szomszéd' => [48, 54]] as $relation => [$tq, $tr]) {
        $place(static fn (int $q, int $r): ?int => $distance($q, $r, 50, 50) >= 3 ? $distance($q, $r, $tq, $tr) : null, $relation, random_int(12, 24));
    }
    foreach ([[6, 8], [7, 9], [8, 11], [9, 12], [11, 14], [13, 17], [16, 20], [19, 24], [23, 30]] as [$min, $max]) {
        $place(static function (int $q, int $r) use ($distance, $min, $max): ?int {
            $d = $distance($q, $r, 50, 50);
            return $d >= $min && $d <= $max ? random_int(0, 1000000) : null;
        }, null, random_int(10, 20) + $min * 2);
    }
}

/** v8 -> v9: a játékszabályok kiegészítése a meglévő mentésben; a haladás megmarad. */
function player_game_migrate_v8_to_v9(PDO $pdo): void
{
    player_game_v9_tables($pdo);
    player_game_v9_content($pdo);
    // A parancsnokról levett tárgyak egy rejtett készletben ragadtak: vissza a raktárba.
    $pdo->exec('UPDATE items SET qty=qty+(SELECT cg.qty FROM commander_gear cg WHERE cg.item_id=items.id) WHERE id IN (SELECT item_id FROM commander_gear)');
    $pdo->exec('DELETE FROM commander_gear');
    // A zsoldnap a játéknapokhoz igazodik; az első a következő hetedik napon esedékes.
    $pdo->exec("INSERT INTO game_state(k,v) SELECT 'next_payday_day',CAST(v AS INTEGER)+7 FROM game_state WHERE k='day_counter' ON CONFLICT(k) DO NOTHING");
    // Akik már visszaúton vannak, a célállomáson töltött napjaikért is megkapják a jutalmat.
    $pdo->exec("UPDATE campaign_assignments SET service_days=MAX(0,MIN(5,CAST(julianday(return_at)-return_days-julianday(arrival_at) AS INTEGER))) WHERE status='returning' AND return_at IS NOT NULL AND arrival_at IS NOT NULL");
    // Egyszerre csak egy hadjáratot vezethet a parancsnok.
    $pdo->exec('UPDATE campaign_assignments SET commander_id=NULL WHERE commander_id IS NOT NULL AND id<>(SELECT MIN(id) FROM campaign_assignments WHERE commander_id IS NOT NULL)');
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([9]);
}

function player_game_create(string $gameKey): void
{
    $finalPath = player_game_path($gameKey);
    $directory = player_game_directory();
    if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
        throw new RuntimeException('A játékosadatbázis-mappa nem hozható létre.');
    }
    if (file_exists($finalPath) || is_link($finalPath)) {
        throw new RuntimeException('Ehhez a játékazonosítóhoz már létezik adatbázis.');
    }
    $stagePath = $directory . DIRECTORY_SEPARATOR . '.provision_' . bin2hex(random_bytes(16)) . '.sqlite';
    $stageOwned = false;
    $pdo = null;
    try {
        $stageFile = @fopen($stagePath, 'x+b');
        if ($stageFile === false) {
            throw new RuntimeException('Az ideiglenes játékadatbázis-fájl biztonságosan nem foglalható le.');
        }
        $stageOwned = true;
        fclose($stageFile);
        $pdo = new PDO('sqlite:' . $stagePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
        $pdo->exec('PRAGMA foreign_keys=ON');
        $pdo->exec('PRAGMA busy_timeout=5000');
        $pdo->beginTransaction();
        player_game_initialize_schema($pdo);
        player_game_seed($pdo);
        $pdo->commit();
        if ($pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || $pdo->query('PRAGMA foreign_key_check')->fetchAll()) {
            throw new RuntimeException('Az új játékadatbázis ellenőrzése sikertelen.');
        }
        $pdo = null;
        if (file_exists($finalPath) || !rename($stagePath, $finalPath)) {
            throw new RuntimeException('Az új játékadatbázis véglegesítése sikertelen.');
        }
    } catch (Throwable $error) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pdo = null;
        if ($stageOwned && is_file($stagePath)) {
            @unlink($stagePath);
        }
        throw $error;
    }
}

function player_game_remove_created(string $gameKey): void
{
    $path = player_game_path($gameKey);
    if (!is_file($path)) {
        return;
    }
    // Windows alatt az SQLite fájlzár feloldása rövid ideig késleltetett lehet.
    for ($attempt = 0; $attempt < 5; $attempt++) {
        gc_collect_cycles();
        if (@unlink($path) || !file_exists($path)) {
            return;
        }
        usleep(20000);
    }
    error_log('[CarronAuth] A frissen létrehozott játékadatbázis takarítása sikertelen.');
}

function player_game_open(string $gameKey): PDO
{
    $path = player_game_path($gameKey);
    if (!is_file($path)) {
        throw new RuntimeException('A játékos játékadatbázisa nem található.');
    }
    $pdo = new PDO('sqlite:file:' . str_replace('\\', '/', $path) . '?mode=rw', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    $pdo->exec('PRAGMA foreign_keys=ON');
    $version = $pdo->query('SELECT MAX(version) FROM game_schema_migrations')->fetchColumn();
    if ((int) $version !== PLAYER_GAME_SCHEMA_VERSION) {
        throw new RuntimeException('A játékos játékadatbázisának sémaverziója nem támogatott.');
    }
    $requiredTables = [
        'relics', 'veterans', 'merchant', 'news_heard', 'raids', 'treaties', 'requests',
        'soldiers', 'items', 'horses', 'game_state', 'journey', 'squad_names',
        'developer_items', 'commander', 'commander_relics', 'commander_gear', 'commander_equipment', 'map_hexes', 'map_expeditions', 'provinces',
        'campaign_assignments', 'diplomacy_relations', 'horse_assignments',
        'animal_types', 'forest_encounters', 'training_log', 'diplomacy_messages',
        'recruit_training', 'squad_leaders', 'soldier_gear',
        'soldier_missions', 'map_expedition_soldiers', 'simulation_requests', 'npc_garrisons', 'game_buildings',
        'soldier_specialties','specialist_training','garrison_posts','game_events','wounds','trainings','quests',
        'work_crews','squad_pack','campaign_pack','campaign_horses','garrison_rumors','work_progress','journey_horses',
        'leader_styles','style_lessons','officer_skills','named_weapons','weapon_wins',
    ];
    $exists = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=:name");
    foreach ($requiredTables as $table) {
        $exists->execute(['name' => $table]);
        if (!$exists->fetchColumn()) {
            throw new RuntimeException('A játékos játékadatbázisának sémája hiányos.');
        }
    }
    return $pdo;
}
