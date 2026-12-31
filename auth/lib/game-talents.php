<?php
declare(strict_types=1);

// ================================================================
// A PARANCSNOK FEJLŐDÉSI FÁJA ÉS A TISZTIKAR
// Képességpont: a parancsnok minden szintje után GAME_TALENT_POINTS (az 1. szint után nem jár), és néhány kutatás is ad.
// Négy ág, mindegyik egy elágazó fa. Egy csomóponthoz elég, ha a need listájából egy megvan; ahol all => true, ott mind kell.
// A hatásokat nem a kód ismeri név szerint, hanem a gain mezőben álló értékek összeadódnak: game_bonus($pdo, 'attack').
// Ugyanebbe az összegbe számítanak a kutatások (game-research.php) és a fürdőház, fűrésztelep szintjei is.
// Új képességhez elég egy új sor; új hatáshoz egy sor a GAME_BONUS_TEXT-ben, és ahol érvényes, egy game_bonus() hívás.
// Tisztek: az itthon maradó katonák különleges beosztásai. A tiszt a soldier_missions táblában szolgál („post”, officer-…),
// ezért nem megy útra, és a betörésnél sem harcol. Leszereléskor a beosztása magától megszűnik.
// ================================================================

const GAME_TALENT_POINTS = 3;
/** A hatások szövege; {n} helyére az összérték kerül. */
const GAME_BONUS_TEXT = [
    'attack' => '+{n}% támadás minden csatában', 'melee' => '+{n}% támadás a közelharcosoknak', 'ranged' => '+{n}% támadás a lövészeknek', 'mounted' => '+{n}% támadás a lovon harcoló equeseknek',
    'raid' => '+{n}% támadás a betörések ellen', 'trail' => '+{n}% támadás az ösvények állatai ellen', 'defense' => '+{n} védelem minden katonának', 'hp' => '+{n} életerő minden katonának',
    'speed' => '+{n} gyorsaság a csatában', 'crit' => '+{n}% esély kritikus találatra', 'block' => '+{n}% blokkolás a közelharcosoknak', 'breaks' => 'A sor {n}%-kal több elesettet bír ki, mielőtt felbomlik',
    'wound' => 'Az elesettek {n}%-kal ritkábban kerülnek kórházba', 'xp' => '+{n}% tapasztalat minden katonának', 'triumph' => '+{n} morál minden katonának, ha visszavertek egy betörést', 'recruit' => 'Az újoncok {n} szinttel magasabban érkeznek',
    'food' => 'Zsoldnapon {n} ládával kevesebb ellátmány kell', 'wage' => 'A heti zsold {n}%-kal kevesebb', 'payday' => '+{n} morál minden teljes zsoldnapon', 'buy' => 'A piacon minden {n}%-kal olcsóbb', 'sell' => 'Amit eladsz, azért {n}%-kal többet kapsz',
    'store' => '+{n} hely a raktárban', 'work' => '+{n}% hozam favágásnál és bányászatnál', 'wood' => '+{n}% farönk favágáskor', 'ore' => '+{n}% érc és szén a bányából', 'field' => '+{n} láda minden földmunkából',
    'loot' => '+{n}% pénz a hadjáratokból', 'heal' => 'A sebesültek {n}%-kal gyorsabban gyógyulnak', 'build' => 'Az épületekhez {n}%-kal kevesebb farönk kell', 'smithgold' => 'A kovácsmunka {n}%-kal kevesebb pénzbe kerül',
    'recycle' => '{n}% eséllyel a kovács visszaad minden hozzávalót', 'interest' => 'Zsoldnapon a kasszában maradt pénz {n}%-a megfial (legfeljebb 1 arany)',
    'speech' => 'Minden követjárás {n} ponttal többet javít', 'courier' => 'A követjárás {n} CSP-vel olcsóbb', 'fame' => 'Minden hírnevet érő tett {n} hírnévvel többet ér', 'brothers' => 'A szomszédok {n} harcossal többet küldenek a közös utakra és a betörések ellen',
    'rome' => 'Róma küldetései {n}%-kal többet fizetnek', 'income' => 'A szerződések és Róma támogatása {n}%-kal többet hoz', 'treaty' => 'A szerződések {n} CSP-vel olcsóbbak', 'csp' => 'Naponta +{n} CSP', 'cspmax' => '{n} CSP-vel több gyűjthető össze', 'gift' => 'Naponta {n}% eséllyel ajándék érkezik a kapuhoz',
    'learn' => '+{n}% parancsnoki tapasztalat', 'scout' => 'A területek felderítése {n}%-kal gyorsabb', 'find' => '+{n}% esély leletre az ösvények állomásain', 'plan' => '{n}%-kal gyakrabban kerül elő tervlap', 'horse' => 'A lovak naponta {n}%-kal többet pihennek',
    'studytime' => 'A kutatások {n}%-kal hamarabb elkészülnek', 'studygold' => 'A kutatások {n}%-kal kevesebb pénzbe kerülnek', 'insight' => 'Naponta {n}% eséllyel eszedbe jut egy tervlap', 'draft' => 'A saját tervlapok {n}%-kal kevesebb pénzbe és időbe kerülnek',
    'warning' => 'Az őrszemek {n} órával előbb jelzik a betörést', 'points' => '+{n} képességpont',
];
/**
 * name, text (hangulat), icon (az index.php GLYPHS táblájából), at: [oszlop 1–5, sor], max: hány fokozata van, need: mi előzi meg, gain: hatás fokozatonként,
 * full: mesterfok, egyszeri ráadás a legutolsó fokozattal. Amire semmi sem épül, az zsákutca (oldalág).
 * A régi mentések tizenöt képessége ugyanezen a néven él tovább.
 */
const GAME_TALENTS = [
    'war' => ['name' => 'Hadvezér', 'text' => 'Erősebb katonák minden csatában.', 'list' => [
        'discipline' => ['name' => 'Vasfegyelem', 'text' => 'Egyszerre lépnek, egyszerre ütnek. Minden innen indul.', 'icon' => 'swords', 'at' => [3, 1], 'max' => 2, 'need' => [], 'gain' => ['attack' => 3]],
        'iron' => ['name' => 'Vaskezek', 'text' => 'Aki reggel karót üt, délután nem fárad el a kardjától.', 'icon' => 'fist', 'at' => [2, 2], 'max' => 5, 'need' => ['discipline'], 'gain' => ['melee' => 2], 'full' => ['attack' => 2]],
        'example' => ['name' => 'Jó példa', 'text' => 'Az első sorban állsz, és a többiek figyelnek.', 'icon' => 'star', 'at' => [3, 2], 'max' => 2, 'need' => ['discipline'], 'gain' => ['xp' => 10]],
        'hawk' => ['name' => 'Sólyomszem', 'text' => 'A lövészeid a szél irányát is leolvassák a fűről.', 'icon' => 'bow', 'at' => [4, 2], 'max' => 5, 'need' => ['discipline'], 'gain' => ['ranged' => 2], 'full' => ['crit' => 1]],
        'shieldwall' => ['name' => 'Pajzsfal', 'text' => 'Pajzs a pajzs mellé, rés nélkül.', 'icon' => 'shield', 'at' => [1, 3], 'max' => 3, 'need' => ['iron'], 'gain' => ['block' => 2]],
        'stand' => ['name' => 'Kemény sor', 'text' => 'Az első csapás után is a helyükön maradnak.', 'icon' => 'wall', 'at' => [3, 3], 'max' => 2, 'need' => ['iron', 'example', 'hawk'], 'gain' => ['defense' => 1]],
        'reins' => ['name' => 'Kantár és kard', 'text' => 'Térddel is irányítják a lovat, a kezük szabad.', 'icon' => 'horse', 'at' => [5, 3], 'max' => 2, 'need' => ['hawk'], 'gain' => ['mounted' => 4]],
        'tough' => ['name' => 'Szívós sereg', 'text' => 'Húsz mérföld teljes felszerelésben, naponta.', 'icon' => 'heart', 'at' => [2, 4], 'max' => 5, 'need' => ['shieldwall', 'stand'], 'gain' => ['hp' => 2], 'full' => ['hp' => 2]],
        'eye' => ['name' => 'Éles szem', 'text' => 'Megtalálják a rést a vérten.', 'icon' => 'eye', 'at' => [4, 4], 'max' => 2, 'need' => ['stand', 'reins'], 'gain' => ['crit' => 3]],
        'wallmaster' => ['name' => 'A palánk ura', 'text' => 'Minden cölöpöt ismersz, és tudod, hol jönnek majd.', 'icon' => 'tower', 'at' => [1, 5], 'max' => 2, 'need' => ['shieldwall', 'tough'], 'gain' => ['raid' => 4]],
        'hunter' => ['name' => 'Vadak réme', 'text' => 'A farkas is kitér az útjukból.', 'icon' => 'paw', 'at' => [3, 5], 'max' => 2, 'need' => ['tough', 'eye'], 'gain' => ['trail' => 4]],
        'swift' => ['name' => 'Gyors roham', 'text' => 'Aki előbb ér oda, az üt először.', 'icon' => 'bolt', 'at' => [5, 5], 'max' => 2, 'need' => ['reins', 'eye'], 'gain' => ['speed' => 1]],
        'hold' => ['name' => 'Egy lépést se hátra', 'text' => 'A sas mögöttük áll. Nem hagyják ott.', 'icon' => 'eagle', 'at' => [2, 6], 'max' => 2, 'need' => ['wallmaster', 'hunter'], 'gain' => ['breaks' => 5]],
        'bandage' => ['name' => 'Kötés a harc hevében', 'text' => 'Minden tizedes tud vérzést elállítani.', 'icon' => 'cross', 'at' => [4, 6], 'max' => 2, 'need' => ['hunter', 'swift'], 'gain' => ['wound' => 5]],
        'glory' => ['name' => 'Győzhetetlen hírében', 'text' => 'Az ellenség már a neved hallatán meginog.', 'icon' => 'laurel', 'at' => [3, 7], 'max' => 1, 'need' => ['hold', 'bandage'], 'gain' => ['attack' => 4, 'wound' => 10]],
        'marches' => ['name' => 'Napi menet', 'text' => 'Húsz mérföld reggel, tábor délután. Minden áldott nap.', 'icon' => 'boot', 'at' => [1, 2], 'max' => 7, 'need' => ['iron'], 'gain' => ['hp' => 1], 'full' => ['speed' => 1]],
        'volley' => ['name' => 'Össztűz', 'text' => 'Egyszerre engedik el a húrt, és elsötétül az ég.', 'icon' => 'bow', 'at' => [5, 2], 'max' => 5, 'need' => ['hawk'], 'gain' => ['ranged' => 2], 'full' => ['crit' => 2]],
        'centurions' => ['name' => 'Öreg centuriók', 'text' => 'Szőlővesszővel tanítanak, és sosem felejtenek el egy nevet.', 'icon' => 'book', 'at' => [3, 4], 'max' => 5, 'need' => ['stand'], 'gain' => ['xp' => 3], 'full' => ['recruit' => 1]],
        'stakes' => ['name' => 'Hegyezett cölöpök', 'text' => 'Tűzben edzett hegyek, térdmagasságban.', 'icon' => 'wall', 'at' => [1, 6], 'max' => 5, 'need' => ['wallmaster'], 'gain' => ['raid' => 2], 'full' => ['warning' => 12]],
        'nopass' => ['name' => 'Itt nem jutnak át', 'text' => 'A palánk előtt véget ér minden barbár dal.', 'icon' => 'gate', 'at' => [1, 7], 'max' => 1, 'need' => ['stakes'], 'gain' => ['triumph' => 3, 'breaks' => 5]],
        'trophies' => ['name' => 'Trófeák', 'text' => 'A legyőzött vezér sisakja jó pénzt ér a piacon.', 'icon' => 'chest', 'at' => [3, 6], 'max' => 3, 'need' => ['hunter'], 'gain' => ['loot' => 5]],
        'charge' => ['name' => 'Lovasroham', 'text' => 'A föld előbb remeg meg, mint ahogy meglátják őket.', 'icon' => 'horse', 'at' => [5, 6], 'max' => 5, 'need' => ['swift'], 'gain' => ['mounted' => 3], 'full' => ['speed' => 1]],
        'thunder' => ['name' => 'Mennydörgő paták', 'text' => 'Az első csapás dönt. Másodikra ritkán kerül sor.', 'icon' => 'bolt', 'at' => [5, 7], 'max' => 2, 'need' => ['charge'], 'gain' => ['crit' => 2]],
        'triumph' => ['name' => 'Triumphus', 'text' => 'Diadalmenet a saját táborodban. A hadvezér ágának csúcsa.', 'icon' => 'crown', 'at' => [3, 8], 'max' => 1, 'need' => ['hold', 'bandage', 'glory'], 'all' => true, 'gain' => ['attack' => 5, 'hp' => 4, 'triumph' => 5]],
    ]],
    'house' => ['name' => 'Gazda', 'text' => 'Telibb raktár és kassza.', 'list' => [
        'kitchen' => ['name' => 'Takarékos konyha', 'text' => 'A tegnapi kenyérből ma leves lesz.', 'icon' => 'pot', 'at' => [3, 1], 'max' => 1, 'need' => [], 'gain' => ['food' => 1]],
        'axemen' => ['name' => 'Erdőjárók', 'text' => 'Tudják, melyik fa merre dől.', 'icon' => 'axe', 'at' => [2, 2], 'max' => 5, 'need' => ['kitchen'], 'gain' => ['wood' => 10], 'full' => ['wood' => 10]],
        'bargain' => ['name' => 'Jó alkudozó', 'text' => 'Az első ár sosem az igazi.', 'icon' => 'scales', 'at' => [3, 2], 'max' => 2, 'need' => ['kitchen'], 'gain' => ['buy' => 8]],
        'miners' => ['name' => 'Hegyi emberek', 'text' => 'A kő hangjából hallják, merre fut az ér.', 'icon' => 'pick', 'at' => [4, 2], 'max' => 5, 'need' => ['kitchen'], 'gain' => ['ore' => 10], 'full' => ['ore' => 10]],
        'furrow' => ['name' => 'Mély barázda', 'text' => 'Kétszer szántanak, egyszer aratnak.', 'icon' => 'wheat', 'at' => [1, 3], 'max' => 2, 'need' => ['axemen'], 'gain' => ['field' => 1]],
        'barn' => ['name' => 'Tele csűr', 'text' => 'Egymásra rakva minden elfér.', 'icon' => 'crate', 'at' => [3, 3], 'max' => 2, 'need' => ['axemen', 'bargain', 'miners'], 'gain' => ['store' => 15]],
        'embers' => ['name' => 'Takarékos kohó', 'text' => 'A parázsból reggel is lángot fújnak.', 'icon' => 'flame', 'at' => [5, 3], 'max' => 2, 'need' => ['miners'], 'gain' => ['smithgold' => 6]],
        'carpenters' => ['name' => 'Ácsok céhe', 'text' => 'Kétszer mérnek, egyszer vágnak.', 'icon' => 'saw', 'at' => [2, 4], 'max' => 2, 'need' => ['furrow', 'barn'], 'gain' => ['build' => 8]],
        'hands' => ['name' => 'Dolgos kezek', 'text' => 'Aki dolgozni ment, az dolgozik is.', 'icon' => 'hands', 'at' => [4, 4], 'max' => 2, 'need' => ['barn', 'embers'], 'gain' => ['work' => 15]],
        'smoke' => ['name' => 'Só és füst', 'text' => 'A füstölt hús tavaszig is eláll.', 'icon' => 'ham', 'at' => [1, 5], 'max' => 1, 'need' => ['furrow', 'carpenters'], 'gain' => ['food' => 1]],
        'caravan' => ['name' => 'Gazdag hazatérés', 'text' => 'Üres kézzel senki sem jön haza.', 'icon' => 'cart', 'at' => [3, 5], 'max' => 2, 'need' => ['carpenters', 'hands'], 'gain' => ['loot' => 10]],
        'wares' => ['name' => 'Jó portéka', 'text' => 'Kifényesítve minden kétszer annyit ér.', 'icon' => 'coins', 'at' => [5, 5], 'max' => 2, 'need' => ['embers', 'hands'], 'gain' => ['sell' => 10]],
        'ledger' => ['name' => 'Pontos könyvelés', 'text' => 'Egyetlen as sem tűnik el nyom nélkül.', 'icon' => 'scroll', 'at' => [2, 6], 'max' => 2, 'need' => ['smoke', 'caravan'], 'gain' => ['wage' => 4]],
        'garden' => ['name' => 'Füveskert', 'text' => 'Kamilla, zsálya, cickafark a sátrak mögött.', 'icon' => 'leaf', 'at' => [4, 6], 'max' => 2, 'need' => ['caravan', 'wares'], 'gain' => ['heal' => 8]],
        'reuse' => ['name' => 'Semmi sem vész kárba', 'text' => 'A selejtből szög lesz, a szögből kard.', 'icon' => 'cycle', 'at' => [3, 7], 'max' => 2, 'need' => ['ledger', 'garden'], 'gain' => ['recycle' => 10]],
        'resin' => ['name' => 'Vén favágók', 'text' => 'Kopogtatásból tudják, melyik törzs lesz jó gerenda.', 'icon' => 'saw', 'at' => [1, 2], 'max' => 5, 'need' => ['axemen'], 'gain' => ['wood' => 4], 'full' => ['build' => 5]],
        'shafts' => ['name' => 'Mélyebb tárnák', 'text' => 'Ahol mások megálltak, ott kezdődik a java.', 'icon' => 'flame', 'at' => [5, 2], 'max' => 7, 'need' => ['miners'], 'gain' => ['ore' => 4], 'full' => ['smithgold' => 5]],
        'mules' => ['name' => 'Málhás öszvérek', 'text' => 'Makacsok, de kétszer annyit bírnak.', 'icon' => 'cart', 'at' => [4, 3], 'max' => 3, 'need' => ['miners'], 'gain' => ['work' => 5]],
        'cellar' => ['name' => 'Mély pince', 'text' => 'Hűvös, száraz, és mindig van benne még egy polc.', 'icon' => 'crate', 'at' => [3, 4], 'max' => 7, 'need' => ['barn'], 'gain' => ['store' => 5], 'full' => ['food' => 1]],
        'roast' => ['name' => 'Ünnepi sült', 'text' => 'Zsoldnapon ökör forog a nyárson.', 'icon' => 'ham', 'at' => [1, 6], 'max' => 2, 'need' => ['smoke'], 'gain' => ['payday' => 1]],
        'spoils' => ['name' => 'Zsákmányosztás', 'text' => 'Mindenkinek jut, ezért mindenki keres.', 'icon' => 'coins', 'at' => [3, 6], 'max' => 5, 'need' => ['caravan'], 'gain' => ['loot' => 3], 'full' => ['payday' => 1]],
        'fair' => ['name' => 'Vásárnap', 'text' => 'Messziről is eljönnek, ha tudják, hogy van mit venni.', 'icon' => 'banner', 'at' => [5, 6], 'max' => 5, 'need' => ['wares'], 'gain' => ['sell' => 3], 'full' => ['buy' => 4]],
        'seatrade' => ['name' => 'Tengeri kereskedők', 'text' => 'Massiliából jönnek, és neked előre szólnak.', 'icon' => 'compass', 'at' => [5, 7], 'max' => 2, 'need' => ['fair'], 'gain' => ['buy' => 5]],
        'midas' => ['name' => 'Kamatozó kassza', 'text' => 'A pénz pénzt fiadzik. A gazda ágának csúcsa.', 'icon' => 'chest', 'at' => [3, 8], 'max' => 1, 'need' => ['ledger', 'garden', 'reuse'], 'all' => true, 'gain' => ['interest' => 5, 'store' => 20]],
    ]],
    'state' => ['name' => 'Államférfi', 'text' => 'Jobb szomszédok, nagyobb tekintély.', 'list' => [
        'speech' => ['name' => 'Ékesszólás', 'text' => 'Egy jó mondat többet ér egy láda ajándéknál.', 'icon' => 'speech', 'at' => [3, 1], 'max' => 2, 'need' => [], 'gain' => ['speech' => 2]],
        'courier' => ['name' => 'Gyors futárok', 'text' => 'Pihent lovak várják őket minden állomáson.', 'icon' => 'wing', 'at' => [2, 2], 'max' => 1, 'need' => ['speech', 'renown'], 'gain' => ['courier' => 1]],
        'renown' => ['name' => 'Jó hír', 'text' => 'Rólad beszélnek a fogadókban.', 'icon' => 'trumpet', 'at' => [3, 2], 'max' => 1, 'need' => ['speech'], 'gain' => ['fame' => 1]],
        'letters' => ['name' => 'Levelezőtársak', 'text' => 'Minden városban van valaki, aki válaszol.', 'icon' => 'letter', 'at' => [4, 2], 'max' => 2, 'need' => ['speech'], 'gain' => ['income' => 10]],
        'handshake' => ['name' => 'Kézfogás', 'text' => 'Amit megígérsz, azt meg is tartod.', 'icon' => 'hands', 'at' => [1, 3], 'max' => 2, 'need' => ['courier'], 'gain' => ['treaty' => 1]],
        'brothers' => ['name' => 'Fegyvertársak', 'text' => 'A szomszéd is a te palánkodon áll.', 'icon' => 'shield', 'at' => [3, 3], 'max' => 2, 'need' => ['courier', 'renown', 'letters'], 'gain' => ['brothers' => 1]],
        'patronage' => ['name' => 'Római kapcsolatok', 'text' => 'Egy jó szó a megfelelő fülbe.', 'icon' => 'column', 'at' => [5, 3], 'max' => 1, 'need' => ['letters', 'brothers'], 'gain' => ['rome' => 25]],
        'dawn' => ['name' => 'Korán kelő', 'text' => 'Mire a tábor ébred, te már végeztél a levelekkel.', 'icon' => 'sun', 'at' => [2, 4], 'max' => 2, 'need' => ['handshake', 'brothers'], 'gain' => ['csp' => 1]],
        'foresight' => ['name' => 'Előrelátás', 'text' => 'Holnapra is marad az erődből.', 'icon' => 'hourglass', 'at' => [4, 4], 'max' => 5, 'need' => ['brothers', 'patronage'], 'gain' => ['cspmax' => 10], 'full' => ['csp' => 1]],
        'mediator' => ['name' => 'Közvetítő', 'text' => 'Két haragos között te ülsz középen.', 'icon' => 'scales', 'at' => [1, 5], 'max' => 2, 'need' => ['handshake', 'dawn'], 'gain' => ['speech' => 1]],
        'oration' => ['name' => 'Szónoklat a sor előtt', 'text' => 'Zsoldnapon név szerint szólítod őket.', 'icon' => 'banner', 'at' => [3, 5], 'max' => 2, 'need' => ['dawn', 'foresight'], 'gain' => ['payday' => 1]],
        'senate' => ['name' => 'Szenátori barátok', 'text' => 'A neved a Fórumon is elhangzik.', 'icon' => 'laurel', 'at' => [5, 5], 'max' => 1, 'need' => ['patronage', 'foresight'], 'gain' => ['fame' => 1]],
        'tithe' => ['name' => 'Adószedők', 'text' => 'Udvariasak, de nem felejtenek.', 'icon' => 'coins', 'at' => [2, 6], 'max' => 2, 'need' => ['mediator', 'oration'], 'gain' => ['income' => 15]],
        'gate' => ['name' => 'Nyitott kapu', 'text' => 'Akit egyszer megvendégelsz, visszatér, és hoz valamit.', 'icon' => 'gate', 'at' => [4, 6], 'max' => 2, 'need' => ['oration', 'senate'], 'gain' => ['gift' => 8]],
        'cicero' => ['name' => 'Cicero tanítványa', 'text' => 'A csendjeid is érvelnek.', 'icon' => 'book', 'at' => [3, 7], 'max' => 1, 'need' => ['tithe', 'gate'], 'gain' => ['speech' => 2, 'rome' => 15]],
        'poems' => ['name' => 'Dicsőítő versek', 'text' => 'Egy jó költő olcsóbb, mint egy légió.', 'icon' => 'quill', 'at' => [5, 2], 'max' => 5, 'need' => ['letters'], 'gain' => ['income' => 4], 'full' => ['fame' => 1]],
        'relay' => ['name' => 'Futárhálózat', 'text' => 'Minden dombon ül valaki, aki neked jelent.', 'icon' => 'horse', 'at' => [2, 3], 'max' => 5, 'need' => ['courier'], 'gain' => ['scout' => 2], 'full' => ['warning' => 12]],
        'oath' => ['name' => 'Közös eskü', 'text' => 'Egy oltár, két helyőrség, egy szó.', 'icon' => 'flame', 'at' => [3, 4], 'max' => 3, 'need' => ['brothers'], 'gain' => ['raid' => 2]],
        'vigil' => ['name' => 'Mécsesnél írva', 'text' => 'Éjfélkor a legcsendesebb a tábor.', 'icon' => 'scroll', 'at' => [2, 5], 'max' => 3, 'need' => ['dawn'], 'gain' => ['studytime' => 2]],
        'guests' => ['name' => 'Vendégbarátság', 'text' => 'A kettétört cserép másik fele nála van.', 'icon' => 'pot', 'at' => [1, 6], 'max' => 5, 'need' => ['mediator'], 'gain' => ['gift' => 2], 'full' => ['speech' => 1]],
        'longpeace' => ['name' => 'Hosszú béke', 'text' => 'A gyerekeik már együtt játszanak.', 'icon' => 'leaf', 'at' => [1, 7], 'max' => 1, 'need' => ['guests'], 'gain' => ['brothers' => 1]],
        'parade' => ['name' => 'Díszszemle', 'text' => 'Fényes vértek, egyenes sorok, tátott szájú falusiak.', 'icon' => 'eagle', 'at' => [3, 6], 'max' => 5, 'need' => ['oration'], 'gain' => ['xp' => 2], 'full' => ['payday' => 1]],
        'villa' => ['name' => 'Villa Rómában', 'text' => 'A kertjében dőlnek el a fontos dolgok.', 'icon' => 'column', 'at' => [5, 6], 'max' => 7, 'need' => ['senate'], 'gain' => ['rome' => 4], 'full' => ['cspmax' => 10]],
        'caesar' => ['name' => 'Caesar árnyéka', 'text' => 'Róma már benned látja a következő helytartót. Az államférfi ágának csúcsa.', 'icon' => 'crown', 'at' => [3, 8], 'max' => 1, 'need' => ['tithe', 'gate', 'cicero'], 'all' => true, 'gain' => ['csp' => 3, 'cspmax' => 20]],
    ]],
    'scout' => ['name' => 'Felfedező', 'text' => 'Gyorsabb utak, több lelet, gyorsabb kutatás.', 'list' => [
        'curious' => ['name' => 'Kíváncsi természet', 'text' => 'Mi van a dombon túl? Megnézed.', 'icon' => 'compass', 'at' => [3, 1], 'max' => 2, 'need' => [], 'gain' => ['learn' => 5]],
        'feet' => ['name' => 'Fürge lábak', 'text' => 'Könnyű batyu, hosszú lépés.', 'icon' => 'boot', 'at' => [2, 2], 'max' => 5, 'need' => ['curious'], 'gain' => ['scout' => 5], 'full' => ['find' => 2]],
        'tracker' => ['name' => 'Nyomolvasó', 'text' => 'Egy letört ág is mesél.', 'icon' => 'paw', 'at' => [3, 2], 'max' => 5, 'need' => ['curious'], 'gain' => ['find' => 2], 'full' => ['find' => 2]],
        'scribes' => ['name' => 'Írnokok', 'text' => 'Ami le van írva, azt nem kell kétszer kitalálni.', 'icon' => 'quill', 'at' => [4, 2], 'max' => 5, 'need' => ['curious'], 'gain' => ['studytime' => 6], 'full' => ['learn' => 5]],
        'grooming' => ['name' => 'Jó abrak', 'text' => 'A fáradt ló kétszer olyan messze visz haza.', 'icon' => 'horse', 'at' => [1, 3], 'max' => 2, 'need' => ['feet'], 'gain' => ['horse' => 4]],
        'instinct' => ['name' => 'Vadászösztön', 'text' => 'Előbb érzed meg őket, mint ők téged.', 'icon' => 'bow', 'at' => [3, 3], 'max' => 2, 'need' => ['feet', 'tracker', 'scribes'], 'gain' => ['trail' => 3]],
        'papyrus' => ['name' => 'Papirusz és tinta', 'text' => 'Alexandriából hozatod, nagy tételben.', 'icon' => 'scroll', 'at' => [5, 3], 'max' => 2, 'need' => ['scribes'], 'gain' => ['studygold' => 10]],
        'pathfinders' => ['name' => 'Tapasztalt felderítők', 'text' => 'Az úton többet tanulnak, mint a téren.', 'icon' => 'star', 'at' => [2, 4], 'max' => 2, 'need' => ['grooming', 'instinct'], 'gain' => ['xp' => 5]],
        'manuscripts' => ['name' => 'Régi kéziratok', 'text' => 'Tudod, hová dugják a mesterek a rajzaikat.', 'icon' => 'map', 'at' => [4, 4], 'max' => 2, 'need' => ['instinct', 'papyrus'], 'gain' => ['plan' => 15]],
        'surprise' => ['name' => 'Meglepetés', 'text' => 'Az első csapás a bokorból jön.', 'icon' => 'bolt', 'at' => [1, 5], 'max' => 2, 'need' => ['grooming', 'pathfinders'], 'gain' => ['crit' => 1]],
        'teacher' => ['name' => 'Jó tanítómester', 'text' => 'Az újonc már az első napon tudja, merre van előre.', 'icon' => 'book', 'at' => [3, 5], 'max' => 1, 'need' => ['pathfinders', 'manuscripts'], 'gain' => ['recruit' => 1]],
        'craftsmen' => ['name' => 'Mesterek barátja', 'text' => 'A kovács neked félreteszi a javát.', 'icon' => 'hammer', 'at' => [5, 5], 'max' => 2, 'need' => ['papyrus', 'manuscripts'], 'gain' => ['smithgold' => 5]],
        'survivor' => ['name' => 'Túlélő', 'text' => 'Eső, hó, éhség: láttátok már mindet.', 'icon' => 'heart', 'at' => [2, 6], 'max' => 2, 'need' => ['surprise', 'teacher'], 'gain' => ['hp' => 2]],
        'inventor' => ['name' => 'Feltaláló', 'text' => 'Minden rossz ötlet közelebb visz egy jóhoz.', 'icon' => 'gear', 'at' => [4, 6], 'max' => 2, 'need' => ['teacher', 'craftsmen'], 'gain' => ['studytime' => 6]],
        'spark' => ['name' => 'Isteni szikra', 'text' => 'Felriadsz éjjel, és tudod a megoldást.', 'icon' => 'bulb', 'at' => [3, 7], 'max' => 2, 'need' => ['survivor', 'inventor'], 'gain' => ['insight' => 6]],
        'stars' => ['name' => 'A csillagok állása', 'text' => 'Felhős éjszakán is tudod, merre van észak.', 'icon' => 'star', 'at' => [1, 2], 'max' => 5, 'need' => ['feet'], 'gain' => ['scout' => 2], 'full' => ['horse' => 3]],
        'library' => ['name' => 'Tekercstár', 'text' => 'Aki olvas, az más hibáiból tanul.', 'icon' => 'column', 'at' => [5, 2], 'max' => 7, 'need' => ['scribes'], 'gain' => ['studygold' => 2], 'full' => ['insight' => 4]],
        'healer' => ['name' => 'Erdei patikus', 'text' => 'Moha a sebre, kéreg a lázra.', 'icon' => 'leaf', 'at' => [2, 3], 'max' => 3, 'need' => ['feet'], 'gain' => ['heal' => 4]],
        'sketches' => ['name' => 'Vázlatfüzet', 'text' => 'Tele van áthúzott ötletekkel. Az utolsó jó.', 'icon' => 'map', 'at' => [4, 3], 'max' => 5, 'need' => ['scribes'], 'gain' => ['draft' => 4], 'full' => ['plan' => 10]],
        'snares' => ['name' => 'Csapdák', 'text' => 'Hurok, verem, és egy kis türelem.', 'icon' => 'paw', 'at' => [1, 6], 'max' => 5, 'need' => ['surprise'], 'gain' => ['trail' => 2], 'full' => ['crit' => 2]],
        'campschool' => ['name' => 'Tábori iskola', 'text' => 'Este a tűznél betűket rónak a porba.', 'icon' => 'sun', 'at' => [3, 6], 'max' => 5, 'need' => ['teacher'], 'gain' => ['xp' => 2], 'full' => ['learn' => 5]],
        'secrets' => ['name' => 'Titkos eljárások', 'text' => 'Csak suttogva, és csak annak, aki megérdemli.', 'icon' => 'flame', 'at' => [5, 6], 'max' => 3, 'need' => ['craftsmen'], 'gain' => ['smithgold' => 3]],
        'eureka' => ['name' => 'Heuréka!', 'text' => 'A fürdőkádból kiugorva, törölköző nélkül.', 'icon' => 'bulb', 'at' => [5, 7], 'max' => 1, 'need' => ['secrets'], 'gain' => ['recycle' => 8, 'insight' => 4]],
        'archimedes' => ['name' => 'Archimédész öröksége' , 'text' => '„Ne zavard a köreimet!” A felfedező ágának csúcsa.', 'icon' => 'crown', 'at' => [3, 8], 'max' => 1, 'need' => ['survivor', 'inventor', 'spark'], 'all' => true, 'gain' => ['studytime' => 12, 'learn' => 10, 'csp' => 1]],
    ]],
];
/** Az összes képesség újraosztásának ára ezüstben. */
const GAME_TALENT_RESET = 500;

/** @return list<string> a megtanult fokozatok; egy többfokozatú képesség többször is szerepel */
function game_talents(PDO $pdo): array
{
    return json_decode((string) $pdo->query("SELECT v FROM game_state WHERE k='talents'")->fetchColumn(), true) ?: [];
}

/** Minden képesség egy listában. @return array<string,array<string,mixed>> */
function game_talent_list(): array
{
    static $all = null;
    return $all ??= array_merge(...array_column(GAME_TALENTS, 'list'));
}

/** A képességek, kutatások és különleges épületek összesített hatása. @return array<string,int> hatás => érték */
function game_bonuses(PDO $pdo): array
{
    static $cache = [];
    $raw = $pdo->query("SELECT k,v FROM game_state WHERE k IN ('talents','research')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $levels = $pdo->query("SELECT building_key,level FROM game_buildings WHERE building_key IN ('" . implode("','", array_keys(GAME_BUILDING_GAINS)) . "')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $key = serialize([$raw, $levels]);
    if (isset($cache[$key])) return $cache[$key];
    $sum = [];
    $add = static function (array $gain) use (&$sum): void { foreach ($gain as $k => $n) $sum[$k] = ($sum[$k] ?? 0) + $n; };
    foreach (array_count_values(json_decode($raw['talents'] ?? '[]', true) ?: []) as $k => $rank) {
        $t = game_talent_list()[$k] ?? null;
        for ($i = 0; $t && $i < $rank; $i++) $add($t['gain']);
        if ($t && $rank >= $t['max']) $add($t['full'] ?? []);
    }
    foreach (json_decode($raw['research'] ?? '[]', true)['done'] ?? [] as $k) $add(game_research_list()[$k]['gain'] ?? []);
    foreach ($levels as $b => $level) for ($i = 1; $i <= $level; $i++) $add(GAME_BUILDING_GAINS[$b][$i] ?? []);
    if (count($cache) > 50) $cache = [];
    return $cache[$key] = $sum;
}

function game_bonus(PDO $pdo, string $stat): int
{
    return game_bonuses($pdo)[$stat] ?? 0;
}

/** Kerekítés, amelynek az átlaga pontos: 2,4-ből tízszer hatszor 2, négyszer 3 lesz. */
function game_chance_round(float $n): int
{
    return (int) floor($n) + (int) (random_int(0, 9999) < ($n - floor($n)) * 10000);
}

/** A követjárás ára. */
function game_envoy_csp(PDO $pdo): int
{
    return max(1, GAME_ENVOY_CSP - game_bonus($pdo, 'courier'));
}

/** Még elkölthető képességpontok. */
function game_talent_points(PDO $pdo): int
{
    return max(0, ((int) $pdo->query('SELECT level FROM commander WHERE id=1')->fetchColumn() - 1) * GAME_TALENT_POINTS + game_bonus($pdo, 'points') - count(game_talents($pdo)));
}

/** Megnyitható-e egy csomópont azzal, ami már megvan? Üres szöveg: igen. */
function game_tree_blocked(array $list, array $node, array $have): string
{
    if (!$node['need']) return '';
    $missing = array_values(array_diff($node['need'], $have));
    if (!$missing || (empty($node['all']) && count($missing) < count($node['need']))) return '';
    $names = array_map(static fn (string $k): string => $list[$k]['name'], $missing);
    return 'Előbb kell hozzá: ' . implode(empty($node['all']) ? ' vagy ' : ' és ', $names) . '.';
}

function game_learn_talent(PDO $pdo, string $key): string
{
    $t = game_talent_list()[$key] ?? throw new RuntimeException('Ilyen képesség nincs.');
    $have = game_talents($pdo);
    $rank = count(array_keys($have, $key, true));
    if ($rank >= $t['max']) throw new RuntimeException('Ezt a képességet már teljesen ismered.');
    if (game_talent_points($pdo) < 1) throw new RuntimeException('Nincs elkölthető képességpontod. A következő szintlépéskor kapsz újat.');
    if (!$rank && ($why = game_tree_blocked(game_talent_list(), $t, $have)) !== '') throw new RuntimeException($why);
    game_set_state($pdo, 'talents', json_encode([...$have, $key]));
    $gain = [];
    foreach ($t['gain'] as $k => $n) $gain[] = str_replace('{n}', (string) ($n * ($rank + 1)), GAME_BONUS_TEXT[$k]);
    if ($rank + 1 === $t['max']) foreach ($t['full'] ?? [] as $k => $n) $gain[] = 'mesterfok: ' . str_replace('{n}', (string) $n, GAME_BONUS_TEXT[$k]);
    return $t['name'] . ($t['max'] > 1 ? ', ' . ($rank + 1) . '. fokozat' : '') . ': ' . implode(', ', $gain) . '.';
}

function game_reset_talents(PDO $pdo): string
{
    if (!game_talents($pdo)) throw new RuntimeException('Még nincs mit újraosztani.');
    game_pay($pdo, GAME_TALENT_RESET);
    game_set_state($pdo, 'talents', '[]');
    return 'Minden képességpontod visszakaptad, újra eloszthatod őket.';
}

// ---------------------------------------------------------------- Tisztikar

/** level: a parancsnok szükséges szintje. A katona legalább GAME_OFFICER_LEVEL szintű legyen. */
const GAME_OFFICERS = [
    'signifer' => ['name' => 'Signifer', 'title' => 'jelvényhordozó', 'level' => 3, 'text' => 'A csapat jelvényét őrzi, és tartja a lelket a többiekben.', 'gain' => 'Teljes zsoldnapon +2 morál. Ha nem jut mindenkinek zsold vagy étel, feleannyi morál vész el.'],
    'optio' => ['name' => 'Optio', 'title' => 'kiképzőtiszt', 'level' => 4, 'text' => 'Reggeltől estig a Gyakorlótéren van.', 'gain' => 'Minden gyakorlat 1 CSP-vel olcsóbb, és az újoncok eggyel magasabb szinten érkeznek.'],
    'medicus' => ['name' => 'Medicus', 'title' => 'főorvos', 'level' => 5, 'text' => 'A betegágyak mellett virraszt.', 'gain' => 'Minden sebesült negyedével hamarabb felépül.'],
    'quaestor' => ['name' => 'Quaestor', 'title' => 'pénztárnok', 'level' => 6, 'text' => 'Minden ezüst sorsát ismeri.', 'gain' => 'A heti zsold 10%-kal kevesebb, a szerződések és Róma támogatása másfélszer annyit hoz.'],
];
const GAME_OFFICER_LEVEL = 3;
const GAME_OFFICER_VALUES = ['morale' => 2, 'heal' => 0.75, 'wage' => 0.9, 'income' => 1.5];

/** @return array<string,int> beosztás => katona */
function game_officers(PDO $pdo): array
{
    $list = [];
    foreach ($pdo->query("SELECT mission_ref,soldier_id FROM soldier_missions WHERE mission_type='post' AND mission_ref LIKE 'officer-%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $ref => $id) $list[substr($ref, 8)] = (int) $id;
    return $list;
}

function game_officer(PDO $pdo, string $key): bool
{
    return isset(game_officers($pdo)[$key]);
}

/** A katona legyen itthon és szabad; ezt a hívó ellenőrzi. */
function game_appoint_officer(PDO $pdo, string $key, array $soldier): string
{
    $o = GAME_OFFICERS[$key] ?? throw new RuntimeException('Ilyen tiszti beosztás nincs.');
    if ((int) $pdo->query('SELECT level FROM commander WHERE id=1')->fetchColumn() < $o['level']) throw new RuntimeException('Ehhez ' . $o['level'] . '. szintű parancsnok kell.');
    if (game_officer($pdo, $key)) throw new RuntimeException('Ez a beosztás már foglalt.');
    if ((int) $soldier['level'] < GAME_OFFICER_LEVEL) throw new RuntimeException('Tiszt csak legalább ' . GAME_OFFICER_LEVEL . '. szintű katonából lehet.');
    $q = $pdo->prepare('SELECT 1 FROM squad_leaders WHERE soldier_id=?');
    $q->execute([$soldier['id']]);
    if ($q->fetchColumn()) throw new RuntimeException($soldier['name'] . ' egy alakulatot vezet. Válassz mást, hogy a szakasza ne maradjon vezető nélkül.');
    game_lock_soldiers($pdo, [(int) $soldier['id']], 'post', 'officer-' . $key, 'working', game_simulated_time($pdo));
    game_life_note($pdo, 'rank', $soldier['name'] . ' tiszti beosztást kapott: ' . $o['title'] . ' (' . mb_strtolower($o['name']) . ').');
    return $soldier['name'] . ' mostantól ' . mb_strtolower($o['name']) . '. ' . $o['gain'];
}

function game_dismiss_officer(PDO $pdo, string $key): string
{
    if (!isset(GAME_OFFICERS[$key]) || !game_officer($pdo, $key)) throw new RuntimeException('Ez a beosztás most üres.');
    game_release_mission($pdo, 'post', 'officer-' . $key);
    return 'A ' . mb_strtolower(GAME_OFFICERS[$key]['name']) . ' visszatért az alakulatához.';
}
