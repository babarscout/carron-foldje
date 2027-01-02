<?php
declare(strict_types=1);

// ================================================================
// SZOMSZÉDOK: KÉRÉSEK, SZERZŐDÉSEK, PARANCSNOKOK
// ================================================================

/** A többi helyőrség parancsnokának erénye: név, hatás. Rossz tulajdonság nincs. */
const GAME_COMMANDER_VIRTUES = [
    'generous' => ['Bőkezű', 'a teljesített kérésekért 30 ezüsttel többet ad'],
    'hospitable' => ['Vendégszerető', 'a követjárás 2 ponttal többet javít'],
    'rider' => ['Kiváló lovas', 'segélyhíváskor eggyel több harcost küld'],
    'thrifty' => ['Méltányos', 'a kölcsönei 25 ezüsttel olcsóbbak'],
    'learned' => ['Művelt', 'ha tőle jön a kereskedő, eggyel több hírt hoz'],
    'merchant' => ['Jó gazda', 'a kereskedelmi szerződése 20 ezüsttel többet hoz'],
];
/** Szerződések: név, szükséges kapcsolat, hatás. */
const GAME_TREATIES = [
    'trade' => ['Kereskedelmi szerződés', 15, 'Zsoldnaponként +20 ezüst, és a kereskedő olcsóbban ad.'],
    'passage' => ['Átvonulási szerződés', 30, 'A környékükön (8 hexán belül) harmadával gyorsabb a felderítés.'],
    'aid' => ['Segítségnyújtási szerződés', 50, 'Barbár betöréskor harcosokat küldenek a védelmetekre.'],
];
const GAME_TREATY_CSP = 4;
const GAME_TREATY_GOLD = 20;
const GAME_PASSAGE_RANGE = 8;
/** Ha a kapcsolat ennyivel a feltétel alá esik, a szerződés felbomlik. */
const GAME_TREATY_SLACK = 15;
/** Kérések: mennyiség, ezüst darabonként, kapcsolat, és többféle ok, amelyek közül a kérés sorszáma választ. A katonák a megadott napokra mennek el. */
const GAME_REQUESTS = [
    'supplies' => ['qty' => [2, 4], 'gold' => 40, 'relation' => 9, 'texts' => ['Kiürült a magtárunk. Tudtok küldeni ellátmányt?', 'Egerek jutottak a gabonához, és ami megmaradt, azt sem merjük megenni.', 'Esküvőre készül a fél város, de a sütőkemencék üresek.', 'Átvonult rajtunk egy légió. Most csend van, és üresek a polcok.']],
    'log' => ['qty' => [3, 6], 'gold' => 20, 'relation' => 8, 'texts' => ['Leégett az egyik raktárunk. Farönkre van szükségünk az újjáépítéshez.', 'A vihar levitte a tetőt a gyűléstermünkről. Az ülések most frissítően szellősek.', 'Hidat építenénk a patakra, mielőtt még egy szamár belesétál.', 'Új őrtornyot emelünk. A régi magától elfeküdt.']],
    'brushwood' => ['qty' => [6, 12], 'gold' => 6, 'relation' => 7, 'texts' => ['Hidegek az éjszakák, és fogytán a tüzelőnk. Rőzsét kérünk.', 'Három napja esik, és nálunk már a rőzse is úszik.', 'A fazekasaink kemencéi üresen állnak, amíg nincs mivel fűteni.', 'Ünnepi tüzeket gyújtanánk a dombon, de a favágóink megbetegedtek.']],
    'soldiers' => ['qty' => [2, 4], 'gold' => 25, 'relation' => 12, 'texts' => ['Kevesen maradtunk az őrségben. Kölcsön tudtok adni néhány katonát?', 'Vásárt tartunk, és a zsebtolvajok is meghívták magukat. Kellene néhány szigorú tekintet.', 'Adószedő érkezik hozzánk, és a nép nem virággal várja.', 'Aratunk, és közben valakinek a falon is állnia kell.']],
    'rope' => ['qty' => [1, 3], 'gold' => 30, 'relation' => 8, 'texts' => ['A kompunk kötele a végét járja. Tudnátok küldeni egy erősebbet?', 'Harangot emelnénk a toronyba, de a kötelünk a második próbánál feladta.', 'Megáradt a folyó, és a csónakjainkat nincs mivel kikötni.', 'A kútkerék kötele elszakadt, a vödör pedig odalent maradt.']],
    'iron_ore' => ['qty' => [1, 3], 'gold' => 45, 'relation' => 10, 'texts' => ['A kovácsunk tétlenül ül. Vasércet kérünk, ha tudtok nélkülözni.', 'Minden patkónk elkopott, a lovak pedig sértődötten állnak az istállóban.', 'Új kapuvasalást készítünk. A régit valaki eladta.', 'Szögek nélkül nem halad az építkezés, vas nélkül pedig nincs szög.']],
    'coal' => ['qty' => [2, 4], 'gold' => 25, 'relation' => 8, 'texts' => ['Elfogyott a faszén a műhelyben. Meg tudnátok osztani velünk a készletet?', 'A szénégetőink összevesztek, és mindkettő hazament.', 'Az orvosunk faszénnel szűri a vizet, és egyre több a betegünk.', 'Üvegfúvó mester telepedett le nálunk. A kemencéje többet eszik, mint ő.']],
    'backpack' => ['qty' => [1, 2], 'gold' => 45, 'relation' => 9, 'texts' => ['A futáraink zsákja szétszakadt, a levelek fele a sárban végezte.', 'Felderítőket küldünk a hegyekbe, de nincs mibe csomagolniuk.', 'Egy vándortanító indulna tovább a tekercseivel. Szeretnénk, ha tényleg elindulna.', 'Gyógynövényt gyűjtünk a dombokon, és nem győzzük kézben hordani.']],
    'gem' => ['qty' => [1, 1], 'gold' => 160, 'relation' => 14, 'texts' => ['Pecsétgyűrűt készíttetnénk a városatyáknak. Van egy szép ametisztetek?', 'Minervának ajánlanánk egy ékkövet az új templomban.', 'A parancsnokunk leánykérőbe készül, és nem akar üres kézzel menni.', 'Azt mondják, az ametiszt megvéd a részegségtől. Közeleg az ünnep, kipróbálnánk.']],
];
const GAME_REQUEST_CHANCE = 22;
const GAME_REQUESTS_OPEN = 2;
const GAME_REQUEST_DEADLINE = [4, 7];
const GAME_AID_DAYS = 3;
const GAME_AID_XP = 8;

function game_random_virtue(): string
{
    return (string) array_rand(GAME_COMMANDER_VIRTUES);
}

function game_known_garrison(PDO $pdo, int $relation): array
{
    $q = $pdo->prepare('SELECT g.*,d.score FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r JOIN diplomacy_relations d ON d.id=g.relation_id WHERE g.relation_id=? AND h.discovered=1');
    $q->execute([$relation]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('Ezt a helyőrséget még nem ismeritek.');
}

function game_sign_treaty(PDO $pdo, int $relation, string $kind): string
{
    [$name, $need] = GAME_TREATIES[$kind] ?? throw new RuntimeException('Ilyen szerződés nincs.');
    $g = game_known_garrison($pdo, $relation);
    if ((int) $g['score'] < $need) throw new RuntimeException('Ehhez legalább +' . $need . ' kapcsolat kell.');
    $has = $pdo->prepare('SELECT 1 FROM treaties WHERE relation_id=? AND kind=?');
    $has->execute([$relation, $kind]);
    if ($has->fetchColumn()) throw new RuntimeException('Ez a szerződés már érvényben van.');
    if (!game_pay_step($pdo, 'treaty:' . $kind . ':' . $relation, max(1, GAME_TREATY_CSP - game_bonus($pdo, 'treaty')))) return '';
    $pdo->prepare('INSERT INTO treaties(relation_id,kind,day) VALUES(?,?,?)')->execute([$relation, $kind, game_state_int($pdo, 'day_counter')]);
    game_log_event($pdo, game_simulated_time($pdo), 'diplomacy', $name . ' született: ' . $g['name'] . '.');
    return $name . ' aláírva: ' . $g['name'] . '.';
}

/** A felderítés ideje, ha a cél egy átvonulási szerződéses helyőrség közelében van. */
function game_passage_hours(PDO $pdo, int $q, int $r, int $hours): int
{
    foreach ($pdo->query("SELECT g.q,g.r FROM treaties t JOIN npc_garrisons g ON g.relation_id=t.relation_id WHERE t.kind='passage'")->fetchAll(PDO::FETCH_NUM) as [$gq, $gr]) if (game_hex_distance((int) $gq, (int) $gr, $q, $r) <= GAME_PASSAGE_RANGE) return (int) ceil($hours * 2 / 3);
    return $hours;
}

function game_requests_day(PDO $pdo, int $day, string $now): void
{
    $late = $pdo->prepare("SELECT x.id,x.relation_id,g.name FROM requests x JOIN npc_garrisons g ON g.relation_id=x.relation_id WHERE x.status='open' AND x.deadline_day<=?");
    $late->execute([$day]);
    foreach ($late->fetchAll(PDO::FETCH_ASSOC) as $x) {
        $pdo->prepare("UPDATE requests SET status='expired' WHERE id=?")->execute([$x['id']]);
        game_change_relation($pdo, (int) $x['relation_id'], -4);
        game_log_event($pdo, $now, 'warning', $x['name'] . ' hiába várta a segítségeteket. Kapcsolat: −4.');
    }
    foreach ($pdo->query('SELECT t.relation_id,t.kind,d.score,g.name FROM treaties t JOIN diplomacy_relations d ON d.id=t.relation_id JOIN npc_garrisons g ON g.relation_id=t.relation_id')->fetchAll(PDO::FETCH_ASSOC) as $t) {
        [$name, $need] = GAME_TREATIES[$t['kind']];
        if ((int) $t['score'] >= $need - GAME_TREATY_SLACK) continue;
        $pdo->prepare('DELETE FROM treaties WHERE relation_id=? AND kind=?')->execute([$t['relation_id'], $t['kind']]);
        game_log_event($pdo, $now, 'warning', $name . ' felbomlott: ' . $t['name'] . '. Megromlott a kapcsolat.');
    }
    if (!game_is_open($pdo, 'diplomacy')) return;
    if ((int) $pdo->query("SELECT COUNT(*) FROM requests WHERE status='open'")->fetchColumn() >= GAME_REQUESTS_OPEN || random_int(1, 100) > GAME_REQUEST_CHANCE) return;
    $g = $pdo->query("SELECT g.* FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r JOIN diplomacy_relations d ON d.id=g.relation_id WHERE h.discovered=1 AND g.kind<>'capital' AND d.score>-25 AND g.relation_id NOT IN (SELECT relation_id FROM requests WHERE status IN ('open','working')) ORDER BY RANDOM() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if (!$g) return;
    $kind = (string) array_rand(GAME_REQUESTS);
    $rule = GAME_REQUESTS[$kind];
    $qty = random_int(...$rule['qty']);
    $gold = $qty * $rule['gold'] + ($g['trait'] === 'generous' ? 30 : 0);
    $pdo->prepare("INSERT INTO requests(relation_id,kind,qty,gold,relation,offered_day,deadline_day,status) VALUES(?,?,?,?,?,?,?,'open')")->execute([$g['relation_id'], $kind, $qty, $gold, $rule['relation'], $day, $day + random_int(...GAME_REQUEST_DEADLINE)]);
    game_log_event($pdo, $now, 'diplomacy', $g['name'] . ' segítséget kér. A részletek a Diplomácia oldalon vannak.');
}

/** @param int[] $ids csak katonakérésnél */
function game_fulfil_request(PDO $pdo, int $id, array $ids): string
{
    $q = $pdo->prepare("SELECT x.*,g.name FROM requests x JOIN npc_garrisons g ON g.relation_id=x.relation_id WHERE x.id=? AND x.status='open'");
    $q->execute([$id]);
    $x = $q->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('Ez a kérés már nem érvényes.');
    if ($x['kind'] === 'soldiers') {
        if (count($ids) !== (int) $x['qty']) throw new RuntimeException('Pontosan ' . $x['qty'] . ' katonát kérnek.');
        $now = game_simulated_time($pdo);
        $return = (new DateTimeImmutable($now, new DateTimeZone('UTC')))->modify('+' . GAME_AID_DAYS . ' days')->format('Y-m-d H:i:s');
        game_lock_soldiers($pdo, $ids, 'aid', (string) $id, 'working', $now);
        $pdo->prepare("UPDATE soldier_missions SET available_at=? WHERE mission_type='aid' AND mission_ref=?")->execute([$return, (string) $id]);
        $pdo->prepare("UPDATE requests SET status='working',return_at=? WHERE id=?")->execute([$return, $id]);
        return 'A katonáid elindultak ide: ' . $x['name'] . '. ' . GAME_AID_DAYS . ' nap múlva térnek haza a jutalommal.';
    }
    $take = $pdo->prepare('UPDATE items SET qty=qty-? WHERE slug=? AND qty>=?');
    $take->execute([$x['qty'], $x['kind'], $x['qty']]);
    if ($take->rowCount() !== 1) throw new RuntimeException('Nincs ennyi a raktárban.');
    return game_reward_request($pdo, $x);
}

function game_reward_request(PDO $pdo, array $x): string
{
    $pdo->prepare("UPDATE requests SET status='done' WHERE id=?")->execute([$x['id']]);
    game_change_relation($pdo, (int) $x['relation_id'], (int) $x['relation']);
    game_add_gold($pdo, (int) $x['gold'], 'Szomszédok kérései');
    $fame = game_add_prestige($pdo, 'request');
    return $x['name'] . ' hálás a segítségért: +' . game_money((int) $x['gold']) . ', +' . $x['relation'] . ' kapcsolat, +' . $fame . ' hírnév.';
}

/** A kölcsönadott katonák hazatérnek. */
function game_process_aid(PDO $pdo, string $now): void
{
    $q = $pdo->prepare("SELECT x.*,g.name FROM requests x JOIN npc_garrisons g ON g.relation_id=x.relation_id WHERE x.status='working' AND x.return_at<=?");
    $q->execute([$now]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $x) {
        $ids = game_mission_soldiers($pdo, 'aid', (string) $x['id']);
        game_release_mission($pdo, 'aid', (string) $x['id']);
        game_award_xp($pdo, $ids, GAME_AID_XP);
        game_log_event($pdo, (string) $x['return_at'], 'home', 'A kölcsönadott katonák hazaértek, +' . GAME_AID_XP . ' XP fejenként. ' . game_reward_request($pdo, $x));
    }
}

function player_game_ally_schema(PDO $pdo): void
{
    $pdo->exec("ALTER TABLE npc_garrisons ADD COLUMN trait TEXT NOT NULL DEFAULT ''");
    $pdo->exec("CREATE TABLE treaties(relation_id INTEGER NOT NULL,kind TEXT NOT NULL CHECK(kind IN ('trade','passage','aid')),day INTEGER NOT NULL,PRIMARY KEY(relation_id,kind),FOREIGN KEY(relation_id) REFERENCES diplomacy_relations(id))");
    $pdo->exec("CREATE TABLE requests(id INTEGER PRIMARY KEY AUTOINCREMENT,relation_id INTEGER NOT NULL,kind TEXT NOT NULL,qty INTEGER NOT NULL,gold INTEGER NOT NULL,relation INTEGER NOT NULL,offered_day INTEGER NOT NULL,deadline_day INTEGER NOT NULL,return_at TEXT NULL,status TEXT NOT NULL CHECK(status IN ('open','working','done','declined','expired')),FOREIGN KEY(relation_id) REFERENCES diplomacy_relations(id))");
    // A foglalások listája kibővül a szomszédoknak kölcsönadott katonákkal.
    $pdo->exec("CREATE TABLE soldier_missions_new(soldier_id INTEGER PRIMARY KEY,mission_type TEXT NOT NULL CHECK(mission_type IN ('campaign','map_expedition','forest_journey','recruit_training','hospital','training','post','work','aid')),mission_ref TEXT NOT NULL,status TEXT NOT NULL CHECK(status IN ('outbound','at_destination','returning','training','healing','working')),origin_squad INTEGER NOT NULL,started_at TEXT NOT NULL,available_at TEXT NULL,FOREIGN KEY(soldier_id) REFERENCES soldiers(id) ON DELETE CASCADE,FOREIGN KEY(origin_squad) REFERENCES squad_names(squad))");
    $pdo->exec('INSERT INTO soldier_missions_new SELECT soldier_id,mission_type,mission_ref,status,origin_squad,started_at,available_at FROM soldier_missions');
    $pdo->exec('DROP TABLE soldier_missions');
    $pdo->exec('ALTER TABLE soldier_missions_new RENAME TO soldier_missions');
    $pdo->exec('CREATE INDEX idx_soldier_missions_ref ON soldier_missions(mission_type,mission_ref)');
}

function player_game_ally_content(PDO $pdo): void
{
    $set = $pdo->prepare('UPDATE npc_garrisons SET trait=? WHERE q=? AND r=?');
    foreach ($pdo->query("SELECT q,r FROM npc_garrisons WHERE trait=''")->fetchAll(PDO::FETCH_NUM) as [$q, $r]) $set->execute([game_random_virtue(), $q, $r]);
}

/** Követtel küldhető ajándék: ellátmány vagy málhába való tárgy, egyszerre egy darab. @return list<string> */
function game_gift_slugs(): array
{
    return ['supplies', ...array_keys(GAME_PACK_ITEMS)];
}
