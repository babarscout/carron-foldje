<?php
declare(strict_types=1);

// ================================================================
// MEGKERESÉSEK: HÁZASSÁGI AJÁNLATOK ÉS LAKOMÁK
// Nagyjából a 10., 20., 30. ... napon jön egy, a levelektől külön. Minél nagyobb a parancsnok hírneve,
// annál előkelőbb házból. A válaszok alakja ugyanaz, mint a leveleké (game-career.php).
// ================================================================

const GAME_OFFER_EVERY = 10;
/** Az esküvő után legkorábban ennyi nappal születhet gyermek. */
const GAME_WEDDING_REST = 14;

/** név => [hírnév, család, hozomány]. Az ajánlat mindig a két legelőkelőbb, még nem kérdezett ház. */
const GAME_BRIDES = [
    'Attia' => [0, 'egy leszerelt centurio lánya', ['morale' => 1]],
    'Vibia' => [0, 'egy arelatei kereskedő lánya', ['gold' => 80]],
    'Sextia' => [10, 'egy avaricumi vaskereskedő lánya', ['gold' => 120]],
    'Iulia Matrona' => [20, 'egy gall előkelő lánya, akinek apja Caesartól kapott polgárjogot', ['gold' => 100, 'fame' => 4]],
    'Pompeia' => [40, 'egy nemaususi városatya lánya', ['gold' => 150, 'fame' => 6]],
    'Cornelia' => [70, 'egy római lovag lánya', ['gold' => 150, 'fame' => 12]],
    'Valeria Messala' => [120, 'egy narbói földbirtokos lánya, rokonai közt senatorok is vannak', ['gold' => 300, 'fame' => 15]],
    'Domitia' => [180, 'egy volt praetor lánya', ['gold' => 300, 'fame' => 25]],
    'Aemilia Lepida' => [280, 'egy consuli család lánya', ['gold' => 450, 'fame' => 40]],
];

/** Lakomák: [hírnév, cím, szöveg, válaszok]. */
const GAME_FEASTS = [
    'feast_veteran' => [0, 'Szüreti lakoma a veteránoknál', 'A környéken letelepedett veteránok disznót sütnek, és szeretnék, ha a parancsnok is velük ülne le.', [['Elmegyek, és viszek ellátmányt', ['supplies' => 1], ['fame' => 3, 'morale' => 1], 'A veteránokkal ünnepeltél. Hajnalig mesélték a régi hadjáratokat.'], ['Benézek hozzájuk', ['csp' => 2], ['fame' => 2]], ['Kimentem magam', [], []]]],
    'feast_smith' => [0, 'Lakoma a kovácsok céhénél', 'Az avaricumi kovácsok ünneplik a védőistenüket, Vulcanust. A vasukról híresek, és a vevőikre is szeretnek inni.', [['Ajándékkal megyek', ['gold' => 40], ['fame' => 4, 'xp' => 1], 'Vulcanus ünnepén az avaricumi kovácsok vendége voltál.'], ['Koccintok velük', ['csp' => 2], ['fame' => 2]], ['Most nem érek rá', [], []]]],
    'feast_merchant' => [8, 'Vacsora egy borkereskedőnél', 'Egy narbói borkereskedő új hordókat nyit, és tiszteket hív az asztalához.', [['Elmegyek, és hozok neki vevőket', ['csp' => 4], ['gold' => 70, 'fame' => 2], 'Egy narbói borkereskedő asztalánál jó üzletet közvetítettél.'], ['Csak kóstolni megyek', ['csp' => 1], ['fame' => 2]], ['Kimentem magam', [], []]]],
    'feast_hunt' => [15, 'Vadászat és lakoma', 'Egy gall nagybirtokos vaddisznóvadászatra hív, utána az egész falu együtt eszik.', [['Az első sorban lovagolok', ['csp' => 5], ['fame' => 6, 'xp' => 2], 'Egy gall nagybirtokos vadászatán te ejtetted el a kant.'], ['A lakomára érkezem', ['csp' => 2], ['fame' => 3]], ['Most nem megyek', [], []]]],
    'feast_city' => [30, 'A városi tanács lakomája', 'Avaricum tanácsa a helyőrség tiszteletére rendez vacsorát. Beszédet is várnak tőled.', [['Hosszú beszéddel készülök', ['csp' => 6], ['fame' => 9], 'Avaricum tanácsa előtt mondtál beszédet. A városatyák felállva tapsoltak.'], ['Ajándékot viszek a városnak', ['gold' => 80], ['fame' => 9]], ['Egy tisztemet küldöm', [], ['fame' => 1]]]],
    'feast_tribune' => [60, 'Vacsora egy legiotribunusnál', 'Egy tribunus a Rajnától utazik Rómába. A vacsoráján a határ jövőjéről esik szó.', [['Térképet viszek magammal', ['csp' => 6], ['fame' => 11, 'xp' => 2], 'Egy legiotribunus vacsoráján a te térképed fölött vitatták meg a Rajna védelmét.'], ['Bort küldök előre', ['gold' => 80], ['fame' => 10]], ['Kimentem magam', [], []]]],
    'feast_poet' => [90, 'Felolvasás és lakoma Lugdunumban', 'Egy költő a hőstetteidről írt verset. Egy gazdag ház ad hozzá termet és vacsorát.', [['Ott leszek, és megjutalmazom', ['gold' => 120], ['fame' => 16], 'Lugdunumban verset olvastak fel a tetteidről. Néhány sorát a katonáid is tudják.'], ['Szerényen a hátsó sorban ülök', ['csp' => 4], ['fame' => 9]], ['Nem szeretem a verseket', [], ['morale' => 1]]]],
    'feast_governor' => [140, 'A helytartó lakomája', 'Gallia helytartója téged is az asztalához ültet. Ilyen meghívást kevesen kapnak.', [['Díszes ajándékkal megyek', ['gold' => 180], ['fame' => 24], 'Gallia helytartójának asztalánál a harmadik helyen ültél.'], ['Katonához illően, ajándék nélkül', ['csp' => 6], ['fame' => 14]], ['Kimentem magam', [], []]]],
    'feast_senator' => [220, 'Egy senator villája', 'Egy senator a baiae-i villájába hív pár napra. Azt mondják, itt dől el, ki kap új hivatalt.', [['Elutazom', ['csp' => 12], ['fame' => 32, 'xp' => 3], 'Baiaeben, egy senator villájában töltöttél néhány napot.'], ['Ritka ajándékot küldök', ['gold' => 250], ['fame' => 28]], ['A katonáimmal maradok', [], ['morale' => 2]]]],
    'feast_palace' => [320, 'Lakoma a Palatinuson', 'A császári ház vendége lehetsz egy este. Claudius maga is szereti a hosszú vacsorákat.', [['A legjobb tógámban megyek', ['gold' => 300], ['fame' => 45], 'Claudius császár asztalánál vacsoráztál a Palatinuson.'], ['Harci sebeimmel, dísz nélkül', ['csp' => 12], ['fame' => 35], 'Dísz nélkül jelentél meg a Palatinuson. Másnap erről beszélt Róma.'], ['Betegséget jelentek', [], []]]],
];

/** A következő megkeresés napja: a tizedik, huszadik, harmincadik... nap körül. */
function game_offer_due(PDO $pdo, int $day): bool
{
    $next = game_state_int($pdo, 'next_offer_day', -1);
    if ($next < 0) {
        $next = max(1, (int) ceil(($day + 1) / GAME_OFFER_EVERY)) * GAME_OFFER_EVERY;
        game_set_state($pdo, 'next_offer_day', (string) $next);
    }
    return $day >= $next;
}

/** @return list<string> a már kérdezett házak és lakomák */
function game_offers_seen(PDO $pdo): array
{
    return array_values(array_filter(explode(',', (string) $pdo->query("SELECT v FROM game_state WHERE k='offers_seen'")->fetchColumn())));
}

/** A hírnévhez illő legelőkelőbb, még nem kérdezett lehetőségek. @param array<string,array> $all @return list<string> */
function game_offer_best(array $all, int $fame, array $seen, int $count): array
{
    $open = array_filter($all, static fn (array $o, string $k): bool => $o[0] <= $fame && !in_array($k, $seen, true), ARRAY_FILTER_USE_BOTH);
    uasort($open, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
    return array_slice(array_keys($open), 0, $count);
}

/** Új megkeresés, ha itt az ideje. A megválaszolatlan régi helyére lép. */
function game_offer_day(PDO $pdo, int $day, string $now): void
{
    if (!game_offer_due($pdo, $day) || !game_is_open($pdo, 'career')) return;
    // A következő megint a kerek tizedik nap körül jön, legfeljebb egy nap eltéréssel.
    game_set_state($pdo, 'next_offer_day', (string) ((intdiv($day + 1, GAME_OFFER_EVERY) + 1) * GAME_OFFER_EVERY + random_int(-1, 1)));
    $fame = game_state_int($pdo, 'fame');
    $seen = game_offers_seen($pdo);
    $last = (string) $pdo->query("SELECT v FROM game_state WHERE k='last_offer'")->fetchColumn();
    $brides = game_family($pdo)['wife'] === '' ? game_offer_best(GAME_BRIDES, $fame, $seen, 2) : [];
    $feasts = game_offer_best(GAME_FEASTS, $fame, $seen, 3);
    // Ha már minden lakomán voltál, a régi házigazdák újra hívnak.
    if (!$feasts) $feasts = game_offer_best(GAME_FEASTS, $fame, [$last], 3);
    $wed = $brides && !str_starts_with($last, 'wed:') && ($last !== '' || random_int(0, 1) === 1);
    $key = $wed ? 'wed:' . implode(':', $brides) : $feasts[array_rand($feasts)];
    game_set_state($pdo, 'career_offer', $key);
    game_set_state($pdo, 'last_offer', $key);
    game_set_state($pdo, 'offers_seen', implode(',', [...$seen, ...($wed ? $brides : [$key])]));
    game_log_event($pdo, $now, 'quest', ($wed ? 'Házassági ajánlat érkezett' : 'Meghívás: ' . GAME_FEASTS[$key][1]) . '. A Parancsnoki sátorban válaszolhatsz.');
    game_mail($pdo, $now, 'rome', $wed ? 'Házassági ajánlat' : 'Meghívás: ' . GAME_FEASTS[$key][1], 'Római család írt neked. A részleteket és a válaszlehetőségeket a Parancsnoki sátor Karrier fülén találod.', 'career');
}

/** A megkeresés levélként: cím, szöveg, válaszok, felirat. */
function game_offer(string $key): ?array
{
    if (isset(GAME_FEASTS[$key])) return [GAME_FEASTS[$key][1], GAME_FEASTS[$key][2], GAME_FEASTS[$key][3], 'MEGHÍVÁS'];
    if (!str_starts_with($key, 'wed:')) return null;
    $answers = [];
    foreach (array_slice(explode(':', $key), 1) as $name) if ($b = GAME_BRIDES[$name] ?? null) $answers[] = ['Feleségül veszem: ' . $name . ', ' . $b[1], [], $b[2], 'Megházasodtál. A feleséged ' . $name . ', ' . $b[1] . '.', ['wife' => $name]];
    $answers[] = ['Még nem nősülök', [], []];
    return ['Házassági ajánlat', 'Apád írja: jó hírű házak szívesen látnának vejüknek. Ha most nemet mondasz, később más család is jelentkezik. Minél többet hallanak rólad Rómában, annál előkelőbb.', $answers, 'LEVÉL OTTHONRÓL'];
}
