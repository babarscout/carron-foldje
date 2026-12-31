<?php
declare(strict_types=1);

// ================================================================
// HEGYEK: BÁNYÁSZAT ÉS A KÉSŐBBI BANDITAHELYEK
// ================================================================

/** Bányászat egy felfedezett hegyen: legfeljebb crew katona, lassú munka. per_hex: hexánként ennyi órával több. ore, coal, gem: ennyi emberenként. A drágakő (ametiszt) a haladó kutatásokhoz kell. */
const GAME_MINE = ['crew' => 30, 'hours' => 48, 'per_hex' => 2, 'csp' => 2, 'ore' => 0.5, 'coal' => 0.25, 'gem' => 0.06];
/** Ezeken a terepeken lehet bányászni. */
const GAME_MINE_PLACES = ['mountain'];

/** A favágás (wood) és a bányászat (ore) szorzója: képességek, kutatások és a rakodórámpa. */
function game_work_factor(PDO $pdo, string $kind): float
{
    return 1 + (game_bonus($pdo, 'work') + game_bonus($pdo, $kind) + (game_building_level($pdo, 'warehouse') >= 5 ? GAME_STORE['ramp'] : 0)) / 100;
}

/** Amit a bányászok hazahoznak: a létszámmal arányos. @param int[] $ids @return array{0:int,1:int,2:string} mennyi lett volna, mennyi fért be, szöveg */
function game_mine_haul(PDO $pdo, array $ids): array
{
    $n = count($ids);
    $factor = game_work_factor($pdo, 'ore');
    $ore = game_chance_round($n * GAME_MINE['ore'] * $factor) + min(intdiv($n, 4), game_backpack_extra($pdo, $ids));
    $coal = game_chance_round($n * GAME_MINE['coal'] * $factor);
    $gotOre = game_store_item($pdo, 'iron_ore', $ore);
    $gotCoal = game_store_item($pdo, 'coal', $coal);
    $gem = game_chance_round($n * GAME_MINE['gem'] * $factor);
    $gotGem = game_store_item($pdo, 'gem', $gem);
    if ($ore + $coal + $gem === 0) return [0, 0, $n . ' bányász hazatért, de ezúttal nem találtak jó eret. Többen nagyobb eséllyel járnak sikerrel'];
    return [$ore + $coal + $gem, $gotOre + $gotCoal + $gotGem, $n . ' bányász hazatért: +' . $gotOre . ' vasérc, +' . $gotCoal . ' faszén' . ($gotGem ? ', +' . $gotGem . ' ametiszt' : '')];
}

/**
 * Előkészített ellenfelek a banditahelyekhez. Még egyik sem jelenik meg a játékban: a Fejlesztői fülön láthatók,
 * és ha megvan, melyik hová való, a GAME_LAIRS-ba kell őket felvenni.
 * defense: közelharc ellen, guard: lövések ellen véd. ranged: messziről támad.
 */
const GAME_LAIR_FOES = [
    'wife' => ['name' => 'Dühös parasztasszony', 'image' => 'foe_wife.webp', 'hp' => 30, 'attack' => 7, 'defense' => 2, 'guard' => 3, 'agility' => 4, 'ranged' => false, 'xp' => 7],
    'smith' => ['name' => 'Szökött kovács', 'image' => 'foe_smith.webp', 'hp' => 55, 'attack' => 13, 'defense' => 7, 'guard' => 3, 'agility' => 2, 'ranged' => false, 'xp' => 16],
    'reaper' => ['name' => 'Vén kaszás', 'image' => 'foe_reaper.webp', 'hp' => 48, 'attack' => 13, 'defense' => 4, 'guard' => 3, 'agility' => 5, 'ranged' => false, 'xp' => 18],
    'pitchfork' => ['name' => 'Villás martalóc', 'image' => 'foe_pitchfork.webp', 'hp' => 38, 'attack' => 9, 'defense' => 3, 'guard' => 2, 'agility' => 4, 'ranged' => false, 'xp' => 9],
    'dragon_dark' => ['name' => 'Fekete sárkány', 'image' => 'foe_dragon_dark.webp', 'hp' => 150, 'attack' => 21, 'defense' => 11, 'guard' => 6, 'agility' => 6, 'ranged' => true, 'xp' => 90],
    'clock_moth' => ['name' => 'Fogaskerekű lepke', 'image' => 'foe_clock_moth.webp', 'hp' => 42, 'attack' => 11, 'defense' => 6, 'guard' => 1, 'agility' => 8, 'ranged' => true, 'xp' => 18],
    'dragon_fire' => ['name' => 'Tűzköpő sárkány', 'image' => 'foe_dragon_fire.webp', 'hp' => 110, 'attack' => 18, 'defense' => 8, 'guard' => 6, 'agility' => 6, 'ranged' => true, 'xp' => 60],
    'goblin_king' => ['name' => 'Goblinkirály', 'image' => 'foe_goblin_king.webp', 'hp' => 70, 'attack' => 14, 'defense' => 6, 'guard' => 6, 'agility' => 4, 'ranged' => false, 'xp' => 30],
    'clock_wasp' => ['name' => 'Acéldarázs', 'image' => 'foe_clock_wasp.webp', 'hp' => 36, 'attack' => 14, 'defense' => 5, 'guard' => 2, 'agility' => 9, 'ranged' => false, 'xp' => 18],
    'clock_bug' => ['name' => 'Acélbogár', 'image' => 'foe_clock_bug.webp', 'hp' => 50, 'attack' => 9, 'defense' => 9, 'guard' => 3, 'agility' => 4, 'ranged' => false, 'xp' => 16],
    'clock_bee' => ['name' => 'Rézméh', 'image' => 'foe_clock_bee.webp', 'hp' => 30, 'attack' => 10, 'defense' => 4, 'guard' => 1, 'agility' => 9, 'ranged' => false, 'xp' => 12],
    'orc' => ['name' => 'Bárdos ork', 'image' => 'foe_orc.webp', 'hp' => 64, 'attack' => 14, 'defense' => 4, 'guard' => 7, 'agility' => 3, 'ranged' => false, 'xp' => 22],
    'dragon_king' => ['name' => 'Sárkánykirály', 'image' => 'foe_dragon_king.webp', 'hp' => 180, 'attack' => 24, 'defense' => 12, 'guard' => 8, 'agility' => 7, 'ranged' => true, 'xp' => 120],
    'lizard' => ['name' => 'Kígyófarkú gyík', 'image' => 'foe_lizard.webp', 'hp' => 18, 'attack' => 5, 'defense' => 1, 'guard' => 4, 'agility' => 8, 'ranged' => false, 'xp' => 4],
    'goblin_thief' => ['name' => 'Goblin tolvaj', 'image' => 'foe_goblin_thief.webp', 'hp' => 22, 'attack' => 8, 'defense' => 1, 'guard' => 5, 'agility' => 10, 'ranged' => false, 'xp' => 7],
    'goblin_guard' => ['name' => 'Goblin pajzsos', 'image' => 'foe_goblin_guard.webp', 'hp' => 34, 'attack' => 9, 'defense' => 3, 'guard' => 9, 'agility' => 5, 'ranged' => false, 'xp' => 10],
    'clock_fly' => ['name' => 'Rozsdás bogár', 'image' => 'foe_clock_fly.webp', 'hp' => 20, 'attack' => 7, 'defense' => 3, 'guard' => 2, 'agility' => 8, 'ranged' => false, 'xp' => 6],
    'goblin' => ['name' => 'Goblin', 'image' => 'foe_goblin.webp', 'hp' => 20, 'attack' => 6, 'defense' => 1, 'guard' => 3, 'agility' => 7, 'ranged' => false, 'xp' => 5],
    'dragon_young' => ['name' => 'Fiatal sárkány', 'image' => 'foe_dragon_young.webp', 'hp' => 70, 'attack' => 13, 'defense' => 6, 'guard' => 4, 'agility' => 5, 'ranged' => true, 'xp' => 32],
];
/**
 * Banditahelyek. Üres, amíg ki nem derül, melyik szörny hová kerül. Egy sor alakja:
 * 'kulcs' => ['name' => 'Rablótanya', 'terrain' => 'mountain', 'foes' => ['reaper' => 2, 'pitchfork' => 3], 'level' => 6, 'csp' => 12]
 */
const GAME_LAIRS = [];

// ---------------------------------------------------------------- v21 -> v22

/** A kétféle védelem, és a bánya a munkák között; új játéknál és frissítésnél is ez fut le. */
function player_game_v22_schema(PDO $pdo): void
{
    $pdo->exec('ALTER TABLE animal_types ADD COLUMN ranged_defense INTEGER NOT NULL DEFAULT 2');
    $pdo->exec('ALTER TABLE forest_encounters ADD COLUMN ranged_defense INTEGER NOT NULL DEFAULT 2');
    $pdo->exec("CREATE TABLE work_crews_new(id INTEGER PRIMARY KEY AUTOINCREMENT,kind TEXT NOT NULL CHECK(kind IN ('field','wood','mine')),q INTEGER NOT NULL,r INTEGER NOT NULL,squad INTEGER NOT NULL,started_at TEXT NOT NULL,return_at TEXT NOT NULL,yield INTEGER NOT NULL DEFAULT 1,UNIQUE(q,r),FOREIGN KEY(q,r) REFERENCES map_hexes(q,r),FOREIGN KEY(squad) REFERENCES squad_names(squad))");
    $pdo->exec('INSERT INTO work_crews_new(id,kind,q,r,squad,started_at,return_at,yield) SELECT id,kind,q,r,squad,started_at,return_at,yield FROM work_crews');
    $pdo->exec('DROP TABLE work_crews');
    $pdo->exec('ALTER TABLE work_crews_new RENAME TO work_crews');
}

/** Az állatok kétféle védelme és az új fegyverek alapdarabjai. A fejlesztői fülön átírt állathoz nem nyúl. */
function player_game_v22_content(PDO $pdo): void
{
    // Közelharc ellen, lövés ellen, és a régi alapérték.
    foreach (['wolf' => [3, 6, 4], 'boar' => [9, 2, 7], 'fox' => [2, 5, 3], 'rabbit' => [0, 3, 1]] as $slug => [$melee, $ranged, $was]) {
        $pdo->prepare('UPDATE animal_types SET ranged_defense=? WHERE slug=?')->execute([$ranged, $slug]);
        $pdo->prepare('UPDATE animal_types SET defense=? WHERE slug=? AND defense=?')->execute([$melee, $slug, $was]);
    }
    foreach (['club', 'machete', 'sickle', 'mace', 'scimitar', 'rapier', 'flail', 'warhammer'] as $slug) game_add_item($pdo, $slug, GAME_SMITH_BASES[$slug]['tab'], 'weapon', GAME_SMITH_BASES[$slug]['image'], 'fegyver', array_slice(GAME_SMITH_BASES[$slug]['base'], 0, 3));
    game_set_state($pdo, 'styles', '{}');
}

function player_game_migrate_v21_to_v22(PDO $pdo): void
{
    player_game_v22_schema($pdo);
    player_game_v22_content($pdo);
    // Tíz ezüst minden régi arany után: a kasszában, a kölcsönökben, a futó küldetésekben és kérésekben.
    $pdo->exec("UPDATE game_state SET v=CAST(CAST(v AS INTEGER)*10 AS TEXT) WHERE k='gold'");
    foreach ($pdo->query("SELECT k,v FROM game_state WHERE substr(k,1,9)='loan_due_'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
        [$amount, $due] = explode('|', (string) $v, 2) + [1 => ''];
        game_set_state($pdo, $k, (int) $amount * 10 . '|' . $due);
    }
    $pdo->exec('UPDATE diplomacy_messages SET loan_amount=loan_amount*10,repay_amount=repay_amount*10');
    $pdo->exec('UPDATE quests SET reward=reward*10');
    $pdo->exec('UPDATE requests SET gold=gold*10');
    // A most járt ösvény jutalma az új szabályok szerint jár.
    $route = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='journey_route'")->fetchColumn(), true);
    if ($route && isset(GAME_ROUTES[$route['kind'] ?? ''])) game_set_state($pdo, 'journey_route', json_encode(array_intersect_key(GAME_ROUTES[$route['kind']], ['gold' => 1, 'xp' => 1, 'lead' => 1, 'supplies' => 1]) + $route));
    // Kevesebb parancsnoki XP jár és kevesebb kell: a szintből megtett út aránya megmarad.
    $c = $pdo->query('SELECT level,experience FROM commander WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    $was = [1 => 12, 2 => 24, 3 => 40, 4 => 70][(int) $c['level']] ?? 150 * ((int) $c['level'] - 4);
    $need = game_commander_need((int) $c['level']);
    $pdo->prepare('UPDATE commander SET experience=? WHERE id=1')->execute([min($need - 1, (int) floor((int) $c['experience'] * $need / max(1, $was)))]);
    // Ami színhez megvolt a közös tervrajz, ahhoz a nálatok lévő tárgyfajták külön rajza is megvan.
    $old = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='plans'")->fetchColumn(), true) ?: [];
    $plans = [];
    $bases = array_unique(['short_sword', 'helmet', 'shield', ...game_gear_owned($pdo)]);
    foreach (['yellow' => 1, 'green' => 2, 'blue' => 3, 'purple' => 4, 'red' => 5] as $c => $all) {
        $n = (int) ($old[$c] ?? 0);
        if ($n >= $all) foreach ($bases as $b) $plans[$b . '_' . $c] = game_plan_info($b . '_' . $c)['pages'];
        elseif ($n) $plans['short_sword_' . $c] = $n;
    }
    foreach (GAME_PLAN_ITEMS as $k => $pages) if ($n = (int) ($old[$k] ?? 0)) $plans[$k] = min($pages, $n);
    game_set_state($pdo, 'plans', json_encode((object) $plans));
    $rest = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='plans_rest'")->fetchColumn(), true) ?: [];
    game_set_state($pdo, 'plans_rest', $rest ? json_encode(['rest' => $rest]) : '');
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([22]);
}
