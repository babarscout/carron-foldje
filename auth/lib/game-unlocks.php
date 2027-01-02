<?php
declare(strict_types=1);

// ================================================================
// LAKATOK: A JÁTÉK RÉSZEI FOKOZATOSAN NYÍLNAK MEG
// Amíg egy rész zárva van, a felületen lakat látszik, és a szerver is elutasítja a műveleteit.
// ================================================================

/** XP a parancsnok 1–4. szintjéhez; utána szintenként GAME_COMMANDER_XP_STEP × (szint − 4). Naponta 30 CSP-ből nagyjából 8 XP jön össze, ebből számolnak a lakatok is. */
const GAME_COMMANDER_STEPS = [1 => 10, 2 => 20, 3 => 32, 4 => 50];

/**
 * xp: ennyi összes parancsnoki XP nyitja (game_commander_total). Három hétre vannak elosztva: naponta–másnaponta nyílik egy.
 * how: ahol más a feltétel, annak a leírása (game_lock_ready vizsgálja). page: hová visz a „Megnézem” gomb.
 * Próbajáték szerint az összes XP: 3. nap 37, 7. nap 64, 10. nap 85, 14. nap 112, 18. nap 140, 21. nap 157 (egyénenként 10–15-tel több vagy kevesebb).
 */
const GAME_LOCKS = [
    'recruit' => ['name' => 'Újoncképzés', 'xp' => 12, 'page' => 'training', 'text' => 'Két kiképzővel új katonát nevelhetsz a Gyakorlótéren.'],
    'stable' => ['name' => 'Istálló', 'xp' => 22, 'page' => 'stable', 'text' => 'Építsd fel az istállót: két lóval nyit. Magatokkal vihetitek őket az ösvényekre, és velük több leletet találtok.'],
    'palisade' => ['name' => 'Palánk', 'how' => 'Akkor építhető, amikor az őrszemek meglátják az első barbárt.', 'page' => 'defence', 'text' => 'Védelmet építhetsz a barbár betörések ellen.'],
    'doctor' => ['name' => 'Orvosképzés', 'xp' => 33, 'page' => 'training', 'text' => 'Orvost képezhetsz, aki gyorsítja a sebesültek felépülését.'],
    'smithy' => ['name' => 'Kovácsműhely', 'xp' => 43, 'page' => 'smithy', 'text' => 'Építsd fel a műhelyt: vasérccel és faszénnel erősebb fegyvereket és vérteket kovácsolhattok. A fényes darabokhoz tervrajzokat is gyűjts: a kereskedő híreiből, elejtett levelekből és a városoktól.'],
    'doctrine' => ['name' => 'Hadi tanítás', 'xp' => 52, 'page' => 'training', 'text' => 'A csaták tapasztalatából az egész sereg tanulhat. Ami eddig összegyűlt, azt most mindjárt el is költheted.'],
    'diplomacy' => ['name' => 'Diplomácia', 'xp' => 60, 'page' => 'diplomacy', 'text' => 'Követeket küldhetsz a szomszédokhoz, szerződést köthetsz, és teljesítheted a kéréseiket.'],
    'leader' => ['name' => 'Alakulatvezetők', 'how' => 'Egy 2. szintű katona és 3. szintű Gyakorlótér kell hozzá.', 'page' => 'training', 'text' => 'Vezetőt képezhetsz az alakulataid élére. Több tapasztalatot szereznek mellette, erősíti őket, összetartja a sort, és harcmodorokat tanulhat.'],
    'research' => ['name' => 'Kutatósátor', 'xp' => 68, 'page' => 'research', 'text' => 'Építsd fel a Kutatósátrat: új technológiákat, épületeket, fegyverkiegészítőket és saját tervrajzokat dolgozhattok ki benne.'],
    'design' => ['name' => 'Szakaszminta', 'xp' => 77, 'page' => 'barracks', 'text' => 'Megszabhatod, hány közelharcos, lövész és lovas legyen egy szakaszban. A jó arány bónuszt ad az ösvényeken és a rajtaütéseknél.'],
    'spies' => ['name' => 'Hírszerzés', 'xp' => 86, 'page' => 'defence', 'text' => 'Kémet küldhetsz a gyanús törzsekhez, és előre megtudod, kik jönnek és mennyien.'],
    'campaign' => ['name' => 'Hadjáratok', 'xp' => 96, 'page' => 'campaign', 'text' => 'Egységeket küldhetsz a provinciákba pénzért és tapasztalatért. A műhelyben kereket és szekeret is készíthetsz hozzá.'],
    'decree' => ['name' => 'Rendeletek', 'xp' => 106, 'page' => 'command', 'text' => 'Néhány napig ható parancsokat adhatsz ki: dupla őrséget betörés előtt, erőltetett menetet hosszú út előtt, ünnepet a fáradt katonáknak.'],
    'career' => ['name' => 'Karrier Rómában', 'xp' => 117, 'page' => 'command', 'text' => 'Az eddig gyűjtött hírneveddel rangot, leveleket és pártfogót szerezhetsz Rómában.'],
    'focus' => ['name' => 'A helyőrség céljai', 'how' => 'Akkor választhattok célt, amikor a Tisztikarban mind a négy beosztásnak van tisztje.', 'page' => 'officers', 'text' => 'Eldöntheted, mivé legyen a tábor. A kiválasztott cél magától halad, és az előnye örökre megmarad.'],
    'depot' => ['name' => 'Előretolt raktár', 'xp' => 139, 'page' => 'map2', 'text' => 'Raktárt építhettek a távoli vidékeken, így a tábortól messze sem gyengülnek a szakaszaitok.'],
    'mountain' => ['name' => 'A hegy mélye', 'xp' => 150, 'page' => 'map2', 'text' => 'Bemerészkedhettek a hegyi járatokba. Goblinok és orkok várnak ott, erősebbek minden vadállatnál, de a kincsük is nagyobb.'],
];
/** Ezek a 0.36 előtt zár nélkül működtek, ezért minden korábbi mentésben nyitva maradnak. */
const GAME_LOCKS_NEW = ['doctrine', 'design', 'spies', 'decree', 'focus', 'depot', 'mountain'];

/** Melyik művelethez melyik zárnak kell nyitva lennie. */
const GAME_LOCKED_ACTIONS = [
    'start_recruit_training' => 'recruit', 'start_style' => 'leader', 'horse_buy' => 'stable', 'horse_sell' => 'stable', 'horse_give' => 'stable', 'build_palisade' => 'palisade', 'build_work' => 'palisade', 'forge' => 'smithy', 'forge_new' => 'smithy', 'plan_copy' => 'diplomacy', 'study' => 'research', 'draft' => 'research', 'scholar_appoint' => 'research',
    'diplomacy_action' => 'diplomacy', 'treaty_sign' => 'diplomacy', 'request_fulfil' => 'diplomacy', 'diplomacy_loan' => 'diplomacy',
    'craft' => 'campaign', 'campaign_send' => 'campaign', 'career_answer' => 'career', 'career_promote' => 'career', 'career_patron' => 'career',
    'doctrine_learn' => 'doctrine', 'design_save' => 'design', 'design_fill' => 'design', 'spy_send' => 'spies', 'decree' => 'decree', 'focus_start' => 'focus', 'depot_build' => 'depot',
];

function game_commander_need(int $level): int
{
    return GAME_COMMANDER_STEPS[$level] ?? GAME_COMMANDER_XP_STEP * max(1, $level - 4);
}

/** A parancsnok összes eddigi XP-je, a szintlépésekre elhasználtakkal együtt. */
function game_commander_total(PDO $pdo): int
{
    $c = $pdo->query('SELECT level,experience FROM commander WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    $sum = (int) $c['experience'];
    for ($n = 1; $n < (int) $c['level']; $n++) $sum += game_commander_need($n);
    return $sum;
}

/** @return list<string> a már kinyílt részek */
function game_unlocked(PDO $pdo): array
{
    $v = $pdo->query("SELECT v FROM game_state WHERE k='unlocked'")->fetchColumn();
    if ($v !== false) return json_decode((string) $v, true) ?: [];
    // A lakatok előtti mentésben, ha már néhány nap eltelt, minden nyitva marad.
    return game_state_int($pdo, 'day_counter') > 3 ? array_keys(GAME_LOCKS) : [];
}

function game_is_open(PDO $pdo, string $key): bool
{
    return !isset(GAME_LOCKS[$key]) || in_array($key, game_unlocked($pdo), true);
}

function game_require_open(PDO $pdo, string $key): void
{
    if (game_is_open($pdo, $key)) return;
    $l = GAME_LOCKS[$key];
    throw new RuntimeException($l['name'] . ': még zárva. ' . (isset($l['xp']) ? 'Összesen ' . $l['xp'] . ' parancsnoki XP kell hozzá, most ' . game_commander_total($pdo) . ' van.' : $l['how']));
}

/** Teljesült-e a zár feltétele? */
function game_lock_ready(PDO $pdo, string $key, int $total): bool
{
    if (isset(GAME_LOCKS[$key]['xp'])) return $total >= GAME_LOCKS[$key]['xp'];
    return match ($key) {
        'palisade' => (bool) $pdo->query('SELECT 1 FROM raids LIMIT 1')->fetchColumn(),
        'leader' => game_building_level($pdo, 'training') >= 3 && (int) $pdo->query('SELECT MAX(level) FROM soldiers')->fetchColumn() >= GAME_TRAININGS['leader']['level'],
        'focus' => !array_diff_key(GAME_OFFICERS, game_officers($pdo)),
        default => true,
    };
}

/** Kinyitja, aminek a feltétele teljesült, és pótolja a hiányzó küldetéseket, tárgyakat. */
function game_unlocks_refresh(PDO $pdo): void
{
    $known = $pdo->query("SELECT v FROM game_state WHERE k='unlocked'")->fetchColumn();
    $open = game_unlocked($pdo);
    if (!game_state_int($pdo, 'lock_set')) {
        $open = array_values(array_unique([...$open, ...GAME_LOCKS_NEW]));
        if ($known !== false) game_set_state($pdo, 'unlocked', json_encode($open));
        game_set_state($pdo, 'lock_set', '36');
    }
    // A célok 0.38 óta a tisztikar betöltésével nyílnak: a korábban XP-ért megnyitott lakat egyszer visszazárul. Az elért és a futó cél megmarad.
    if (game_state_int($pdo, 'lock_set') < 38) {
        $open = array_values(array_diff($open, ['focus']));
        if ($known !== false) game_set_state($pdo, 'unlocked', json_encode($open));
        game_set_state($pdo, 'lock_set', '38');
    }
    $total = game_commander_total($pdo);
    $new = array_values(array_filter(array_keys(GAME_LOCKS), static fn (string $k): bool => !in_array($k, $open, true) && game_lock_ready($pdo, $k, $total)));
    if ($known !== false && !$new) return;
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        if ($known === false) {
            game_commander_items($pdo);
            game_offer_quests($pdo, game_state_int($pdo, 'day_counter'));
        }
        game_open_locks($pdo, $open, $new);
        if ($own) $pdo->commit();
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** @param list<string> $open @param list<string> $new */
function game_open_locks(PDO $pdo, array $open, array $new): void
{
    game_set_state($pdo, 'unlocked', json_encode([...$open, ...$new]));
    if (!$new) return;
    $days = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='unlock_days'")->fetchColumn(), true) ?: [];
    game_set_state($pdo, 'unlock_days', json_encode($days + array_fill_keys($new, game_state_int($pdo, 'day_counter'))));
    $news = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='unlock_news'")->fetchColumn(), true) ?: [];
    game_set_state($pdo, 'unlock_news', json_encode([...$news, ...$new]));
    foreach ($new as $k) game_log_event($pdo, game_simulated_time($pdo), 'quest', 'Megnyílt: ' . GAME_LOCKS[$k]['name'] . '. ' . GAME_LOCKS[$k]['text']);
}

/** @return array<string,array<string,mixed>> a felületnek */
function game_locks_view(PDO $pdo): array
{
    $open = game_unlocked($pdo);
    $list = [];
    foreach (GAME_LOCKS as $k => $l) $list[$k] = $l + ['xp' => 0, 'how' => '', 'open' => in_array($k, $open, true)];
    return $list;
}

/** Az alap sisak és pajzs, amelyet a katonák is viselhetnek, és a parancsnok gyűrűje. A régi mentésekbe is bekerül. */
function game_commander_items(PDO $pdo): void
{
    $item = $pdo->prepare('INSERT OR IGNORE INTO items(slug,name,category,image,qty) VALUES(?,?,?,?,0)');
    $dev = $pdo->prepare("INSERT INTO developer_items(name,group_name,primary_code,secondary_code,strength,defense,speed) SELECT ?,'Felszerelés',?,'',?,?,? WHERE NOT EXISTS(SELECT 1 FROM developer_items WHERE name=?)");
    foreach ([['helmet', 'Sisak', 'helmet', 'item_helmet_1.webp', 'sisak', 0, 1, 0], ['shield', 'Pajzs', 'shield', 'item_shield_1.webp', 'pajzs', 0, 2, 0], ['ring', 'Pecsétgyűrű', 'ring', 'item_ring.png', 'gyűrű', 2, 0, 2]] as [$slug, $name, $cat, $img, $code, $s, $d, $v]) {
        $item->execute([$slug, $name, $cat, $img]);
        $dev->execute([$name, $code, $s, $d, $v, $name]);
    }
}
