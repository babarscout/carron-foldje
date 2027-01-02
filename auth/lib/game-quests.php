<?php
declare(strict_types=1);

// ================================================================
// KÜLDETÉSEK NEHÉZSÉGE, SÜRGŐS HÍREK ÉS TÖRTÉNETEK
// A heti küldetések listája a game-garrison.php-ben van (GAME_QUESTS), itt az látszik, mi kerül hozzájuk.
// Küldetésért relikvia sosem jár; tervlap viszont igen.
// ================================================================

/** Vállalt nehézség: név, a jutalom szorzója, tervlap esélye (%). Ha a feltétel nem teljesül, a broken szorzó jár, és ennyi hírnév vész el. */
const GAME_QUEST_LEVELS = [
    'plain' => ['name' => 'Sima', 'pay' => 1.0, 'plan' => 0, 'broken' => 1.0, 'fame' => 0],
    'hard' => ['name' => 'Nehéz', 'pay' => 1.5, 'plan' => 15, 'broken' => 1.0, 'fame' => 0],
    'honor' => ['name' => 'Becsületbeli', 'pay' => 2.2, 'plan' => 50, 'broken' => 0.5, 'fame' => 5],
];
/** Határidős küldetések: ennyi nap jut rájuk [nehéz, becsületbeli]. Ami nincs itt, ott a sebesültek számítanak. */
const GAME_QUEST_DAYS = ['drill' => [5, 3], 'wood' => [6, 4], 'explore' => [8, 5], 'horses' => [5, 3], 'campaign' => [14, 11],
    'field' => [6, 4], 'mine' => [7, 5], 'raid' => [16, 13], 'envoy' => [6, 4], 'aid' => [12, 8], 'build' => [9, 6], 'forge' => [8, 5], 'grain' => [6, 4], 'timber' => [6, 4], 'ore' => [7, 5], 'ropes' => [6, 4], 'brush' => [5, 3], 'coal' => [6, 4]];
/** Becsületbeli ösvényes küldetésnél legfeljebb ennyi katona mehet egy útra. */
const GAME_QUEST_MEN = 5;

function game_quest_condition(string $kind, string $level): string
{
    if ($level === 'plain') return 'Nincs külön feltétel.';
    if (isset(GAME_QUEST_DAYS[$kind])) return GAME_QUEST_DAYS[$kind][(int) ($level === 'honor')] . ' napon belül legyen kész.';
    return 'Közben senki sem kerülhet kórházba az ösvényekről' . ($level === 'honor' ? ', és egy útra legfeljebb ' . GAME_QUEST_MEN . ' katona mehet.' : '.');
}

/** A vállalható szintek egy küldetéshez, a jutalommal. @return array<string,array<string,mixed>> */
function game_quest_offers(PDO $pdo, string $kind, int $reward): array
{
    $list = [];
    foreach (GAME_QUEST_LEVELS as $key => $l) $list[$key] = ['name' => $l['name'], 'text' => game_quest_condition($kind, $key), 'gold' => game_quest_gold($pdo, $reward, $l['pay']), 'plan' => $l['plan'], 'broken' => $key === 'plain' ? '' : 'Ha nem sikerül, a sima jutalom ' . ($l['broken'] < 1 ? 'fele jár, és ' . $l['fame'] . ' hírnév vész el.' : 'jár.')];
    return $list;
}

function game_quest_gold(PDO $pdo, int $reward, float $scale): int
{
    return (int) round($reward * $scale * (1 + game_bonus($pdo, 'rome') / 100));
}

function game_quest_broken(PDO $pdo, array $q): bool
{
    if ($q['level'] === 'plain') return false;
    if ($q['deadline_day'] !== null) return game_state_int($pdo, 'day_counter') >= (int) $q['deadline_day'];
    return game_state_int($pdo, 'stat_wounded') > (int) $q['start_wounded'] || ($q['level'] === 'honor' && game_state_int($pdo, 'stat_big_trips') > (int) $q['start_big']);
}

/** Rögzíti, melyik küldetés készült el, és sikerült-e a vállalás. Ami kész, azt a későbbi események már nem rontják el. */
function game_quests_watch(PDO $pdo): void
{
    foreach ($pdo->query("SELECT * FROM quests WHERE status='accepted' AND done_day IS NULL")->fetchAll(PDO::FETCH_ASSOC) as $q) {
        $broken = (int) $q['failed'] === 1 || game_quest_broken($pdo, $q);
        $done = game_quest_progress($pdo, $q) >= (int) $q['goal'];
        if ($done || $broken !== ((int) $q['failed'] === 1)) $pdo->prepare('UPDATE quests SET failed=?,done_day=? WHERE id=?')->execute([(int) $broken, $done ? game_state_int($pdo, 'day_counter') : null, $q['id']]);
    }
}

function game_quest_accept(PDO $pdo, array $q, string $level): string
{
    if (!isset(GAME_QUEST_LEVELS[$level])) throw new RuntimeException('Ilyen nehézség nincs.');
    if ((int) $pdo->query("SELECT COUNT(*) FROM quests WHERE status='accepted'")->fetchColumn() >= GAME_QUEST_LIMIT) throw new RuntimeException('Egyszerre legfeljebb ' . GAME_QUEST_LIMIT . ' küldetés lehet folyamatban.');
    $days = GAME_QUEST_DAYS[$q['kind']] ?? null;
    $deadline = $days && $level !== 'plain' ? game_state_int($pdo, 'day_counter') + $days[(int) ($level === 'honor')] : null;
    $set = $pdo->prepare("UPDATE quests SET status='accepted',start_value=?,level=?,deadline_day=?,start_wounded=?,start_big=?,done_day=NULL,failed=0 WHERE id=? AND status='offered'");
    $set->execute([game_quest_counter($pdo, $q['kind']), $level, $deadline, game_state_int($pdo, 'stat_wounded'), game_state_int($pdo, 'stat_big_trips'), $q['id']]);
    if ($set->rowCount() !== 1) throw new RuntimeException('Ezt a küldetést már elfogadtad.');
    return 'Küldetés elfogadva: ' . GAME_QUESTS[$q['kind']]['title'] . ($level === 'plain' ? '.' : ' (' . mb_strtolower(GAME_QUEST_LEVELS[$level]['name']) . '). ' . game_quest_condition($q['kind'], $level));
}

/** Lemondás. A becsületbeli vállalásért hírnévvel kell fizetni. */
function game_quest_drop(PDO $pdo, int $id): string
{
    $q = $pdo->prepare("SELECT * FROM quests WHERE id=? AND status='accepted'");
    $q->execute([$id]);
    $q = $q->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('Ez a küldetés nincs folyamatban.');
    $pdo->prepare("UPDATE quests SET status='offered',start_value=0,level='plain',deadline_day=NULL,done_day=NULL,failed=0 WHERE id=?")->execute([$id]);
    $fame = game_lose_fame($pdo, GAME_QUEST_LEVELS[$q['level']]['fame']);
    return 'Lemondtál a küldetésről. Később újra elfogadhatod.' . ($fame ? ' A becsületbeli vállalás miatt −' . $fame . ' hírnév.' : '');
}

function game_lose_fame(PDO $pdo, int $amount): int
{
    $fame = game_state_int($pdo, 'fame');
    game_set_state($pdo, 'fame', (string) max(0, $fame - $amount));
    return min($fame, $amount);
}

function game_quest_claim(PDO $pdo, array $q): string
{
    if ($q['status'] !== 'accepted') throw new RuntimeException('Ez a küldetés nincs folyamatban.');
    if (game_quest_progress($pdo, $q) < (int) $q['goal']) throw new RuntimeException('A küldetés feltétele még nem teljesült.');
    $rule = GAME_QUESTS[$q['kind']];
    $level = GAME_QUEST_LEVELS[$q['level']];
    $failed = (int) $q['failed'] === 1;
    if ($q['kind'] === 'horses') foreach (array_slice(game_free_horses($pdo), 0, (int) $q['goal']) as $h) $pdo->prepare('DELETE FROM horses WHERE id=?')->execute([$h['id']]);
    if (isset($rule['give'])) game_quest_give($pdo, [$rule['give'] => (int) $q['goal']]);
    $pdo->prepare("UPDATE quests SET status='claimed',claimed_day=? WHERE id=?")->execute([game_state_int($pdo, 'day_counter'), $q['id']]);
    $gold = game_quest_gold($pdo, (int) $q['reward'], $failed ? $level['broken'] : $level['pay']);
    game_add_gold($pdo, $gold, 'Küldetések');
    game_award_commander_xp($pdo, $rule['xp']);
    $fame = game_add_prestige($pdo, $rule['fame']);
    $lost = $failed ? game_lose_fame($pdo, $level['fame']) : 0;
    $page = $failed ? null : game_plan_find($pdo, $level['plan'], 'küldetés: ' . $rule['title']);
    game_log_event($pdo, game_simulated_time($pdo), 'pay', 'Küldetés teljesítve: ' . $rule['title'] . '. Róma jutalma: +' . game_money($gold) . '.');
    return ($failed ? 'A feladat kész, de a vállalás nem sikerült' : 'Róma elégedett') . ': +' . game_money($gold) . ', +' . $rule['xp'] . ' parancsnoki XP, +' . $fame . ' hírnév' . ($lost ? ', −' . $lost . ' hírnév a szószegésért' : '') . '.' . game_quest_page_text($page);
}

function game_quest_page_text(?array $page): string
{
    return $page ? ' Tervlap is járt hozzá: ' . $page['name'] . '.' : '';
}

// ---------------------------------------------------------------- Sürgős hírek

/**
 * give: ezt kell átadni; count: ennyi kell a számlálóból (game_quest_counter) a hír érkezésétől; csp: ennyi CSP-be kerül.
 * A hír 1–2 napig él. Aki nem lép, annak romlik a kapcsolata a kérővel.
 */
const GAME_URGENT = [
    'grain' => ['title' => 'Éhezik a falu', 'text' => 'Jégverés tette tönkre a vetést. Ma este már nincs mit főzni a gyerekeknek.', 'give' => ['supplies' => 3], 'gold' => 90],
    'beasts' => ['title' => 'Vadak a nyájban', 'text' => 'Éjjel falka tört a karámokra. Vadásszátok le őket az ösvényeken, mielőtt visszatérnek.', 'count' => ['hunt', 4], 'gold' => 70],
    'lost' => ['title' => 'Eltűnt a futár', 'text' => 'Tegnap óta nem ért haza egy futár. Járjatok végig egy ösvényt, hátha rátaláltok.', 'count' => ['trip', 1], 'gold' => 60],
    'dam' => ['title' => 'Áttört a gát', 'text' => 'Megáradt a folyó. Farönk kell, hogy a víz ne vigye el a házakat.', 'give' => ['log' => 4], 'gold' => 100],
    'letter' => ['title' => 'Félbemaradt levél', 'text' => 'Kidőlt a futár lova. Valakinek még ma tovább kell vinnie a pecsétes levelet.', 'csp' => 6, 'gold' => 60],
    'well' => ['title' => 'Beomlott a kút', 'text' => 'Egy munkásunk lent rekedt a kútban. Kötél és gerenda kell, de azonnal.', 'give' => ['rope' => 1, 'log' => 2], 'gold' => 90],
    'frost' => ['title' => 'Kihunytak a tüzek', 'text' => 'Elázott az összes tüzelőnk, és a betegeink fáznak. Száraz rőzsét kérünk.', 'give' => ['brushwood' => 8], 'gold' => 70],
    'child' => ['title' => 'Eltűnt egy gyerek', 'text' => 'A molnár kislánya reggel elindult szedret szedni, és nem jött haza. Járjátok végig az erdőt.', 'count' => ['trip', 1], 'gold' => 70],
    'pack' => ['title' => 'Ostromlott karaván', 'text' => 'A kocsijaink az úton állnak, körülöttük vadállatok. Az őrök a szekerek tetejéről kiabálnak segítségért.', 'count' => ['hunt', 5], 'gold' => 90],
    'smith' => ['title' => 'Kihűl a kohó', 'text' => 'Ha a tűz ma éjjel kialszik, a félkész vas a kohóba fagy. Van egy kis faszenetek?', 'give' => ['coal' => 3], 'gold' => 110],
    'plough' => ['title' => 'Törött ekék', 'text' => 'Köves volt a föld, és minden ekénk elpattant. Vasércet kérünk, amíg nem késő vetni.', 'give' => ['iron_ore' => 2], 'gold' => 130],
    'fever' => ['title' => 'Láz a városban', 'text' => 'Egymás után dőlnek ki az emberek. Küldjétek el a felcsert, amíg az orvosunk megérkezik.', 'csp' => 8, 'gold' => 80],
    'judge' => ['title' => 'Kővel a kézben', 'text' => 'Két család egymásnak esett egy birtokhatár miatt. Egy kívülálló szavára talán hallgatnak.', 'csp' => 5, 'gold' => 50],
    'guard' => ['title' => 'Gyakorlatlan őrség', 'text' => 'Holnap szemlét tartanak nálunk, és az újoncaink egymás lábára lépnek. Mutassátok meg nekik, hogyan kell gyakorolni.', 'count' => ['drill', 2], 'gold' => 60],
    'pilgrims' => ['title' => 'Kifosztott zarándokok', 'text' => 'Egy szentélyhez tartó csoportot útközben mindenükből kiforgattak. Étel kell nekik, és egy zsák, amiben elviszik.', 'give' => ['supplies' => 1, 'backpack' => 1], 'gold' => 110],
];
const GAME_URGENT_RULES = ['chance' => 14, 'days' => [1, 2], 'pause' => 3, 'relation' => 10, 'fame' => 3, 'plan' => 30, 'ignored' => -8, 'declined' => -4];

function game_urgent(PDO $pdo): ?array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='urgent'")->fetchColumn(), true) ?: null;
}

function game_urgent_view(PDO $pdo): ?array
{
    $u = game_urgent($pdo);
    if (!$u || !isset(GAME_URGENT[$u['kind']])) return null;
    $rule = GAME_URGENT[$u['kind']];
    $goal = $rule['count'][1] ?? 0;
    $progress = $goal ? min($goal, game_quest_counter($pdo, $rule['count'][0]) - $u['start']) : 0;
    return $u + ['title' => $rule['title'], 'text' => $rule['text'], 'give' => $rule['give'] ?? null, 'csp' => $rule['csp'] ?? 0, 'gold' => $rule['gold'], 'goal' => $goal, 'progress' => $progress, 'unit' => $goal ? GAME_QUESTS[$rule['count'][0]]['unit'] : '', 'task' => $rule['count'][0] ?? '', 'ready' => $goal && $progress >= $goal] + ['gain' => GAME_URGENT_RULES];
}

function game_urgent_day(PDO $pdo, int $day, string $now): void
{
    if ($u = game_urgent_view($pdo)) {
        if ($day < $u['until']) return;
        if ($u['ready']) {
            game_log_event($pdo, $now, 'quest', game_urgent_finish($pdo));
            return;
        }
        game_set_state($pdo, 'urgent', '');
        game_set_state($pdo, 'urgent_next', (string) ($day + GAME_URGENT_RULES['pause']));
        game_change_relation($pdo, $u['relation'], GAME_URGENT_RULES['ignored']);
        game_log_event($pdo, $now, 'warning', $u['name'] . ' hiába várt a segítségre (' . mb_strtolower($u['title']) . '). Kapcsolat: −' . abs(GAME_URGENT_RULES['ignored']) . '.');
        return;
    }
    if (!game_is_open($pdo, 'diplomacy') || $day < game_state_int($pdo, 'urgent_next') || random_int(1, 100) > GAME_URGENT_RULES['chance']) return;
    game_urgent_send($pdo, $day, $now, (string) array_rand(GAME_URGENT));
}

function game_urgent_send(PDO $pdo, int $day, string $now, string $kind): void
{
    $g = $pdo->query("SELECT g.relation_id,g.name FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r WHERE h.discovered=1 AND g.kind<>'capital' ORDER BY RANDOM() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if (!$g) return;
    $rule = GAME_URGENT[$kind];
    game_set_state($pdo, 'urgent', json_encode(['kind' => $kind, 'relation' => (int) $g['relation_id'], 'name' => $g['name'], 'until' => $day + random_int(...GAME_URGENT_RULES['days']), 'start' => isset($rule['count']) ? game_quest_counter($pdo, $rule['count'][0]) : 0], JSON_UNESCAPED_UNICODE));
    game_log_event($pdo, $now, 'warning', 'Sürgős hír innen: ' . $g['name'] . '. ' . $rule['title'] . '! A Küldetések oldalon válaszolhatsz.');
    game_mail($pdo, $now, 'urgent', 'Sürgős hír: ' . $g['name'], $rule['title'] . '! ' . $g['name'] . ' a segítségedet kéri. A Küldetések oldalon eldöntheted, mit teszel, de nem várnak sokáig.', 'quests');
}

/** Segítesz: átadja, ami kell, vagy lezárja a teljesített feladatot. A CSP egyesével fogy; üres szöveg: még nincs kész. */
function game_urgent_help(PDO $pdo): string
{
    $u = game_urgent_view($pdo) ?? throw new RuntimeException('Ez a hír már nem érvényes.');
    if ($u['goal'] && !$u['ready']) throw new RuntimeException('Ez még nincs kész: ' . $u['progress'] . '/' . $u['goal'] . ' ' . $u['unit'] . '.');
    if ($u['give']) game_quest_give($pdo, $u['give']);
    if ($u['csp'] && !game_pay_step($pdo, 'urgent:' . $u['until'], $u['csp'])) return '';
    return game_urgent_finish($pdo);
}

function game_urgent_finish(PDO $pdo): string
{
    $u = game_urgent_view($pdo);
    game_set_state($pdo, 'urgent', '');
    game_set_state($pdo, 'urgent_next', (string) (game_state_int($pdo, 'day_counter') + GAME_URGENT_RULES['pause']));
    $gold = game_quest_gold($pdo, $u['gold'], 1);
    game_add_gold($pdo, $gold, 'Sürgős kérések');
    game_change_relation($pdo, $u['relation'], GAME_URGENT_RULES['relation']);
    game_set_state($pdo, 'fame', (string) (game_state_int($pdo, 'fame') + GAME_URGENT_RULES['fame']));
    $page = game_plan_find($pdo, GAME_URGENT_RULES['plan'], 'sürgős segítség: ' . $u['name']);
    return $u['name'] . ' nem felejti el, hogy ott voltál: +' . game_money($gold) . ', +' . GAME_URGENT_RULES['relation'] . ' kapcsolat, +' . GAME_URGENT_RULES['fame'] . ' hírnév.' . game_quest_page_text($page);
}

function game_urgent_decline(PDO $pdo): string
{
    $u = game_urgent($pdo) ?? throw new RuntimeException('Ez a hír már nem érvényes.');
    game_set_state($pdo, 'urgent', '');
    game_set_state($pdo, 'urgent_next', (string) (game_state_int($pdo, 'day_counter') + GAME_URGENT_RULES['pause']));
    game_change_relation($pdo, (int) $u['relation'], GAME_URGENT_RULES['declined']);
    return 'Megüzented, hogy most nem tudsz segíteni. Kapcsolat: −' . abs(GAME_URGENT_RULES['declined']) . '.';
}

/** Tárgyak átadása a raktárból. @param array<string,int> $items */
function game_quest_give(PDO $pdo, array $items): void
{
    $take = $pdo->prepare('UPDATE items SET qty=qty-? WHERE slug=? AND qty>=?');
    foreach ($items as $slug => $n) {
        $take->execute([$n, $slug, $n]);
        if ($take->rowCount() === 1) continue;
        $name = $pdo->prepare('SELECT name FROM items WHERE slug=?');
        $name->execute([$slug]);
        throw new RuntimeException('Ennyi kell a raktárból: ' . $n . ' ' . mb_strtolower((string) $name->fetchColumn()) . '.');
    }
}

// ---------------------------------------------------------------- Történetek: egymásra épülő feladatok, a végén döntéssel

/** level: a parancsnok szükséges szintje; rest: ennyi nap múlva kezdődhet a következő; gold: ennyi ezüst jár minden lépés után. */
const GAME_SAGA_RULES = ['level' => 2, 'rest' => 10, 'gold' => 30, 'xp' => 1];
/**
 * steps: [cím, szöveg, feladat]. Feladat: count = [számláló, mennyi], give = tárgyak a raktárból, csp = CSP.
 * ends: [cím, szöveg, jutalom]. Jutalom: gold, fame, morale, xp (minden katonának), relation (a legközelebbi ismert szomszédnál), supplies, plan (egy tervlap).
 */
const GAME_SAGAS = [
    'courier' => ['title' => 'A véres levél', 'text' => 'Egy gazdátlan ló áll a kapuban. A nyeregtáskában feltört pecsétű levél, rajta alvadt vér.', 'steps' => [
        ['A futár nyomában', 'A ló az erdő felől jött. Járjatok végig egy ösvényt, és keressétek meg a gazdáját.', ['count' => ['trip', 1]]],
        ['Farkasok a nyomon', 'A futár él, de egy fára menekült a farkasok elől. Tisztítsátok meg az utat hazafelé.', ['count' => ['hunt', 4]]],
        ['A titkos írás', 'A levél titkosírással készült. Ülj neki a gyertya mellett, és fejtsd meg.', ['csp' => 6]],
        ['A találkozó', 'A levél egy tisztásra hív valakit. Menjetek oda ti is.', ['count' => ['trip', 1]]],
    ], 'end' => 'A tisztáson egy római tiszt várt, aki a kovácsok titkait árulta a barbároknak. A tervek most nálad vannak, és ő az életéért könyörög.', 'ends' => [
        ['Rómába küldöd láncra verve', 'A senatus ítélkezik felette.', ['fame' => 14, 'gold' => 80]],
        ['Megtartod a terveket', 'A lapok a te kovácsodnál jó helyen lesznek.', ['plan' => 1]],
        ['Elengeded, ha mindent elmond', 'Neveket mond, és a szomszédod hálás a figyelmeztetésért.', ['relation' => 15, 'gold' => 50]],
    ]],
    'mill' => ['title' => 'A leégett malom', 'text' => 'Füst száll a folyó felől. Egy lisztes arcú öregember kér bebocsátást: leégett a malma, és nem véletlenül.', 'steps' => [
        ['Tető a feje fölé', 'Az új malomhoz gerenda kell. Küldj szakaszt fát vágni.', ['count' => ['wood', 1]]],
        ['Gerendák', 'Adjátok át a farönköket az építőknek.', ['give' => ['log' => 4]]],
        ['Nyomok a hamuban', 'A hamuban szandálnyomok vezetnek az erdőbe. Kövessétek őket.', ['count' => ['trip', 1]]],
        ['Kenyér mindenkinek', 'Amíg a kő nem forog, a falunak enni kell. Két láda ellátmány kitart az aratásig.', ['give' => ['supplies' => 2]]],
    ], 'end' => 'A malom újra őröl. A gyújtogató a molnár saját fia, aki légiós akart lenni, és nem engedték el otthonról.', 'ends' => [
        ['Beállhat közétek dolgozni', 'A katonák meghatódnak, hogy van második esély.', ['morale' => 8]],
        ['A törvény szerint ítélsz', 'Szigorú vagy, de igazságos. Ezt Rómában is megjegyzik.', ['fame' => 12]],
        ['Az apjára bízod', 'A molnár évekig nem felejti el neked, és liszttel fizet.', ['supplies' => 5, 'gold' => 40]],
    ]],
    'wolf' => ['title' => 'A Fekete Farkas', 'text' => 'A pásztorok egy fekete farkasról suttognak, amelyet nem fog a nyíl. Az embereid közül is többen félnek kimenni este.', 'steps' => [
        ['A falka', 'Kezdjétek a kisebb falkákkal, amelyek neki hajtják a vadat.', ['count' => ['hunt', 5]]],
        ['Biztos kézzel', 'Félő kézből félremegy a nyíl. Gyakoroltasd a katonákat.', ['count' => ['drill', 3]]],
        ['Csapdák', 'Kötél és rőzse kell a veremhez.', ['give' => ['rope' => 1, 'brushwood' => 4]]],
        ['Éjszakai vadászat', 'Eljött a nap. Hajtsátok fel az erdőt.', ['count' => ['hunt', 6]]],
    ], 'end' => 'A Fekete Farkas egy öreg, fél szemű állat volt. A barlangjában ott hevert egy rég eltűnt kovács málhája is.', 'ends' => [
        ['Lakoma a tűz körül', 'Senki sem fél többé a sötétben.', ['morale' => 6, 'xp' => 4]],
        ['A bundát Rómának ajándékozod', 'A császár udvarában mesélnek rólad.', ['fame' => 10, 'gold' => 90]],
        ['Átkutatjátok a málhát', 'Zsíros bőrtokban összehajtott lapok.', ['plan' => 1]],
    ]],
    'road' => ['title' => 'Az elveszett út', 'text' => 'Egy vándor régi követ hozott a kapuhoz. A felirat szerint erre vezetett Caesar egyik útja, de a térképen semmi sincs.', 'steps' => [
        ['Az első mérföldkő', 'Derítsetek fel egy új területet, és keressétek a kövek nyomát.', ['count' => ['explore', 1]]],
        ['Benőtte a bozót', 'Az út az erdőben folytatódik. Járjátok végig.', ['count' => ['trip', 1]]],
        ['Híd a patakon', 'A régi híd leomlott. Farönk és kötél kell az újhoz.', ['give' => ['log' => 3, 'rope' => 1]]],
        ['A légió raktára', 'Az út végén befalazott pince. Óvatosan, kőről kőre bontsátok ki.', ['csp' => 8]],
    ], 'end' => 'A falban Caesar hadmérnökeinek ládája volt: pénz, szerszámok és egy köteg rajz. Hárman három dolgot tanácsolnak.', 'ends' => [
        ['Megnyitod az utat mindenkinek', 'A kereskedők és a szomszédok áldják a neved.', ['relation' => 12, 'fame' => 8]],
        ['Kiosztod a pénzt a katonáknak', 'Ők ásták ki, őket illeti.', ['morale' => 7, 'gold' => 60]],
        ['A rajzokat a kovácshoz viszed', 'Százéves mesterség, és most a tiétek.', ['plan' => 1]],
    ]],
    'bell' => ['title' => 'A víz alatti harang', 'text' => 'Szélcsendes estéken kongás hallatszik a mocsár felől. A halászok szerint egy elsüllyedt szentély szól, és mindig baj előtt.', 'steps' => [
        ['A mocsár széle', 'Előbb tudni kell, merre van szilárd talaj. Derítsetek fel egy új területet.', ['count' => ['explore', 1]]],
        ['Pallók a lápon', 'Farönkből utat raktok a mocsáron át.', ['give' => ['log' => 4]]],
        ['Vaddisznók a nádasban', 'A nádasban vadak tanyáznak, és nem örülnek nektek.', ['count' => ['boar', 2]]],
        ['Kötélen a mélybe', 'Valakinek le kell ereszkednie. Két kötél kell: egy neki, egy a harangnak.', ['give' => ['rope' => 2]]],
    ], 'end' => 'A harang egy régi gall szentélyé volt. A falu öregjei sírva fakadnak, amikor meglátják. A bronz viszont sokat ér, és Rómában is érdekelne valakit.', 'ends' => [
        ['Visszaadod a falunak', 'Este az egész környék hallja, és tudja, kinek köszönheti.', ['relation' => 16, 'morale' => 3]],
        ['Rómába küldöd', 'Egy templomban kap helyet, a neveddel a talapzatán.', ['fame' => 15]],
        ['Eladod a bronzot', 'A fazekasok és rézművesek egymásra licitálnak.', ['gold' => 190]],
    ]],
    'deserter' => ['title' => 'A szökevény', 'text' => 'Éjjel egy rongyos férfi kért kenyeret a kapunál. Amikor az őr a nevét kérdezte, elszaladt, de a karján ott volt egy légió jele.', 'steps' => [
        ['Lábnyomok', 'Friss nyomok vezetnek az erdőbe. Járjatok végig egy ösvényt.', ['count' => ['trip', 1]]],
        ['Étel a fatörzsben', 'Ha enni kap, talán nem fél tőletek. Tegyetek ki neki egy láda ellátmányt.', ['give' => ['supplies' => 1]]],
        ['Akik őt keresik', 'Mások is a nyomában vannak, és a kutyáik inkább farkasok. Tartsátok távol őket.', ['count' => ['wolf', 3]]],
        ['Beszélgetés', 'Végre leül a tűzhöz. Hosszú történet lesz, hallgasd végig.', ['csp' => 6]],
    ], 'end' => 'A férfi nem gyávaságból szökött meg. Látta, hogy a parancsnoka lopja a zsoldot, és meg akarták ölni miatta. Bizonyítéka is van.', 'ends' => [
        ['Megírod Rómának az igazat', 'A tolvaj parancsnokot elviszik, a férfi szabad.', ['fame' => 16]],
        ['Megegyezel a parancsnokkal', 'Fizet a hallgatásodért. A katonáid közül többen félrenéznek.', ['gold' => 240, 'morale' => -4]],
        ['Befogadod a tábor szolgái közé', 'Este mesél, nappal tanít: húsz év szolgálat van mögötte.', ['xp' => 6, 'morale' => 3]],
    ]],
    'bridge' => ['title' => 'Az ördög hídja', 'text' => 'Háromszor építették fel a folyón a hidat, és háromszor omlott le éjszaka. A falubeliek szerint a folyó istene nem akarja.', 'steps' => [
        ['Kimenni és megnézni', 'Az őrjárat szerint nem isten az, hanem fűrész. Járjatok végig egy ösvényt a folyó mentén.', ['count' => ['trip', 1]]],
        ['Negyedszer is', 'Küldj csapatot fát vágni az új hídhoz.', ['count' => ['wood', 1]]],
        ['Őrség a parton', 'Az építőket meg kell védeni. Gyakoroltasd az embereket az éjszakai szolgálatra.', ['count' => ['drill', 3]]],
        ['Lesben', 'Éjfélkor fűrészelés hallatszik. Csendben közelítsétek meg őket.', ['csp' => 7]],
    ], 'end' => 'A révész volt az, a két fiával. A híd elvenné a kenyerüket, ezért rombolták le minden éjjel.', 'ends' => [
        ['A révészből hídőr lesz', 'Vámot szed, és a felét neked adja.', ['gold' => 120, 'relation' => 8]],
        ['Ő fizeti meg a károkat', 'A falu tapsol, a révész elköltözik.', ['gold' => 170]],
        ['Megkegyelmezel neki', 'A híd áll, és a folyó mindkét partján rólad beszélnek.', ['fame' => 12, 'morale' => 3]],
    ]],
    'ghost' => ['title' => 'A kilencedik katona', 'text' => 'Hosszú menetek után az emberek esküsznek rá, hogy eggyel többen vannak. Valaki mindig ott lépked a sor végén.', 'steps' => [
        ['Létszámellenőrzés', 'Vigyél ki egy szakaszt, és számoljátok meg egymást minden állomáson.', ['count' => ['trip', 1]]],
        ['A névsor', 'A régi raktárkönyvekben utána kell nézni, ki szolgált itt előttetek.', ['csp' => 5]],
        ['Kopott sisak', 'Egy név hiányzik a halottak közül. Keressétek meg, hol veszett el: derítsetek fel egy új területet.', ['count' => ['explore', 1]]],
        ['Máglya', 'Megtaláltátok a csontjait. Adjátok meg neki, ami egy katonának jár.', ['give' => ['brushwood' => 8]]],
    ], 'end' => 'A férfit Gaius Rutiliusnak hívták, és hatvan éve hazafelé tartott a szabadságos levelével. A levelet a felesége írta, és sosem kapott rá választ.', 'ends' => [
        ['Megkeresteted az unokáit', 'Egy asszony Arelatéból hosszú levélben köszöni meg.', ['fame' => 13, 'gold' => 40]],
        ['Sírkövet állítasz neki az út mellé', 'Aki elmegy mellette, megérinti. Azóta nyolcan vannak a sorban.', ['morale' => 8]],
        ['Felolvasod a levelet a tábornak', 'Aznap este mindenki hazaír.', ['morale' => 5, 'xp' => 3]],
    ]],
    'bees' => ['title' => 'Mézháború', 'text' => 'Két falu méhészei egymást vádolja: valaki éjjelente kaptárakat lop. Holnap kapákkal állnának egymásnak.', 'steps' => [
        ['Béke estig', 'Beszélj mindkét falu öregjeivel, mielőtt elindulnak.', ['csp' => 4]],
        ['Mancsnyomok', 'A kaptárak körül nem emberi nyomok vannak. Menjetek utánuk az erdőbe.', ['count' => ['trip', 1]]],
        ['Vadak a méz körül', 'Az illat minden állatot odacsalt. Űzzétek el őket.', ['count' => ['hunt', 5]]],
        ['Új kerítés', 'Hogy ne kezdődjön elölről: farönk és kötél a kerítéshez.', ['give' => ['log' => 2, 'rope' => 1]]],
    ], 'end' => 'A tolvaj egy öreg medve volt, akit már a tél előtt sem láttak vadászni. A két falu zavartan áll egymással szemben, kapával a kézben.', 'ends' => [
        ['Közös lakomát hirdetsz', 'Méz, sör és bocsánatkérés, ebben a sorrendben.', ['relation' => 12, 'morale' => 4]],
        ['Mézet kérsz a fáradságért', 'A piacon arany árat adnak érte.', ['gold' => 160]],
        ['Mézzel töltitek fel a raktárt', 'Télen is eláll, és mindenki szereti.', ['supplies' => 6]],
    ]],
    'eagle' => ['title' => 'A sas árnyéka', 'text' => 'Egy haldokló öreg germán azt állítja, tudja, hová ástak el egy légiós jelvényt Varus csatája után.', 'steps' => [
        ['Az öreg térképe', 'A rajz kopott, és három nyelven van megírva. Fejtsd meg.', ['csp' => 6]],
        ['Idegen föld', 'A jelek egy ismeretlen vidékre mutatnak. Derítsétek fel.', ['count' => ['explore', 2]]],
        ['Az őrzők', 'A hely körül farkasok élnek. Az öreg szerint nem véletlenül.', ['count' => ['wolf', 4]]],
        ['Ásni kell', 'Kötéllel és farönkkel támasszátok meg a gödröt.', ['give' => ['log' => 3, 'rope' => 1]]],
    ], 'end' => 'Nem sas volt, hanem egy cohors kisebb jelvénye. De negyven éve senki sem látott ilyet, és a rúdján ott van a hordozója neve.', 'ends' => [
        ['Visszaküldöd a császárnak', 'Claudius maga írja alá a köszönőlevelet.', ['fame' => 20]],
        ['A tábor közepén állítod fel', 'Aki előtte áll őrségben, egyenesebben tartja magát.', ['morale' => 9]],
        ['A hordozó családjának adod', 'Szegény emberek, de a fiuk kiváló kovács volt: a rajzait neked ajándékozzák.', ['plan' => 1, 'fame' => 4]],
    ]],
    'winterking' => ['title' => 'A kisfiú, aki király', 'text' => 'Egy tízéves fiú kopogtat a kapun, fején fűzfakorona. Azt mondja, az apja törzsfő volt, és a nagybátyja meg akarja ölni.', 'steps' => [
        ['Hely a tűznél', 'Előbb egyen valamit. Egy láda ellátmány az ő embereinek is jut.', ['give' => ['supplies' => 2]]],
        ['Az utána küldöttek', 'Vadászok járnak az erdőben, és nem vadat keresnek. Tisztítsátok meg az utakat.', ['count' => ['hunt', 5]]],
        ['Kardot fog', 'A fiú minden reggel ott áll a gyakorlótér szélén. Gyakoroltass vele és a katonákkal.', ['count' => ['drill', 4]]],
        ['Követség', 'Írj a nagybátyjának. Minden szónak súlya van.', ['csp' => 7]],
    ], 'end' => 'A nagybácsi tárgyalni akar. Hatvan harcossal jött, de a fegyverüket letették a folyó túlsó partján.', 'ends' => [
        ['A fiú hazamegy, őrséggel', 'Hálás király lesz belőle, és jó szomszéd.', ['relation' => 20]],
        ['Rómába küldöd, tanulni', 'A palotában szeretik az ilyen túszokat, és azt is, aki küldi.', ['fame' => 15, 'gold' => 60]],
        ['Itt marad, amíg felnő', 'Kovácsinasnak áll. A törzse rajzait fejből tudja.', ['plan' => 1, 'morale' => 2]],
    ]],
    'coin' => ['title' => 'Hamis ezüst', 'text' => 'A zsoldból visszakapott érmék közül néhány túl könnyű. Valaki a környéken pénzt hamisít.', 'steps' => [
        ['Harapáspróba', 'Nézd át a kasszát egyenként. Unalmas munka, de valakinek meg kell csinálnia.', ['csp' => 6]],
        ['A szénégetők', 'Hamisításhoz sok szén kell. A favágók mindent látnak: küldj közéjük csapatot fát vágni.', ['count' => ['wood', 1]]],
        ['A barlang', 'Füst száll egy hegyoldalból. Járjatok végig egy ösvényt arrafelé.', ['count' => ['trip', 1]]],
        ['Csali', 'Az üstökhöz ón és érc kell nekik. Küldjetek vasércet, és kövessétek a szekeret.', ['give' => ['iron_ore' => 1]]],
    ], 'end' => 'A hamisító egykori pénzverdei mester, akit ártatlanul küldtek el Lugdunumból. A keze munkája jobb, mint az igazi.', 'ends' => [
        ['Átadod a helytartónak', 'A jutalom szép kerek összeg, valódi ezüstben.', ['gold' => 150, 'fame' => 6]],
        ['A kovácsműhelybe kerül', 'Ért a fémhez, és tudja, mivel tartozik.', ['plan' => 1]],
        ['Megírod Lugdunumnak, hogy ártatlan volt', 'Visszakapja a helyét. A pénzverde nem felejt.', ['fame' => 12, 'relation' => 6]],
    ]],
];

/** @return array{key?:string,step?:int,start?:int,done?:list<string>,next?:int} */
function game_saga(PDO $pdo): array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='saga'")->fetchColumn(), true) ?: [];
}

/** A mostani vagy a következő történet a felületnek; null, ha most nincs. */
function game_saga_view(PDO $pdo): ?array
{
    $s = game_saga($pdo);
    $level = (int) $pdo->query('SELECT level FROM commander WHERE id=1')->fetchColumn();
    if ($level < GAME_SAGA_RULES['level']) return null;
    if (!isset($s['key'])) return ['wait' => max(0, ($s['next'] ?? 0) - game_state_int($pdo, 'day_counter'))] + (($s['next'] ?? 0) > game_state_int($pdo, 'day_counter') ? [] : array_intersect_key(GAME_SAGAS[$key = game_saga_next($s)], ['title' => 1, 'text' => 1]) + ['key' => $key, 'step' => -1]);
    $saga = GAME_SAGAS[$s['key']];
    $view = ['key' => $s['key'], 'title' => $saga['title'], 'text' => $saga['text'], 'step' => $s['step'], 'steps' => array_column($saga['steps'], 0), 'gold' => GAME_SAGA_RULES['gold']];
    if ($s['step'] >= count($saga['steps'])) return $view + ['end' => $saga['end'], 'ends' => array_map(static fn (array $e): array => ['name' => $e[0], 'text' => $e[1], 'gain' => $e[2]], $saga['ends']), 'smithy' => game_is_open($pdo, 'smithy')];
    [$name, $text, $task] = $saga['steps'][$s['step']];
    $goal = $task['count'][1] ?? 0;
    $progress = $goal ? min($goal, game_quest_counter($pdo, $task['count'][0]) - $s['start']) : 0;
    return $view + ['name' => $name, 'story' => $text, 'goal' => $goal, 'progress' => $progress, 'unit' => $goal ? GAME_QUESTS[$task['count'][0]]['unit'] : '', 'kind' => $task['count'][0] ?? '', 'give' => $task['give'] ?? null, 'csp' => $task['csp'] ?? 0, 'ready' => $goal && $progress >= $goal];
}

/** Előbb azok jönnek, amelyeket még nem játszottatok; ha mind megvolt, kezdődnek elölről. */
function game_saga_next(array $s): string
{
    $done = $s['done'] ?? [];
    $keys = array_keys(GAME_SAGAS);
    $left = array_values(array_diff($keys, array_slice($done, intdiv(count($done), count($keys)) * count($keys))));
    return $left[count($done) % count($left)];
}

function game_saga_enter(PDO $pdo, array $s, int $step): void
{
    $task = GAME_SAGAS[$s['key']]['steps'][$step][2] ?? [];
    game_set_state($pdo, 'saga', json_encode(['step' => $step, 'start' => isset($task['count']) ? game_quest_counter($pdo, $task['count'][0]) : 0] + $s));
}

function game_saga_start(PDO $pdo): string
{
    $v = game_saga_view($pdo);
    if (!$v || ($v['step'] ?? 0) !== -1) throw new RuntimeException('Most nincs új történet.');
    game_saga_enter($pdo, ['key' => $v['key']] + array_diff_key(game_saga($pdo), ['step' => 1, 'start' => 1]), 0);
    return 'Elkezdődött: ' . $v['title'] . '.';
}

/** A mostani lépés lezárása. Üres szöveg: a CSP-s munka még tart. */
function game_saga_step(PDO $pdo): string
{
    $s = game_saga($pdo);
    $v = game_saga_view($pdo);
    if (!$v || !isset($s['key'], $v['name'])) throw new RuntimeException('Ennek a történetnek most nincs ilyen lépése.');
    if ($v['goal'] && !$v['ready']) throw new RuntimeException('Ez még nincs kész: ' . $v['progress'] . '/' . $v['goal'] . ' ' . $v['unit'] . '.');
    if ($v['give']) game_quest_give($pdo, $v['give']);
    if ($v['csp'] && !game_pay_step($pdo, 'saga:' . $s['key'] . ':' . $s['step'], $v['csp'])) return '';
    game_add_gold($pdo, GAME_SAGA_RULES['gold'], 'Történetek');
    game_award_commander_xp($pdo, GAME_SAGA_RULES['xp']);
    game_saga_enter($pdo, $s, $s['step'] + 1);
    return $v['name'] . ': kész. +' . game_money(GAME_SAGA_RULES['gold']) . ', +' . GAME_SAGA_RULES['xp'] . ' parancsnoki XP.';
}

function game_saga_choose(PDO $pdo, int $choice): string
{
    $s = game_saga($pdo);
    $saga = GAME_SAGAS[$s['key'] ?? ''] ?? null;
    if (!$saga || $s['step'] < count($saga['steps'])) throw new RuntimeException('A történet még nem ért a végére.');
    [$name, , $gain] = $saga['ends'][$choice] ?? throw new RuntimeException('Válassz a lehetőségek közül.');
    $got = [];
    $men = array_map('intval', $pdo->query('SELECT id FROM soldiers')->fetchAll(PDO::FETCH_COLUMN));
    if (isset($gain['plan'])) {
        $page = game_plan_find($pdo, 100, 'történet: ' . $saga['title']);
        if ($page) $got[] = 'tervlap: ' . $page['name']; else $gain['gold'] = ($gain['gold'] ?? 0) + 150;
    }
    if (isset($gain['relation'])) {
        $g = $pdo->query("SELECT g.relation_id,g.name FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r JOIN map_hexes o ON o.is_home=1 WHERE h.discovered=1 AND g.kind<>'capital' ORDER BY MAX(ABS(g.q-o.q),ABS(g.r-o.r),ABS(g.q+g.r-o.q-o.r)),g.relation_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($g) { game_change_relation($pdo, (int) $g['relation_id'], $gain['relation']); $got[] = '+' . $gain['relation'] . ' kapcsolat (' . $g['name'] . ')'; }
        else $gain['fame'] = ($gain['fame'] ?? 0) + 6;
    }
    if (isset($gain['gold'])) { $gold = game_quest_gold($pdo, $gain['gold'], 1); game_add_gold($pdo, $gold, 'Történetek'); $got[] = '+' . game_money($gold); }
    if (isset($gain['fame'])) { game_set_state($pdo, 'fame', (string) (game_state_int($pdo, 'fame') + $gain['fame'])); $got[] = '+' . $gain['fame'] . ' hírnév'; }
    if (isset($gain['morale'])) { game_change_morale($pdo, $men, $gain['morale']); $got[] = ($gain['morale'] < 0 ? '−' : '+') . abs($gain['morale']) . ' morál mindenkinek'; }
    if (isset($gain['xp'])) { game_award_xp($pdo, $men, $gain['xp']); $got[] = '+' . $gain['xp'] . ' XP minden katonának'; }
    if (isset($gain['supplies'])) $got[] = '+' . game_store_item($pdo, 'supplies', $gain['supplies']) . ' láda ellátmány';
    game_set_state($pdo, 'saga', json_encode(['done' => [...($s['done'] ?? []), $s['key']], 'next' => game_state_int($pdo, 'day_counter') + GAME_SAGA_RULES['rest']]));
    game_life_note($pdo, 'place', $saga['title'] . ': ' . mb_strtolower(mb_substr($name, 0, 1)) . mb_substr($name, 1) . '.');
    game_log_event($pdo, game_simulated_time($pdo), 'quest', 'Lezárult történet: ' . $saga['title'] . '. ' . implode(', ', $got) . '.');
    return $name . '. ' . implode(', ', $got) . '.';
}

// ---------------------------------------------------------------- v22 -> v23

function player_game_v23_schema(PDO $pdo): void
{
    foreach (["level TEXT NOT NULL DEFAULT 'plain'", 'deadline_day INTEGER NULL', 'start_wounded INTEGER NOT NULL DEFAULT 0', 'start_big INTEGER NOT NULL DEFAULT 0', 'done_day INTEGER NULL', 'failed INTEGER NOT NULL DEFAULT 0'] as $column) $pdo->exec('ALTER TABLE quests ADD COLUMN ' . $column);
    $pdo->exec('ALTER TABLE campaign_assignments ADD COLUMN ally_id INTEGER NULL');
    $pdo->exec('ALTER TABLE campaign_assignments ADD COLUMN ally_men INTEGER NOT NULL DEFAULT 0');
}

function player_game_v23_content(PDO $pdo): void
{
    game_gear_items($pdo);
    game_set_state($pdo, 'talents', '[]');
    game_set_state($pdo, 'saga', '{}');
    game_set_state($pdo, 'urgent', '');
}

function player_game_migrate_v22_to_v23(PDO $pdo): void
{
    player_game_v23_schema($pdo);
    player_game_v23_content($pdo);
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([23]);
}
