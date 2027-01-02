<?php
declare(strict_types=1);

// Szükséges hozzá: game-rules.php, game-economy.php és game-supply.php.

/** A küldetésfoglalás a katonarekord módosítása nélkül kizárja a párhuzamos bevetést. */
function game_lock_soldiers(PDO $pdo, array $soldierIds, string $type, string $ref, string $status, string $startedAt): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $soldierIds), static fn (int $id): bool => $id > 0)));
    if (!$ids) throw new RuntimeException('A küldetéshez nem tartozik katona.');
    // Aki kimegy a kapun, annak a beásása elvész (game-army.php).
    if ($type === 'work' || in_array($type, GAME_ROAD_MISSIONS, true)) game_dug_leave($pdo, $ids);
    $insert = $pdo->prepare('INSERT INTO soldier_missions(soldier_id,mission_type,mission_ref,status,origin_squad,started_at) SELECT id,?,?,?,?,? FROM soldiers WHERE id=? AND NOT EXISTS(SELECT 1 FROM soldier_missions WHERE soldier_id=?)');
    foreach ($ids as $id) {
        $squad = $pdo->prepare('SELECT squad FROM soldiers WHERE id=?');
        $squad->execute([$id]);
        $origin = $squad->fetchColumn();
        if ($origin === false) throw new RuntimeException('Egy kijelölt katona nem található.');
        $insert->execute([$type, $ref, $status, (int) $origin, $startedAt, $id, $id]);
        if ($insert->rowCount() !== 1) throw new RuntimeException('Egy kijelölt katona már másik feladaton van.');
    }
}

function game_release_mission(PDO $pdo, string $type, string $ref): void
{
    $q = $pdo->prepare('DELETE FROM soldier_missions WHERE mission_type=? AND mission_ref=?');
    $q->execute([$type, $ref]);
}

function game_simulated_time(PDO $pdo): string
{
    $value = $pdo->query("SELECT v FROM game_state WHERE k='sim_time'")->fetchColumn();
    if (!is_string($value) || $value === '') throw new RuntimeException('A játékszimuláció órája hiányzik.');
    return $value;
}

function game_time_plus_day(string $time): string
{
    return (new DateTimeImmutable($time, new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d H:i:s');
}

/** Egy admin kérés egyetlen szimulált napot dolgoz fel, az ismételt kérés az előző eredményt adja. */
function game_simulate_day(PDO $pdo, string $requestId): array
{
    if (!preg_match('/^[a-f0-9]{32}$/D', $requestId)) throw new InvalidArgumentException('Érvénytelen szimulációs kérésazonosító.');
    $pdo->beginTransaction();
    try {
        $old = $pdo->prepare('SELECT day FROM simulation_requests WHERE request_id=?');
        $old->execute([$requestId]);
        $already = $old->fetchColumn();
        if ($already !== false) {
            $pdo->commit();
            return ['day' => (int) $already, 'duplicate' => true];
        }

        $currentDay = (int) $pdo->query("SELECT v FROM game_state WHERE k='day_counter'")->fetchColumn();
        $day = $currentDay + 1;
        $now = game_time_plus_day(game_simulated_time($pdo));
        $pdo->prepare("UPDATE game_state SET v=? WHERE k='day_counter'")->execute([(string) $day]);
        $pdo->prepare("UPDATE game_state SET v=? WHERE k='sim_time'")->execute([$now]);
        $pdo->prepare('INSERT INTO simulation_requests(day,request_id,processed_at) VALUES(?,?,?)')->execute([$day, $requestId, $now]);

        game_process_travel($pdo, $now);
        game_process_loans($pdo, $now);
        game_process_day($pdo, $day, $now);
        $next = $pdo->query("SELECT v FROM game_state WHERE k='next_day_at'")->fetchColumn();
        if (is_string($next) && $next !== '') {
            game_set_state($pdo, 'next_day_at', game_time_plus_day($next));
        }
        $pdo->commit();
        return ['day' => $day, 'duplicate' => false];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

/** Megérkezések és hazatérések feldolgozása a megadott játékidőpontig. */
function game_process_travel(PDO $pdo, string $now): void
{
    game_process_healing($pdo, $now);
    game_process_work($pdo, $now);
    game_process_aid($pdo, $now);
    game_process_raids($pdo, $now);
    game_process_research($pdo, $now);
    $arrivals = $pdo->prepare("SELECT e.q,e.r,e.arrival_at,e.return_at,h.terrain,h.place_name,g.name garrison,g.kind,g.modern_name,g.relation_id FROM map_expeditions e JOIN map_hexes h ON h.q=e.q AND h.r=e.r LEFT JOIN npc_garrisons g ON g.q=e.q AND g.r=e.r WHERE e.status='outbound' AND e.arrival_at<=? ORDER BY e.arrival_at");
    $arrivals->execute([$now]);
    foreach ($arrivals->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $q = (int) $e['q']; $r = (int) $e['r'];
        $pdo->prepare('UPDATE map_hexes SET discovered=1 WHERE q=? AND r=?')->execute([$q, $r]);
        $pdo->prepare("UPDATE map_expeditions SET status='returning',return_started_at=arrival_at WHERE q=? AND r=? AND status='outbound'")->execute([$q, $r]);
        $pdo->prepare("UPDATE soldier_missions SET status='returning',available_at=? WHERE mission_type='map_expedition' AND mission_ref=?")->execute([$e['return_at'], $q . ':' . $r]);
        $found = $e['garrison'] ? (['city' => 'Új város: ', 'capital' => 'Megérkeztetek a birodalom szívébe: '][$e['kind']] ?? 'Új helyőrség: ') . $e['garrison'] . ($e['modern_name'] !== '' ? ' (ma ' . $e['modern_name'] . ')' : '') . '. Mostantól a Diplomácia oldalon is eléred.'
            : ['forest' => 'Új erdő: ' . $e['place_name'] . '. Felderítőút indítható ide.', 'mountain' => 'Hegyvidéket találtak a felderítők.', 'plains' => 'Füves mezőt találtak a felderítők.', 'garrison' => 'Helyőrséget találtak a felderítők.'][$e['terrain']];
        if ($e['relation_id']) game_change_relation($pdo, (int) $e['relation_id'], 5);
        game_log_event($pdo, (string) $e['arrival_at'], 'map', $found);
    }

    $returns = $pdo->prepare("SELECT e.q,e.r,e.return_at,h.terrain,n.name squad_name FROM map_expeditions e JOIN map_hexes h ON h.q=e.q AND h.r=e.r LEFT JOIN squad_names n ON n.squad=e.squad WHERE e.status='returning' AND e.return_at<=? ORDER BY e.return_at");
    $returns->execute([$now]);
    foreach ($returns->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $ref = (int) $e['q'] . ':' . (int) $e['r'];
        $ids = game_mission_soldiers($pdo, 'map_expedition', $ref);
        $pdo->prepare("UPDATE map_expeditions SET status='completed' WHERE q=? AND r=? AND status='returning'")->execute([(int) $e['q'], (int) $e['r']]);
        game_release_mission($pdo, 'map_expedition', $ref);
        game_award_xp($pdo, $ids, GAME_EXPLORE_XP);
        game_award_commander_xp($pdo, GAME_COMMANDER_XP['explore']);
        $loot = '';
        if ($e['terrain'] === 'forest') {
            $n = game_store_item($pdo, 'log', random_int(1, 3) + game_backpack_extra($pdo, $ids));
            if ($n) $loot = ', +' . $n . ' farönk';
        } elseif ($e['terrain'] === 'mountain') {
            $n = random_int(5, 15);
            game_add_gold($pdo, $n, 'Felderítés');
            $loot = ', +' . game_money($n);
        } elseif ($e['terrain'] === 'plains') {
            $n = game_store_item($pdo, 'brushwood', random_int(1, 3) + game_backpack_extra($pdo, $ids));
            if ($n) $loot = ', +' . $n . ' rőzse';
        }
        game_log_event($pdo, (string) $e['return_at'], 'home', ($e['squad_name'] ?: 'A szakasz') . ' hazatért a felderítésből: +' . GAME_EXPLORE_XP . ' XP fejenként' . $loot . '.');
    }

    $pdo->prepare("UPDATE soldier_missions SET status='at_destination' WHERE mission_type='campaign' AND mission_ref IN (SELECT CAST(id AS TEXT) FROM campaign_assignments WHERE status='outbound' AND arrival_at<=?)")->execute([$now]);
    $reached = $pdo->prepare("SELECT ca.arrival_at,ca.commander_id,p.name province,COALESCE(s.name,n.name) unit FROM campaign_assignments ca JOIN provinces p ON p.id=ca.province_id LEFT JOIN soldiers s ON s.id=ca.soldier_id LEFT JOIN squad_names n ON n.squad=ca.squad WHERE ca.status='outbound' AND ca.arrival_at<=? ORDER BY ca.arrival_at");
    $reached->execute([$now]);
    foreach ($reached->fetchAll(PDO::FETCH_ASSOC) as $c) {
        game_log_event($pdo, (string) $c['arrival_at'], 'campaign', $c['unit'] . ' megérkezett: ' . $c['province'] . '. A szolgálat minden napja pénzt hoz.');
        if ($c['commander_id']) game_life_note($pdo, 'place', 'Te vezetted a cohors egy csapatát, amely most itt szolgál: ' . $c['province'] . '.');
    }
    $pdo->prepare("UPDATE campaign_assignments SET status='at_destination' WHERE status='outbound' AND arrival_at<=?")->execute([$now]);

    $home = $pdo->prepare("SELECT ca.*,p.name province,COALESCE(s.name,n.name) unit FROM campaign_assignments ca JOIN provinces p ON p.id=ca.province_id LEFT JOIN soldiers s ON s.id=ca.soldier_id LEFT JOIN squad_names n ON n.squad=ca.squad WHERE ca.status='returning' AND ca.return_at<=? ORDER BY ca.return_at");
    $home->execute([$now]);
    foreach ($home->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $ids = game_mission_soldiers($pdo, 'campaign', (string) $c['id']);
        $days = (int) $c['service_days'];
        $horses = game_campaign_horses($pdo, (int) $c['id']);
        $reward = game_campaign_reward($pdo, $c['province'], count($ids), $days, count($horses), (bool) $c['commander_id'], (int) $c['ally_men']);
        game_unpack_campaign($pdo, (int) $c['id'], $ids, $days > 0);
        game_release_mission($pdo, 'campaign', (string) $c['id']);
        $pdo->prepare('DELETE FROM campaign_assignments WHERE id=?')->execute([(int) $c['id']]);
        foreach ($horses as $horse) game_tire_horse($pdo, $horse, 20);
        if ($days > 0) {
            game_set_state($pdo, 'stat_campaigns', (string) (game_state_int($pdo, 'stat_campaigns') + 1));
            game_add_gold($pdo, $reward['gold'], 'Hadjáratok');
            game_award_xp($pdo, $ids, $reward['xp']);
            game_add_prestige($pdo, 'campaign');
            // Egyetlen katona kevesebbet lát a háborúból, mint egy szakasz.
            $army = game_add_army_xp($pdo, min(GAME_ARMY_XP['campaign'], $days * GAME_ARMY_XP['day']) * min(1, count($ids) / 4));
            if ($c['commander_id']) game_award_commander_xp($pdo, GAME_COMMANDER_XP['campaign_day'] * $days);
            game_plan_find($pdo, GAME_PLAN_SOURCES['campaign'], 'hadjárat: ' . $c['province']);
            game_relic_roll($pdo, $c['province'], GAME_RELIC_CHANCE['day'] * $days + ($c['commander_id'] ? GAME_RELIC_CHANCE['led'] : 0), 'Hadjárat: ' . $c['province'], (string) $c['return_at']);
        }
        if ($c['ally_id']) {
            $shift = GAME_JOINT[$days > 0 ? 'relation' : 'broken'];
            game_change_relation($pdo, (int) $c['ally_id'], $shift);
            $ally = $pdo->prepare('SELECT name FROM npc_garrisons WHERE relation_id=?');
            $ally->execute([$c['ally_id']]);
            game_log_event($pdo, (string) $c['return_at'], 'diplomacy', 'Véget ért a közös hadjárat: ' . $ally->fetchColumn() . '. Kapcsolat: ' . ($shift > 0 ? '+' : '−') . abs($shift) . '.');
        }
        game_mail($pdo, (string) $c['return_at'], 'campaign', 'Hazatért a hadjárat: ' . $c['province'], $c['unit'] . ' ' . ($days > 0 ? $days . ' nap szolgálat után hazatért. Zsákmány: +' . game_money($reward['gold']) . ', és mindenki +' . $reward['xp'] . ' XP-t kapott.' . ($army ? ' Hadsereg-tapasztalat: +' . $army . '.' : '') : 'szolgálat nélkül fordult vissza, ezért jutalom nem járt.'), 'campaign');
        game_log_event($pdo, (string) $c['return_at'], 'home', $c['unit'] . ' hazatért (' . $c['province'] . '): ' . ($days > 0 ? '+' . game_money($reward['gold']) . ', +' . $reward['xp'] . ' XP fejenként.' : 'szolgálat nélkül, jutalom nem járt.'));
    }
}

/** @return int[] */
function game_mission_soldiers(PDO $pdo, string $type, string $ref): array
{
    $q = $pdo->prepare('SELECT soldier_id FROM soldier_missions WHERE mission_type=? AND mission_ref=?');
    $q->execute([$type, $ref]);
    return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
}

function game_tire_horse(PDO $pdo, int $horseId, int $amount): void
{
    if (game_building_level($pdo, 'stable') >= 6) $amount = (int) ceil($amount * GAME_STABLE['shoes']);
    $pdo->prepare('UPDATE horses SET condition=MAX(0,condition-?) WHERE id=?')->execute([$amount, $horseId]);
}

/** Az erdei felderítőút lezárása: a szakasz hazaér, a lovak elfáradnak. */
function game_finish_journey(PDO $pdo): void
{
    foreach ($pdo->query('SELECT horse_id FROM journey_horses')->fetchAll(PDO::FETCH_COLUMN) as $horse) game_tire_horse($pdo, (int) $horse, 15);
    $pdo->exec('DELETE FROM journey_horses');
    $pdo->exec("UPDATE journey SET status='completed' WHERE id=1");
    $pdo->exec("UPDATE forest_encounters SET status='resolved' WHERE status='active'");
    game_release_mission($pdo, 'forest_journey', '1');
    game_joint_trip_end($pdo, false);
    game_save_route($pdo, null);
}

/** @return array<int,array{key:string,id:int,relation_id:int,name:string,amount:int,due_at:string}> a fennálló tartozások */
function game_loans(PDO $pdo): array
{
    $message = $pdo->prepare('SELECT dm.relation_id,COALESCE(g.name,dr.name) FROM diplomacy_messages dm JOIN diplomacy_relations dr ON dr.id=dm.relation_id LEFT JOIN npc_garrisons g ON g.relation_id=dr.id WHERE dm.id=?');
    $loans = [];
    foreach ($pdo->query("SELECT k,v FROM game_state WHERE substr(k,1,9)='loan_due_'")->fetchAll(PDO::FETCH_KEY_PAIR) as $key => $value) {
        [$amount, $due] = explode('|', (string) $value, 2) + [1 => ''];
        if (strlen($due) === 10) $due .= ' 00:00:00';
        $id = (int) substr($key, 9);
        $message->execute([$id]);
        [$relation, $name] = $message->fetch(PDO::FETCH_NUM) ?: [0, 'Ismeretlen helyőrség'];
        $loans[] = ['key' => $key, 'id' => $id, 'relation_id' => (int) $relation, 'name' => (string) $name, 'amount' => (int) $amount, 'due_at' => $due];
    }
    usort($loans, static fn (array $a, array $b): int => $a['due_at'] <=> $b['due_at']);
    return $loans;
}

/**
 * A lejárt kölcsönök automatikus levonása. A tartozás a game_state táblában áll:
 * loan_due_<üzenetazonosító> = "<ezüst>|<határidő játékidőben>".
 * Ha nincs elég pénz, a játék a meglévőt vonja le, a maradékot pedig akkor, amikor újra van.
 */
function game_process_loans(PDO $pdo, string $now): void
{
    $gold = game_state_int($pdo, 'gold');
    foreach (game_loans($pdo) as $loan) {
        if ($loan['due_at'] === '' || $loan['due_at'] > $now || $gold <= 0) continue;
        $paid = min($gold, $loan['amount']);
        $gold -= $paid;
        game_add_gold($pdo, -$paid, 'Kölcsön visszafizetése');
        if ($paid === $loan['amount']) {
            game_close_loan($pdo, $loan);
            game_log_event($pdo, $now, 'loan', 'Lejárt kölcsön visszafizetve (' . $loan['name'] . '): −' . game_money($paid) . '.');
        } else {
            game_set_state($pdo, $loan['key'], ($loan['amount'] - $paid) . '|' . $loan['due_at']);
            game_log_event($pdo, $now, 'warning', 'Lejárt kölcsön (' . $loan['name'] . '): −' . game_money($paid) . ', még ' . game_money($loan['amount'] - $paid) . ' tartozás maradt.');
        }
    }
}

function game_close_loan(PDO $pdo, array $loan): void
{
    $pdo->prepare('DELETE FROM game_state WHERE k=?')->execute([$loan['key']]);
    $pdo->prepare("UPDATE diplomacy_messages SET status='repaid' WHERE id=?")->execute([$loan['id']]);
    if ($loan['relation_id']) game_change_relation($pdo, $loan['relation_id'], 3);
}

/** Egy játéknap eseményei: diplomácia, kiképzés, napi CSP, lovak pihenése, hetente zsold. */
function game_process_day(PDO $pdo, int $day, string $now): void
{
    game_realm_day($pdo, $day, $now);
    $debts = [];
    foreach (game_loans($pdo) as $loan) {
        $debts[$loan['relation_id']] = true;
        if ($loan['due_at'] !== '' && $loan['due_at'] < $now) game_change_relation($pdo, $loan['relation_id'], -3);
    }
    $insert = $pdo->prepare('INSERT OR IGNORE INTO diplomacy_messages(relation_id,day,kind,message,loan_amount,repay_amount,repay_days) VALUES(?,?,?,?,?,?,?)');
    $garrisons = $pdo->query('SELECT g.relation_id,g.name,g.trait,d.score FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r JOIN diplomacy_relations d ON d.id=g.relation_id WHERE h.discovered=1')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($garrisons as $g) {
        $score = (int) $g['score'];
        $roll = random_int(1, 100);
        // Feszült viszonynál alig jön hír, baráti viszonynál több levél és jobb kölcsön érkezik.
        [$letter, $loanLimit] = $score <= -25 ? [15, 15] : ($score >= 50 ? [45, 80] : [33, 66]);
        $loan = $repay = $days = 0;
        if ($roll <= $letter) {
            $kind = 'letter';
            $message = 'A helyőrség vezetője üdvözletét küldi.';
            if ($score >= 50 && random_int(1, 100) <= 35) {
                $gift = random_int(2, 5) * 5;
                game_add_gold($pdo, $gift, 'Szomszédok ajándéka');
                $message = 'Barátságunk jeléül pénzt küldünk a helyőrségednek: ' . game_money($gift) . '.';
                game_log_event($pdo, $now, 'diplomacy', $g['name'] . ' ajándékot küldött: +' . game_money($gift) . '.');
            }
        } elseif ($roll <= $loanLimit && !isset($debts[(int) $g['relation_id']])) {
            $kind = 'loan';
            $loan = 10 * (random_int(8, 25) + max(0, intdiv($score, 10)));
            $repay = $loan + 5 * ($score >= 50 ? random_int(2, 8) : random_int(4, 16)) - ($g['trait'] === 'thrifty' ? 25 : 0);
            $days = random_int(3, 8);
            $message = 'A helyőrség kölcsönt ajánl. Visszafizetés: ' . game_money($repay) . ', ' . $days . ' nap múlva.';
        } else {
            $kind = 'silent';
            $message = 'Ma nem érkezett hír erről a helyőrségről.';
        }
        $insert->execute([(int) $g['relation_id'], 'sim-' . $day, $kind, $message, $loan, $repay, $days]);
    }

    $training = $pdo->prepare("UPDATE recruit_training SET status='completed' WHERE id=1 AND status='training' AND finish_day<=?");
    $training->execute([$day]);
    if ($training->rowCount() === 1) {
        game_release_mission($pdo, 'recruit_training', '1');
        game_log_event($pdo, $now, 'home', 'Az újonc kiképzése befejeződött, a Gyakorlótéren átveheted.');
    }

    game_duty_day($pdo, $day, $now);
    game_camp_day($pdo, $day, $now);
    game_process_trainings($pdo, $day, $now);
    game_process_styles($pdo, $day, $now);
    game_unlocks_refresh($pdo);
    game_quests_watch($pdo);
    game_urgent_day($pdo, $day, $now);
    if ($quests = game_offer_quests($pdo, $day)) game_log_event($pdo, $now, 'quest', 'Megérkeztek a heti küldetések Rómából: ' . implode(', ', $quests) . '. A Küldetések oldalon fogadhatod el őket.');

    $csp = game_state_int($pdo, 'csp');
    game_set_state($pdo, 'csp', (string) max($csp, min(GAME_CSP_MAX + game_bonus($pdo, 'cspmax'), $csp + GAME_CSP_PER_DAY + game_rank($pdo)['csp'] + game_bonus($pdo, 'csp'))));
    $pdo->exec("UPDATE horses SET condition=MIN(100,condition+" . game_horse_rest($pdo) . ") WHERE id NOT IN (" . GAME_BUSY_HORSES . ')');

    if ($day >= game_state_int($pdo, 'next_payday_day')) {
        game_process_payday($pdo, $now);
        game_winter_fire($pdo, $now);
        game_set_state($pdo, 'next_payday_day', (string) ($day + GAME_PAYDAY_EVERY));
    }
    game_retire_veterans($pdo, $day, $now);
    game_merchant_day($pdo, $day, $now);
    game_requests_day($pdo, $day, $now);
    game_raid_day($pdo, $day, $now);
    game_career_day($pdo, $day, $now);
    game_offer_day($pdo, $day, $now);
    game_foal_day($pdo, $day, $now);
    game_bonus_day($pdo, $now);
}

/**
 * A játékóra a valós idővel együtt halad: minden kérés előtt feldolgozza az előző
 * kérés óta eltelt időt (érkezések, hazatérések, napváltások). Az admin naplépése
 * csak előrébb tolja az órát, utána az onnan jár tovább.
 */
/** Az utolsó szinkron ennyi órával korábbra kerül, így a következő ennyivel többet számol el (időtekerő, csak adminnak). */
function game_rewind_clock(PDO $pdo, int $hours): void
{
    $synced = (string) $pdo->query("SELECT v FROM game_state WHERE k='clock_synced_at'")->fetchColumn();
    game_set_state($pdo, 'clock_synced_at', (new DateTimeImmutable($synced, new DateTimeZone('UTC')))->modify('-' . $hours . ' hours')->format('Y-m-d H:i:s'));
}

function game_sync_clock(PDO $pdo): void
{
    $utc = new DateTimeZone('UTC');
    $real = new DateTimeImmutable('now', $utc);
    $pdo->beginTransaction();
    try {
        // Az első írás rögtön zárolja az adatbázist, így két kérés nem dolgozza fel ugyanazt az időt.
        $pdo->prepare("INSERT INTO game_state(k,v) VALUES('clock_synced_at',?) ON CONFLICT(k) DO NOTHING")->execute([$real->format('Y-m-d H:i:s')]);
        $pdo->prepare("INSERT INTO game_state(k,v) VALUES('next_day_at',?) ON CONFLICT(k) DO NOTHING")->execute([game_time_plus_day(game_simulated_time($pdo))]);

        $synced = new DateTimeImmutable((string) $pdo->query("SELECT v FROM game_state WHERE k='clock_synced_at'")->fetchColumn(), $utc);
        $elapsed = $real->getTimestamp() - $synced->getTimestamp();
        if ($elapsed !== 0) {
            game_set_state($pdo, 'clock_synced_at', $real->format('Y-m-d H:i:s'));
        }
        if ($elapsed > 0) {
            $target = (new DateTimeImmutable(game_simulated_time($pdo), $utc))->modify('+' . $elapsed . ' seconds')->format('Y-m-d H:i:s');
            $next = (string) $pdo->query("SELECT v FROM game_state WHERE k='next_day_at'")->fetchColumn();
            $day = (int) $pdo->query("SELECT v FROM game_state WHERE k='day_counter'")->fetchColumn();
            while ($next <= $target) {
                $day++;
                game_process_travel($pdo, $next);
                game_process_loans($pdo, $next);
                game_process_day($pdo, $day, $next);
                $next = game_time_plus_day($next);
            }
            game_process_travel($pdo, $target);
            game_process_loans($pdo, $target);
            game_set_state($pdo, 'day_counter', (string) $day);
            game_set_state($pdo, 'next_day_at', $next);
            game_set_state($pdo, 'sim_time', $target);
        }

        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
