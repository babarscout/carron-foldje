CARRON FÖLDJE – PHP 0.6

Telepítés:
1. A carron_php mappát másold PHP 8.1+ szerverre.
2. Legyen engedélyezve a PDO_SQLITE / pdo_sqlite és a mbstring.
3. A carron_php/data mappát a webszervernek írnia kell tudni.
4. Nyisd meg az index.php oldalt. Az adatbázis automatikusan létrejön: data/carron.sqlite.

0.6 fejlesztések:
- A helyőrségi épületek elrendezése a megadott referencia alapján módosult; az őrtorony eltávolítva.
- Új Fejlesztői fül: Fegyverek, Vértek, Cipők és Tárgyak csoportok, elsődleges/másodlagos kódok és statpontok szerkesztésével.
- Az elsődleges kódot a katonák felszerelésénél a rendszer az azonos kategória tiltására is használja.
- Aurelius Valerius parancsnok külön statisztikákat és három menthető relikviahelyet kapott.
- Világtérkép saját helyőrség-jelölővel, erdei és hegyvidéki célponttal.
- Diplomáciai kapcsolatértékek három szomszédos helyőrséghez.
- Hadjárati provinciák, egyéni katona vagy teljes alakulat kiküldése és visszarendelése; kiküldés alatt a katonák eltűnnek a laktanyából.
- A két ló erdei úthoz vagy hadjárathoz rendelhető.
- A katonanevek adatbázis-szinten egyediek.

0.5 készletkezelési szabályok megmaradtak:
- A raktárkészlet SQLite-adatbázisban tárolódik.
- Katonánként legfeljebb 3 felszerelési tárgy lehet.
- Azonos elsődleges kódból egy lehet egy katonánál.
- Felszerelés átadásakor a raktárkészlet csökken, levételkor visszanő.

0.7 – Új karakterlap, parancsnoki és katonai attribútumrendszer. Részletek: FEJLESZTOI_UTMUTATO.txt

0.8 – Laktanya, raktár, istálló, gyakorlótér, diplomácia, hadjáratok és erdei állatharc első fejlesztési köre. Részletek: FEJLESZTOI_UTMUTATO.txt


CARRON FÖLDJE – 0.9 FEJLESZTÉSI CSOMAG
--------------------------------------
Új elemek:
- véletlenszerű 1–5 kezdő attribútumok új játék indításakor;
- szintenként egy elkölthető attribútumpont, kézi elosztással;
- katonák áthúzása az első és második szakasz között;
- egyéni közelharci, íjászati és taktikai edzés;
- napi véletlen diplomáciai jelentések és kölcsönkérések;
- újoncképzés két kiképzővel, 10 CSP-ért, két szimulált nap alatt;
- fejlesztői +20 CSP és egynapos időléptetés;
- parancsnok hadjárathoz rendelésének lehetősége;
- raktárkapacitás-kijelzés 100-as alapértékkel.

FONTOS:
A játék PHP 8+ és PDO SQLite (pdo_sqlite) bővítményt igényel.
MySQL nem szükséges. A data/carron.sqlite fájlt ne töröld.
A fejlesztői környezetben a PDO SQLite bővítmény nem volt elérhető,
ezért az adatbázis-műveletek teljes futásidejű tesztje nem történt meg.

0.9.1 – JAVÍTÓ KIADÁS (2026-12-29)
----------------------------------
- A régebbi sémájú mentések megnyitáskor automatikusan frissülnek (előtte másolat készül: data/player_backups).
- Új, üres telepítésen is elindul a fiókrendszer (hibás verziószám az auth-adatbázis létrehozásakor).
- A játékidő a valós idővel halad: az utazások, a kiképzés és a napi +30 CSP (legfeljebb 120) admin nélkül is működik.
- A Gyakorlótér oldal újra megnyílik; az Erdő és az edzés a ténylegesen kiválasztott szakaszt használja.
- A 0. és a 3. szakasz is átnevezhető; az újoncok neve mindig egyedi.
- A játék bármilyen nevű mappából működik, nem csak a /carron/ alól.
- Kölcsön: a játékos kapja az aranyat, határidőkor a játék automatikusan levonja a visszafizetendő összeget; ha nincs elég arany, a maradék tartozásként megmarad.

0.10 – JÁTÉKMECHANIKA ÉS FELÜLET (2026-12-29)
---------------------------------------------
Mechanika:
- A hadjárat aranyat és XP-t hoz, a parancsnok és a ló növeli a jutalmat.
- A felszerelés, a morál és a parancsnok számít a harcban; a győzelmi esély előre látszik, ki lehet térni és vissza lehet fordulni.
- Kereskedő a raktárban, három új tárgy (tőr, csatabárd, láncing), tábortűz a morálhoz, íjász újonc.
- Tizenkét felfedezhető helyőrség, követjárás ajándékkal, kölcsön idő előtti visszafizetése.
- Heti zsoldnap figyelmeztetéssel; a katonák zsoldnaponként öregszenek egy évet.
Szabálykerülések megszüntetve:
- A játékos nem írhatja át közvetlenül a parancsnok és a katonák attribútumait, csak a szintlépéssel kapott pontokat oszthatja el.
- Úton lévő katona felszerelése nem módosítható; egy követ naponta egyszer küldhető.
Felület:
- Új főoldal: helyzetjelentés, javasolt teendők, úton lévők, napló, visszaszámlálók, automatikus frissítés.
- Egységes megjelenés, mobilon alsó menü, újrarajzolt térkép és parancsnok, kijelentkezés a Fiók gombbal.
A régi mentések megnyitáskor maguktól frissülnek, előtte másolat készül a data/player_backups mappába.

0.11 – GALLIA TÉRKÉPE (2026-12-29)
----------------------------------
- A világtérkép döntött, perspektivikus nézetet kapott.
- A hexák Gallia térképét ábrázolják: tenger, partvonal, hegységek és erdőségek; a helyőrség Gallia közepén áll.
- A tenger ismeretlenül is látszik, de nem deríthető fel.
- A régi mentések megnyitáskor frissülnek (előtte másolat készül); a felfedezett mezők nem változnak.

0.12 – A RÓMAI BIRODALOM (2026-12-29)
-------------------------------------
- A világtérkép a birodalom teljes, 117-es kiterjedését lefedi, 44 provinciával, határvonalakkal és nevekkel.
- Új grafika: természetes talaj és tenger, erdők, hegyek, városok, szántóföldek, a felfedezett terület íves határa.
- A birodalmon túli föld (Barbaricum) és a tenger nem deríthető fel.
- A régi mentések megnyitáskor frissülnek (előtte másolat készül); a felfedezett mezők nem változnak.

0.13 – HELYŐRSÉG, KÓRHÁZ, KÜLDETÉSEK (2026-12-30)
-------------------------------------------------
- Térkép: 177 valódi római város és tábor a mai földrajzi helyén, facölöpös helyőrségekkel; Róma már az elejétől látszik.
- Laktanya: egyetlen Helyőrség és a szakaszok nagy kártyákon; két alakulat nyitható egymás mellé. Új szakasz alapítható.
- Erdő: új indulási képernyő, látványos találkozás, körökre osztott csata csatajelentéssel.
- Vereségnél nincs visszavonulás: a sebesültek a Kórházba kerülnek, és ott 3 nap alatt felépülnek, orvossal gyorsabban.
- Parancsnoki sátor: karakterlap, attribútumok, relikviák és Róma küldetései arany jutalommal.
- Gyakorlótér: újoncképzés új felülettel, alakulatvezető és orvos kiképzése.
- Istálló: bővíthető, ló vehető és eladható. A ló hadjáraton 10% aranyat ad (eddig 25%).
- A kötelező heti zsold összege és ideje a fejlécben, a főoldalon és a Laktanyában is látszik.
- A régi mentések megnyitáskor frissülnek (előtte másolat készül).

0.14 – ELLÁTMÁNY, HÍREK, ÚJ MEGJELENÉS (2026-12-30)
---------------------------------------------------
- Új, egységes kinézet: pergamen ablakok bronz keretben, saját ikonok, tájkép a háttérben. A fiókoldal is ilyen.
- Javítva: a Parancsnoki sátor fülei kattintásra azonnal váltanak.
- Lassabb fejlődés. Csatában a szakasz közös XP-jéből az kap többet, aki többet harcolt; a jelentés katonánként mutatja.
- Morál nem jár csatáért és hadjáratért, csak teljes zsoldnapért (+3) és hetente egy tábortűzért (+2).
- Ellátmány: zsoldnapkor 5 katonánként 1 láda is kell. A helyőrség melletti mezőkön 1–2 katona termeli.
- Favágás: egy szakasz a felfedezett erdőkből farönköt hoz.
- Hadjáratok: kötelező felszerelés a szakasz málhájában, és több ló is vihető (két katonára egy).
- Új tárgyak: ellátmány, kerék, szekér, vasérc; a kerék és a szekér az Építőudvar műhelyében készül.
- A fegyver és a vért bónusza a katona attribútumai mellett is látszik.
- Orvosok: mindegyik 15%-kal rövidíti a hátralévő gyógyulási időt; a kórház 3. szintjén négyen lehetnek.
- Hírek: a birodalom hírei Kr. u. 50-től, naponta új.
- Kérdezősködés: helyőrségenként napi 3 kérdés, 1 CSP; ritkán helyőrség, hegyi bejárat vagy kikötő derül ki.
- Hegyi felderítőút az ismert bejáratú hegyekben.
- A régi mentések megnyitáskor frissülnek (előtte másolat készül).

0.15 – CSP-NKÉNTI MUNKA, TÉRKÉPMENÜ, NEHEZEBB HARC (2026-12-30)
---------------------------------------------------------------
- Minden több CSP-s munka egyesével fizethető: egy gombnyomás 1 CSP és egy sárga rekesz. A félbehagyott munka megmarad.
  Az alapanyag (például a farönk) az első gombnyomáskor fogy el.
- Térkép: a hexára kattintva az egérnél nyílik menü. Előbb a teendőt, aztán a szakaszt, végül a lovakat választod ki.
- Felderítőút: több ló is mehet, két katonára egy. Minden további ló növeli a leletek esélyét.
- Harc: falkák, 5 körös rohamok. A túlélő állatok sebei megmaradnak, 1 CSP-ért újra megtámadhatók.
- Istálló: a bővítés és a lókereskedő kis gombbal a leírás alatt van.
- A Hírek a Diplomácia külön fülére költöztek: a mai hír, alatta lenyitható az elmúlt hat nap. A szomszédok is mesélnek ezekről.
- Fejlesztői fül: „Játék alaphelyzetbe állítása”. A régi mentést a data/player_backups mappába teszi.

0.16 – BETÖRÉSEK, KERESKEDŐ, ÉVSZAKOK, KATONASORSOK, KARRIER (2026-12-30)
-------------------------------------------------------------------------
- Barbár betörések: nagyjából három nappal előbb piros mező jelzi a fejlécben. A Védelem oldalon látszik a győzelmi esély,
  választható a harcmodor, építhető palánk, és váltság is fizethető. A csata magától lezajlik.
- Vándorkereskedő: az ismert városok és a helyőrség között jár. Amíg itt van, jobbak az árak, ellátmányt is árul,
  és három hírt mond el. Minden ötödik híre felfedezés: helyőrség, város, hegyvonulat vagy kikötő.
  A helyőrségek napi kérdezése és az automatikus napi hír megszűnt.
- Évszakok: télen másfélszeres az ellátmányigény és lassabb a földmunka; nyáron és ősszel kétszeres a termés.
- Katonasorsok: 20–30 évesen kezdenek, az újoncok 20–22 évesek, 55 évesen leszerelnek és földet kapnak.
  Jellemvonások, bajtársak, kitüntetések, maradandó sebek; a veteránok ellátmányt küldenek.
- Karrier Rómában: hírnév, öt rang, levelek Rómából, pártfogók (Parancsnoki sátor).
- Diplomácia: a szomszédok kérései, háromféle szerződés, adatlap a másik helyőrségről és parancsnokáról.
- A régi mentésekben az 55 év feletti katonák fiatalabbak lettek, hogy ne egyszerre szereljenek le.

0.17 – ÚTKÖZBENI TÖRTÉNETEK, ÉLETÚT, CÍMKÉK (2026-12-30)
--------------------------------------------------------
- Laktanya: a távol lévő katonán ferde címke mutatja, mit csinál és meddig. A megnyitott szakasz neve kiemelt sávban van.
- Fejléc: a nap mellett látszik az évszak és a dátum is.
- Felderítőút: minden állomáson történik valami. Nagyjából tízből egyszer elejtett levél (hír vagy felfedezés),
  ugyanennyiszer frissen ásott föld, amelyet 1 CSP-ért kiáshatsz.
- Karrier Rómában: bővülő életút. A levelek függnek attól, hol szolgál a cohors és ki a pártfogó, és a család is ír.
- Követjárás: egyszerre egy darab ajándék vihető, és csak ellátmány vagy málhába való tárgy.
- A kórház admin fióknál is csak bekapcsolt admin módban ingyenes.
- Javítva: új játékos regisztrációja (a 0.16-ban hibára futott).

0.18 – ÖSVÉNYEK, LAKATOK, SEREGTÁBLA (2026-12-30)
-------------------------------------------------
- Erdők és hegyek: helyenként 1–3 ösvény, 5, 10 vagy 15 CSP. A hosszabb veszélyesebb, de többet ér. A jutalom a végén jár,
  a két hosszabb ösvény végét falka őrzi. A végigjárt ösvény 1, 2 vagy 3 napig pihen.
- Lakatok: a játék részei fokozatosan nyílnak meg a parancsnok szintjével, az újoncképzés az első végigjárt ösvény után.
  Fölé húzva az egeret látszik a feltétel, megnyíláskor ablak jelenik meg.
- A parancsnok első szintjei gyorsan jönnek (12, 24, 40, 70 XP), és több mindenért jár XP.
- Parancsnok: az alak körüli helyekre behúzható felszerelés. Új tárgyak: Tiszti sisak, Díszpajzs, Pecsétgyűrű.
- Küldetések: nyolcféle feladat egy listában, egyszerre három vállalható, és le is lehet mondani róluk.
- Laktanya: seregtábla, soronként egy szakasz, arcképes katonákkal; húzással vagy kattintással áthelyezhetők.
- Térkép: idegen helyőrségre kattintva rögtön az adatlap nyílik.
- A 3. napnál régebbi mentésekben minden rész nyitva marad.

0.19 – CSAPATNEMEK, HARCMODOR, RELIKVIÁK, MÁLHA (2026-12-30)
------------------------------------------------------------
- Római csapatnemek: pedes (volt kardos), sagittarius (volt íjász), funditor (Gyakorlótér 2. szint), legionarius (laktanya 3. szint).
- Saját ló: az Istállóban vagy a katona adatlapján; a katona a leszereléséig eques. A sagittarius a 3. szintű istállótól kaphat lovat.
- Épületszintek: a férőhelyen felül új lehetőséget is adnak. A Gyakorlótér is fejleszthető.
- Harcmodor: ösvényen, roham előtt választható (arcvonal, pajzsfal, nyílzápor, ék, lovasroham), mindegyiknél látszik az esély.
- Relikviák: 9 ritka darab veszélyes ösvényről, visszavert betörésből és hadjáratból. Három fér az oltárra, csak azok hatnak.
- Málha: minden holmi katonánál van, mindenkinek van teherbírása. A szakasz csak összesít.
- A régi szakaszmálha a katonákhoz került, ami nem fért rájuk, az a raktárba.

0.20 – HÁROM HOLMI, HÁTIZSÁK, SZINTEK A TÁBORKÉPEN (2026-12-30)
---------------------------------------------------------------
- Egy katonánál legfeljebb 3 holmi lehet, a fegyverét és a vértjét is beleszámolva. A kilós teherbírás megszűnt.
- Hátizsákonként eggyel több tárgy minden leletből, favágásból és felderítésből (rőzse, farönk); szakaszonként legfeljebb +3.
- A hadjáratokhoz kevesebb holmi kell, hogy a fegyverek mellett is elférjen. Egyedül induló katonának egy hátizsák és egy rőzse elég.
- A táborképen az épületek neve alatt ott a szintjük.
- Akinél háromnál több holmi volt, annak a fölöslege a raktárba kerül.

0.21 – FESTETT KÉPEK (2026-12-30)
---------------------------------
- Minden csapatnemnek saját arcképe van; a gyalogos alakulatvezető tarajos sisakot visel.
- Hat különböző ló; a kép a ló nevéhez tartozik.
- Új kép: ellátmány, szekér, kerék, Tiszti sisak, Díszpajzs.

0.22 – ELSŐ BARBÁR, EQUES, VEZETŐK, KEMÉNYEBB HARC (2026-12-30)
---------------------------------------------------------------
- Kezdéskor 40 CSP jár. Az istállót fel kell építeni (parancsnok 2. szint), és két lóval nyit.
- Az újoncképzés a parancsnok 2. szintjén nyílik. Funditor: Gyakorlótér és parancsnok 5. szint. Legionarius: mindkettő 8. szint.
- A 3. napon feltűnik az első barbár, 24 óra múlva ér ide. Ekkor nyílik meg a palánk. Egyedül jön, a Helyőrség katonái fogadják.
  A következő betörés már igazi csapat. A Helyőrségben állók ilyenkor +10% támadást és +3 védelmet kapnak (legfeljebb 8 fő).
- Sima katona is kaphat lovat: +2 ügyesség, +2 alkat. Az igazi lovas, az eques, külön csapatnem: 2. szintű istálló, 20 CSP, 45 arany.
- Alakulatvezető: 3. szintű katonából, 4. szintű Gyakorlótéren. Alakulatonként egy, a Helyőrségben is. Az alakulata +10% XP-t kap,
  a katona adatlapján pedig utasítás adható neki (Oktatás, Támadás, Óvatosság). Vörös-arany keret jelzi.
- Az állatok szívósabbak, és a szakasz létszámához, erejéhez igazodnak. Az Ék új neve Roham: könnyebb győzni vele, de többen sebesülnek.
  Minden harcmodornál látszik a sebesülés esélye is.
- A teljesített küldetések helyére hetente jönnek újak; a Küldetések lapon visszaszámláló mutatja, mikor.
- A parancsnok attribútumai alatti számok minden pontnál változnak.
- Admin módban minden épület ingyen fejleszthető. A Fejlesztői fülön katona, vezető és XP adható.

0.23 – JÁTÉKOSOK ÉS ADMINJOG (2026-12-30)
-----------------------------------------
- A Fejlesztői fülön a tulajdonos látja a regisztrált játékosokat, és adminjogot adhat vagy visszavehet.
- Más admin nem láthatja a listát, és jogot sem oszthat.

0.24 – KOVÁCSMŰHELY, DIPLOMÁCIAI TÁBLA, TÉL (2026-12-30)
--------------------------------------------------------
- A Küldetések saját oldalt kaptak a bal oldali menüben.
- Kovácsműhely (parancsnok 3. szint): a rövid kard sárga, zöld, kék, lila és piros fényűvé fejleszthető, vasérccel, faszénnel, arannyal és CSP-vel.
  A sisak és a pajzs három lépcsős. A piacon csak a legegyszerűbb darab kapható. Sisakot minden katona viselhet, pajzsot csak a közelharcosok.
- Diplomácia: a települések a laktanya seregtáblájához hasonló sorokban állnak, viszony vagy provincia szerint. Kattintásra alul nyílik az adatlapjuk.
- Hadjáratok: Germania Superior és Hispania nyitott, nyolc másik provincia lakattal látszik a térképen. Egyszerre egy hadjárat folyhat.
- Eques: a képzéséhez szabad ló kell az istállóból. A ló az övé marad, és továbbra is foglalja a helyét.
- Lovászok: a Gyakorlótéren képezhetők. Nélkülük 2 ló fér el, beosztott lovászonként öttel több. A seregben tovább szolgálnak.
- Védelem: őrtornyok, árok, szöges fák. A katapult külön oszlopban áll; a későbbi ostromokhoz kell, most még nincs hatása.
- A lövészek támadását az ügyesség, a közelharcosokét az erő adja.
- Lakomák és házassági ajánlatok a 10., 20., 30. nap körül jönnek; nagyobb hírnévvel jobbak.
- Kórház: 12 szint (ágyak, négy orvosi hely, műszerek, kert, fürdő). A régi szintek átszámítva: 1-ből 3, 2-ből 7, 3-ból 10.
- A Helyőrség bárhány főből állhat, de az emberei nem küldhetők el sehová; mindannyian megkapják az őrség előnyét.
- Két vezető nem kerülhet egy alakulatba. Akinek emiatt eltűnt a beosztása, másik alakulatot kapott.
- A játék október 1-jén kezdődik. Télen minden zsoldnapon 3 katonánként egy rőzse kell a tűzhöz, különben csökken a morál.

0.24.1 – JÁTÉKBELI ABLAKOK (2026-12-30)
---------------------------------------
- A megerősítő kérdések (hazatérés, hazahívás, váltság, eladás, lemondás, törlés, adminjog) játékbeli ablakban jelennek meg, nem a böngészőében.

0.24.2 – INGYENES FEJLESZTÉS ADMINNAK (2026-12-30)
--------------------------------------------------
- Admin módban az épületek, védművek, a kovácsolás, a műhely, a gyakorlás és minden kiképzés ingyenes: nem kell hozzá CSP, arany és alapanyag.

0.25 – ÚJ HELYŐRSÉG (2026-12-31)
--------------------------------
- Új, tágasabb táborkép, új kórház, kovácsműhely és tervezősátor (Építőudvar), kisebb épületek.
- A laktanya minden szintje egy újabb lakósátor, legfeljebb 12. A 6. szinttől második raktár, kórház és istálló is látszik.
- A térképen a többi helyőrség kétféle új erőd, a saját tábor a sátras helyőrség képe.

0.25.1 – A TÁBOR RENDJE (2026-12-31)
------------------------------------
- A kovácsműhely, a parancsnoki sátor és az Építőudvar kisebb, és egy sorban áll a laktanya mellett. A gyakorlótér 25%-kal kisebb.
- A raktár, a kórház és az istálló nem duplázódik: a helyük szabad a későbbi, kétszer ekkora képeknek.

0.25.2 – FOKOZATVÁLASZTÓ (2026-12-31)
-------------------------------------
- Felszereléskor a kard, a sisak és a pajzs egy-egy sor, az összes elérhető darabbal. Rákattintva választható ki a fokozat, mindegyiknél látszik a darabszám és a bónusz.

0.26 – KOVÁCSMŰHELY: SZÍN, SZINT, TERVRAJZOK (2026-12-31)
---------------------------------------------------------
- Nyolc tárgynak van sárga, zöld, kék, lila és piros fényű változata: rövid kard, tőr, csatabárd, bőr felszerelés, láncing, sisak, pajzs, cipő.
- Két külön fejlesztési út: a szín és a szint (+1-től +5-ig). Színváltáskor a szint megmarad. A legerősebb a piros +5.
- A műhely tízszintű, a szintek váltakoznak: 1. sárga, 2. +1, 3. zöld, 4. +2, 5. kék, 6. +3, 7. lila, 8. +4, 9. piros, 10. +5. A régi műhelyek átszámolódtak.
- A színekhez és az új tárgyakhoz tervrajz kell, lapokból áll össze. Források: a vándorkereskedő hírei, az utakon elejtett levelek és a városok mesterei (jó kapcsolat és 3 CSP).
- Tőr, pajzs, sisak, csatabárd és láncing nem vehető meg, csak a műhelyben készül. A rövid kard, a bőr felszerelés és a cipő a piacon is kapható.
- Vasérc és faszén az ösvények végén: rövid 10%, közepes 25%, hosszú 50%. A többi lelet főleg ellátmány.

0.27 – EZÜST, HARCMODOROK, TERVRAJZOK, BÁNYÁSZAT (2026-12-31)
--------------------------------------------------------------
- Pénz: 100 ezüst = 1 arany. A régi pénz átszámolódott (1 régi arany = 10 ezüst). Kisebb jutalmak, kevesebb XP és parancsnoki XP, valamivel magasabb árak.
- Ösvények: egy láda ellátmány esélye 10, 20 és 35%. A térképmenüben elöl áll az összehasonlítás, utána a három ösvény, végül más színnel a favágás.
- Hadjárat: az Áttekintés gomb kártyás választót nyit (egység, felszerelés, ló, vezető).
- Harcmodorok: kezdetben csak az Arcvonal. A Pajzsfalat és a Nyílzáport a parancsnok tanítja CSP-ért, a Rohamot és a Lovasrohamot az alakulatvezető ereje nyitja. Mindegyiknek három fokozata van.
- Az ellenfeleknek külön védelmük van közelharc és lövés ellen. A katonáknál látszik az életerő és a kritikus találat esélye.
- Kovácsműhely: erőtábla minden tárgyfajtához, a színek a tervrajzokkal nyílnak meg. Minden tárgyfajta minden színének saját rajza van (2–7 lap). Nyolc új fegyver, mind öt színben.
- Istálló és raktár 8 szintű. A tőr a laktanya 3., a meleg barakkok az 5. szintjén jár.
- A tornyok, az árok és a szöges fák a palánk mellett épülnek, a katapult a kerékgyártó műhelyben. A védelmi parancs a parancsnok iratai között van.
- Felfedezett hegyen vasérc és faszén bányászható (legfeljebb 4 katona, 2 CSP).
- A Fejlesztői fülön 19 előkészített ellenfél látható; a játékban még nem szerepelnek.

0.27.1 – PÉNZJEL (2026-12-31)
-----------------------------
- A pénz általános jele mindenhol az erszény. Az arany- és az ezüstérme csak az összeg mellett áll. A heti zsold jele a fejlécben sisak.

0.27.2 – ÚJ ÉRMÉK (2026-12-31)
------------------------------
- Az összegek mellett az új, babérkoszorús arany- és ezüstérme látszik.

0.28 – TÁRGYAK, KÉPESSÉGEK, TISZTIKAR, TÖRTÉNETEK (2026-12-31)
--------------------------------------------------------------
- Kovácsműhely: előbb a típust választod (fegyver, vért, pajzs, sisak, cipő), lenyílnak a tárgyai, és egy tárgyra kattintva látszik, kinél és hol van belőle.
- Ötvenegy felszerelés, mind öt színben: 18 fegyver, 11 vért, 9 sisak, 5 pajzs és 8 cipő. A rövid kard és a tőr egyenértékű, onnan felfelé mindegyik egy kicsit erősebb. A legegyszerűbbekhez nem kell tervrajz.
- Új tulajdonságok a tárgyakon: életerő, kritikus találat és blokkolás. A blokkolás egy egész csapást kivéd, legfeljebb 60% lehet.
- Fejlesztői fül: a tárgyak képpel látszanak. Számmezőkben állítható az alap, valamint a pluszonkénti és a színenkénti növekedés; ez minden játékosnál azonnal él. Az „A kódba” mező szövege csak kérés, a játékra magától nem hat.
- Képességfa: Hadvezér, Gazda és Államférfi ág. Szintlépésenként egy pont jár. Az újraosztás 5 arany.
- Tisztikar: signifer, optio, medicus és quaestor. A tiszt a táborban marad, nem harcol.
- Közös út: +25 kapcsolattól egy szomszéd harcosokat ad hadjáratra vagy veszélyes ösvényre, és viszi a része pénzét.
- Küldetések: sima, nehéz vagy becsületbeli vállalás. Sürgős hírek, amelyek 1–2 napig élnek. Négy történet, négy-négy lépéssel és háromféle befejezéssel.
- Küldetésért relikvia nem jár, tervlap igen.

0.28.1 – ÉRTHETŐ FELADATOK ÉS TERVRAJZOK (2026-12-31)
-----------------------------------------------------
- A történeteknél és a sürgős híreknél lépésenként látszik a teendő. A gomb oda visz, ahol a feladat elvégezhető: az ösvényválasztóhoz, egy erdőhöz, egy ismeretlen hexához vagy a Gyakorlótérre. A küldetések gombja is.
- Az ösvényválasztó kiírja, melyik feladathoz kell ösvényt járni, és a veszélyes ösvényre itt is hívható szomszéd.
- Városban, küldetésért vagy történetért kapott tervlapnál ablak mutatja, melyik rajz az, hány lapja van meg és mire jó.
- A Tervrajzok fülön a friss lapok ÚJ jelet kapnak, és látszik, melyik napon és honnan jöttek. A város lapján is ott van, mit szereztetek onnan.
- Teljes tervrajzból több lap nem szerezhető.

0.29 – FEJLŐDÉSI FA, KUTATÓSÁTOR, LEVELEK
-----------------------------------------
- A parancsnok fejlődési fája: négy ág (Hadvezér, Gazda, Államférfi, Felfedező), összesen 64 képesség, sok közülük több fokozattal. Az ágak elágaznak és újra összeérnek, a csúcsukon egy-egy nagy képesség vár. Szintenként 2 pont jár.
- Kutatósátor (a parancsnok 3. szintjétől): 34 technológia négy ágban. Magasabb épületszinteket, két új épületet (Fürdőház, Fűrésztelep), kiegészítőket és saját tervrajzokat nyitnak meg. Egy katona tudósként gyorsíthatja a munkát.
- Kiegészítők: minden fegyverre, vértre, pajzsra, sisakra és cipőre felkerülhet egy (például fenőköves él, vasalt perem). A tárgy színe és szintje megmarad.
- Rajzasztal: a megkezdett tervrajzok hiányzó lapjait magatok is kidolgozhatjátok.
- Levelek a bal felső borítéknál: betörés és eredménye, kész kutatás, hazatérő hadjárat, római levél, elmaradt zsold. Az új levél egyszer magától megnyílik középen, a fejlesztői fülről léptetett napok után is.
- Favágás és bányászat: a hozam a kiküldött emberek számával arányos, a munka lassabb lett, és egyszerre 30 katona mehet. Indulás előtt látszik a várható hozam.
- A szolgálatban lévő orvos, lovász és tudós, valamint a sebesültek kis képe a kártyájuk jobb oldalán látszik.

0.29.1 – NAGYOBB FEJLŐDÉSI FÁK
------------------------------
- Mind a négy fa 16 helyett 24 képességből áll. Az új oldalágak zsákutcák: nem vezetnek tovább, a levél alakjukról ismerhetők fel.
- Több képesség 5, néhány 7 fokozatú. A legtöbbjük mesterfokot is ad: ráadást, ha minden fokozata megvan.
- Szintenként 2 helyett 3 képességpont jár, a korábbi szintek után is.

0.30 – TISZTIKAR A MENÜBEN, HARCMODOROK A GYAKORLÓTÉREN
-------------------------------------------------------
- A Tisztikar saját gombot kapott a főmenüben, a Helyőrség alatt.
- A Karrier Rómában a parancsnok karakterlapjára került: rang, levelek, életút és pártfogó egy helyen.
- A harcmodorokat már nem a parancsnok tanítja CSP-ért. A Gyakorlótér Harcmodorok fülén minden alakulatvezető maga gyakorolja be őket, napok alatt. Hogy melyik fokozatig juthat, a vezetői ereje dönti el.
- Az ösvényeken a szakasz azt a harcmodort választhatja, amelyet a saját vezetője ismer. Vezető nélkül csak az Arcvonal marad.
- A korábban elért fokozatokat a mostani vezetők megkapták.

0.31 – TISZTKÉPZÉS, DRÁGAKŐ, ÚJ FELSZERELÉS AZ ÖSVÉNYEKEN
----------------------------------------------------------
- A parancsnoki sátorból kikerült az „Iratok: védelem” fül. A védelem a tábor Palánk sorából, a riadójelzésből és az Építőudvarból nyílik.
- Megszűnt a Fürdőház és a Fűrésztelep. A rájuk költött farönk, CSP és pénz visszajárt.
- Felderíteni csak a helyőrségtől összefüggően felderített terület szélén lehet. A hírből ismert, távoli helyek körül nincs kérdőjel.
- Tiszt csak kiképzett alakulatvezetőből lehet, miután a beosztást kitanulta. Kinevezéskor leteszi az alakulata vezetését.
- Gyakorlótér, Kiképzés fül: alakulatvezetők, tisztek, orvosok, lovászok és tudósok egy helyen. A lakat az egyes részeken van. A Kutatósátorban csak tudósnak kiképzett katona szolgálhat.
- A kutatás pénzbe kerül, a haladóbbak ametisztbe is. Ametiszt bányászatból és a hegyek veszélyes ösvényén szerezhető.
- Fegyvert, vértet és más felszerelést nem lehet venni vagy eladni. Új fajta tárgy csak az ösvények végén kerül elő, 5% eséllyel, és eggyel erősebb a csoport legjobbjánál. A kovács olyat készít, amilyen már van.
- Tervlap csak olyan tárgy színéhez kerül elő, amelyből van nálatok. A kész tárgyrajzokból egy-egy darab a raktárba került.

0.32 – A BETÖRŐK TÁBORA, TISZTI FELADATOK, HÍRES FEGYVEREK, NAPI ÖSSZEFOGLALÓ
-------------------------------------------------------------------------------
- Betörők nyomában: a visszavert törzs maradéka tábort ver a közelben. Öt napig megtámadható a térképről, és indulás előtt látszik az esély. Ha szétveritek, zsákmány jár, és a következő betörés 3 nappal később jön. Ha békén hagyjátok, hamarabb.
- Napi összefoglaló: belépéskor egy lapon látszik, mi történt, ki ért haza, hogyan változott a pénz és az ellátmány, és mi a három legfontosabb teendő.
- Tiszti feladatok: a kinevezett signifer, optio, medicus és quaestor saját feladatra indulhat, óvatosan vagy merészen. Amíg oda van, a beosztása előnye szünetel.
- Híres fegyverek: aki hat csatát nyer ugyanazzal a fegyverfajtával, annak a fegyvere nevet és +5% támadást kap. Leszereléskor más katona örökölheti, aki ugyanilyet hord.
- Évszakok az ösvényeken: télen több a farkas és kevesebb a lelet, tavasszal több a vaddisznó, nyáron nyugodtabbak az utak, ősszel gazdagabb a zsákmány.
- A küldetéstábla 8 helye hetente megújul: a teljesített és az egy hete el nem fogadott küldetések helyére mások jönnek. Amit elfogadtál, megmarad.
- Sokkal több tartalom: 20 törzs 8 hadrenddel és 16 harcosfajtával, 24 küldetésfajta, 12 történet, 15 sürgős hír, 9 szomszéd-kérés, 27 menyasszony, 30 lakoma, 24 római és 23 családi levél, 58 történelmi, 86 ünnepi és 95 hétköznapi hír, 90 szóbeszéd, 30 tanács. A gyakoriságok nem változtak.

0.33 – BARBÁR NÉPEK KÉPPEL
--------------------------
- A betörőknek arcuk van: 17 megrajzolt harcos három népből, mindegyik saját erővel és leírással.
- Mindig a közeli nép tör be. Galliában a germánok, Britanniában a kelták, Afrikában a sivatagi törzsek. A helyőrségetek Galliában áll, ezért most csak germánok jönnek.
- A Védelem oldalon, a betörők táboránál és a csatajelentésben képpel látszik, kik jöttek, hányan, és kik estek el. A Hadjáratok oldalon a provinciáknál látszik, melyik nép él a környéken.
- 36 törzs 16 hadrenddel: 20 germán, 8 kelta, 8 afrikai. A betörések nehézsége átlagosan nem változott.
- Fejlesztői fül, Barbárok lap: minden harcos neve, életereje, támadása, kétféle védelme, gyorsasága, kritikusa és leírása átírható (csak a tulajdonosnak, minden játékosnál azonnal él). Egy nép nevére kattintva látszik, mekkora eséllyel győznétek a törzsei ellen, és próbabetörés is indítható.

0.34 – MÉLYEBB HARC, HEGYI SZÖRNYEK
-----------------------------------
- Az ösvényeken a csatát körönként ti irányítjátok. Öt lehetőség van: gyors támadás, erős támadás, védekező állás, ellentámadás és a harcmodor különleges képessége. Erős → védekező → gyors → ellentámadás → erős: a nyíl arra mutat, akit legyőz.
- A szakasz vezetője megmondja, mire készül az ellenség. Az okosabb vezető ritkábban téved. A csata rá is bízható, és az első kör után vissza lehet vonulni.
- Az ellenség ugyanígy választ, és saját képessége van. Ez a betörésekre és a táborokra is igaz, ott a ti oldalatokon mindig a vezető dönt.
- Erőnlét: az erősebb lépések fogyasztják, körönként visszajön belőle.
- Vágó, szúró és zúzó fegyverek, ötféle vért: nem mindegy, mivel mit ütötök. A fegyver és a vért súlya a kezdeményezésbe is beleszámít.
- Vérzés, méreg, kábulat, gyengeség és félelem mindkét oldalon.
- Harcmodorok: mindegyiknek van jó és rossz ellenfele, ezt a kártyája jelzi. A II. és III. fokozathoz több vezetői erő, jobb Gyakorlótér és azzal a harcmodorral nyert csaták kellenek. Amit a vezetők már tudnak, megmaradt.
- A hegyekben öt új ellenfél él: goblin, goblin tolvaj, goblin pajzsos, goblinkirály és bárdos ork. Minden felfedezett hegyen három út van. A lovasroham ott nem használható.
- Az erdő két hosszabb ösvényének az őrei erősebbek lettek, és egy összecsapás 6 körig tart.
- Fejlesztői fül, Barbárok és szörnyek: a hegyi szörnyek is átírhatók és kipróbálhatók.

0.35 – HADSEREG-TAPASZTALAT, CÉLOK, RENDELETEK, KÉMEK, ELLÁTÁS
---------------------------------------------------------------
- Hadsereg-tapasztalat: győzelmekből, visszavert betörésekből, táborok szétveréséből és hadjáratokból gyűlik. A korábbi csaták után induló összeg járt.
- Hadi tanítás (Gyakorlótér): négy ág az egész seregnek. A négy csúcsból egyszerre csak egy lehet.
- A Hadvezér ág alsó négy sora és tíz hadi kutatás hadsereg-tapasztalatba is kerül. Amit már megtanultál, megmaradt.
- Célok (Parancsnoki sátor): a helyőrség hosszú távú útja, egyszerre egy. Ingyen van, napról napra halad, az előnye végleges. Ha másikra váltasz, a haladás megmarad.
- Rendeletek (Parancsnoki sátor): tizenkét néhány napos vagy azonnali döntés CSP-ért, hírnévért, pénzért vagy hadsereg-tapasztalatért. Egyszerre kettő lehet érvényben.
- Beásás: aki itthon marad, öt napig egyre jobban védi a tábort. Aki elindul, elölről kezdi. A betörők egy kicsit többen jönnek, mint eddig.
- Kémek (Védelem oldal): a hírek négy törzsre szűkítik a kört, a kém megtudja, ki, mikor és hányan jönnek. Szabotázzsal negyedével kevesebben lesznek.
- Szakaszminta (Laktanya, a szakasz Részletek gombja): öt bevált arány külön bónuszt ad az ösvényeken és a rajtaütésnél.
- Szűk járat: a hegyben négy közelharcos és két lövész harcol elöl, a többi tartalék.
- Távoli ellátás: a helyőrségtől két hexánál messzebb hexánként 5%-kal gyengébb a támadás. Előretolt raktár, baráti helyőrség és málhás ló segít. A hadjáratokra nem vonatkozik.

0.36 – IDŐTEKERŐ ÉS FOKOZATOSAN NYÍLÓ LAKATOK
----------------------------------------------
- Időtekerő (Fejlesztői fül): +1 óra, +6 óra, +1 nap, +3 nap vagy +1 hét. Az idő ugyanúgy telik, mintha várnál. Csak a saját játékodra hat, és csak admin használhatja.
- A „Mikor nyíltak ki a lakatok?” lista megmutatja, melyik rész hányadik napon nyílt ki.
- Tíz helyett tizenhét lakat van, és nagyjából három hétre oszlanak el. Új lakatot kapott: Hadi tanítás, Szakaszminta, Hírszerzés, Rendeletek, A helyőrség céljai, Előretolt raktár, A hegy mélye (hegyi ösvények).
- A lakatokat az összes megszerzett parancsnoki XP nyitja, nem a szint. Mindegyiken látszik, mennyi van meg és mennyi kell még.
- A Helyőrség oldalon a „Következő újdonság” kártya mutatja a legközelebbi lakatot.
- Alakulatvezetőhöz elég egy 2. szintű katona és a 3. szintű Gyakorlótér.
- A korábban elkezdett játékokban minden nyitva marad, ami eddig nyitva volt.

0.37 – Egyszerűbb harc, gyengébb vadak
- Az ösvényeken a harc újra egy gombnyomás: kiválasztod a harcmodort, megnyomod a Támadás gombot, és rögtön jön a csatajelentés.
  Kikerült a körönkénti választás és az erőnlét.
- A harcmodorok és az ellenfelek saját képességei megmaradtak, de maguktól lépnek működésbe. A jelentésben ★ jelzi őket.
- Az erdei állatok életereje és támadása 25%-kal kisebb. A hegyi szörnyek és a barbárok nagyjából ugyanolyan erősek, mint eddig.

0.37.1 – Több tapasztalat az erdőben
- A katonák 15%-kal több tapasztalatot kapnak az erdei utakon: a csatákban és az út végén is. A hegyi utaké nem változott.
- Az ösvény kártyája az átlagot mutatja (például +3,45 XP fejenként). Egész pont jár: ilyenkor hol 3, hol 4.

0.38 – Miért változott a pénz, célok a Tisztikarban, kattintható kapu
- A „Mi történt, amíg távol voltál?” ablak okonként felsorolja, mire ment el és miből jött a pénz, és miért változott az ellátmány.
  Ami nincs feljegyezve, az Egyéb sorban áll.
- A helyőrség céljai a Parancsnoki sátorból a Tisztikar oldalra kerültek, külön fülre. Célt akkor választhattok, amikor mind a négy
  beosztásnak van tisztje. Az elért és a már futó célok megmaradnak.
- A tábor képén a kapura kattintva nyílik meg a Védelem. Ha betörés közeleg, a kapun piros jel figyelmeztet.

0.38.1 – Próbatornyok a fejlesztői fülön
- Az egyik gomb 50%-kal növeli a tábor tornyait (kétszer nyomható, a végén kétszeres a méretük).
- A másik gomb új tornyokat épít: először kettőt-kettőt az északi és a déli falra, aztán kettőt a kapu mellé, végül kettőt a kapuval szemben.
- Az „Eredeti tornyok” gomb mindent visszaállít. Csak a saját tábor képe változik, a harcra nincs hatással.

0.39 – Egyesével épülő őrtornyok, árok és vizes árok a tábor körül
- A tábor képe köré rét került, a helyőrség nagyjából 10%-kal kisebb. Az árok három lépésben épül: sekély árok, mély árok, végül vizes árok
  fahíddal. Mindegyik látszik a képen.
- Az őrtornyok egyesével épülnek a négy saroktorony közé, legfeljebb nyolc. Egy torony 4 farönk, 1 kötél és 4 CSP, és 4%-kal növeli a lövészek
  támadását. Négynél többhöz az Állványzat kutatás kell. A régi mentésekben minden toronyszint két tornyot ér, a hatás nem változott.
- A palánk, az őrtornyok, az árok és a szöges fák építése az Építőudvarból a Védelem oldalra került. A tábor kapuja nyitja meg.
- A fejlesztői fülről kikerültek a próbatornyok.

0.39.1 – Szöges fák a tábor képén
- A megépített szöges fák az árok és a palánk között látszanak, a kapu előtt szabadon hagyják az utat. Mindhárom szintjük sűrűbb az előzőnél.

0.40 – Íjak, gyűrűk, nyílvetők és tárolók
- Hét íj került a tárgyak közé, az Egyszerű íjtól a Sárkányíjig. Csak a sagittarius viselheti, a fő értékük az ügyesség, és a teherbe nem számítanak
  bele. A Kovácsműhelyben ugyanúgy színezhetők és erősíthetők, mint a fegyverek. Egyszerű íjat a kovács minta nélkül is készít.
- Hat új gyűrű a parancsnoknak. Az ösvények végén, ritka leletként kerülnek elő, mindig a legjobbatoknál eggyel erősebb. Kovácsolni nem lehet őket.
- Az íjak és a gyűrűk a Fejlesztői fülön is ott vannak: írhatók az értékeik, a leírásuk és az „A kódba” mező.
- Új védmű a Védelem oldalon: a Nyílvető. Az első négy a saroktornyokba kerül, utána minden új őrtoronyba még egy, legfeljebb tizenkettő.
  Ára 3 farönk, 2 kötél, 2 vasérc és 6 CSP. Ha a palánkon védekeztek, mindegyik 2% életerőt vesz el a támadóktól. A tábor képén is látszanak.
- A Raktárban négy tároló fejleszthető külön-külön, 10. szintig: Fegyverállvány (+2 hely szintenként), Íjtartó (+2), Páncélállvány (+3) és
  Tárolópolc (+4). Együtt 110 hely, a raktár fejlesztése nélkül.
- A szekér és a katapult új képet kapott.

0.41 – Nagyobb tábor, új híd, ametiszt és rubin
- A tábor képe nagyjából 5%-kal nagyobb, az épületek feliratai pedig kisebbek, és a képpel együtt méreteződnek.
- A nyílvetők már nem látszanak a tornyokon. A Helyzetjelentés új „Tornyok” sora és a Védelem oldal írja ki, hány toronyban van bent nyílvető.
- A vizes ároknál új pallóhíd vezet a kapuhoz.
- Új nyersanyag a rubin, az ametiszt pedig új képet kapott. Az ametiszt a 3. szintű kutatásoktól kell, a rubin a 4. szintűektől:
  Vízvezeték, Fogazás, Pikkelypáncél és Tábori rend 1-1, A gall háború jegyzetei 2 darab.
- Mindkét drágakő hegyi bányászatból jön (a rubin feleakkora eséllyel), vagy egy barlang legveszélyesebb útjának végén várja a szakaszt.

0.41.1 – Támadásnapló
- A Védelem oldal tetején új gomb nyílik: „Eddigi támadások”. Hónapok szerint, a legfrissebbel kezdve sorolja fel az összes betörést: dátum, törzs,
  létszám, eredmény, zsákmány vagy veszteség, sebesültek. A korábbi „Eddigi védelem” kártya megszűnt.
- A negyven legutóbbi csata teljes jelentése is megnyitható innen. A régebbiekből az összefoglaló marad meg.
