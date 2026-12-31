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
    'Severa' => [0, 'egy lugdunumi révész lánya, aki nálad is jobban evez', ['morale' => 2]],
    'Bellicia' => [0, 'egy gall kovácsmester lánya', ['gold' => 60, 'morale' => 1]],
    'Titia' => [5, 'egy cenabumi gabonakereskedő lánya', ['gold' => 110]],
    'Marcia' => [5, 'a legidősebb veteránod lánya', ['morale' => 3]],
    'Catia' => [15, 'egy burdigalai borkereskedő lánya', ['gold' => 140]],
    'Sabina' => [15, 'egy vándororvos lánya, aki maga is ért a gyógyfüvekhez', ['fame' => 3, 'morale' => 2]],
    'Lollia' => [25, 'egy arausiói kőfaragó mester lánya', ['gold' => 120, 'fame' => 4]],
    'Rubria' => [30, 'egy massiliai hajótulajdonos lánya', ['gold' => 200]],
    'Aurelia' => [35, 'egy viennai rétor lánya, aki fejből tudja Homérost', ['fame' => 8]],
    'Caecilia' => [50, 'egy lugdunumi pénzverőmester lánya', ['gold' => 220, 'fame' => 4]],
    'Flavia' => [55, 'egy tribunus özvegy nővére', ['gold' => 100, 'fame' => 11]],
    'Octavia Minor' => [65, 'egy augustodunumi iskolamester lánya, akinek tanítványai közt senatorok fiai ülnek', ['gold' => 120, 'fame' => 12]],
    'Licinia' => [85, 'egy aquileiai borostyánkereskedő lánya', ['gold' => 280, 'fame' => 8]],
    'Claudia Rufina' => [100, 'a császári posta egyik felügyelőjének lánya', ['gold' => 200, 'fame' => 16]],
    'Papiria' => [140, 'egy hajóhad parancsnokának lánya', ['gold' => 260, 'fame' => 20]],
    'Fabia' => [160, 'egy ősi, de elszegényedett patricius család lánya', ['fame' => 32]],
    'Calpurnia' => [210, 'egy proconsul unokahúga', ['gold' => 350, 'fame' => 28]],
    'Sulpicia' => [240, 'egy senator költő lánya', ['gold' => 300, 'fame' => 36]],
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
    'feast_fish' => [0, 'Halászok vacsorája', 'A folyó menti halászok az évad első fogását osztják meg veled. A halnak még mozog a farka.', [['Viszek hozzá ellátmányt', ['supplies' => 1], ['fame' => 3, 'morale' => 1], 'A halászokkal vacsoráztál a folyóparton, mezítláb, a homokban.'], ['Kóstolok egy falatot', ['csp' => 1], ['fame' => 1]], ['Nem bírom a halszagot', [], []]]],
    'feast_wedding' => [0, 'Falusi lakodalom', 'A pék lánya férjhez megy, és szerencsét hozna, ha egy tiszt is táncolna az esküvőn.', [['Táncolok, és ajándékot adok', ['gold' => 40], ['fame' => 4, 'morale' => 1], 'Egy falusi lakodalomban hajnalig táncoltál. A pék azóta is emlegeti.'], ['Kívánok nekik sok boldogságot', ['csp' => 2], ['fame' => 2]], ['Nem tudok táncolni', [], []]]],
    'feast_harvest' => [0, 'Aratóünnep', 'Az aratók az utolsó kévét koszorúba fonják. Azé lesz, aki a legtöbb munkást megvendégeli.', [['Én vendégelem meg őket', ['supplies' => 2], ['fame' => 6], 'Megvendégelted az aratókat, és a tiéd lett az utolsó kéve koszorúja.'], ['Beállok kaszálni egy órára', ['csp' => 3], ['fame' => 3, 'xp' => 1]], ['Majd jövőre', [], []]]],
    'feast_potter' => [5, 'A fazekasok kemencéje', 'Új kemencét avatnak a fazekasok. Az első tálba a te neved kerülne, ha eljössz.', [['Fát is viszek az első tűzhöz', ['log' => 2], ['fame' => 5], 'Az új fazekaskemence első tálján a te neved áll.'], ['Megnézem az avatást', ['csp' => 2], ['fame' => 2]], ['Most nem érek rá', [], []]]],
    'feast_shepherd' => [5, 'Bárány a hegyen', 'A pásztorok bárányt sütnek, és közben arról vitáznak, látott-e már valaki igazi farkasembert.', [['Hallgatom őket hajnalig', ['csp' => 3], ['fame' => 3, 'xp' => 1], 'Pásztorokkal virrasztottál a hegyen. Azóta másképp nézel a teliholdra.'], ['Hozok hozzá bort', ['gold' => 30], ['fame' => 3]], ['A bárányt sajnálom', [], []]]],
    'feast_actors' => [10, 'Vándorszínészek estje', 'Egy színtársulat Plautust játszik a piactéren, utána közös vacsora lesz. A hencegő katona szerepére keresnek valakit.', [['Eljátszom a hencegő katonát', ['csp' => 4], ['fame' => 6, 'morale' => 1], 'A hencegő katonát játszottad egy vándortársulattal. A saját embereid nevettek a leghangosabban.'], ['Állom a vacsorát', ['gold' => 50], ['fame' => 5]], ['Csak nézőként maradok', [], ['fame' => 1]]]],
    'feast_horse' => [12, 'Lóvásár Augustodunumban', 'A lókereskedők vacsorát adnak a vásár előestéjén. Itt dől el, melyik ló mennyit ér.', [['Megmutatom, hogy értek a lovakhoz', ['csp' => 4], ['gold' => 60, 'fame' => 3], 'Az augustodunumi lóvásáron kiszúrtál egy átfestett szürkét. A kereskedők azóta tisztelnek.'], ['Csak körbenézek', ['csp' => 1], ['fame' => 1]], ['Van elég lovam', [], []]]],
    'feast_bath' => [20, 'Új fürdő avatása', 'Avaricumban fürdőt avatnak. A polgárok szerint a legfontosabb dolgok úgyis a medencében dőlnek el.', [['Végigülöm a meleg medencében', ['csp' => 3], ['fame' => 5], 'Az avaricumi fürdő avatásán három ügyet is elintéztél a gőzben.'], ['Olajat küldök ajándékba', ['gold' => 50], ['fame' => 6]], ['Van kád a táborban', [], []]]],
    'feast_priest' => [25, 'Áldozati lakoma', 'Augustus oltáránál Gallia papjai áldozatot mutatnak be, és asztalhoz ülnek utána.', [['Áldozati állatot ajándékozok', ['gold' => 80], ['fame' => 9], 'Lugdunum mellett, Augustus oltáránál a te bikádat áldozták fel.'], ['Díszőrséget állítok', ['csp' => 4], ['fame' => 6]], ['Távolról imádkozom', [], ['fame' => 1]]]],
    'feast_philosopher' => [35, 'Egy filozófus asztalánál', 'Massiliában egy görög bölcs vacsorája kenyérből, olajbogyóból és kellemetlen kérdésekből áll.', [['Válaszolok a kérdéseire', ['csp' => 5], ['fame' => 7, 'xp' => 2], 'Egy massiliai filozófus megkérdezte, mi a bátorság. Hajnalra jutottatok el a feléig.'], ['Hozok magammal sajtot', ['gold' => 30], ['fame' => 4]], ['Inkább éhes maradok', [], []]]],
    'feast_race' => [45, 'Kocsihajtók vacsorája', 'A győztes kocsihajtó mindenkit meghív, aki rá fogadott. Azt is, aki csak állítja.', [['Fogadok rá a következő futamon is', ['gold' => 70], ['fame' => 8, 'morale' => 1], 'A győztes kocsihajtó asztalánál ültél. A zöldek azóta magukénak tartanak.'], ['Elmondom, hogyan etesd a lovakat', ['csp' => 3], ['fame' => 6]], ['A kékeknek drukkolok', [], ['fame' => 1]]]],
    'feast_engineer' => [55, 'A hadmérnökök asztala', 'A vízvezeték építői asztalhoz ülnek, és kenyérből építenek hídmodellt. A bor lesz a folyó.', [['Kiszámolom velük az íveket', ['csp' => 6], ['fame' => 9, 'xp' => 2], 'Hadmérnökökkel kenyérből építettél hidat. Megállt.'], ['Hozok farönköt az igazihoz', ['log' => 4], ['fame' => 10]], ['Megeszem a hidat', [], ['morale' => 1]]]],
    'feast_treasurer' => [70, 'A kincstárnok vendégsége', 'Gallia pénzügyi felügyelője számolja a vendégeit, a poharakat és a hazugságokat.', [['Pontos számadással érkezem', ['csp' => 6], ['gold' => 90, 'fame' => 6], 'A pénzügyi felügyelő szerint a tiéd Gallia egyetlen hibátlan kasszája.'], ['Finom bort viszek', ['gold' => 80], ['fame' => 10]], ['Sok a dolgom', [], []]]],
    'feast_king' => [80, 'Egy szövetséges törzs királyánál', 'Egy Rajnán túli király ivókürtöt nyújt feléd. Letenni nem lehet, csak kiinni.', [['Kiiszom egy hajtásra', ['csp' => 5], ['fame' => 12], 'Egy germán király ivókürtjét egy hajtásra kiittad. A király felállt, és meghajolt.'], ['Kardot ajándékozok neki', ['gold' => 90], ['fame' => 12]], ['Elküldöm magam helyett az optiót', [], ['fame' => 2]]]],
    'feast_general' => [110, 'Egy legatus győzelmi lakomája', 'Egy legio parancsnoka a tavalyi győzelmét ünnepli. Minden meghívott tiszt mond egy pohárköszöntőt.', [['A katonákra ürítem a poharam', ['csp' => 5], ['fame' => 14, 'morale' => 2], 'Egy legatus lakomáján a közkatonákra ittál. A szolgálók is megálltak egy pillanatra.'], ['A legatusra, ajándékkal', ['gold' => 120], ['fame' => 18]], ['Kimentem magam', [], []]]],
    'feast_historian' => [130, 'Vacsora egy történetírónál', 'A házigazda könyvet ír a határvidék háborúiról, és minden vendégétől egy igaz történetet kér.', [['Elmesélem a legnagyobb hibámat', ['csp' => 6], ['fame' => 17, 'xp' => 2], 'Egy történetírónak elmesélted a legnagyobb hibádat. Azt mondta, ez lesz a legjobb fejezet.'], ['Elküldöm a hadinaplómat', ['csp' => 3], ['fame' => 10]], ['A hallgatás is válasz', [], ['fame' => 1]]]],
    'feast_ship' => [170, 'Lakoma egy hadihajón', 'A rajnai flotta parancsnoka a fedélzeten terít. Aki először tengeribeteg, az mos el.', [['Végigállom a viharban', ['csp' => 7], ['fame' => 22], 'A rajnai flotta hajóján viharban vacsoráztál. Nem te mostál el.'], ['Köteleket viszek a flottának', ['rope' => 2], ['fame' => 20]], ['A szárazföldön maradok', [], []]]],
    'feast_games' => [190, 'Díszpáholy a játékokon', 'Lugdunum három napon át játékokat rendez. A díszpáholyban egy hely a tiéd, ha kéred.', [['Beszállok a költségekbe', ['gold' => 200], ['fame' => 29], 'Lugdunum játékain a te neved is elhangzott a rendezők közt.'], ['A katonáimat viszem magammal', ['csp' => 6], ['fame' => 15, 'morale' => 3]], ['Nem szeretem a tömeget', [], []]]],
    'feast_consul' => [260, 'Egy consul búcsúvacsorája', 'Az év végén leköszönő consul azokat hívja meg, akikre a jövőben is számítana.', [['Ígéretet teszek neki', ['csp' => 10], ['fame' => 33, 'xp' => 3], 'Egy leköszönő consul búcsúvacsoráján kezet fogtatok. Nem mindenkivel tette.'], ['Ezüst serleget viszek', ['gold' => 260], ['fame' => 33]], ['Írok neki egy levelet', [], ['fame' => 3]]]],
    'feast_augusta' => [300, 'Agrippina kertjében', 'A császárné kevés embert hív a kertjébe, és mindenkiről előre tud mindent.', [['Őszinte leszek', ['csp' => 12], ['fame' => 36], 'Agrippina kertjében őszintén beszéltél. A császárné elmosolyodott, amit kevesen láttak.'], ['Galliai ékszert viszek', ['gold' => 280], ['fame' => 40]], ['Váratlan szolgálat szólít el', [], []]]],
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
    game_mail($pdo, $now, 'rome', $wed ? 'Házassági ajánlat' : 'Meghívás: ' . GAME_FEASTS[$key][1], 'Római család írt neked. A részleteket és a válaszlehetőségeket a parancsnok karakterlapján találod.', 'career');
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
