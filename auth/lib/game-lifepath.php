<?php
declare(strict_types=1);

// ================================================================
// ÉLETÚT
// A parancsnok élettörténete és a levelei. Attól függ, hol szolgál a cohorsa,
// ki a pártfogója, és hogyan alakul otthon a családja.
// Levél: cím, szöveg, válaszok. Válasz: szöveg, ár, nyereség, bejegyzés az életútba (elhagyható),
// családi változás (elhagyható: wife => név, vagy child => [név, fiú vagy lány]).
// ================================================================

const GAME_LIFE_MAX = 80;
/** Egy gyermek ennyi naponta lesz egy évvel idősebb, ahogy a katonák is. */
const GAME_CHILD_YEAR = GAME_PAYDAY_EVERY;

/** Levelek aszerint, hol szolgál a cohors. */
const GAME_PLACE_LETTERS = [
    'Gallia' => [
        'gallia_nobles' => ['Gall előkelők Rómában', 'A gall előkelők azt kérik, hogy ők is a senatusban ülhessenek. Claudius lyoni születésű, és hallgat a helyi tisztekre.', [['Támogatom a kérésüket', ['csp' => 3], ['fame' => 7], 'Levélben támogattad, hogy a gall előkelők a senatusba léphessenek.'], ['Ez nem katona dolga', [], ['fame' => 1]]]],
        'gallia_vines' => ['Szőlő a domboldalon', 'Egy leszerelt veterán szőlőt telepítene a tábor mellé, és tőled kér karókat.', [['Kap négy farönköt', ['log' => 4], ['fame' => 5, 'morale' => 1], 'A tábor alatti domboldalon veteránjaid szőlőt telepítettek a segítségeddel.'], ['Előbb a palánk', [], []]]],
        'gallia_druid' => ['Az öreg druida', 'Claudius betiltotta a druidák szertartásait. A faluban elfogtak egy öreget, aki csak gyógyfüveket árul.', [['Elengedem, ha a felcserünket tanítja', ['csp' => 2], ['fame' => 4, 'morale' => 1], 'Megkegyelmeztél egy gall füvesembernek, aki cserébe tanította a felcsereidet.'], ['Rómába küldöm', ['gold' => 20], ['fame' => 7], 'A császár rendelete szerint Rómába küldtél egy gall druidát.']]],
        'gallia_forge' => ['Avaricum mesterei', 'Az avaricumi vasöntők szövetkezetet alapítanának, és egy tekintélyes pártfogót keresnek hozzá.', [['Vállalom', ['csp' => 5], ['fame' => 8, 'gold' => 40], 'Az avaricumi vasmesterek szövetkezete téged választott pártfogójának.'], ['Vasércet küldök nekik', ['iron_ore' => 1], ['fame' => 7]], ['Nem értek hozzá', [], []]]],
        'gallia_boundary' => ['Határkövek vitája', 'A biturixok és az aeduusok évtizedek óta tologatják egymás határköveit. Most téged kérnek meg, hogy ásd be őket jó mélyre.', [['Kimérem és beásom', ['csp' => 6], ['fame' => 10], 'Végleges helyet kaptak a határkövek a biturixok és az aeduusok földje közt.'], ['Legyen a patak a határ', ['csp' => 2], ['fame' => 4]]]],
        'gallia_school' => ['Iskola a táborban', 'A környékbeli gyerekek a palánk résein át lesik a katonákat. Egy tanító latinra oktatná őket, ha kap egy szobát.', [['Kap szobát és tüzelőt', ['brushwood' => 4], ['fame' => 6, 'morale' => 1], 'A táborban iskola nyílt a falusi gyerekeknek. Az első latin szavuk az volt: állj.'], ['Majd ha lesz hely', [], []]]],
    ],
    'Germania Superior' => [
        'germania_baths' => ['Fürdő a hőforrásnál', 'A Rajnán túl, Aquae Mattiacae hőforrásainál fürdőt építenének a katonák.', [['Küldök fát hozzá', ['log' => 4], ['fame' => 6, 'morale' => 2], 'Fürdő épült a segítségeddel a Rajnán túli hőforrásoknál.'], ['Előbb a szolgálat', [], ['fame' => 1]]]],
    ],
    'Hispania' => [
        'hispania_mine' => ['A bányák útján', 'Egy bányabérlő kíséretet kér a rakományának a tengerig.', [['Kap kíséretet', ['csp' => 4], ['gold' => 70, 'fame' => 4], 'Hispaniai bányák ezüstjét kísértetted a tengerig.'], ['Most nem megy', [], []]]],
    ],
    'Italia' => [
        'italia_ostia' => ['Az új kikötő', 'Ostiánál Claudius új kikötője épül. Katonákat kérnek a kőszállító hajók mellé.', [['Segítünk', ['csp' => 5], ['fame' => 10], 'A cohorsod segített Claudius új kikötőjének építésénél Ostiában.'], ['Csak megnézem', [], ['fame' => 2], 'Láttad az épülő ostiai kikötőt.']]],
        'italia_theatre' => ['Egy este a színházban', 'Barátaid meghívnak Pompeius színházába. Az előkelők mind ott lesznek.', [['Elmegyek, új tógában', ['gold' => 60], ['fame' => 8], 'Pompeius színházában mutatkoztál be a római társaságnak.'], ['A katonáimmal maradok', [], ['morale' => 1]]]],
    ],
    'Pannonia' => [
        'pannonia_amber' => ['A borostyánút', 'Borostyánkereskedők kérnek kíséretet a Duna mellől Aquileiáig.', [['Kapnak kíséretet', ['csp' => 4], ['gold' => 80, 'fame' => 4], 'Borostyánkereskedőket kísértettél a Dunától Aquileia felé.'], ['Most nem megy', [], []]]],
        'pannonia_king' => ['A suebusok királya', 'Vannius, a Dunán túli király megrendült trónjáról érkezik hír. Mit jelentesz Rómának?', [['Részletes jelentést küldök', ['csp' => 5], ['fame' => 9], 'Részletes jelentést küldtél Rómába Vannius király bajairól.'], ['Megerősítem az őrséget', ['log' => 2], ['fame' => 4]]]],
    ],
    'Dalmatia' => [
        'dalmatia_gold' => ['Aranymosók', 'A hegyekben aranymosók vesztek össze a kitermelt aranyon. Téged kérnek bírónak.', [['Igazságot teszek', ['csp' => 4], ['gold' => 50, 'fame' => 4], 'Dalmát aranymosók vitájában ítéltél, mindkét fél elégedetten távozott.'], ['Döntsenek ők', [], []]]],
        'dalmatia_road' => ['Út a hegyeken át', 'A tengerparttól a hegyekbe vezető utat ki kellene javítani.', [['Fát adok a hidakhoz', ['log' => 4], ['fame' => 8], 'Dalmatiában a te farönkjeidből épült újjá egy hegyi híd.'], ['Majd tavasszal', [], []]]],
    ],
    'Moesia' => [
        'moesia_greeks' => ['Görög városok követei', 'A Fekete-tenger partjáról görög követek kérnek védelmet a lovas portyázók ellen.', [['Őrséget ígérek', ['csp' => 5], ['fame' => 10], 'Védelmet ígértél a Fekete-tenger görög városainak.'], ['Ajándékkal búcsúzom tőlük', ['gold' => 40], ['fame' => 4]]]],
        'moesia_winter' => ['Befagyott Duna', 'A jégen át könnyű az átkelés. A katonák éjjel-nappal őrködnek.', [['Meleg ételt rendelek nekik', ['supplies' => 1], ['morale' => 2, 'fame' => 2], 'A befagyott Dunánál magad vitted ki a meleg ételt az őröknek.'], ['Kitartás!', [], []]]],
    ],
];

/** Levelek a pártfogótól vagy a pártfogó ügyében. */
const GAME_PATRON_LETTERS = [
    'burrus' => [
        'burrus_visit' => ['Burrus szemlét tart', 'Afranius Burrus átutazóban megnézné a katonáidat.', [['Díszszemle', ['csp' => 5], ['fame' => 10], 'Pártfogód, Burrus megszemlélte a cohorsodat, és elégedett volt.'], ['Lássa a mindennapokat', [], ['fame' => 4], 'Burrus bejelentés nélkül nézte meg a táborodat.']]],
        'burrus_home' => ['Hírek Vaisióból', 'Burrus szülővárosa feliratot állít neki, és a barátai adományát várja.', [['Hozzájárulok', ['gold' => 60], ['fame' => 9], 'A neved ott áll Burrus vaisiói feliratán.'], ['Csak üdvözletet küldök', [], ['fame' => 2]]]],
    ],
    'seneca' => [
        'seneca_book' => ['Seneca kézirata', 'Seneca egy új értekezést küld a haragról, és a véleményedet várja.', [['Elolvasom, és hosszan válaszolok', ['csp' => 4], ['fame' => 9, 'xp' => 1], 'Leveleztél Senecával a haragról. Azt írta, sokat tanult egy katonától.'], ['Megköszönöm', [], ['fame' => 3]]]],
        'seneca_pupil' => ['Az ifjú Nero kérdez', 'Seneca tanítványa, a fiatal Nero a határvidék életéről kérdez.', [['Történeteket írok neki', ['csp' => 3], ['fame' => 8], 'A történeteidet Nero, a császár fogadott fia is olvasta.'], ['Rajzot küldök a táborról', ['csp' => 1], ['fame' => 4]]]],
    ],
    'pallas' => [
        'pallas_books' => ['Pallas átnézi a számadást', 'Antonius Pallas emberei a helyőrség könyveit kérik.', [['Minden rendben van', ['csp' => 4], ['gold' => 80, 'fame' => 4], 'Pallas írnokai hibátlannak találták a számadásodat.'], ['Vendégül látom őket', ['gold' => 40], ['fame' => 7]]]],
        'pallas_honour' => ['Pallas kitüntetése', 'A senatus díszjelvényeket szavaz meg Pallasnak. Sokan morognak miatta.', [['Nyíltan gratulálok', [], ['fame' => 6], 'Az elsők közt gratuláltál Pallasnak a senatus kitüntetéséhez.'], ['Ajándékot is küldök', ['gold' => 50], ['fame' => 10], 'Ajándékot küldtél Pallasnak a kitüntetéséhez.']]],
    ],
];

/** A család levelei sorban jönnek. A negyedik elem: ennyi éves legyen az első gyermek. Az első helyére a házassági ajánlatok léptek (game-offers.php). */
const GAME_FAMILY_LETTERS = [
    'family_wedding' => ['Házassági ajánlat', 'Apád írja: ideje családot alapítanod. Két jó család is szívesen látna vejének.', [['Vibia, egy arelatei kereskedő lánya', [], ['gold' => 120], 'Feleségül vetted Vibiát, egy arelatei kereskedő lányát.', ['wife' => 'Vibia']], ['Cornelia, egy római lovag lánya', [], ['fame' => 8], 'Feleségül vetted Corneliát, egy római lovag lányát.', ['wife' => 'Cornelia']]]],
    'family_son' => ['Fiad született!', '{feleség} írja: egészséges fiad született. A nevét rád bízza.', [['Legyen Lucius, az apám után', [], ['morale' => 1], 'Megszületett a fiad, Lucius. A tábor aznap este az egészségére ivott.', ['child' => ['Lucius', 'fiú']]], ['Legyen Marcus', [], ['morale' => 1], 'Megszületett a fiad, Marcus. A tábor aznap este az egészségére ivott.', ['child' => ['Marcus', 'fiú']]]]],
    'family_night' => ['Álmatlan éjszakák', '{feleség} írja: {első} csak akkor alszik el, ha katonadalt énekelnek neki. A dajka már mind a kettőt tudja.', [['Küldök egy harmadikat', ['csp' => 2], ['morale' => 1, 'xp' => 1], 'A tábor új altatódalt írt {első} fiadnak. Nem mind a négy versszaka való gyereknek.'], ['Kitartást kívánok a dajkának', [], ['fame' => 1]]]],
    'family_grandfather' => ['A nagyapa levele', 'Apád írja: látta az unokáját. Szerinte a füle a tiéd, a hangja sajnos az övé.', [['Köszönöm, és meghívom a táborba', ['gold' => 30], ['fame' => 4], 'Apád meglátogatta a helyőrséget, és minden kaput kevesellt.'], ['Hosszan elbeszélgetünk levélben', ['csp' => 2], ['xp' => 2], 'Apáddal hosszú leveleket váltottatok. Előtte évekig egyet sem.']]],
    'family_steps' => ['Az első lépések', '{feleség} írja: {első} már szalad, és mindenkinek azt mondja, hogy az apja katona.', [['Falovat faragtatok neki', ['log' => 1], ['fame' => 1], 'Falovat küldtél haza {első} fiadnak.'], ['Hosszú levelet írok haza', ['csp' => 2], ['xp' => 1]]], 1],
    'family_dog' => ['Egy kutya a kapuban', '{feleség} írja: {első} hazavitt egy kóbor kutyát, és azt mondja, őrségben van.', [['Maradhat a kutya', [], ['morale' => 1], '{első} kutyája hivatalosan is szolgálatba lépett otthon.'], ['Küldök neki bőrpórázt', ['gold' => 10], ['xp' => 1]]], 2],
    'family_daughter' => ['Lányod született!', '{feleség} írja: megszületett a lányotok. A neve Valeria lesz, ahogy a családban szokás. Hogyan ünneplitek?', [['Lakoma a táborban', ['supplies' => 1], ['morale' => 2], 'Megszületett a lányod, Valeria. Az egész tábor ünnepelt.', ['child' => ['Valeria', 'lány']]], ['Csendes hálaáldozat', [], ['fame' => 2], 'Megszületett a lányod, Valeria. Hálaáldozatot mutattál be Iunónak.', ['child' => ['Valeria', 'lány']]]], 2],
    'family_house' => ['Kicsi lett a ház', '{feleség} írja: két gyerekkel és egy kutyával már az udvar is szűk. Eladó egy ház a fórum mellett.', [['Vegyük meg', ['gold' => 160], ['fame' => 12], 'A családod új házba költözött a fórum mellé.'], ['Építsünk hozzá egy szobát', ['log' => 3], ['fame' => 4], 'Új szoba épült az otthonodhoz a tőled küldött fából.'], ['Várjunk még vele', [], []]], 3],
    'family_fever' => ['{első} lázas', '{feleség} írja: három napja nem megy le {első} láza. Az orvos imádkozni küldte őket.', [['Elküldöm a felcserünket', ['csp' => 5], ['xp' => 2], 'A tábor felcsere éjjel-nappal lovagolt, és {első} meggyógyult.'], ['Áldozatot mutatok be Aesculapiusnak', ['gold' => 40], ['fame' => 3], '{első} fiad felépült. Aesculapius oltárán ott a hálaajándékod.']], 4],
    'family_brother' => ['Még egy fiú!', '{feleség} írja: megszületett a harmadik gyermeketek, egy hangos fiú. Legyen Gaius vagy Titus?', [['Gaius', [], ['morale' => 1], 'Megszületett Gaius fiad. A tábor kürtöse egy külön jelet fújt neki.', ['child' => ['Gaius', 'fiú']]], ['Titus', [], ['morale' => 1], 'Megszületett Titus fiad. A tábor kürtöse egy külön jelet fújt neki.', ['child' => ['Titus', 'fiú']]]], 5],
    'family_teacher' => ['Ki tanítsa {első} fiadat?', '{feleség} írja: {első} elég nagy a betűkhöz. Kit fogadjunk mellé?', [['Görög tanítót', ['gold' => 100], ['fame' => 9], '{első} mellé görög tanítót fogadtál.'], ['Járjon a városi iskolába', ['gold' => 30], ['fame' => 3], '{első} a városi iskolában tanul írni és olvasni.'], ['Az anyja tanítsa', [], ['xp' => 1], '{első} az anyjától tanult meg olvasni.']], 6],
    'family_fight' => ['Verekedés az iskolában', 'A tanító panaszkodik: {első} megütött egy nagyobb fiút, aki azt mondta, a határon nem is folyik igazi harc.', [['Igazságot szolgáltatok levélben', ['csp' => 2], ['fame' => 2], 'Megírtad {első} fiadnak, mikor szabad ütni. Rövid lista volt.'], ['Küldök egy barbár karperecet bizonyítéknak', ['gold' => 20], ['morale' => 1], '{első} egy barbár karperecet vitt az iskolába. Többé senki sem kérdezett semmit.']], 7],
    'family_visit' => ['Látogatók a kapunál', '{feleség} és a gyerekek meglátogatnának a helyőrségben.', [['Elébük lovagolok', ['csp' => 4], ['morale' => 2, 'xp' => 1], 'A családod meglátogatott a helyőrségben. {első} fél napig a palánkon őrködött.'], ['Az őrség kíséri be őket', [], ['morale' => 1], 'A családod meglátogatott a helyőrségben.']], 8],
    'family_business' => ['{feleség} üzlete', '{feleség} megvenne egy olajprést. Szerinte két év alatt visszahozza az árát, és eddig mindig igaza volt.', [['Vegye meg', ['gold' => 120], ['fame' => 5, 'xp' => 1], 'A feleséged olajprést vett. Azóta ő is tárgyal a kereskedőkkel, és nyer.'], ['Kezdje bérelt préssel', ['gold' => 40], ['fame' => 3]], ['Inkább ne', [], []]], 9],
    'family_letter' => ['{első} első levele', '„Apám, ma felültem a lóra, és nem estem le. Mikor jössz haza?”', [['Válaszolok, és küldök egy pénzérmét', ['gold' => 20], ['xp' => 2], 'Megkaptad {első} fiad első levelét. Azóta is magadnál hordod.'], ['A csapatnak is felolvasom', [], ['morale' => 2], 'Az egész tábor hallotta {első} fiad első levelét.']], 10],
    'family_farewell' => ['Apád búcsúja', 'Apád csendben elment, a kertben, a kedvenc padján. A végrendeletében rád hagyta a pecsétgyűrűjét és a tanácsait.', [['Hazamegyek eltemetni', ['csp' => 6], ['fame' => 8, 'xp' => 2], 'Eltemetted apádat. A gyűrűjét azóta minden levélen ott látni.'], ['A táborban gyújtunk tüzet érte', ['brushwood' => 4], ['morale' => 2], 'Apád emlékére máglya égett a táborban. Az öreg centuriók is ott álltak.']], 11],
    'family_horse' => ['{első} lova', '{első} betört egy csikót, amelyikhez a lovászok sem mertek közel menni. {feleség} előbb kiabált, aztán büszke volt.', [['Nyerget küldök neki', ['gold' => 50], ['fame' => 5], '{első} a tőled kapott nyeregben lovagolta végig a várost.'], ['Megírom, hogyan estem le én', ['csp' => 2], ['xp' => 2], 'Megírtad {első} fiadnak az összes esésedet. Két tekercs lett.']], 12],
    'family_betrothal' => ['Kérő Valeriának', 'Egy szomszéd birtokos fia számára kéri Valeria kezét, ha majd felnő.', [['Előbb ismerjék meg egymást', [], ['fame' => 3], 'Valeria kérőjének azt üzented: előbb ismerjék meg egymást.'], ['Eljegyzési lakoma', ['gold' => 80], ['fame' => 10], 'Lakomát adtál Valeria eljegyzésére.']], 13],
    'family_speech' => ['{első} beszéde', '{első} a városi versenyen szónokolt. A témája az volt: ki a bátrabb, aki elmegy, vagy aki otthon vár.', [['Elkérem a szövegét', ['csp' => 1], ['xp' => 2], '{első} beszédét elolvastad az embereidnek. Szerinte az anyja a bátrabb.'], ['Tekercstartót küldök neki', ['gold' => 40], ['fame' => 5], '{első} megnyerte a szónokversenyt.']], 14],
    'family_toga' => ['A férfitoga', '{első} leteszi a gyermekkor jelvényét, és felveszi a férfitogát. Ott leszel az ünnepen?', [['Hazautazom', ['csp' => 6], ['fame' => 12], 'Ott voltál a fórumon, amikor {első} felvette a férfitogát.'], ['Díszes köpenyt küldök neki', ['gold' => 80], ['fame' => 8], '{első} a tőled kapott köpenyben ment a fórumra férfivá avatásakor.']], 15],
    'family_career' => ['{első} döntése', '{első} katona akar lenni. {feleség} szerint ezt tőled tudja, és ezt nem dicséretnek szánta.', [['Ajánlólevelet írok neki', ['csp' => 5], ['fame' => 14], 'Az ajánlásoddal {első} fiad belépett a seregbe.'], ['Előbb tanuljon jogot', ['gold' => 120], ['fame' => 12], '{első} Rómában tanul jogot. Titokban vívóleckéket is vesz.']], 17],
    'family_wedding_v' => ['Valeria esküvője', 'Valeria férjhez megy, és azt kéri, te vezesd át a küszöbig.', [['Ott leszek', ['csp' => 6], ['fame' => 12, 'morale' => 2], 'Te kísérted Valeriát az esküvőjén. Azt mondtad, a füst csípi a szemed.'], ['Gazdag hozományt adok vele', ['gold' => 200], ['fame' => 18], 'Valeria hozományáról hetekig beszélt a város.']], 19],
    'family_grandchild' => ['Nagyapa lettél', 'Valeria írja: megszületett az első unokád. Rád hasonlít, mert minden parancsra ordít.', [['Az egész tábort meghívom', ['supplies' => 2], ['morale' => 4], 'Megszületett az első unokád. A tábor három napig ünnepelt.'], ['Kis fakardot faragok neki', ['log' => 1], ['xp' => 3], 'Fakardot faragtál az első unokádnak.']], 21],
];
/** A családi levelek eredeti sorrendje: a régi mentések ennek a sorszámát őrzik (player_game_migrate_v26_to_v27). */
const GAME_FAMILY_LETTERS_OLD = ['family_wedding', 'family_son', 'family_steps', 'family_daughter', 'family_teacher', 'family_visit', 'family_letter', 'family_betrothal', 'family_toga'];

/** @return array{wife:string,children:list<array{name:string,sex:string,born:int}>} */
function game_family(PDO $pdo): array
{
    $v = $pdo->query("SELECT v FROM game_state WHERE k='family'")->fetchColumn();
    return $v ? json_decode((string) $v, true) : ['wife' => '', 'children' => []];
}

/** Az életút bejegyzései időrendben. A gyerekkor és az ifjúság az első híváskor készül el. */
function game_life(PDO $pdo): array
{
    $v = $pdo->query("SELECT v FROM game_state WHERE k='life_story'")->fetchColumn();
    if ($v) return json_decode((string) $v, true);
    $c = $pdo->query('SELECT name,age FROM commander WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    $born = 50 - (int) $c['age'];
    $town = [['Arelate', 'Arles'], ['Nemausus', 'Nîmes'], ['Narbo', 'Narbonne'], ['Vienna', 'Vienne'], ['Forum Iulii', 'Fréjus']][random_int(0, 4)];
    $youth = ['A barátaid kocsiversenyekre jártak, te lovagolni tanultál.', 'Apád számadásai közt nőttél fel, de mindig a katonákat figyelted.', 'Egy öreg centurio tanított vívni, pénzt sosem fogadott el érte.', 'Rétort hallgattál, de a hadvezérek élete jobban érdekelt.'][random_int(0, 3)];
    $home = (string) ($pdo->query('SELECT place_name FROM map_hexes WHERE is_home=1')->fetchColumn() ?: 'a helyőrség');
    $life = [
        ['year' => $born, 'kind' => 'birth', 'text' => $c['name'] . ' megszületett ' . $town[0] . ' városában (ma ' . $town[1] . '), lovagrendi családban.'],
        ['year' => min(49, $born + 15), 'kind' => 'family', 'text' => 'Felvetted a férfitogát. ' . $youth],
        ['year' => 50, 'kind' => 'rank', 'text' => 'Kineveztek egy segédcsapat, egy cohors parancsnokának. Az állomáshelyed: ' . $home . ', Gallia.'],
    ];
    game_set_state($pdo, 'life_story', json_encode($life, JSON_UNESCAPED_UNICODE));
    return $life;
}

/** Új bejegyzés az életútba. kind: rank, family, patron, place, battle, letter */
function game_life_note(PDO $pdo, string $kind, string $text): void
{
    $life = game_life($pdo);
    $life[] = ['day' => game_state_int($pdo, 'day_counter'), 'kind' => $kind, 'text' => $text];
    // A legelső három bejegyzés mindig megmarad.
    if (count($life) > GAME_LIFE_MAX) array_splice($life, 3, count($life) - GAME_LIFE_MAX);
    game_set_state($pdo, 'life_story', json_encode($life, JSON_UNESCAPED_UNICODE));
}

/** Hol szolgál most a cohors: a parancsnok vagy egy szakasz provinciája, különben Gallia. */
function game_cohort_place(PDO $pdo): string
{
    return (string) ($pdo->query("SELECT p.name FROM campaign_assignments ca JOIN provinces p ON p.id=ca.province_id WHERE ca.status='at_destination' ORDER BY ca.commander_id IS NULL,ca.id LIMIT 1")->fetchColumn() ?: 'Gallia');
}

/** Egy levél a kulcsa alapján, a családtagok nevével kitöltve. */
function game_letter(PDO $pdo, string $key): ?array
{
    if ($offer = game_offer($key)) return $offer;
    $all = GAME_LETTERS + GAME_FAMILY_LETTERS;
    foreach ([...array_values(GAME_PLACE_LETTERS), ...array_values(GAME_PATRON_LETTERS)] as $group) $all += $group;
    if (!isset($all[$key])) return null;
    $f = game_family($pdo);
    $names = ['{feleség}' => $f['wife'], '{első}' => $f['children'][0]['name'] ?? ''];
    $l = $all[$key];
    foreach ($l[2] as &$answer) $answer = array_map(static fn (mixed $x) => is_string($x) ? strtr($x, $names) : $x, $answer);
    unset($answer);
    return [strtr($l[0], $names), strtr($l[1], $names), $l[2], isset(GAME_FAMILY_LETTERS[$key]) ? 'LEVÉL OTTHONRÓL' : 'LEVÉL RÓMÁBÓL'];
}

/** A következő levél: minden második a családé, ha épp van miről írniuk; a többi a helytől és a pártfogótól függ. */
function game_next_letter(PDO $pdo, int $day): string
{
    $last = (string) $pdo->query("SELECT v FROM game_state WHERE k='last_letter'")->fetchColumn();
    $stage = array_keys(GAME_FAMILY_LETTERS)[game_state_int($pdo, 'family_stage')] ?? null;
    $family = game_family($pdo);
    if ($stage && $family['wife'] !== '' && $day >= game_state_int($pdo, 'family_from') && !isset(GAME_FAMILY_LETTERS[$last])) {
        $born = $family['children'][0]['born'] ?? $day;
        if (intdiv($day - $born, GAME_CHILD_YEAR) >= (GAME_FAMILY_LETTERS[$stage][3] ?? 0)) return $stage;
    }
    $special = array_keys((GAME_PLACE_LETTERS[game_cohort_place($pdo)] ?? []) + (GAME_PATRON_LETTERS[game_patron($pdo)] ?? []));
    // Ezek egyszeri történetek: amelyikre már válaszoltál, nem jön újra.
    $special = array_values(array_diff($special, explode(',', (string) $pdo->query("SELECT v FROM game_state WHERE k='letters_done'")->fetchColumn())));
    $seen = array_filter(explode(',', (string) $pdo->query("SELECT v FROM game_state WHERE k='letters_seen'")->fetchColumn()));
    // A helyhez és a pártfogóhoz kötött levelek kétszer akkora eséllyel jönnek.
    $pool = [...array_keys(GAME_LETTERS), ...$special, ...$special];
    $fresh = array_values(array_diff($pool, $seen));
    if (!$fresh) $fresh = array_values(array_diff($pool, [$last]));
    $key = $fresh[array_rand($fresh)];
    game_set_state($pdo, 'letters_seen', implode(',', array_slice([...$seen, $key], -20)));
    return $key;
}

/** A válasz nyoma az életútban és a családban. */
function game_letter_effects(PDO $pdo, string $key, array $answer): void
{
    $offer = game_offer($key) !== null;
    if (isset(GAME_FAMILY_LETTERS[$key])) game_set_state($pdo, 'family_stage', (string) (game_state_int($pdo, 'family_stage') + 1));
    elseif (!$offer && !isset(GAME_LETTERS[$key])) game_set_state($pdo, 'letters_done', (string) $pdo->query("SELECT v FROM game_state WHERE k='letters_done'")->fetchColumn() . ',' . $key);
    if ($change = $answer[4] ?? null) {
        $f = game_family($pdo);
        if (isset($change['wife'])) {
            $f['wife'] = $change['wife'];
            game_set_state($pdo, 'family_stage', '1');
            game_set_state($pdo, 'family_from', (string) (game_state_int($pdo, 'day_counter') + GAME_WEDDING_REST));
        }
        if (isset($change['child'])) $f['children'][] = ['name' => $change['child'][0], 'sex' => $change['child'][1], 'born' => game_state_int($pdo, 'day_counter')];
        game_set_state($pdo, 'family', json_encode($f, JSON_UNESCAPED_UNICODE));
    }
    if ($answer[3] ?? '') game_life_note($pdo, isset(GAME_FAMILY_LETTERS[$key]) || str_starts_with($key, 'wed:') ? 'family' : 'letter', $answer[3]);
}

/** A karrierfül adatai. */
function game_career_view(PDO $pdo, array $state): array
{
    $day = (int) $state['day_counter'];
    $f = game_family($pdo);
    foreach ($f['children'] as &$c) $c['age'] = intdiv($day - $c['born'], GAME_CHILD_YEAR);
    unset($c);
    $life = array_map(static fn (array $e): array => ['date' => isset($e['day']) ? game_date_text($e['day']) : 'Kr. u. ' . $e['year'] . '.', 'kind' => $e['kind'], 'text' => $e['text']], game_life($pdo));
    return ['fame' => (int) $state['fame'], 'rank' => (int) $state['career_rank'], 'patron' => $state['career_patron'], 'letter' => game_letter($pdo, (string) $state['career_letter']), 'offer' => game_offer((string) ($state['career_offer'] ?? '')), 'place' => game_cohort_place($pdo), 'family' => $f, 'life' => array_reverse($life)];
}
