<?php
declare(strict_types=1);

// ================================================================
// FELDERÍTŐÚT: MI TÖRTÉNIK EGY ÁLLOMÁSON
// Ha nem jön állat, a szakasz átél valamit: talál valamit, elejtett levélre
// vagy frissen ásott földre bukkan, vagy csak halad tovább.
// ================================================================

/** letter: elejtett levél esélye állomásonként (%). dig: frissen ásott föld esélye (%). dig_find: van-e benne valami (%). dig_csp: az ásás ára. letter_found: a levelek ennyi %-a felfedezés. */
const GAME_JOURNEY_EVENTS = ['letter' => 10, 'dig' => 10, 'dig_find' => 60, 'dig_csp' => 1, 'letter_found' => 30];

/** Csendes állomások. A {név} helyére egy úton lévő katona neve kerül. */
const GAME_QUIET = [
    'forest' => [
        ['Pihenő a tisztáson', '{név} kenyeret tör, és körbeadja. Senki sem siet, a madarak is énekelnek.'],
        ['Rossz ösvény', 'Az ösvény egy tüskés bozótban ér véget. {név} esküszik rá, hogy tegnap még nem volt itt.'],
        ['Szarvas a ködben', 'Egy szarvas áll az út közepén. Hosszan néztek egymásra, aztán eltűnik a fák között.'],
        ['Vihar tépte fák', 'Kidőlt törzseken másztok át. {név} közben elszakítja a tunikáját, és egész úton ezen bosszankodik.'],
        ['Régi határkő', 'Mohos kő áll a fa tövében, a felirata már olvashatatlan. {név} szerint legalább százéves.'],
        ['Énekszó', '{név} halkan énekelni kezd, és a szakasz fele vele énekel. A másik fele megkéri, hogy hagyja abba.'],
        ['Vaklárma', 'Zörög a bokor! Mindenki fegyvert ránt. Egy sün totyog elő, és sértődötten továbbáll.'],
        ['Szénégetők', 'Szénégetők füstölgő halmai mellett haladtok el. Barátságosan intenek, de a dolgukat nem hagyják félbe.'],
        ['Kerülő a mocsárnál', 'A talaj süppedni kezd, ezért nagy ívben kerültök. {név} saruja így is elmerül egyszer.'],
        ['Gomba a fa tövében', '{név} gombát szedne vacsorára. A többiek lebeszélik róla.'],
        ['Druida jelek', 'Az egyik tölgy kérgébe ismeretlen jeleket véstek. Hozzá sem nyúltok, csendben továbbmentek.'],
        ['Hajnali köd', 'Olyan sűrű a köd, hogy egymás köpenyét fogva mentek. Mire felszáll, jó nagy utat tettetek meg.'],
        ['Az óriás tölgy', 'Négy ember sem éri át a törzsét. {név} belekarcolná a nevét, de a szakaszvezető ránéz.'],
        ['Elhagyott kunyhó', 'Üres vadászkunyhóra bukkantok. A tűzhely hideg, a tető beszakadt, régen járt itt bárki.'],
    ],
    'mountain' => [
        ['Visszhang', '{név} elkiáltja magát, és a hegy hétszer felel rá. Az utolsót már nem ő mondta.'],
        ['Denevérek', 'Denevérek százai rebbennek fel a fáklya fényétől. Mindenki a földre lapul, amíg elmennek.'],
        ['Kialudt a fáklya', 'Huzat oltja el a fáklyát. {név} a sötétben is megtalálja a kovakövet, és újra világos lesz.'],
        ['Föld alatti tó', 'Tükörsima víz állja el az utat. A szélén, a sziklafalhoz simulva juttok át.'],
        ['Régi felirat', 'A falon elkopott betűk: egy bányász a feleségének üzent. {név} csendben kétszer is elolvassa.'],
        ['Kőomlás', 'Megremeg a mennyezet, és kövek zuhannak le. Senki sem sérült meg, de most már gyorsabban lépkedtek.'],
        ['Szűk járat', 'Oldalazva fértek csak át. {név} pajzsa beszorul, és hárman rángatják ki.'],
        ['Sziklapárkány', 'A járat a szabadba vezet. Lent felhők úsznak, és messze látszik a helyőrség füstje.'],
        ['Kristályfal', 'A fal ezernyi ponton csillog a fáklyafényben. Sajnos csak kvarc, de szép.'],
        ['Kecskék', 'Vadkecskék néznek le rátok egy lehetetlen párkányról. {név} szerint kinevetnek.'],
    ],
];

/** Mit történt, amikor találtak valamit. Kulcs: a tárgy. */
const GAME_FIND_TALES = [
    'log' => ['Kidőlt törzsek', 'A vihar jó egyenes fákat döntött ki. A java elfér a málhán.'],
    'brushwood' => ['Száraz rőzse', 'Egy sziklakiugrás alatt száraz ágak gyűltek össze. {név} kötegbe köti őket.'],
    'gold' => ['Elhagyott erszény', '{név} belerúg valamibe az avarban: egy kopott bőrerszénybe.'],
    'rope' => ['Egy ép kötél', 'Valaki itt felejtett egy ép kötelet. Jó lesz még valamire.'],
    'iron_ore' => ['Vasérc a falban', 'Vöröses ér húzódik a kőben. {név} csákánnyal feszít le belőle.'],
];

/** Mit rejthet a frissen ásott föld: esély súly, tárgy, legkevesebb, legtöbb, szöveg. */
const GAME_DIG_FINDS = [
    [30, 'gold', 12, 28, 'Egy agyagfazék kerül elő, benne pénzérmék. Valaki sietve rejtette el.'],
    [20, 'rope', 1, 2, 'Olajos vászonba csavart kötelek. Csempészek rejtekhelye lehetett.'],
    [20, 'supplies', 1, 2, 'Lepecsételt láda, benne gabona és szárított hús. Még jó mind.'],
    [15, 'coal', 1, 3, 'Egy régi szénégető gödör. Az alján még jó néhány darab faszén maradt.'],
    [15, 'backpack', 1, 1, 'Egy jó állapotú hátizsák, benne csak egy fél pár harisnya.'],
];
const GAME_DIG_EMPTY = [
    'Mélyre ástok, de csak egy csontot találtok. Egy kutya kincse volt.',
    'Két öl mélyen sincs semmi. {név} leül a gödör szélére, és hosszan hallgat.',
    'Egy üres láda. Valaki megelőzött benneteket.',
    'Csak kövek és gyökerek. Legalább a gödör szép lett.',
];

function game_journey_name(PDO $pdo): string
{
    $names = $pdo->query("SELECT s.name FROM soldiers s JOIN soldier_missions m ON m.soldier_id=s.id WHERE m.mission_type='forest_journey' ORDER BY RANDOM() LIMIT 1")->fetchColumn();
    return $names === false ? 'Az egyik katona' : (string) $names;
}

/** Az utolsó állomás eseménye: kind, title, text, gain, dig, seen. */
function game_journey_event(PDO $pdo): ?array
{
    $v = $pdo->query("SELECT v FROM game_state WHERE k='journey_event'")->fetchColumn();
    return $v ? json_decode((string) $v, true) : null;
}

function game_journey_note(PDO $pdo, string $kind, string $title, string $text, string $gain = '', array $more = []): array
{
    $e = ['kind' => $kind, 'title' => $title, 'text' => str_replace('{név}', game_journey_name($pdo), $text), 'gain' => $gain] + $more + ['seen' => game_journey_event($pdo)['seen'] ?? []];
    game_set_state($pdo, 'journey_event', json_encode($e, JSON_UNESCAPED_UNICODE));
    return $e;
}

function game_journey_clear(PDO $pdo): void
{
    game_set_state($pdo, 'journey_event', '');
}

/** Egy tárgy vagy pénz hazavitele. @return string a nyereség szövege */
function game_journey_gain(PDO $pdo, string $slug, int $qty): string
{
    if ($slug === 'gold') { game_add_gold($pdo, $qty, 'Leletek az ösvényen'); return '+' . game_money($qty); }
    $q = $pdo->prepare('SELECT name FROM items WHERE slug=?');
    $q->execute([$slug]);
    $name = mb_strtolower((string) $q->fetchColumn());
    $got = game_store_item($pdo, $slug, $qty);
    return $got ? '+' . $got . ' ' . $name : 'A raktár tele van, a lelet (' . $name . ') ott maradt.';
}

/** Állat nélküli állomás. */
function game_journey_moment(PDO $pdo, bool $mountain): array
{
    $roll = random_int(1, 100);
    if ($roll <= GAME_JOURNEY_EVENTS['letter']) return game_journey_letter($pdo);
    if ($roll <= GAME_JOURNEY_EVENTS['letter'] + GAME_JOURNEY_EVENTS['dig']) return game_journey_note($pdo, 'dig', 'Frissen ásott föld', $mountain
        ? 'A járat oldalában valaki nemrég laza törmelékkel temetett be egy üreget. Kiássátok?'
        : 'Az ösvény mellett frissen forgatták fel a földet, és ágakkal takarták le. Kiássátok?', '', ['dig' => true]);
    if (random_int(1, 100) <= game_find_chance((int) $pdo->query('SELECT COUNT(*) FROM journey_horses')->fetchColumn()) + game_relic_effects($pdo)['find'] + game_bonus($pdo, 'find')) {
        $r = random_int(1, 100);
        [$slug, $qty] = $mountain
            ? ($r <= 55 ? ['iron_ore', random_int(1, 2)] : ($r <= 90 ? ['gold', random_int(4, 12)] : ['rope', 1]))
            : ($r <= 40 ? ['log', random_int(1, 2)] : ($r <= 75 ? ['brushwood', random_int(1, 3)] : ($r <= 90 ? ['gold', random_int(2, 6)] : ['rope', 1])));
        if ($slug !== 'gold') $qty += game_backpack_extra($pdo, game_mission_soldiers($pdo, 'forest_journey', '1'));
        [$title, $text] = GAME_FIND_TALES[$slug];
        return game_journey_note($pdo, 'find', $title, $mountain ? str_replace('az avarban', 'a kövek közt', $text) : $text, game_journey_gain($pdo, $slug, $qty));
    }
    // Egy úton belül ugyanaz a történet nem ismétlődik.
    $pool = GAME_QUIET[$mountain ? 'mountain' : 'forest'];
    $seen = game_journey_event($pdo)['seen'] ?? [];
    $free = array_values(array_diff(array_keys($pool), $seen)) ?: array_keys($pool);
    $i = $free[array_rand($free)];
    return game_journey_note($pdo, 'quiet', $pool[$i][0], $pool[$i][1], '', ['seen' => [...$seen, $i]]);
}

/** Egy futár elejtett levele: hír, néha felfedezés. A Diplomácia Hírek fülén is megmarad. */
function game_journey_letter(PDO $pdo): array
{
    $n = null;
    if (random_int(1, 100) <= GAME_JOURNEY_EVENTS['letter_found']) {
        $home = $pdo->query('SELECT q,r,place_name FROM map_hexes WHERE is_home=1')->fetch(PDO::FETCH_ASSOC);
        $kinds = ['garrison', 'mountain', 'harbour'];
        shuffle($kinds);
        foreach ($kinds as $kind) if ($found = game_rumor_discovery($pdo, $kind, (int) $home['q'], (int) $home['r'], (string) $home['place_name'])) {
            $n = ['kind' => 'found', 'title' => $found['title'], 'text' => $found['message'], 'q' => $found['q'], 'r' => $found['r']];
            game_log_event($pdo, game_simulated_time($pdo), 'map', 'Elejtett levélből: ' . $found['message']);
            break;
        }
    }
    $day = game_state_int($pdo, 'day_counter');
    $n ??= game_plan_news($pdo, GAME_PLAN_SOURCES['letter'], 'egy futár elejtett levele') ?? game_fresh_news($pdo, $day);
    $pdo->prepare('INSERT INTO news_heard(day,kind,title,text,q,r,source) VALUES(?,?,?,?,?,?,?)')->execute([$day, $n['kind'], $n['title'], $n['text'], $n['q'] ?? null, $n['r'] ?? null, 'Egy futár elejtett levele']);
    return game_journey_note($pdo, 'letter', 'Egy futár elejtett levele', '{név} összehajtott viasztáblát talál az út szélén. Egy futár ejthette el. Ez áll benne:', '', ['news' => ['title' => $n['title'], 'text' => $n['text'], 'q' => $n['q'] ?? null, 'r' => $n['r'] ?? null]]);
}

/** A frissen ásott föld kiásása. */
function game_journey_dig(PDO $pdo): array
{
    if (!(game_journey_event($pdo)['dig'] ?? false)) throw new RuntimeException('Itt nincs mit kiásni.');
    game_spend($pdo, 'csp', GAME_JOURNEY_EVENTS['dig_csp'], 'Nincs elég CSP az ásáshoz.');
    if (random_int(1, 100) > GAME_JOURNEY_EVENTS['dig_find']) return game_journey_note($pdo, 'quiet', 'Hiába ástatok', GAME_DIG_EMPTY[array_rand(GAME_DIG_EMPTY)]);
    $roll = random_int(1, array_sum(array_column(GAME_DIG_FINDS, 0)));
    foreach (GAME_DIG_FINDS as [$weight, $slug, $min, $max, $text]) if (($roll -= $weight) <= 0) break;
    return game_journey_note($pdo, 'find', 'Megérte ásni!', $text, game_journey_gain($pdo, $slug, random_int($min, $max)));
}
