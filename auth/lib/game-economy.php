<?php
declare(strict_types=1);

/** Ami zsoldnapon befolyik: szerződések, Róma támogatása, pártfogó, letelepedett veteránok. */
function game_payday_income(PDO $pdo, string $now): void
{
    $gold = 0;
    foreach ($pdo->query("SELECT g.trait FROM treaties t JOIN npc_garrisons g ON g.relation_id=t.relation_id WHERE t.kind='trade'")->fetchAll(PDO::FETCH_COLUMN) as $trait) $gold += GAME_TREATY_GOLD + ($trait === 'merchant' ? 20 : 0);
    $gold += game_rank($pdo)['gold'] + (game_patron($pdo) === 'pallas' ? 40 : 0);
    $gold = (int) round($gold * (game_officer($pdo, 'quaestor') ? GAME_OFFICER_VALUES['income'] : 1) * (1 + game_bonus($pdo, 'income') / 100));
    $crates = game_store_item($pdo, 'supplies', intdiv((int) $pdo->query('SELECT COUNT(*) FROM veterans')->fetchColumn(), GAME_VETERANS_PER_CRATE));
    if ($gold) game_add_gold($pdo, $gold, 'Heti bevétel: szerződések, Róma');
    $list = array_filter([$gold ? '+' . game_money($gold) . ' (szerződések, Róma)' : '', $crates ? '+' . $crates . ' láda ellátmány a letelepedett veteránoktól' : '']);
    if ($list) game_log_event($pdo, $now, 'pay', 'Heti bevétel: ' . implode(', ', $list) . '.');
}

/** A következő zsold ezüstben; a raktár 7. szintjén kevesebb vész el a számadásból. */
function game_wage(PDO $pdo, int $soldiers): int
{
    return (int) ceil($soldiers * GAME_WAGE_PER_SOLDIER * (game_building_level($pdo, 'warehouse') >= 7 ? GAME_STORE['wage'] : 1) * (game_officer($pdo, 'quaestor') ? GAME_OFFICER_VALUES['wage'] : 1) * (1 - game_bonus($pdo, 'wage') / 100));
}

/**
 * Zsoldnap: minden 7. játéknapon katonánként a zsold (GAME_WAGE_PER_SOLDIER) és minden 5 katona után 1 láda ellátmány.
 * A katonák ilyenkor egy évet öregszenek. Morál csak akkor jár, ha mindkettőből telt mindenkinek.
 * Hiány esetén a játék a meglévőt kiosztja, és a morál a hiány arányában csökken (pénz: legfeljebb 10,
 * ellátmány: legfeljebb 6 pont), de emiatt senkié sem esik 20 alá, így hosszabb szünet után is folytatható a játék.
 */
function game_process_payday(PDO $pdo, string $now): void
{
    $soldiers = array_map('intval', $pdo->query('SELECT id FROM soldiers')->fetchAll(PDO::FETCH_COLUMN));
    $pdo->exec('UPDATE soldiers SET age=age+1');
    game_payday_income($pdo, $now);
    $cost = game_wage($pdo, count($soldiers));
    if ($cost === 0) return;

    $gold = game_state_int($pdo, 'gold');
    $paid = min($gold, $cost);
    game_add_gold($pdo, -$paid, 'Heti zsold a katonáknak');
    $need = game_payday_need($pdo);
    $given = min($need, (int) $pdo->query("SELECT qty FROM items WHERE slug='supplies'")->fetchColumn());
    $pdo->prepare("UPDATE items SET qty=qty-? WHERE slug='supplies'")->execute([$given]);
    game_note_flow($pdo, 'supplies', -$given, 'Heti fejadag a katonáknak');

    if ($paid === $cost && $given === $need) {
        $morale = GAME_PAYDAY_MORALE + game_relic_effects($pdo)['payday'] + (int) (game_building_level($pdo, 'barracks') >= 5) + (game_officer($pdo, 'signifer') ? GAME_OFFICER_VALUES['morale'] : 0) + game_bonus($pdo, 'payday');
        // Kamatozó kassza: a megmaradt pénz egy része, legfeljebb egy arany.
        if ($more = min(100, intdiv(($gold - $paid) * game_bonus($pdo, 'interest'), 100))) { game_add_gold($pdo, $more, 'Kamatozó kassza'); game_log_event($pdo, $now, 'pay', 'A kamatozó kassza megfialt: +' . game_money($more) . '.'); }
        game_change_morale($pdo, $soldiers, $morale);
        game_log_event($pdo, $now, 'pay', 'Zsoldnap: −' . game_money($paid) . ', −' . $given . ' láda ellátmány. A katonák elégedettek, +' . $morale . ' morál.');
        return;
    }
    $loss = max(1, (int) round(10 * ($cost - $paid) / $cost + 6 * ($need - $given) / $need));
    if (game_officer($pdo, 'signifer')) $loss = max(1, intdiv($loss, 2));
    $pdo->prepare("UPDATE soldiers SET morale=MAX(20,morale-CASE WHEN trait='loyal' THEN (?+1)/2 ELSE ? END) WHERE morale>20")->execute([$loss, $loss]);
    game_log_event($pdo, $now, 'warning', 'Zsoldnap: ' . game_money($paid) . ' jutott a ' . game_money($cost) . ' zsoldra, és ' . $given . '/' . $need . ' láda ellátmány. A morál ' . $loss . ' ponttal csökkent.');
    game_mail($pdo, $now, 'warn', 'Nem jutott mindenkinek zsold', 'A zsoldra ' . game_money($cost) . ' kellett volna, ' . game_money($paid) . ' jutott. Ellátmányból ' . $need . ' láda kellett, ' . $given . ' volt. A katonák morálja ' . $loss . ' ponttal csökkent. A következő zsoldnapig szerezz pénzt hadjárattal vagy eladással, és küldj embereket a mezőkre.', 'store');
}
