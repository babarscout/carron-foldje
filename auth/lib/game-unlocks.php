<?php
declare(strict_types=1);

// ================================================================
// LAKATOK: A JÁTÉK RÉSZEI FOKOZATOSAN NYÍLNAK MEG
// Amíg egy rész zárva van, a felületen lakat látszik, és a szerver is elutasítja a műveleteit.
// ================================================================

/** XP a parancsnok 1–4. szintjéhez; utána szintenként GAME_COMMANDER_XP_STEP × (szint − 4). Naponta 30 CSP-ből nagyjából 8 XP jön össze. */
const GAME_COMMANDER_STEPS = [1 => 10, 2 => 20, 3 => 32, 4 => 50];

/** level: a parancsnok szükséges szintje. how: ahol más a feltétel, annak a leírása (game_lock_ready vizsgálja). page: hová visz a „Megnézem” gomb. */
const GAME_LOCKS = [
    'recruit' => ['name' => 'Újoncképzés', 'level' => 2, 'page' => 'training', 'text' => 'Két kiképzővel új katonát nevelhetsz a Gyakorlótéren.'],
    'stable' => ['name' => 'Istálló', 'level' => 2, 'page' => 'stable', 'text' => 'Építsd fel az istállót: két lóval nyit. Magatokkal vihetitek őket az ösvényekre, és velük több leletet találtok.'],
    'palisade' => ['name' => 'Palánk', 'how' => 'Akkor építhető, amikor az őrszemek meglátják az első barbárt.', 'page' => 'defence', 'text' => 'Védelmet építhetsz a barbár betörések ellen.'],
    'smithy' => ['name' => 'Kovácsműhely', 'level' => 3, 'page' => 'smithy', 'text' => 'Építsd fel a műhelyt: vasérccel és faszénnel erősebb fegyvereket és vérteket kovácsolhattok. A fényes darabokhoz tervrajzokat is gyűjts: a kereskedő híreiből, elejtett levelekből és a városoktól.'],
    'research' => ['name' => 'Kutatósátor', 'level' => 3, 'page' => 'research', 'text' => 'Építsd fel a Kutatósátrat: új technológiákat, épületeket, fegyverkiegészítőket és saját tervrajzokat dolgozhattok ki benne.'],
    'leader' => ['name' => 'Alakulatvezetők', 'how' => 'Egy 3. szintű katona és 4. szintű Gyakorlótér kell hozzá.', 'page' => 'training', 'text' => 'Vezetőt képezhetsz az alakulataid élére. Több tapasztalatot szereznek mellette, erősíti őket, összetartja a sort, és harcmodorokat tanulhat.'],
    'diplomacy' => ['name' => 'Diplomácia', 'level' => 3, 'page' => 'diplomacy', 'text' => 'Követeket küldhetsz a szomszédokhoz, szerződést köthetsz, és teljesítheted a kéréseiket.'],
    'doctor' => ['name' => 'Orvosképzés', 'level' => 3, 'page' => 'training', 'text' => 'Orvost képezhetsz, aki gyorsítja a sebesültek felépülését.'],
    'campaign' => ['name' => 'Hadjáratok', 'level' => 4, 'page' => 'campaign', 'text' => 'Egységeket küldhetsz a provinciákba pénzért és tapasztalatért. A műhelyben kereket és szekeret is készíthetsz hozzá.'],
    'career' => ['name' => 'Karrier Rómában', 'level' => 4, 'page' => 'command', 'text' => 'Hírneveddel rangot, leveleket és pártfogót szerezhetsz Rómában.'],
];

/** Melyik művelethez melyik zárnak kell nyitva lennie. */
const GAME_LOCKED_ACTIONS = [
    'start_recruit_training' => 'recruit', 'start_style' => 'leader', 'horse_buy' => 'stable', 'horse_sell' => 'stable', 'horse_give' => 'stable', 'build_palisade' => 'palisade', 'build_work' => 'palisade', 'forge' => 'smithy', 'forge_new' => 'smithy', 'plan_copy' => 'diplomacy', 'study' => 'research', 'draft' => 'research', 'scholar_appoint' => 'research',
    'diplomacy_action' => 'diplomacy', 'treaty_sign' => 'diplomacy', 'request_fulfil' => 'diplomacy', 'diplomacy_loan' => 'diplomacy',
    'craft' => 'campaign', 'campaign_send' => 'campaign', 'career_answer' => 'career', 'career_promote' => 'career', 'career_patron' => 'career',
];

function game_commander_need(int $level): int
{
    return GAME_COMMANDER_STEPS[$level] ?? GAME_COMMANDER_XP_STEP * max(1, $level - 4);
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
    throw new RuntimeException($l['name'] . ': még zárva. ' . (isset($l['level']) ? 'A parancsnoknak ' . $l['level'] . '. szintűnek kell lennie.' : $l['how']));
}

/** Teljesült-e a zár feltétele? */
function game_lock_ready(PDO $pdo, string $key, int $level): bool
{
    if (isset(GAME_LOCKS[$key]['level'])) return $level >= GAME_LOCKS[$key]['level'];
    return match ($key) {
        'palisade' => (bool) $pdo->query('SELECT 1 FROM raids LIMIT 1')->fetchColumn(),
        'leader' => game_building_level($pdo, 'training') >= 4 && (int) $pdo->query('SELECT MAX(level) FROM soldiers')->fetchColumn() >= GAME_TRAININGS['leader']['level'],
        default => true,
    };
}

/** Kinyitja, aminek a feltétele teljesült, és pótolja a hiányzó küldetéseket, tárgyakat. */
function game_unlocks_refresh(PDO $pdo): void
{
    $known = $pdo->query("SELECT v FROM game_state WHERE k='unlocked'")->fetchColumn();
    $open = game_unlocked($pdo);
    $level = (int) $pdo->query('SELECT level FROM commander WHERE id=1')->fetchColumn();
    $new = array_values(array_filter(array_keys(GAME_LOCKS), static fn (string $k): bool => !in_array($k, $open, true) && game_lock_ready($pdo, $k, $level)));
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
    $news = json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='unlock_news'")->fetchColumn(), true) ?: [];
    game_set_state($pdo, 'unlock_news', json_encode([...$news, ...$new]));
    foreach ($new as $k) game_log_event($pdo, game_simulated_time($pdo), 'quest', 'Megnyílt: ' . GAME_LOCKS[$k]['name'] . '. ' . GAME_LOCKS[$k]['text']);
}

/** @return array<string,array<string,mixed>> a felületnek */
function game_locks_view(PDO $pdo): array
{
    $open = game_unlocked($pdo);
    $list = [];
    foreach (GAME_LOCKS as $k => $l) $list[$k] = $l + ['level' => 0, 'how' => '', 'open' => in_array($k, $open, true)];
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
