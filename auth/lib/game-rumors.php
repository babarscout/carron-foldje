<?php
declare(strict_types=1);

// ================================================================
// SZÓBESZÉD, TANÁCSOK ÉS FELFEDEZÉSEK
// Ezekből mesél a vándorkereskedő (game-trade.php).
// ================================================================
/** Két kikötő között legalább ennyi hexa a távolság. */
const GAME_HARBOUR_SPACING = 8;
/** Egy hegyvonulatból egyszerre legfeljebb ennyi hexa tárul fel. */
const GAME_RANGE_SIZE = 6;

const GAME_RUMOR_CHATTER = [
    'A szakács szerint a tegnapi babfőzelék volt az évszázad legjobbja. Rajta kívül ezt senki sem állítja.',
    'Egy őr megesküszik rá, hogy éjjel beszélt hozzá a hold. Azóta csak nappal vállal szolgálatot.',
    'A parancsnok kecskéje megint a kapu tetején áll. Senki sem tudja, hogyan jut fel oda.',
    'Három napja vitatkoznak azon, hogy a kerék vagy a kenyér volt-e előbb. Kenyérpárti a többség.',
    'Az egyik újonc fordítva vette fel a sisakját, és fél napig vakon masírozott a palánk mellett.',
    'Állítólag holnap esni fog. Tegnap is ezt mondták, és tegnapelőtt is.',
    'A fürdőben elfogyott a meleg víz, a hangulat pedig vele együtt hűlt ki.',
    'Egy vándorkereskedő varázskavicsot árult. A fél őrség vett belőle, a másik fele most kavicsot gyűjt.',
    'Az öreg Quintus negyvenedszer is elmesélte, hogyan győzött le egy medvét. A medve minden alkalommal nagyobb.',
    'Valaki ellopta a kürtös kürtjét. Azóta mindenki kipihentebb.',
    'A helyi bort dicsérik, bár a legtöbben sarut tisztítanak vele.',
    'A kovács szerelmes. Két hete csak szív alakú patkó készül.',
    'Két testvér összeveszett egy tyúkon. A tyúk azóta a parancsnoknál lakik.',
    'A felcser szerint a hagyma mindenre jó. A betegei szerint semmire.',
    'Újrafestették a kapu feletti táblát, és egy betűt kihagytak. Most mindenki azon nevet.',
    'Egy varjú minden reggel ugyanarra az őrre károg. Fogadásokat kötnek rá, miért.',
    'Megdöntötték a helyi rekordot: valaki egy ültő helyében tizenegy főtt tojást evett meg.',
    'A folyóparton hatalmas halat láttak. Mire odaértek a hálóval, már csak közepes volt.',
    'Kockáztak, és az őrparancsnok elvesztette a köpenyét. Azt mondja, amúgy is melege volt.',
    'Az idei káposzta nagyobb a szokásosnál. Erről hosszan és részletesen tudnak beszélni.',
    'Egy asszony a piacon mindenkinek hosszú életet jósol. Két rézért még hosszabbat.',
    'A latrina mögött új ösvényt tapostak ki. Sehova sem vezet, de büszkék rá.',
    'Senki sem tudja, miért van a raktárban nyolcvanhét fél pár saru.',
    'Az egyik ló csak akkor indul el, ha énekelnek neki. A lovas hangja szörnyű.',
    'A palánk keleti oldalán gólya fészkelt. Azóta arra tilos hangosan parancsolni.',
    'Éjjel fényeket láttak a domb felett. Reggel kiderült, hogy a pék korán kelt.',
    'A tolmács szerint a szomszéd falu nevének jelentése: „szomszéd falu”.',
    'Valaki verset karcolt az őrtorony falába. Rímel, de másban nem erős.',
    'Új szabály van: tilos disznót vinni az őrségbe. Nem árulták el, mi történt.',
    'Az írnok betűit csak az írnok tudja elolvasni. Néha ő sem.',
    'A szakács új levest talált ki. A receptet kérték tőle, de csak azért, hogy elégessék.',
    'Az egyik őrnek olyan hangos a horkolása, hogy az ellenség felderítői másfelé mennek.',
    'Kiderült, hogy a vaksötétben kiáltott jelszó három hete „jelszó”.',
    'A számvevő talált egy hiányzó érmét. Azóta két napja keresi, honnan hiányzott.',
    'Egy szamár átvette az irányítást a málhásmenet élén. Hamarabb odaértek, mint szoktak.',
    'A legfiatalabb újonc megkérdezte, merre van a front. Mindenki másfelé mutatott.',
    'A pék kenyere olyan kemény, hogy a tetőfedők is rendeltek belőle.',
    'Valaki kitömött egy vaddisznót, és az őrhelyre állította. Két napig ő volt a legéberebb.',
    'Azt mesélik, hogy a parancsnok mindent hall. Ő azt mondja, erről nem hallott.',
    'A borbély félbehagyta a munkát, mert ebédidő volt. A centuriónak azóta fél szakálla van.',
    'A kút vize ma édesebb volt a szokásosnál. Az íze alapján valaki beleejtett egy fügekosarat.',
    'Két őr három órán át üldözött egy tolvajt a ködben. Végül kiderült, hogy egymást kergették.',
    'A lovász szerint a szürke kanca érti az emberi beszédet. Csak nem érdekli.',
    'A tábori kakas eddig hajnalban kukorékolt. Amióta új gazdája van, ebéd után is.',
    'Egy veterán a fogát eladta egy vándornak, aki mágikus erőt tulajdonít neki. Van még tizenkettő.',
    'A hátizsákok közt egérfészket találtak. Az egerek rendezettebben élnek, mint a gazdája.',
    'Azt beszélik, hogy a szomszéd város szobrának elfordult a feje. Valójában fordítva tették fel.',
    'Egy énekmondó megígérte, hogy verset ír az őrségről. Fizettek neki, hogy ne tegye.',
    'A mosónők fogadtak, melyik szakasz köpenye a legrosszabb. Az eredményt nem hirdették ki, tekintettel az áldozatokra.',
    'Az egyik katona levelet kapott az anyjától: öltözzön melegen. Azóta mindenki ezt kiabálja utána.',
    'Két falu kerítést húzott egymás közé. Most mindkettő azt állítja, hogy ő van kívül.',
    'A piacon valaki láthatatlan köpenyt árult. Három ember vett, és egyik sem találja.',
    'Az esőcsináló pap három napig táncolt. A negyediken kisütött a nap, és a pénzt nem adta vissza.',
    'Egy vén halász megesküdött, hogy a harcsa elvitte a csizmáját. Másnap a harcsa visszahozta az egyiket.',
    'Az új kapuőr annyira szabálykövető, hogy saját magától is megkérdezi a jelszót.',
    'Az írnok feljegyezte, hogy ma nem történt semmi. Két tekercs lett belőle.',
    'Eltűnt a tábor macskája. Reggelre négy kölyökkel tért vissza, és létszámemelést kér.',
    'A kovács inasa megpatkolta a bika egyik lábát. A bika azóta büszkén jár, az inas nem jár.',
    'A folyó túlpartján valaki minden este fuvolázik. Az őrség szavazott: tanuljon meg még egy dalt.',
    'Egy földmérő három napig mért egy mezőt. Este derült ki, hogy a kötél nyúlik.',
    'A hordár vállalta, hogy egy fordulóval mindent bevisz. Azóta három ember keresi, mi hova gurult.',
    'Az egyik optio azt álmodta, hogy eltévedt. Reggel tényleg nem találták.',
    'A szobrász ingyen elkészítette a parancsnok mellszobrát. A hasáért külön kért pénzt.',
    'Valaki a pajzsára festette a kedvese arcát. A kedves megnézte, és most újra egyedülálló.',
    'A lovas elesett, a ló hazament. A ló azt is meg tudta mutatni, hol.',
    'Az éjjeli őr kísértetet jelentett. A kísértet elnézést kért, és elvitte a lepedőt száradni.',
    'Egy zsoldos azt állítja, járt a világ végén. Szerinte ott is drága a sör.',
    'A legerősebb katona fél a libáktól. A libák ezt tudják.',
    'Vita tört ki, hogy a szalonna fűszer vagy étel. A bölcsek szerint fizetőeszköz.',
    'Megkerült a tavaly eltűnt létra. Végig a falnak volt támasztva.',
    'A tolmács három napig fordította a barbár törzsfő szavait. A lényeg: szép a kapu.',
    'Egy gyerek azt kérdezte az őrtől, miért áll ott. Az őr két napja nem tud aludni.',
    'A mézesbábos az összes centuriót megformázta tésztából. A legszigorúbb fogyott el először.',
    'A medvetáncoltató elköltözött, a medve maradt. Bérlőnek rendesebb.',
    'Valaki aranyat talált a pataknál. Kicsit megkaparta, és most van egy szép sárga kavicsa.',
    'A hírnök úgy sietett, hogy elfelejtette az üzenetet. Azért jött, hogy megkérdezze, emlékszünk-e rá.',
    'A zászlótartó köhögött egyet, és a század jobbra fordult. Azóta mindenki vigyáz rá, hogy meg ne fázzon.',
    'Egy varázsló megjósolta, hogy valaki hamarosan pénzt veszít. Aztán elkérte a díját.',
    'A raktáros háromszor számolta meg a hordókat, és négyféle eredményre jutott.',
    'A trágyadomb mellett rózsabokor nőtt. Szerelmes párok járnak oda, és gyorsan döntenek.',
    'Verseny volt, ki tud tovább egy lábon állni. A győztes egy gólya lett.',
    'Az új sisakforgóról kiderült, hogy a tyúkudvarból való. A tyúkok nem tettek feljelentést.',
    'Az egyik öreg azt meséli, személyesen ismerte Caesart. A dátumok nem stimmelnek, de jól meséli.',
    'A favágók egy fában kardot találtak. Azóta minden fát kétszer vágnak ki.',
    'A fazekas bögréi mind jobbra dőlnek. Azt mondja, a világ dől balra.',
    'Hajnalban tehenek sétáltak be a kapun, rendezett sorban. A kiképző könnyezett.',
    'A hajós esküszik, hogy a ködben sellőt látott. A révész szerint a felesége volt, és nem örül a hasonlatnak.',
    'Egy özvegyasszony három hete levest hoz az őrségnek. A leves javul, az őr gömbölyödik.',
    'A jós szerint ma szerencsés napunk lesz. Mindjárt az elején beleesett a gödörbe.',
    'Az orvos azt tanácsolta a katonának, hogy pihenjen. A centurio azóta keresi az orvost.',
];
const GAME_RUMOR_TIPS = [
    'Azt mesélik, nálunk a sagittarius mindig a gyalogosok mögött áll: az állatok többnyire az első sornak rontanak.',
    'Egy veterán szerint a hegyekben a vadkan a legszívósabb. Lassú, de vért nélkül ne állj elé.',
    'A málhamester azt tanácsolja, hogy hadjárat előtt mindig számold meg a köteleket és a hátizsákokat.',
    'Egy orvos meséli, hogy nála két segéddel feleannyira sem unalmas a kórház, és a betegek is hamarabb kelnek fel.',
    'A lovászok szerint a fáradt ló lassan szedi össze magát: naponta nagyjából tizedével javul az állapota.',
    'Egy öreg centurio szerint a zsoldot és az élelmet egyszerre kell kiadni. Fél étel, fél kedv.',
    'Azt mondják, a jó vezető esze többet ér a karjánál: attól támad jobban az egész szakasz.',
    'A favágók szerint nagyobb szakasszal érdemes erdőre menni, mert több rönköt bírnak hazahozni.',
    'A Moesiából hazatérők azt mesélik, szekér nélkül arra el se induljon senki.',
    'Egy kereskedő elárulta, hogy a kereket olcsóbb otthon megfaragni, mint tőle megvenni.',
    'Egy sokat próbált felderítő szerint ősszel érdemes a legtöbbet az ösvényeket járni: ilyenkor a leggazdagabb a zsákmány.',
    'A vadászok azt mondják, télen az ösvényeken többnyire farkas jön szembe, és több is, mint máskor.',
    'Nyáron az ösvények nyugodtabbak, és gyakrabban akad rajtuk elhagyott ellátmány.',
    'Egy határőr mesélte: a visszavert barbárok a közelben vernek tábort. Aki rájuk tör, sokáig nem látja őket viszont.',
    'Azt hallani, hogy a békén hagyott barbár tábor hamarabb hozza a következő támadást.',
    'Egy vén katona azt mondja, a kard hat megnyert csata után érdemel nevet. Onnantól jobban is vág.',
    'A gazdák szerint nyáron és ősszel kétszer annyi terem a földeken. Télen viszont kétszer annyi idő a munka.',
    'Télen másfélszer annyi ellátmány fogy, és a tüzekhez rőzse is kell. Aki ősszel nem gyűjt, tavaszig bánja.',
    'A felcser figyelmeztet: akinek nem jut ágy a kórházban, az kétszer annyi ideig fekszik.',
    'Két jó barát egymás mellett erősebben harcol. Érdemes egy szakaszba tenni őket.',
    'Aki kikerüli az ösvény őreit, a pénznek csak a felét kapja, különleges leletet pedig egyáltalán nem.',
    'Ha egy pajzsosokból álló horda közeleg, a kardosokra építs. A nyilak nagy része a pajzsokban marad.',
    'Kirohanáskor sem a palánk, sem az árok nem véd. A zsákmány viszont másfélszer annyi.',
    'Egy építész szerint az őrtorony csak a lövészeknek segít. Lövész nélkül csak szép kilátás.',
    'Egy kereskedő mondta: kereskedelmi szerződéssel olcsóbban ad, mint nélküle.',
    'A sürgős hírre a nem is válasz: aki hallgat, arra jobban haragszanak.',
    'A számvevő azt tanácsolja, zsoldnap előtt mindig nézd meg a kasszát és a ládákat is.',
    'A tisztek saját feladatra is elindulhatnak. Az óvatos út biztosabb, a merész többet hoz.',
    'Ötvenöt éves korában a katona leszerel. Aki előre gondolkodik, időben képez a helyére újat.',
    'A római küldetéstábla hetente frissül. Amit nem fogadsz el, azt más parancsnok kapja meg.',
];

/** Melyik irányban van a hexa a másikhoz képest, a valódi égtájak szerint? */
function game_compass(int $q1, int $r1, int $q2, int $r2): string
{
    [$x1, $y1] = game_gallia_hex($q1, $r1);
    [$x2, $y2] = game_gallia_hex($q2, $r2);
    $a = deg2rad(GAME_GALLIA_YAW);
    $east = ($x2 - $x1) * cos($a) - ($y2 - $y1) * sin($a);
    $south = ($x2 - $x1) * sin($a) + ($y2 - $y1) * cos($a);
    $n = (int) round(atan2(-$south, $east) / (M_PI / 4));
    return ['keletre', 'északkeletre', 'északra', 'északnyugatra', 'nyugatra', 'délnyugatra', 'délre', 'délkeletre'][($n + 8) % 8];
}

/** A legközelebbi partmenti szárazföldi hexa, ahol még nincs ismert kikötő. */
function game_nearest_shore(PDO $pdo, int $q0, int $r0): ?array
{
    $q = $pdo->prepare("SELECT q,r FROM map_hexes WHERE terrain IN ('plains','forest') AND site='' AND is_home=0 AND NOT EXISTS(SELECT 1 FROM map_expeditions e WHERE e.q=map_hexes.q AND e.r=map_hexes.r AND e.status='outbound') ORDER BY MAX(ABS(q-?),ABS(r-?),ABS((q+r)-(?+?)))");
    $q->execute([$q0, $r0, $q0, $r0]);
    $harbours = $pdo->query("SELECT q,r FROM map_hexes WHERE site='harbour'")->fetchAll(PDO::FETCH_NUM);
    while ($h = $q->fetch(PDO::FETCH_NUM)) {
        foreach ($harbours as $x) if (game_hex_distance((int) $x[0], (int) $x[1], (int) $h[0], (int) $h[1]) < GAME_HARBOUR_SPACING) continue 2;
        foreach ([[1, 0], [-1, 0], [0, 1], [0, -1], [1, -1], [-1, 1]] as [$dq, $dr]) if (game_gallia_is_sea((int) $h[0] + $dq, (int) $h[1] + $dr)) {
            $q->closeCursor();
            return [(int) $h[0], (int) $h[1]];
        }
    }
    return null;
}

/**
 * Egy felfedezés a $from nevű hely felől: megjelenik a térképen. A környéke csak akkor deríthető fel, ha a területetek már odáig ér (game_home_ground).
 * @param string $kind garrison, mountain vagy harbour
 * @return ?array{title:string,message:string,q:int,r:int} null, ha ilyen hely már nincs
 */
function game_rumor_discovery(PDO $pdo, string $kind, int $q0, int $r0, string $from): ?array
{
    $distance = 'MAX(ABS(h.q-?),ABS(h.r-?),ABS((h.q+h.r)-(?+?)))';
    $first = static function (string $sql) use ($pdo, $q0, $r0): array|false {
        $q = $pdo->prepare($sql);
        $q->execute([$q0, $r0, $q0, $r0]);
        return $q->fetch(PDO::FETCH_ASSOC);
    };
    if ($kind === 'garrison') {
        $h = $first("SELECT h.q,h.r,g.name,g.modern_name,g.kind FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r WHERE h.discovered=0 AND g.kind<>'capital' AND NOT EXISTS(SELECT 1 FROM map_expeditions e WHERE e.q=h.q AND e.r=h.r AND e.status='outbound') ORDER BY $distance LIMIT 1");
        if (!$h) return null;
    } elseif ($kind === 'mountain') {
        $h = $first("SELECT h.q,h.r FROM map_hexes h WHERE h.terrain='mountain' AND h.discovered=0 AND NOT EXISTS(SELECT 1 FROM map_expeditions e WHERE e.q=h.q AND e.r=h.r AND e.status='outbound') ORDER BY $distance LIMIT 1");
        if (!$h) return null;
    } else {
        $shore = game_nearest_shore($pdo, $q0, $r0);
        if (!$shore) return null;
        $h = ['q' => $shore[0], 'r' => $shore[1]];
    }
    $q = (int) $h['q']; $r = (int) $h['r'];
    $far = game_hex_distance($q0, $r0, $q, $r);
    $where = ($far ? $far . ' hexányira ' . game_compass($q0, $r0, $q, $r) : 'helyben');
    $reveal = $pdo->prepare('UPDATE map_hexes SET discovered=1,site=? WHERE q=? AND r=?');
    $reveal->execute([['harbour' => 'harbour', 'mountain' => 'cave'][$kind] ?? '', $q, $r]);
    $size = 1;
    if ($kind === 'mountain') {
        // A hegyvonulat többi, összefüggő hexája is feltárul; az elsőn bejárat nyílik.
        $peak = $pdo->prepare("SELECT 1 FROM map_hexes h WHERE q=? AND r=? AND terrain='mountain' AND discovered=0 AND NOT EXISTS(SELECT 1 FROM map_expeditions e WHERE e.q=h.q AND e.r=h.r AND e.status='outbound')");
        for ($queue = [[$q, $r]]; $queue && $size < GAME_RANGE_SIZE;) {
            [$x, $y] = array_shift($queue);
            foreach ([[1, 0], [-1, 0], [0, 1], [0, -1], [1, -1], [-1, 1]] as [$dq, $dr]) {
                $peak->execute([$x + $dq, $y + $dr]);
                if ($size >= GAME_RANGE_SIZE || !$peak->fetchColumn()) continue;
                $reveal->execute(['', $x + $dq, $y + $dr]);
                $queue[] = [$x + $dq, $y + $dr];
                $size++;
            }
        }
    }
    $place = $from . ' felől nézve ' . $where . ' ';
    [$title, $message] = match ($kind) {
        'garrison' => [$h['kind'] === 'city' ? 'Új város!' : 'Új helyőrség!', $place . 'áll ' . $h['name'] . ($h['modern_name'] !== '' ? ' (ma ' . $h['modern_name'] . ')' : '') . ($h['kind'] === 'city' ? ', egy nagyobb város.' : ', egy római helyőrség.')],
        'mountain' => $size > 1 ? ['Új hegyvonulat!', $place . 'hegyvonulat húzódik (' . $size . ' hexa), és bejárat nyílik a hegy gyomrába.'] : ['Új hegy!', $place . 'magányos hegy áll, és bejárat nyílik a gyomrába.'],
        default => ['Új kikötő!', $place . ', a parton kikötő van.'],
    };
    return ['title' => $title, 'message' => str_replace(' ,', ',', $message) . ' Megjelöltük a térképen.', 'q' => $q, 'r' => $r];
}
