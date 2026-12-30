<?php
declare(strict_types=1);

// ================================================================
// HÍREK A RÓMAI BIRODALOMBÓL
// A játék Kr. u. 50. október 1-jén kezdődik (0. nap, GAME_START), és naponta egy nap telik el benne.
// Három forrásból áll össze a hírfolyam:
//   GAME_NEWS_EVENTS    – évhez köthető történelmi események, a megadott napon jelennek meg.
//                         Ahol a pontos nap nem ismert, a szöveg „az idén” formát használ.
//   GAME_NEWS_FESTIVALS – a római naptár ünnepei, minden évben a maguk napján.
//   GAME_NEWS_DAILY     – a korszak apróságai; a többi napon ezek váltják egymást.
// Új hírhez elég egy új sort írni a megfelelő listába.
// ================================================================
const GAME_NEWS_DAYS = 7;
const GAME_START = '0050-10-01';

const GAME_NEWS_EVENTS = [
    '0050-01-01' => ['Új consulok léptek hivatalba', 'Az évet Gaius Antistius Vetus és Marcus Suillius Nerullinus consulságával jelölik. A légiók mindenütt megújították esküjüket Claudius császárnak.'],
    '0050-01-20' => ['Veteránok Britanniában', 'Camulodunumban veteránkolónia létesült. A kiszolgált katonák földet kaptak a szigeten, a törzsek nem örülnek nekik.'],
    '0050-02-10' => ['Seneca a nevelő', 'Lucius Annaeus Seneca tavaly tért vissza korzikai száműzetéséből. Agrippina kérésére a fiatal Domitiust tanítja, akiről egyre többet beszélnek.'],
    '0050-02-25' => ['A császár fiat fogadott', 'Claudius örökbe fogadta felesége, Agrippina fiát. Az ifjú neve mostantól Nero Claudius Caesar. A palotában a kis Britannicus jövőjét latolgatják.'],
    '0050-03-08' => ['Agrippina az Augusta', 'A császárné megkapta az Augusta címet. Élő császár felesége ilyen rangot eddig nem viselt.'],
    '0050-04-02' => ['Colonia a Rajnánál', 'Az ubiusok városa, Agrippina szülőhelye, az idén colonia rangra emelkedett. Új neve Colonia Claudia Ara Agrippinensium (ma Köln).'],
    '0050-05-05' => ['Rajtaütés a chattuszokon', 'A chattuszok betörtek Felső-Germaniába. Publius Pomponius Secundus segédcsapatai visszaverték őket, és olyan rabokat is kiszabadítottak, akik Varus veresége óta, negyven éve éltek fogságban.'],
    '0050-06-03' => ['Menekülő király a Dunánál', 'Vannius, a suebek királya harminc év uralom után elvesztette trónját. A császár Pannoniában adott neki és híveinek földet.'],
    '0050-07-02' => ['Harc a silurok földjén', 'Ostorius Scapula helytartó a hegyek közt üldözi a silurokat. Vezérük, Caratacus évek óta kicsúszik a légiók kezéből.'],
    '0050-08-10' => ['Híd a Tamesisen', 'Britanniában fahíd épült a Tamesis folyón. Mellette kereskedők telepednek le, a helyet Londiniumnak hívják.'],
    '0050-09-22' => ['Nyugtalanság Iudaeában', 'Egy katona szent tekercset égetett el, mire tömegek vonultak a helytartó elé. Cumanus procurator a katonát kivégeztette.'],
    '0050-11-06' => ['Pomponius diadaljelvényei', 'Pomponius Secundus triumphusi jelvényeket kapott a chattuszok legyőzéséért. Rómában mégis inkább a tragédiáiról ismerik.'],
    '0051-01-01' => ['A császár ötödször consul', 'Claudius az idén maga viseli a consulságot, társa Servius Cornelius Salvidienus Orfitus.'],
    '0051-03-04' => ['Nero felnőtt lett', 'Nero a szokásosnál korábban ölthette fel a férfitógát. A nép pénzosztást, a katonák ajándékot kaptak.'],
    '0051-05-20' => ['Caratacus fogságban', 'Cartimandua, a brigantesek királynője kiadta Caratacust a rómaiaknak. A foglyot Rómába viszik.'],
    '0051-07-10' => ['Kegyelem a brit királynak', 'Caratacus láncra verve is emelt fővel beszélt a császár előtt. Claudius megkegyelmezett neki és a családjának.'],
    '0051-09-28' => ['Új testőrparancsnok', 'Sextus Afranius Burrus lett a praetorianus gárda egyetlen parancsnoka.'],
    '0051-10-25' => ['Fogy a gabona Rómában', 'A rossz termés miatt a városnak alig két hétre való gabonája maradt. A császárt a Forumon kenyérhéjjal dobálta meg a tömeg.'],
    '0051-11-08' => ['Hajók a téli tengeren', 'Claudius megtéríti a kárt azoknak a kereskedőknek, akik télen is gabonát hoznak, és vihar viszi el a hajójukat.'],
    '0051-11-15' => ['Vespasianus consul', 'Az év végére Titus Flavius Vespasianus kapta a consulságot, aki légiójával Britanniában tűnt ki.'],
    '0052-08-01' => ['Megérkezett az Aqua Claudia vize', 'A császár születésnapján felavatták az Aqua Claudia és az Anio Novus vízvezetéket. Mindkettő építése még Caligula alatt kezdődött.'],
    '0052-09-20' => ['Tengeri csata a Fucinus-tavon', 'Tizenegy év munkája után elkészült a tó lecsapoló alagútja. Megnyitása előtt hatalmas látványcsatát rendeztek hajókkal a tavon.'],
    '0053-06-09' => ['Császári esküvő', 'Nero feleségül vette Octaviát, Claudius lányát.'],
    '0054-10-13' => ['Meghalt Claudius császár', 'Claudius meghalt, a praetorianusok Nerót kiáltották ki császárnak. A városban mérgezett gombáról suttognak.'],
];

const GAME_NEWS_FESTIVALS = [
    '01-01' => ['Újév napja', 'Mindenki szerencsét kíván a másiknak, és mézet, fügét, aprópénzt ajándékoz.'],
    '01-09' => ['Agonalia', 'Kost áldoznak Ianusnak, a kezdetek kétarcú istenének.'],
    '02-13' => ['Parentalia', 'Megkezdődtek a halottak napjai. A családok virágot, sót és borba áztatott kenyeret visznek a sírokhoz.'],
    '02-15' => ['Lupercalia', 'Rómában a Palatinus körül futnak a luperci papok, kecskebőr szíjjal csapkodva a járókelőket. A nők szerint szerencsét hoz.'],
    '02-17' => ['Quirinalia', 'Quirinus ünnepe. A tréfásabbak a bolondok napjának hívják.'],
    '02-22' => ['Caristia', 'A rokonok közös asztalhoz ülnek, és illik kibékülni a régi haragosokkal.'],
    '02-23' => ['Terminalia', 'A szomszédok felkoszorúzzák a közös határköveket. Birtokhatárról ma tilos veszekedni.'],
    '03-01' => ['Matronalia', 'A férjek ajándékot adnak feleségüknek, a háziasszonyok megvendégelik a szolgálóikat.'],
    '03-05' => ['Isis hajója', 'A kikötőkben felszentelt hajót bocsátanak vízre: megnyílt a hajózási idény.'],
    '03-15' => ['Anna Perenna ünnepe', 'A Tiberis partján sátoroznak a rómaiak. Ahány kupa bort megisznak, annyi évet kívánnak egymásnak.'],
    '03-17' => ['Liberalia', 'A nagykorúvá vált fiúk ma öltik fel a férfitógát. Az utcákon mézes lepényt árulnak.'],
    '03-19' => ['Quinquatrus', 'Mars és Minerva ünnepe. A katonák megtisztítják fegyvereiket, a diákoknak szünetük van.'],
    '04-04' => ['Megalesia', 'Rómában színházi játékokkal ünneplik a Nagy Istenanyát.'],
    '04-19' => ['Cerealia', 'Ceres ünnepén fehér ruhában járnak, és a jó termésért fohászkodnak.'],
    '04-21' => ['Róma születésnapja', 'A Parilia napja: a pásztorok szalmatüzeken ugranak át, Róma pedig alapítását ünnepli.'],
    '04-28' => ['Floralia', 'Virágkoszorúk, tarka ruhák és színházi játékok Flora istennő tiszteletére.'],
    '05-09' => ['Lemuria', 'A családfő éjfélkor mezítláb járja a házat, és fekete babot dobál a nyugtalan szellemeknek.'],
    '05-15' => ['Mercurius napja', 'A kereskedők megszentelt vízzel hintik meg áruikat, és jó üzletért imádkoznak.'],
    '06-09' => ['Vestalia', 'A pékek és molnárok ünnepe: a szamarakat violával és kenyérfüzérrel díszítik fel.'],
    '06-24' => ['Fors Fortuna', 'Rómában feldíszített csónakokon ünneplik a szerencse istennőjét. A bor is folyik.'],
    '07-06' => ['Apollo játékai', 'Megkezdődtek a ludi Apollinares: színház, lóversenyek és lakomák több napon át.'],
    '07-23' => ['Neptunalia', 'A legnagyobb hőségben lombsátrak alatt pihennek az emberek, és Neptunustól vizet kérnek.'],
    '08-01' => ['A császár születésnapja', 'Claudius a mai napon született, itt Galliában, Lugdunumban.'],
    '08-23' => ['Vulcanalia', 'Kis halakat dobnak a tűzbe, hogy Vulcanus kímélje meg a magtárakat a tűzvésztől.'],
    '09-05' => ['Római játékok', 'Elkezdődtek a ludi Romani, az év legrégibb nagy játékai Iuppiter tiszteletére.'],
    '10-15' => ['Az októberi ló', 'A Mars-mezőn kocsiversenyt tartanak, a győztes fogat jobb oldali lovát Marsnak áldozzák.'],
    '10-19' => ['Armilustrium', 'A hadjáratok idényének vége: megtisztítják és elteszik a fegyvereket.'],
    '11-04' => ['A nép játékai', 'Megnyíltak a ludi Plebeii, színházzal és kocsiversenyekkel.'],
    '11-11' => ['Bezár a tenger', 'A hajósok szerint mától tavaszig csak a vakmerők szállnak nyílt vízre.'],
    '12-17' => ['Io Saturnalia!', 'Megkezdődött az év legvidámabb ünnepe. A gazdák szolgálják ki a szolgákat, és még a kockajáték is szabad.'],
    '12-23' => ['Larentalia', 'Az ünnepi napok végén viaszgyertyákat és kis agyagfigurákat ajándékoznak egymásnak az emberek.'],
];

/** A harmadik érték az utolsó év, amelyben a hír még igaz. */
const GAME_NEWS_DAILY = [
    ['Aeduusok a senatusban', 'Két éve Claudius javaslatára galliai előkelők is helyet kaphatnak a senatusban. Az elsők a mi szomszédaink, az aeduusok voltak.', 50],
    ['Hatmillió polgár', 'A legutóbbi, két évvel ezelőtti népszámlálás csaknem hatmillió római polgárt írt össze.', 50],
    ['Épül az új kikötő', 'Ostiától északra évek óta mélyítik a nagy kikötőt. A világítótorony alapjához egy óriási hajót süllyesztettek el.'],
    ['Harmincezer ember egy tó ellen', 'A Fucinus-tónál a hegy gyomrában ássák a lecsapoló alagutat. A munka már közel tíz éve tart.', 51],
    ['Készül a vízvezeték', 'Az Aqua Claudia ívei egyre közelebb érnek Rómához. A kőfaragóknak éjjel-nappal van dolguk.', 51],
    ['Edények Dél-Galliából', 'La Graufesenque fazekasai fényes vörös edényekkel árasztják el a piacokat. Még Itáliába is jut belőlük.'],
    ['Három új betű', 'Claudius három új betűvel bővítette az ábécét. A feliratokon már látni őket, az írnokok morognak miattuk.'],
    ['A császár történelmet ír', 'Claudius görög nyelven húsz könyvet írt az etruszkokról és nyolcat Karthágóról.', 53],
    ['Bővült a szent városhatár', 'A császár tavaly kijjebb tolta Róma szent határát, a pomeriumot. Új határkövek jelzik.', 50],
    ['Csatorna a Rajna mögött', 'Corbulo katonái csatornát ástak a Rajna és a Mosa között, hogy a hajóknak ne kelljen a nyílt tengerre menniük.'],
    ['A beteg szolgák védelme', 'Claudius rendelete szerint az a rabszolga, akit betegen magára hagynak, felépülése után szabad.'],
    ['Főnix Rómában', 'Néhány éve állítólagos főnixmadarat mutogattak a Comitiumon. A többség szerint közönséges madár volt.', 50],
    ['Nyolcszáz éves a város', 'Három éve Claudius százados játékokkal ünnepelte Róma nyolcszázadik évfordulóját. Az öregek máig emlegetik.', 50],
    ['Új sziget a tengerben', 'Néhány éve Thera mellett, tűz és füst között új sziget emelkedett ki az Égei-tengerből.', 51],
    ['Út az Alpokon át', 'A Via Claudia Augusta immár Itáliát köti össze a Dunával. A kereskedők napokat spórolnak vele.'],
    ['Lugdunum pénze', 'Lugdunum pénzverdéjében új érmék készülnek. A katonák fogai szerint jó ezüst.'],
    ['Halszósz Hispaniából', 'Baetica kikötőiből tele hajók indulnak garummal és olívaolajjal. A szagukról messziről megismerni őket.'],
    ['Gabona Alexandriából', 'Az egyiptomi gabonaflotta dönti el, mennyibe kerül Rómában a kenyér. Nyár elején mindenki a horizontot lesi.'],
    ['Szabadosok a palotában', 'Narcissus és Pallas, a császár szabadosai mérhetetlenül gazdagok. A senatorok ezt nehezen viselik.', 53],
    ['A császár bíráskodik', 'Claudius szinte minden nap maga ítélkezik. Rossz nyelvek szerint közben néha elszundít.', 53],
    ['Thracia új provincia', 'Négy éve Thracia királyság helyett provincia. A tartomány segédcsapatokat ad a légióknak.', 50],
    ['Orvos kék szemkenőccsel', 'Galliát vándor szemorvosok járják, saját pecsétjükkel jelölt, szárított kenőcsökkel.'],
    ['Hordóba a borral', 'A galliaiak fahordóban szállítják a sört és a bort. Az itáliaiak szerint az amfora illendőbb, a kocsisok szerint a hordó könnyebb.'],
    ['Szappan a barbároktól', 'A gallok faggyúból és hamuból szappant főznek, amellyel a hajukat vörösítik. Rómában is kezd divatba jönni.'],
    ['Plinius ír', 'Egy Germaniában szolgáló lovastiszt, Gaius Plinius mindent feljegyez, amit lát. Állítólag alvás helyett is.'],
    ['Kocsiversenyek a Circusban', 'A zöldek és a kékek hívei megint összeverekedtek a Circus Maximus mellett.'],
    ['Új kerék a malomban', 'Egyre több helyen víz hajtja a malomkövet. A szamarak nem tiltakoznak.'],
    ['Druidák nyomában', 'Claudius betiltotta a druidák szertartásait Galliában. Az erdők mélyén, azt mondják, még tartanak ilyet.'],
    ['Tölgyfakoszorú', 'Aki polgártársa életét menti meg a harcban, tölgylombból font koszorút kap. Ritkább minden aranynál.'],
    ['Huszonöt év', 'A segédcsapatok katonái huszonöt év szolgálat után római polgárjogot kapnak. Ezt bronztáblán igazolják.'],
    ['Napi két font', 'Egy légionárius naponta nagyjából két font gabonát kap, és maga őrli meg a sátortársaival közös kézimalmon.'],
    ['Balneum minden táborba', 'Fürdő nélkül ma már egyetlen állandó tábor sem készül el. A katonák szerint ez a legfontosabb épület.'],
    ['Futárok az úton', 'A császári posta lóváltással napi ötven mérföldet is megtesz. Gallia távolabbi részére így is hetek alatt ér el a hír.'],
];

/** A játéknap dátuma; a 0. nap Kr. u. 50. október 1. */
function game_date(int $day): DateTimeImmutable
{
    return (new DateTimeImmutable(GAME_START, new DateTimeZone('UTC')))->modify('+' . max(0, $day) . ' days');
}

function game_date_text(int $day): string
{
    $d = game_date($day);
    $months = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];
    return 'Kr. u. ' . (int) $d->format('Y') . '. ' . $months[(int) $d->format('n') - 1] . ' ' . (int) $d->format('j') . '.';
}

/** Az utolsó hetek hírei, a legfrissebb elöl. @return list<array{day:int,date:string,kind:string,title:string,text:string}> */
function game_news(int $today): array
{
    $news = [];
    for ($day = $today; $day >= max(0, $today - GAME_NEWS_DAYS + 1); $day--) {
        $date = game_date($day);
        $found = [];
        if ($e = GAME_NEWS_EVENTS[$date->format('Y-m-d')] ?? null) $found[] = ['event', $e];
        if ($e = GAME_NEWS_FESTIVALS[$date->format('m-d')] ?? null) $found[] = ['festival', $e];
        if (!$found) {
            $pool = array_values(array_filter(GAME_NEWS_DAILY, static fn (array $n): bool => (int) $date->format('Y') <= ($n[2] ?? PHP_INT_MAX)));
            // Prímszámnyi lépés, így minden apróság sorra kerül, mielőtt ismétlődne.
            $found[] = ['daily', $pool[$day * (count($pool) % 13 ? 13 : 11) % count($pool)]];
        }
        foreach ($found as [$kind, [$title, $text]]) $news[] = ['day' => $day, 'date' => game_date_text($day), 'kind' => $kind, 'title' => $title, 'text' => $text];
    }
    return $news;
}
