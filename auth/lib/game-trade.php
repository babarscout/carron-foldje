<?php
declare(strict_types=1);

// ================================================================
// A VÁNDORKERESKEDŐ ÉS A HÍREK
// A kereskedő az ismert városok és a helyőrség között jár. Amíg itt van, olcsóbban ad el,
// drágábban vesz, és egy gombnyomásra elmondja a híreit. Minden ötödik hír felfedezés.
// ================================================================

/** stay: ennyi napig marad. road: ennyi nap múlva jön újra. news: hírek egy látogatáskor. */
const GAME_MERCHANT = ['stay' => 2, 'road' => [2, 4], 'news' => 3, 'value_every' => 5, 'buy' => 0.8, 'treaty_buy' => 0.7, 'sell' => 1.5];
/** Ezt csak a vándorkereskedő árulja: [vételár, eladási ár]. */
const GAME_MERCHANT_GOODS = ['supplies' => [80, 5]];
const GAME_MERCHANT_NAMES = ['Philon', 'Zosimus', 'Hermeros', 'Trimalchio', 'Barates', 'Onesimus', 'Epaphras', 'Nicanor'];

function game_merchant(PDO $pdo): array
{
    return $pdo->query('SELECT m.*,g.name city,g.q,g.r,g.trait FROM merchant m LEFT JOIN npc_garrisons g ON g.relation_id=m.relation_id WHERE m.id=1')->fetch(PDO::FETCH_ASSOC);
}

/** @return array<string,array{0:int,1:int}> a mai árak: tárgy => [vételár, eladási ár] */
function game_prices(PDO $pdo): array
{
    $off = game_building_level($pdo, 'warehouse') >= 3 ? 0.9 : 1.0;
    $off *= 1 - game_bonus($pdo, 'buy') / 100;
    $more = 1 + game_bonus($pdo, 'sell') / 100;
    // A 0 vételár azt jelenti, hogy a tárgyat a piacon nem árulják, csak megveszik.
    $scale = static fn (array $p): array => [$p[0] ? max((int) floor(round($p[1] * $more, 2)), (int) ceil(round($p[0] * $off, 2))) : 0, (int) floor(round($p[1] * $more, 2))];
    if ($pdo->query('SELECT status FROM merchant WHERE id=1')->fetchColumn() !== 'here') return array_map($scale, GAME_PRICES);
    $buy = $pdo->query("SELECT 1 FROM treaties WHERE kind='trade' LIMIT 1")->fetchColumn() ? GAME_MERCHANT['treaty_buy'] : GAME_MERCHANT['buy'];
    return array_map($scale, array_map(static fn (array $p): array => [(int) ceil(round($p[0] * $buy, 2)), (int) round($p[1] * GAME_MERCHANT['sell'])], GAME_PRICES) + GAME_MERCHANT_GOODS);
}

/** Megérkezés és továbbindulás. */
function game_merchant_day(PDO $pdo, int $day, string $now): void
{
    $m = game_merchant($pdo);
    if ($day < (int) $m['change_day']) return;
    if ($m['status'] === 'away') {
        $pdo->prepare("UPDATE merchant SET status='here',news_told=0,change_day=? WHERE id=1")->execute([$day + GAME_MERCHANT['stay']]);
        game_log_event($pdo, $now, 'pay', $m['name'] . ', a kereskedő megérkezett' . ($m['city'] ? ' (' . $m['city'] . ')' : '') . '. ' . GAME_MERCHANT['stay'] . ' napig marad, és híreket is hozott.');
        return;
    }
    // A következő útja egy másik ismert városba vezet, ha van ilyen.
    $q = $pdo->prepare("SELECT g.relation_id,g.name FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r WHERE h.discovered=1 AND g.kind<>'capital' ORDER BY g.relation_id=?,RANDOM() LIMIT 1");
    $q->execute([(int) $m['relation_id']]);
    $next = $q->fetch(PDO::FETCH_ASSOC);
    $pdo->prepare("UPDATE merchant SET status='away',relation_id=?,change_day=? WHERE id=1")->execute([$next['relation_id'] ?? null, $day + random_int(...GAME_MERCHANT['road'])]);
    game_log_event($pdo, $now, 'home', $m['name'] . ', a kereskedő továbbindult' . ($next ? '. Következő állomása: ' . $next['name'] . ', onnan tér vissza hozzátok.' : '.'));
}

/** Hírek, amelyeket még nem hallottatok: a birodalom eseményei elöl, utána apróságok, tanácsok és szóbeszéd. */
function game_fresh_news(PDO $pdo, int $day): array
{
    $heard = $pdo->query('SELECT title,text FROM news_heard ORDER BY id DESC LIMIT 120')->fetchAll(PDO::FETCH_KEY_PAIR);
    $new = array_values(array_filter(game_news($day), static fn (array $n): bool => !isset($heard[$n['title']])));
    $big = array_values(array_filter($new, static fn (array $n): bool => $n['kind'] !== 'daily'));
    if ($big) return $big[0];
    $roll = random_int(1, 100);
    if ($roll <= 20) return ['kind' => 'tip', 'title' => 'Jó tanács az úton hallottak közül', 'text' => GAME_RUMOR_TIPS[array_rand(GAME_RUMOR_TIPS)]];
    if ($roll <= 45 || !$new) {
        $told = array_flip($pdo->query('SELECT text FROM news_heard')->fetchAll(PDO::FETCH_COLUMN));
        $pool = array_values(array_filter(GAME_RUMOR_CHATTER, static fn (string $t): bool => !isset($told[$t]))) ?: GAME_RUMOR_CHATTER;
        return ['kind' => 'chatter', 'title' => 'Útszéli szóbeszéd', 'text' => $pool[array_rand($pool)]];
    }
    return $new[array_rand($new)];
}

/** A kereskedő elmondja a híreit. @return list<array<string,mixed>> */
function game_hear_merchant(PDO $pdo, int $day): array
{
    $m = game_merchant($pdo);
    if ($m['status'] !== 'here') throw new RuntimeException('A kereskedő most úton van.');
    if ((int) $m['news_told']) throw new RuntimeException('A kereskedő már minden hírét elmondta. A következő útjáról újakat hoz.');
    $home = $pdo->query('SELECT q,r FROM map_hexes WHERE is_home=1')->fetch(PDO::FETCH_ASSOC);
    [$q, $r, $from] = $m['city'] ? [(int) $m['q'], (int) $m['r'], (string) $m['city']] : [(int) $home['q'], (int) $home['r'], 'a helyőrség'];
    $count = GAME_MERCHANT['news'] + (int) ($m['trait'] === 'learned');
    $save = $pdo->prepare('INSERT INTO news_heard(day,kind,title,text,q,r,source) VALUES(?,?,?,?,?,?,?)');
    $told = [];
    for ($i = 1; $i <= $count; $i++) {
        $n = null;
        if (((int) $m['heard'] + $i) % GAME_MERCHANT['value_every'] === 0) {
            // Felfedezés: helyőrség vagy város kétszer akkora eséllyel, mint hegyvonulat vagy kikötő.
            $kinds = ['garrison', 'garrison', 'mountain', 'harbour'];
            shuffle($kinds);
            foreach (array_unique($kinds) as $kind) if ($found = game_rumor_discovery($pdo, $kind, $q, $r, $from)) {
                $n = ['kind' => 'found', 'title' => $found['title'], 'text' => $found['message'], 'q' => $found['q'], 'r' => $found['r']];
                game_log_event($pdo, game_simulated_time($pdo), 'map', $m['name'] . ' híre: ' . $found['message']);
                break;
            }
        }
        $n ??= game_fresh_news($pdo, $day);
        $save->execute([$day, $n['kind'], $n['title'], $n['text'], $n['q'] ?? null, $n['r'] ?? null, $m['name'] . ($m['city'] ? ', ' . $m['city'] : '')]);
        $told[] = $n;
    }
    // A rendes hírei után néha egy tervrajz lapját is hozza a kovácsnak.
    if ($n = game_plan_news($pdo, GAME_PLAN_SOURCES['merchant'], $m['name'] . ', a kereskedő')) {
        $save->execute([$day, $n['kind'], $n['title'], $n['text'], null, null, $m['name'] . ($m['city'] ? ', ' . $m['city'] : '')]);
        $told[] = $n;
    }
    // Máskor csak nyomot hoz: melyik város mestere melyik lapot őrzi.
    elseif ($hint = game_plan_hint($pdo, GAME_PLAN_SOURCES['hint'])) {
        $save->execute([$day, 'plan', 'Nyom egy tervrajzhoz', $hint, null, null, $m['name'] . ($m['city'] ? ', ' . $m['city'] : '')]);
        $told[] = ['kind' => 'plan', 'title' => 'Nyom egy tervrajzhoz', 'text' => $hint];
    }
    $pdo->prepare('UPDATE merchant SET news_told=1,heard=heard+? WHERE id=1')->execute([$count]);
    $pdo->exec('DELETE FROM news_heard WHERE id<=(SELECT MAX(id) FROM news_heard)-60');
    return $told;
}

function player_game_trade_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE merchant(id INTEGER PRIMARY KEY CHECK(id=1),name TEXT NOT NULL,relation_id INTEGER NULL,status TEXT NOT NULL CHECK(status IN ('here','away')),change_day INTEGER NOT NULL,news_told INTEGER NOT NULL DEFAULT 0,heard INTEGER NOT NULL DEFAULT 0,FOREIGN KEY(relation_id) REFERENCES diplomacy_relations(id))");
    $pdo->exec('CREATE TABLE news_heard(id INTEGER PRIMARY KEY AUTOINCREMENT,day INTEGER NOT NULL,kind TEXT NOT NULL,title TEXT NOT NULL,text TEXT NOT NULL,q INTEGER NULL,r INTEGER NULL,source TEXT NOT NULL)');
}

/** A kereskedő az első napon már a helyőrségben van. */
function player_game_trade_content(PDO $pdo): void
{
    $city = $pdo->query("SELECT g.relation_id FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r WHERE h.discovered=1 AND g.kind<>'capital' ORDER BY RANDOM() LIMIT 1")->fetchColumn();
    $pdo->prepare("INSERT INTO merchant(id,name,relation_id,status,change_day) VALUES(1,?,?,'here',?)")->execute([GAME_MERCHANT_NAMES[array_rand(GAME_MERCHANT_NAMES)], $city ?: null, game_state_int($pdo, 'day_counter') + GAME_MERCHANT['stay']]);
}
