<?php
declare(strict_types=1);

// ================================================================
// KARRIER RÓMÁBAN
// A lovagrendi pálya Claudius rendje szerint: cohors, ala, majd legiotribunus.
// ================================================================

/** Rangok: név, latin név, szükséges hírnév, kiváltság szövege. A kiváltságok összeadódnak. */
const GAME_RANKS = [
    ['name' => 'Cohorsparancsnok', 'latin' => 'praefectus cohortis', 'fame' => 0, 'perk' => 'A helyőrség vezetése.', 'csp' => 0, 'gold' => 0, 'loot' => 0.0, 'recruit' => 1],
    ['name' => 'Lovassági parancsnok', 'latin' => 'praefectus alae', 'fame' => 60, 'perk' => 'Naponta +5 CSP.', 'csp' => 5, 'gold' => 0, 'loot' => 0.0, 'recruit' => 1],
    ['name' => 'Legiotribunus', 'latin' => 'tribunus angusticlavius', 'fame' => 160, 'perk' => 'Róma zsoldnaponként +60 ezüstöt küld.', 'csp' => 5, 'gold' => 60, 'loot' => 0.0, 'recruit' => 1],
    ['name' => 'Császári procurator', 'latin' => 'procurator Augusti', 'fame' => 320, 'perk' => 'A hadjáratok +15% pénzt hoznak.', 'csp' => 5, 'gold' => 60, 'loot' => 0.15, 'recruit' => 1],
    ['name' => 'Egyiptom praefectusa', 'latin' => 'praefectus Aegypti', 'fame' => 600, 'perk' => 'Naponta további +5 CSP, és az újoncok 3. szinten érkeznek.', 'csp' => 10, 'gold' => 60, 'loot' => 0.15, 'recruit' => 3],
];
const GAME_PROMOTION_CSP = 6;
/** Mi mennyi hírnevet ér. */
const GAME_FAME = ['quest' => 5, 'task' => 1, 'raid' => 8, 'camp' => 4, 'campaign' => 3, 'request' => 2, 'veteran' => 1];
/** Pártfogók: név, ki ő, hatás. A váltás hírnévbe kerül. */
const GAME_PATRONS = [
    'burrus' => ['Afranius Burrus', 'Vaisoból származó tiszt, a császári család embere.', 'Minden katonád támadása +5%.'],
    'seneca' => ['Annaeus Seneca', 'Filozófus, az ifjú Nero nevelője.', 'A követjárás 3 ponttal többet javít.'],
    'pallas' => ['Antonius Pallas', 'A császári kincstár nagy hatalmú írnoka.', 'Zsoldnaponként +40 ezüst.'],
];
const GAME_PATRON_CHANGE = 15;
const GAME_LETTER_EVERY = 6;
/** Levelek Rómából. Minden válasz: szöveg, ár, nyereség. Kulcsok: gold, csp, fame, morale, supplies, log, xp. */
const GAME_LETTERS = [
    'games' => ['Játékok a circusban', 'A senatus kocsiversenyt rendez a nép örömére, és adományokat vár a tisztektől.', [['Bőkezű adomány', ['gold' => 150], ['fame' => 12]], ['Szerény adomány', ['gold' => 60], ['fame' => 5]], ['Most a katonáimé az elsőség', [], ['morale' => 1]]]],
    'grain' => ['Gabona Rómának', 'Késnek a gabonahajók. A praefectus annonae minden helyőrségtől segítséget kér.', [['Két láda ellátmány', ['supplies' => 2], ['fame' => 8]], ['Vegyenek belőle a pénzemből', ['gold' => 80], ['fame' => 6]], ['Nálunk is szűkös a készlet', [], []]]],
    'report' => ['Jelentés a császárnak', 'Claudius maga olvassa a határvidékről érkező jelentéseket. Hogyan írod meg?', [['Alaposan, térképpel', ['csp' => 6], ['fame' => 9]], ['Röviden és pontosan', ['csp' => 2], ['fame' => 4]]]],
    'road' => ['Új út épül', 'A birodalmi útépítők farönköt keresnek a mocsári szakaszokhoz.', [['Hat farönköt küldök', ['log' => 6], ['fame' => 10, 'gold' => 40]], ['Három farönk jut', ['log' => 3], ['fame' => 5]], ['Most nem tudok adni', [], []]]],
    'dinner' => ['Meghívás vacsorára', 'Átutazó senator száll meg nálad. A vacsorán sok múlhat.', [['Ünnepi lakoma', ['gold' => 100], ['fame' => 9]], ['Katonás vacsora a tűz mellett', ['csp' => 3], ['fame' => 5, 'morale' => 1]]]],
    'inscription' => ['Feliratos kő', 'A kőfaragó vésne egy feliratot. Kinek a nevét tegye az első sorba?', [['A császárét', ['gold' => 50], ['fame' => 8]], ['A katonáimét', ['gold' => 50], ['fame' => 3, 'morale' => 2]]]],
    'young' => ['Egy ifjú tiszt', 'Egy lovagi család kéri, hogy tanítsd a fiukat a szolgálatra.', [['Magam tanítom', ['csp' => 8], ['fame' => 10, 'xp' => 2]], ['A katonáim közt tanuljon', ['csp' => 3], ['fame' => 5]], ['Nincs rá időm', [], []]]],
    'temple' => ['Szentély építése', 'A környék lakói szentélyt emelnének Mercuriusnak, az utazók istenének.', [['Fát és pénzt is adok', ['log' => 3, 'gold' => 50], ['fame' => 11]], ['Fát adok hozzá', ['log' => 3], ['fame' => 5]], ['Kívánok hozzá sok szerencsét', [], ['fame' => 1]]]],
    'census' => ['Összeírják a katonákat', 'Egy írnok névsort kér mindenkiről, aki nálad szolgál. A tavalyi lista szerint három lovad is legionárius.', [['Magam javítom ki', ['csp' => 5], ['fame' => 7]], ['Az írnok találja ki', ['csp' => 1], ['fame' => 2]]]],
    'medal' => ['Kitüntetések elosztása', 'Rómából egy doboz jelvény érkezett, de kísérőlevél nélkül. Ki kapja őket?', [['A legbátrabbak, ünnepélyesen', ['csp' => 4], ['morale' => 3]], ['Visszaírok, kérem a listát', ['csp' => 1], ['fame' => 4]]]],
    'auditor' => ['Számvevők érkeznek', 'A kincstár két embere átnézi a könyveidet. Az egyik kedves, a másik figyel.', [['Mindent megmutatok nekik', ['csp' => 5], ['fame' => 6, 'gold' => 40]], ['Jó vacsorával fogadom őket', ['gold' => 60], ['fame' => 6]], ['Várjanak a kapuban', [], ['morale' => 1]]]],
    'statue' => ['Szobor a császárnak', 'Minden helyőrség szobrot állít Claudiusnak. A kőfaragó a tiédhez is kér némi előleget.', [['Márványból készüljön', ['gold' => 130], ['fame' => 12]], ['Fából is szép lesz', ['log' => 3], ['fame' => 5]], ['Festett tábla is megteszi', ['csp' => 2], ['fame' => 2]]]],
    'archer' => ['Verseny a katonák közt', 'A testőrség íjászversenyt hirdet, és minden helyőrségből várnak egy csapatot.', [['Felkészítjük a legjobbakat', ['csp' => 7], ['fame' => 9, 'xp' => 1]], ['Aki akar, menjen', ['csp' => 2], ['fame' => 3, 'morale' => 1]]]],
    'maps' => ['Pontatlan térképek', 'Rómában a te helyőrséged még mindig a folyó rossz oldalán szerepel.', [['Új térképet rajzolok nekik', ['csp' => 6], ['fame' => 8, 'xp' => 1]], ['Megírom, hogy jó helyen vagyunk', ['csp' => 1], ['fame' => 3]]]],
    'orphans' => ['Elesettek gyerekei', 'Egy özvegy gyűjtést szervez az elesett katonák gyerekeinek.', [['Bőkezűen adakozom', ['gold' => 110], ['fame' => 7, 'morale' => 2]], ['Ellátmányt küldök', ['supplies' => 2], ['fame' => 5, 'morale' => 1]], ['Most nem futja', [], []]]],
    'rumour' => ['Rossz hírbe hoztak', 'Valaki azt terjeszti Rómában, hogy a katonáid egész nap kockáznak. Ebben van is valami.', [['Részletes naplót küldök', ['csp' => 5], ['fame' => 8]], ['Meghívom, győződjön meg róla', ['gold' => 40], ['fame' => 6]], ['A tettek beszéljenek', [], ['morale' => 1]]]],
    'beast_show' => ['Vadállat a játékokra', 'Az arénák beszerzője élő farkast kér. Azt írja, sietős, és bánjatok vele kedvesen.', [['Csapdát állítunk', ['rope' => 1, 'csp' => 4], ['gold' => 110, 'fame' => 4]], ['Csak bundát tudunk küldeni', [], ['gold' => 30]]]],
    'recruiting' => ['Toborzó úton', 'Egy toborzótiszt a te történeteiddel csábítaná az ifjakat. Szabad-e egy kicsit kiszínezni őket?', [['Csak az igazat írja', ['csp' => 3], ['fame' => 6]], ['Színezze csak ki', [], ['fame' => 4]], ['Beszélek velük én magam', ['csp' => 6], ['fame' => 9, 'xp' => 1]]]],
    'law' => ['Vitás örökség', 'Egy elesett katonád végrendeletét két testvér is a magáénak mondja. A bíró a te szavadra vár.', [['Utánajárok az igazságnak', ['csp' => 5], ['fame' => 7, 'morale' => 1]], ['Felezzék meg', ['csp' => 1], ['fame' => 3]]]],
    'wine' => ['Bor a császári pincéből', 'Tíz hordó bort kaptál a császártól. Kilenc érkezett meg, és a kocsis énekel.', [['Kiosztom a katonáknak', [], ['morale' => 3]], ['Továbbadom a kereskedőknek', [], ['gold' => 90]], ['Köszönőlevelet írok, tíz hordóról', ['csp' => 2], ['fame' => 6]]]],
    'spy' => ['Egy kém levele', 'Titkos levelet fogtak el az úton. A pecsét egy senatoré, a tartalma kínos.', [['Olvasatlanul küldöm vissza', ['csp' => 2], ['fame' => 9]], ['A császár embereinek adom', ['csp' => 3], ['fame' => 6, 'gold' => 60]], ['Elégetem', [], ['xp' => 1]]]],
    'doctor' => ['Orvost keres a légió', 'A közeli légió felcsere megbetegedett. Tudnál segíteni nekik, amíg új nem érkezik?', [['Elküldöm a legjobb emberem', ['csp' => 6], ['fame' => 10]], ['Gyógyfüvet és leírást küldök', ['csp' => 3], ['fame' => 5]], ['Itt is szükség van rá', [], ['morale' => 1]]]],
    'poets' => ['Vers a határról', 'Egy ifjú római költő a táborodról írna, de sosem járt táborban. Mit írjon?', [['Hadd jöjjön el egy hétre', ['supplies' => 1], ['fame' => 7]], ['Leírom neki a hajnali őrséget', ['csp' => 3], ['fame' => 5, 'xp' => 1]], ['Írjon a sárról', [], ['fame' => 2]]]],
    'bridge' => ['Híd vagy komp', 'A helytartó tanácsot kér: híd épüljön a folyón, vagy elég a komp?', [['Híd, és adok hozzá fát', ['log' => 5], ['fame' => 11]], ['Komp, kötelet küldök', ['rope' => 1], ['fame' => 6]], ['Döntsön a helytartó', [], ['fame' => 1]]]],
];

function game_rank(PDO $pdo): array
{
    return GAME_RANKS[max(0, min(count(GAME_RANKS) - 1, game_state_int($pdo, 'career_rank')))];
}

function game_patron(PDO $pdo): string
{
    return (string) $pdo->query("SELECT v FROM game_state WHERE k='career_patron'")->fetchColumn();
}

/** Hírnév egy tettért. Új rang az elért hírnév után, kérelemre jár. */
function game_add_prestige(PDO $pdo, string $deed, int $times = 1): int
{
    $gain = (GAME_FAME[$deed] + game_bonus($pdo, 'fame')) * $times;
    game_set_state($pdo, 'fame', (string) (game_state_int($pdo, 'fame') + $gain));
    return $gain;
}

/** Néhány naponta levél jön Rómából; amíg nincs rá válasz, nem jön újabb. */
function game_career_day(PDO $pdo, int $day, string $now): void
{
    $open = (string) $pdo->query("SELECT v FROM game_state WHERE k='career_letter'")->fetchColumn();
    if (!game_is_open($pdo, 'career') || $open !== '' || $day < game_state_int($pdo, 'next_letter_day')) return;
    $key = game_next_letter($pdo, $day);
    game_set_state($pdo, 'career_letter', $key);
    game_set_state($pdo, 'last_letter', $key);
    game_log_event($pdo, $now, 'quest', (isset(GAME_FAMILY_LETTERS[$key]) ? 'Levél otthonról: ' : 'Levél Rómából: ') . game_letter($pdo, $key)[0] . '. A Parancsnoki sátorban válaszolhatsz.');
    game_mail($pdo, $now, 'rome', (isset(GAME_FAMILY_LETTERS[$key]) ? 'Levél otthonról: ' : 'Levél Rómából: ') . game_letter($pdo, $key)[0], 'A futár válaszra vár. A teljes levelet és a lehetséges válaszokat a parancsnok karakterlapján találod.', 'career');
}

/** Válasz egy levélre, vagy ha $offer igaz, a házassági ajánlatra, meghívásra. */
function game_answer_letter(PDO $pdo, int $choice, bool $offer = false): string
{
    $from = $offer ? 'career_offer' : 'career_letter';
    $key = (string) $pdo->query("SELECT v FROM game_state WHERE k='$from'")->fetchColumn();
    $answer = game_letter($pdo, $key)[2][$choice] ?? throw new RuntimeException('Erre a levélre már válaszoltál.');
    foreach ($answer[1] as $what => $n) {
        if ($what === 'gold' || $what === 'csp') { game_spend($pdo, $what, $n, $what === 'gold' ? 'Nincs elég pénzed: ' . game_money($n) . ' kell.' : 'Nincs elég CSP: ' . $n . ' kell.', 'Levelek Rómából'); continue; }
        $q = $pdo->prepare('UPDATE items SET qty=qty-? WHERE slug=? AND qty>=?');
        $q->execute([$n, $what, $n]);
        if ($q->rowCount() !== 1) throw new RuntimeException('Nincs ennyi a raktárban.');
    }
    $got = [];
    foreach ($answer[2] as $what => $n) {
        if ($what === 'fame') game_set_state($pdo, 'fame', (string) (game_state_int($pdo, 'fame') + $n));
        elseif ($what === 'gold') game_add_gold($pdo, $n, 'Levelek Rómából');
        elseif ($what === 'xp') game_award_commander_xp($pdo, $n);
        elseif ($what === 'morale') game_change_morale($pdo, array_map('intval', $pdo->query('SELECT id FROM soldiers')->fetchAll(PDO::FETCH_COLUMN)), $n);
        $got[] = $what === 'gold' ? '+' . game_money($n) : '+' . $n . ' ' . ['fame' => 'hírnév', 'xp' => 'parancsnoki XP', 'morale' => 'morál'][$what];
    }
    game_letter_effects($pdo, $key, $answer);
    game_set_state($pdo, $from, '');
    if (!$offer) game_set_state($pdo, 'next_letter_day', (string) (game_state_int($pdo, 'day_counter') + GAME_LETTER_EVERY));
    return 'A válaszodat elvitte a futár.' . ($got ? ' ' . implode(', ', $got) . '.' : '');
}

function game_promote(PDO $pdo): string
{
    $rank = game_state_int($pdo, 'career_rank');
    $next = GAME_RANKS[$rank + 1] ?? throw new RuntimeException('Elérted a lovagrendi pálya csúcsát.');
    if (game_state_int($pdo, 'fame') < $next['fame']) throw new RuntimeException('Ehhez ' . $next['fame'] . ' hírnév kell.');
    if (!game_pay_step($pdo, 'career:promotion', GAME_PROMOTION_CSP)) return '';
    game_set_state($pdo, 'career_rank', (string) ($rank + 1));
    game_life_note($pdo, 'rank', 'Előléptettek: ' . $next['name'] . ' (' . $next['latin'] . ').');
    game_log_event($pdo, game_simulated_time($pdo), 'quest', 'Előléptetés! Új rangod: ' . $next['name'] . ' (' . $next['latin'] . '). ' . $next['perk']);
    return 'Előléptettek: ' . $next['name'] . '. ' . $next['perk'];
}

function game_choose_patron(PDO $pdo, string $key): string
{
    if (!isset(GAME_PATRONS[$key])) throw new RuntimeException('Ismeretlen pártfogó.');
    if (game_state_int($pdo, 'career_rank') < 1) throw new RuntimeException('Pártfogót az első előléptetésed után választhatsz.');
    $old = game_patron($pdo);
    if ($old === $key) throw new RuntimeException('Ő már a pártfogód.');
    if ($old !== '') game_spend($pdo, 'fame', GAME_PATRON_CHANGE, 'A váltáshoz ' . GAME_PATRON_CHANGE . ' hírnév kell.');
    game_set_state($pdo, 'career_patron', $key);
    game_life_note($pdo, 'patron', ($old === '' ? 'Pártfogóra találtál: ' : 'Új pártfogóhoz szegődtél: ') . GAME_PATRONS[$key][0] . '. ' . GAME_PATRONS[$key][1]);
    return 'Új pártfogód: ' . GAME_PATRONS[$key][0] . '. ' . GAME_PATRONS[$key][2];
}

function player_game_career_content(PDO $pdo): void
{
    $done = (int) $pdo->query("SELECT COUNT(*) FROM quests WHERE status='claimed'")->fetchColumn();
    // A régi mentésekben a már teljesített küldetések is számítanak.
    foreach (['fame' => (string) ($done * GAME_FAME['quest']), 'career_rank' => '0', 'career_patron' => '', 'career_letter' => '', 'last_letter' => '', 'next_letter_day' => (string) (game_state_int($pdo, 'day_counter') + 2)] as $k => $v) game_set_state($pdo, $k, $v);
}

// ---------------------------------------------------------------- v14 -> v15

/** A 0.16-os változat új táblái; új játéknál és frissítésnél is ez fut le. */
function player_game_v15_schema(PDO $pdo): void
{
    player_game_life_schema($pdo);
    player_game_trade_schema($pdo);
    player_game_raid_schema($pdo);
    player_game_ally_schema($pdo);
}

function player_game_v15_content(PDO $pdo): void
{
    player_game_life_content($pdo);
    player_game_ally_content($pdo);
    player_game_career_content($pdo);
    player_game_trade_content($pdo);
    player_game_raid_content($pdo);
}

function player_game_migrate_v14_to_v15(PDO $pdo): void
{
    player_game_v15_schema($pdo);
    player_game_v15_content($pdo);
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([15]);
}
