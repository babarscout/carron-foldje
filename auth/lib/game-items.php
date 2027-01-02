<?php
declare(strict_types=1);

// ================================================================
// TÁRGYAK: SORREND, ALAPÉRTÉKEK, ÉS A FEJLESZTŐI FÜLÖN BEÁLLÍTOTT ÉRTÉKEK
// Minden csoporton belül a sorrend a játékbeli bevezetés sorrendje: a következő tárgy mindig egy kicsit erősebb.
// A rövid kard és a tőr egyenértékű, onnan indul a fegyverek sora.
// A tulajdonos a Fejlesztői fülön felülírhatja az értékeket. Ezek a data/items.json fájlban vannak, és minden
// játékosnál azonnal érvényesek. Ugyanott van az „A kódba” mező szövege is: kérés a fejlesztőnek, a játékra nem hat.
// ================================================================

/** Egy tárgy tulajdonságai: név és tizedesek. A kritikus és a blokkolás százalék. */
const GAME_ITEM_STATS = ['strength' => 'erő', 'defense' => 'védelem', 'speed' => 'ügyesség', 'hp' => 'életerő', 'crit' => 'kritikus találat', 'block' => 'blokkolás'];
/** Ennél nagyobb eséllyel senki sem blokkol (%). */
const GAME_BLOCK_MAX = 60;
/**
 * group: melyik GAME_SMITH_GAIN sor vonatkozik rá; image: az alapdarab képe; tab: a neve; base: a GAME_ITEM_STATS alapértékei;
 * slots: a kép alapján hány tulajdonság fér rá; text: a leírása; gear: a színes képek neve, ha más, mint a tárgy azonosítója.
 */
const GAME_SMITH_BASES = [
    // Fegyverek
    'short_sword' => ['group' => 'weapon', 'image' => 'weapon_short_sword.png', 'tab' => 'Rövid kard', 'base' => [3, 1, 1, 0, 0, 0], 'slots' => 2, 'text' => 'A gyalogos mindennapi fegyvere, a gladius.'],
    'dagger' => ['group' => 'weapon', 'image' => 'weapon_dagger.png', 'tab' => 'Tőr', 'base' => [3, 0.5, 1, 0, 5, 0], 'slots' => 2, 'text' => 'Pugio. Könnyű és gyors, a lövészek is hordhatják.'],
    'club' => ['group' => 'weapon', 'image' => 'weapon_club.png', 'tab' => 'Bunkó', 'base' => [4, 0, 1, 0, 0, 0], 'slots' => 2, 'text' => 'Szegekkel kivert husáng. Nem szép, de aki kap vele, megjegyzi.'],
    'hatchet' => ['group' => 'weapon', 'image' => 'item_hatchet.webp', 'tab' => 'Favágó fejsze', 'base' => [4.4, 0, 0, 0, 0, 0], 'slots' => 1, 'text' => 'Az erdőben szerszám, a csatában fegyver.'],
    'machete' => ['group' => 'weapon', 'image' => 'weapon_machete.png', 'tab' => 'Hosszú kés', 'base' => [4.2, 0, 1, 0, 2, 0], 'slots' => 2, 'text' => 'Széles pengéjű kés, közelről veszélyes.'],
    'bush_knife' => ['group' => 'weapon', 'image' => 'item_bush_knife.webp', 'tab' => 'Bozótvágó', 'base' => [4.4, 0, 1, 0, 2, 0], 'slots' => 1, 'text' => 'Hosszú, egyenes penge. Az ösvényt is megnyitja, nem csak az utat az ellenségen át.'],
    'sickle' => ['group' => 'weapon', 'image' => 'weapon_sickle.png', 'tab' => 'Harci sarló', 'base' => [4.2, 0, 2, 0, 4, 0], 'slots' => 2, 'text' => 'Aratószerszámból kovácsolt, horgas fegyver.'],
    'blade_staff' => ['group' => 'weapon', 'image' => 'item_blade_staff.webp', 'tab' => 'Pengés bot', 'base' => [4, 0.5, 2, 0, 2, 1], 'slots' => 3, 'text' => 'Rézgyűrűs bot rövid pengével a végén: hárítani is lehet vele.'],
    'flanged_mace' => ['group' => 'weapon', 'image' => 'item_flanged_mace.webp', 'tab' => 'Tollas buzogány', 'base' => [5, 0.4, 0, 0, 0, 0], 'slots' => 2, 'text' => 'Acéltollai a vértet is behorpasztják.'],
    'scimitar' => ['group' => 'weapon', 'image' => 'weapon_scimitar.png', 'tab' => 'Görbe kard', 'base' => [5, 0, 2, 0, 4, 0], 'slots' => 3, 'text' => 'Keleti penge, hosszú, szisszenő vágásokhoz.'],
    'mace' => ['group' => 'weapon', 'image' => 'weapon_mace.png', 'tab' => 'Tüskés buzogány', 'base' => [5.6, 0.5, 0, 0, 0, 0], 'slots' => 2, 'text' => 'Tüskés vasgömb erős nyélen.'],
    'broad_sword' => ['group' => 'weapon', 'image' => 'item_broad_sword.webp', 'tab' => 'Széles kard', 'base' => [5.4, 0.5, 1, 0, 2, 0], 'slots' => 3, 'text' => 'Ívelt keresztvasú, nehéz kard gyakorlott kézbe.'],
    'rapier' => ['group' => 'weapon', 'image' => 'weapon_rapier.png', 'tab' => 'Szúrókard', 'base' => [5, 0, 4, 0, 8, 0], 'slots' => 4, 'text' => 'Díszes kosara a kezet védi, a hegye a vért réseit keresi.'],
    'battle_axe' => ['group' => 'weapon', 'image' => 'weapon_battle_axe.png', 'tab' => 'Csatabárd', 'base' => [6.7, 0, 0, 0, 1, 0], 'slots' => 3, 'text' => 'Vésett pengéjű bárd. Egy jó csapása eldönti a párviadalt.'],
    'augur_staff' => ['group' => 'weapon', 'image' => 'item_augur_staff.webp', 'tab' => 'Augurbot', 'base' => [5.5, 0.5, 3, 2, 3, 0], 'slots' => 4, 'text' => 'Egy madárjós botja kék gömbbel. A katonák szerint szerencsét hoz a viselőjének.'],
    'flail' => ['group' => 'weapon', 'image' => 'weapon_flail.png', 'tab' => 'Láncos buzogány', 'base' => [7, 0, 1, 0, 2, 0], 'slots' => 3, 'text' => 'A lánc végén a tüskés gömb a pajzs mögé is átcsap.'],
    'warhammer' => ['group' => 'weapon', 'image' => 'weapon_warhammer.png', 'tab' => 'Harci kalapács', 'base' => [7.5, 0.5, 0, 0, 0, 0], 'slots' => 3, 'text' => 'Az egyik oldala zúz, a másik átszúr.'],
    'war_mace' => ['group' => 'weapon', 'image' => 'item_war_mace.webp', 'tab' => 'Vezéri buzogány', 'base' => [8, 0.5, 0, 1, 0, 0], 'slots' => 4, 'text' => 'Aranyozott foglalatú, súlyos buzogány. Aki ezt hordja, annak a szavára figyelnek.'],
    // Íjak: csak a sagittarius viselheti, a fő értékük az ügyesség
    'simple_bow' => ['group' => 'bow', 'image' => 'item_simple_bow.webp', 'tab' => 'Egyszerű íj', 'base' => [0, 0, 2, 0, 0, 0], 'slots' => 1, 'text' => 'Egy hajlított ág és egy zsineg. Nyúlra elég, a tábor őrzésére épphogy.'],
    'hunting_bow' => ['group' => 'bow', 'image' => 'item_hunting_bow.webp', 'tab' => 'Vadászíj', 'base' => [0, 0, 2.8, 0, 1, 0], 'slots' => 2, 'text' => 'Simára csiszolt, visszahajló íj bőrrel tekert markolattal. Csendes és megbízható.'],
    'forest_bow' => ['group' => 'bow', 'image' => 'item_forest_bow.webp', 'tab' => 'Erdei íj', 'base' => [0, 0, 3.4, 2, 1, 0], 'slots' => 3, 'text' => 'Élő ágból nőtt íj, tavasszal kihajt. A régi gallok szerint nem faragni kell, hanem megkérni.'],
    'war_bow' => ['group' => 'bow', 'image' => 'item_war_bow.webp', 'tab' => 'Acélos harci íj', 'base' => [1, 0, 4.2, 0, 2, 0], 'slots' => 3, 'text' => 'Acéllal erősített keleti íj. Erős kar kell hozzá, de a pajzsot is átüti.'],
    'master_bow' => ['group' => 'bow', 'image' => 'item_master_bow.webp', 'tab' => 'Mesteríj', 'base' => [0, 0, 5.2, 0, 4, 0], 'slots' => 4, 'text' => 'Aranyveretes, hosszú íj kék kővel a markolat fölött. Egy mester egész telének munkája.'],
    'rune_bow' => ['group' => 'bow', 'image' => 'item_rune_bow.webp', 'tab' => 'Rúnás íj', 'base' => [0, 0, 6.2, 2, 5, 0], 'slots' => 5, 'text' => 'Sötét fém, vésett jelek. Az íjászok esküsznek rá, hogy a húr magától feszül.'],
    'dragon_bow' => ['group' => 'bow', 'image' => 'item_dragon_bow.webp', 'tab' => 'Sárkányíj', 'base' => [1, 0, 7.4, 3, 7, 0], 'slots' => 6, 'text' => 'Két aranyszárny, köztük egy izzó szem. Aki ezzel lő, azt az ellenség megjegyzi.'],
    // Vértek
    'tunic' => ['group' => 'armor', 'image' => 'item_tunic.webp', 'tab' => 'Vászontunika', 'base' => [0, 1, 1, 0, 0, 0], 'slots' => 1, 'text' => 'Festetlen vászon, kötéllel átkötve. Több a semminél.'],
    'jerkin' => ['group' => 'armor', 'image' => 'item_jerkin.webp', 'tab' => 'Bőrmellény', 'base' => [0, 1.5, 1, 0, 0, 0], 'slots' => 1, 'text' => 'Könnyű, fűzött bőrmellény, amelyben futni is lehet.'],
    'leather' => ['group' => 'armor', 'image' => 'item_leather.png', 'tab' => 'Bőr felszerelés', 'base' => [0, 2, 0, 0, 0, 0], 'slots' => 2, 'text' => 'Keményre főzött bőrvért, a helyőrség alapfelszerelése.'],
    'gambeson' => ['group' => 'armor', 'image' => 'item_gambeson.webp', 'tab' => 'Steppelt vért', 'base' => [0, 2.5, 0, 1, 0, 0], 'slots' => 2, 'text' => 'Vastagon tömött, steppelt vászon. Tompítja az ütést, és télen melegít.'],
    'chain_shirt' => ['group' => 'armor', 'image' => 'item_chain_shirt.webp', 'tab' => 'Láncing', 'base' => [0, 4, 0, 0, 0, 0], 'slots' => 2, 'text' => 'Lorica hamata: sok ezer összefűzött vaskarika.'],
    'chainmail' => ['group' => 'armor', 'image' => 'armor_chainmail.png', 'tab' => 'Köpenyes láncing', 'base' => [0, 5, 0, 0, 0, 0], 'slots' => 3, 'text' => 'Sűrűbb láncing, fölötte jelvényes köpeny.'],
    'breastplate' => ['group' => 'armor', 'image' => 'item_breastplate.webp', 'tab' => 'Mellvértes láncing', 'base' => [0, 5.6, 0, 1, 0, 0], 'slots' => 3, 'text' => 'A láncing fölött acéllemez védi a mellkast.'],
    'knight_armor' => ['group' => 'armor', 'image' => 'item_knight_armor.webp', 'tab' => 'Keresztes vért', 'base' => [0, 6.2, 0, 2, 0, 0], 'slots' => 4, 'text' => 'Láncing, lemezes alkarvédő és fehér keresztes köpeny.'],
    'plate' => ['group' => 'armor', 'image' => 'item_plate.webp', 'tab' => 'Lemezvért', 'base' => [0, 7.5, -1, 2, 0, 0], 'slots' => 3, 'text' => 'Tömör acél a vállaktól a combig. Nehéz, ezért kicsit lassít.'],
    'ornate_plate' => ['group' => 'armor', 'image' => 'item_ornate_plate.webp', 'tab' => 'Rubinos díszvért', 'base' => [0, 8, 0, 4, 0, 0], 'slots' => 5, 'text' => 'Fényezett lemezek rubinokkal: mestermunka, amelyben harcolni is lehet.'],
    'royal_plate' => ['group' => 'armor', 'image' => 'item_royal_plate.webp', 'tab' => 'Császári vért', 'base' => [1, 8.6, 0, 6, 0, 0], 'slots' => 6, 'text' => 'Aranyozott, tollas vállú vért. Ilyet eddig csak Rómában láttak.'],
    // Sapkák, sisakok
    'leather_cap' => ['group' => 'helmet', 'image' => 'item_leather_cap.webp', 'tab' => 'Bőrsapka', 'base' => [0, 0.4, 0.4, 0, 0, 0], 'slots' => 1, 'text' => 'Kopott bőrsapka. Az eső ellen biztosan jó.'],
    'coif' => ['group' => 'helmet', 'image' => 'item_coif.webp', 'tab' => 'Steppelt csuklya', 'base' => [0, 0.7, 0, 0, 0, 0], 'slots' => 1, 'text' => 'Tömött vászoncsuklya, a nyakat is védi.'],
    'helmet' => ['group' => 'helmet', 'image' => 'item_helmet_1.webp', 'gear' => 'iron_cap', 'tab' => 'Vassapka', 'base' => [0, 1, 0, 0, 0, 0], 'slots' => 1, 'text' => 'Egyszerű vassisak, minden katona örülne neki.'],
    'nasal_helmet' => ['group' => 'helmet', 'image' => 'item_nasal_helmet.webp', 'tab' => 'Orrvédős sisak', 'base' => [0, 1.5, 0, 0, 0, 0], 'slots' => 2, 'text' => 'Az orrot vaspálca, a nyakat láncszövet védi.'],
    'cheek_helmet' => ['group' => 'helmet', 'image' => 'item_cheek_helmet.webp', 'tab' => 'Arcvédős sisak', 'base' => [0, 2, 0, 0, 0, 0], 'slots' => 2, 'text' => 'Acélsisak széles arcvédő lemezekkel.'],
    'great_helmet' => ['group' => 'helmet', 'image' => 'item_great_helmet.webp', 'tab' => 'Zárt sisak', 'base' => [0, 2.6, 0, 0, 0, 0], 'slots' => 3, 'text' => 'Csak keskeny résen látni ki belőle, de az ütés is csak ott jut be.'],
    'carron_helmet' => ['group' => 'helmet', 'image' => 'item_carron_helmet.webp', 'tab' => 'Carron sisakja', 'base' => [0, 3, 0, 1, 0, 0], 'slots' => 4, 'text' => 'Homlokán a helyőrség jele, a fehér C.'],
    'plumed_helmet' => ['group' => 'helmet', 'image' => 'item_plumed_helmet.webp', 'tab' => 'Tollas díszsisak', 'base' => [0, 3.4, 0, 2, 0, 0], 'slots' => 5, 'text' => 'Vörös tolla a csata zajában is mutatja, hol a vezér.'],
    'crown_helmet' => ['group' => 'helmet', 'image' => 'item_crown_helmet.webp', 'tab' => 'Szárnyas koronás sisak', 'base' => [0, 4, 0, 3, 2, 0], 'slots' => 6, 'text' => 'Szárnyak, korona, rubinok. A kovácsok legendája.'],
    // Pajzsok
    'shield' => ['group' => 'shield', 'image' => 'item_shield_1.webp', 'gear' => 'round_shield', 'tab' => 'Fapajzs', 'base' => [0, 2, 0, 0, 0, 2], 'slots' => 2, 'text' => 'Kerek deszkapajzs vas közepű markolattal.'],
    'banded_shield' => ['group' => 'shield', 'image' => 'item_banded_shield.webp', 'tab' => 'Vasalt pajzs', 'base' => [0, 2.4, 0, 0, 0, 3], 'slots' => 2, 'text' => 'Fapajzs vaspántokkal és vas dudorral.'],
    'iron_shield' => ['group' => 'shield', 'image' => 'item_iron_shield.webp', 'tab' => 'Vaspajzs', 'base' => [0, 3.1, 0, 0, 0, 4], 'slots' => 3, 'text' => 'Tömör vas, amelyről a kard lepattan.'],
    'carron_shield' => ['group' => 'shield', 'image' => 'item_carron_shield.webp', 'tab' => 'Carron pajzsa', 'base' => [0, 3.7, 0, 1, 0, 5], 'slots' => 4, 'text' => 'Koronás C a közepén: a helyőrség büszkesége.'],
    'lion_shield' => ['group' => 'shield', 'image' => 'item_lion_shield.webp', 'tab' => 'Oroszlános pajzs', 'base' => [0, 4.5, 0, 2, 0, 7], 'slots' => 6, 'text' => 'Ékköves keret, ágaskodó oroszlán, fent szárnyas sas.'],
    // Lábbelik
    'foot_wraps' => ['group' => 'boots', 'image' => 'item_foot_wraps.webp', 'tab' => 'Kapca', 'base' => [0, 0, 0.5, 0, 0, 0], 'slots' => 1, 'text' => 'Rongycsíkok a lábra tekerve. Menetelni épp elég.'],
    'boots' => ['group' => 'boots', 'image' => 'item_boots.png', 'tab' => 'Cipő', 'base' => [0, 0, 1, 0, 0, 0], 'slots' => 1, 'text' => 'Kitaposott bőrcipő, a helyőrség alapfelszerelése.'],
    'leather_boots' => ['group' => 'boots', 'image' => 'item_leather_boots.webp', 'tab' => 'Bőrcsizma', 'base' => [0, 0.2, 1.3, 0, 0, 0], 'slots' => 2, 'text' => 'Erős, csatos csizma hosszú utakra.'],
    'studded_boots' => ['group' => 'boots', 'image' => 'item_studded_boots.webp', 'tab' => 'Vasalt csizma', 'base' => [0, 0.5, 1.6, 0, 0, 0], 'slots' => 2, 'text' => 'Bőrcsizma vas orral és pántokkal.'],
    'steel_boots' => ['group' => 'boots', 'image' => 'item_steel_boots.webp', 'tab' => 'Acélcsizma', 'base' => [0, 1, 1.8, 0, 0, 0], 'slots' => 3, 'text' => 'Acéllemezek védik a lábszárat.'],
    'mail_boots' => ['group' => 'boots', 'image' => 'item_mail_boots.webp', 'tab' => 'Láncos csizma', 'base' => [0, 1.3, 2.2, 0, 0, 0], 'slots' => 3, 'text' => 'Láncszövet és lemez együtt, mégis lehet benne futni.'],
    'ornate_boots' => ['group' => 'boots', 'image' => 'item_ornate_boots.webp', 'tab' => 'Díszes csizma', 'base' => [0, 1.6, 2.7, 1, 0, 0], 'slots' => 5, 'text' => 'Fényes lemezek, rubin a sarkánál.'],
    'winged_boots' => ['group' => 'boots', 'image' => 'item_winged_boots.webp', 'tab' => 'Szárnyas csizma', 'base' => [0, 2, 3.5, 2, 0, 0], 'slots' => 6, 'text' => 'Mercurius jutna eszedbe róla. Aki viseli, úgy érzi, könnyebb a lépte.'],
];
/** A parancsnok gyűrűi, a leggyengébbtől a legerősebbig. A kovács nem nyúl hozzájuk. A mezők ugyanazok, mint a GAME_SMITH_BASES soraiban. */
const GAME_RINGS = [
    'iron_ring' => ['image' => 'item_iron_ring.webp', 'tab' => 'Vasgyűrű', 'base' => [1, 0, 0, 0, 0, 0], 'slots' => 1, 'text' => 'Nyers, repedt vaskarika. Rómában is ilyennel kezdték.'],
    'signet_ring' => ['image' => 'item_signet_ring.webp', 'tab' => 'Sasos bronzgyűrű', 'base' => [1, 0, 1, 1, 0, 0], 'slots' => 2, 'text' => 'A lapján kiterjesztett szárnyú sas. Viaszba nyomva parancsot ér.'],
    'silver_ring' => ['image' => 'item_silver_ring.webp', 'tab' => 'Smaragdos ezüstgyűrű', 'base' => [1, 0, 2, 1, 1, 0], 'slots' => 2, 'text' => 'Vékony ezüst, közepén apró zöld kővel.'],
    'ring' => ['image' => 'item_ring.png', 'tab' => 'Pecsétgyűrű', 'base' => [2, 0, 2, 0, 0, 0], 'slots' => 2, 'text' => 'Kopott családi gyűrű, a jelét már alig látni.'],
    'gold_ring' => ['image' => 'item_gold_ring.webp', 'tab' => 'Karneolos aranygyűrű', 'base' => [3, 0.5, 2, 2, 0, 0], 'slots' => 3, 'text' => 'Babérmintás széles arany, mélyvörös kővel. Lovagrendűek hordanak ilyet.'],
    'sapphire_ring' => ['image' => 'item_sapphire_ring.webp', 'tab' => 'Zafíros gyűrű', 'base' => [2, 1, 4, 2, 3, 0], 'slots' => 5, 'text' => 'A kő alatt kék jelek derengenek. Senki sem tudja elolvasni őket.'],
    'royal_ring' => ['image' => 'item_royal_ring.webp', 'tab' => 'Sárkányos királygyűrű', 'base' => [4, 1, 3, 4, 4, 0], 'slots' => 6, 'text' => 'Koronás sárkány őrzi a rubint. Valaha egy király ujján volt.'],
];
/** Ezt minta nélkül is elkészíti a kovács. */
const GAME_SMITH_KNOWN = ['simple_bow'];
/** Még egy darab egy olyan tárgyfajtából, amelyből már van: szükséges műhelyszint, hozzávalók, ár ezüstben, CSP. */
const GAME_SMITH_NEW = [
    'short_sword' => ['level' => 1, 'items' => ['iron_ore' => 2, 'coal' => 1], 'gold' => 45, 'csp' => 4],
    'dagger' => ['level' => 1, 'items' => ['iron_ore' => 2, 'coal' => 1], 'gold' => 45, 'csp' => 5],
    'club' => ['level' => 1, 'items' => ['log' => 2, 'iron_ore' => 1], 'gold' => 40, 'csp' => 4],
    'hatchet' => ['level' => 2, 'items' => ['log' => 1, 'iron_ore' => 2, 'coal' => 1], 'gold' => 50, 'csp' => 5],
    'machete' => ['level' => 2, 'items' => ['iron_ore' => 3, 'coal' => 2], 'gold' => 60, 'csp' => 6],
    'bush_knife' => ['level' => 3, 'items' => ['iron_ore' => 3, 'coal' => 2], 'gold' => 70, 'csp' => 7],
    'sickle' => ['level' => 3, 'items' => ['log' => 1, 'iron_ore' => 3, 'coal' => 2], 'gold' => 80, 'csp' => 8],
    'blade_staff' => ['level' => 4, 'items' => ['log' => 2, 'iron_ore' => 3, 'coal' => 2], 'gold' => 110, 'csp' => 9],
    'flanged_mace' => ['level' => 4, 'items' => ['log' => 1, 'iron_ore' => 4, 'coal' => 3], 'gold' => 130, 'csp' => 9],
    'scimitar' => ['level' => 5, 'items' => ['iron_ore' => 5, 'coal' => 4], 'gold' => 160, 'csp' => 11],
    'mace' => ['level' => 5, 'items' => ['log' => 1, 'iron_ore' => 5, 'coal' => 4], 'gold' => 180, 'csp' => 12],
    'broad_sword' => ['level' => 6, 'items' => ['iron_ore' => 6, 'coal' => 4], 'gold' => 210, 'csp' => 13],
    'rapier' => ['level' => 6, 'items' => ['iron_ore' => 6, 'coal' => 5], 'gold' => 240, 'csp' => 14],
    'battle_axe' => ['level' => 7, 'items' => ['log' => 1, 'iron_ore' => 7, 'coal' => 5], 'gold' => 260, 'csp' => 15],
    'augur_staff' => ['level' => 7, 'items' => ['log' => 3, 'iron_ore' => 5, 'coal' => 5], 'gold' => 300, 'csp' => 15],
    'flail' => ['level' => 8, 'items' => ['log' => 1, 'iron_ore' => 8, 'coal' => 6], 'gold' => 320, 'csp' => 16],
    'warhammer' => ['level' => 9, 'items' => ['log' => 2, 'iron_ore' => 9, 'coal' => 7], 'gold' => 370, 'csp' => 18],
    'war_mace' => ['level' => 10, 'items' => ['log' => 2, 'iron_ore' => 11, 'coal' => 8], 'gold' => 480, 'csp' => 20],
    'simple_bow' => ['level' => 1, 'items' => ['log' => 1, 'rope' => 1], 'gold' => 40, 'csp' => 4],
    'hunting_bow' => ['level' => 2, 'items' => ['log' => 2, 'rope' => 1], 'gold' => 70, 'csp' => 6],
    'forest_bow' => ['level' => 4, 'items' => ['log' => 3, 'rope' => 1, 'coal' => 1], 'gold' => 120, 'csp' => 9],
    'war_bow' => ['level' => 6, 'items' => ['log' => 2, 'rope' => 2, 'iron_ore' => 5, 'coal' => 3], 'gold' => 210, 'csp' => 13],
    'master_bow' => ['level' => 7, 'items' => ['log' => 3, 'rope' => 2, 'iron_ore' => 5, 'coal' => 4], 'gold' => 290, 'csp' => 15],
    'rune_bow' => ['level' => 9, 'items' => ['log' => 2, 'rope' => 2, 'iron_ore' => 9, 'coal' => 7], 'gold' => 390, 'csp' => 18],
    'dragon_bow' => ['level' => 10, 'items' => ['log' => 3, 'rope' => 3, 'iron_ore' => 11, 'coal' => 8], 'gold' => 600, 'csp' => 20],
    'tunic' => ['level' => 1, 'items' => ['rope' => 1], 'gold' => 35, 'csp' => 3],
    'jerkin' => ['level' => 1, 'items' => ['rope' => 1], 'gold' => 60, 'csp' => 4],
    'leather' => ['level' => 1, 'items' => ['rope' => 1, 'coal' => 1], 'gold' => 80, 'csp' => 5],
    'gambeson' => ['level' => 2, 'items' => ['rope' => 2], 'gold' => 90, 'csp' => 7],
    'chain_shirt' => ['level' => 4, 'items' => ['iron_ore' => 6, 'coal' => 4], 'gold' => 210, 'csp' => 13],
    'chainmail' => ['level' => 5, 'items' => ['iron_ore' => 8, 'coal' => 5], 'gold' => 290, 'csp' => 15],
    'breastplate' => ['level' => 6, 'items' => ['iron_ore' => 9, 'coal' => 6], 'gold' => 330, 'csp' => 16],
    'knight_armor' => ['level' => 7, 'items' => ['iron_ore' => 10, 'coal' => 7], 'gold' => 390, 'csp' => 18],
    'plate' => ['level' => 8, 'items' => ['iron_ore' => 12, 'coal' => 8], 'gold' => 460, 'csp' => 20],
    'ornate_plate' => ['level' => 9, 'items' => ['iron_ore' => 13, 'coal' => 9], 'gold' => 650, 'csp' => 22],
    'royal_plate' => ['level' => 10, 'items' => ['iron_ore' => 15, 'coal' => 10], 'gold' => 900, 'csp' => 25],
    'leather_cap' => ['level' => 1, 'items' => ['rope' => 1], 'gold' => 25, 'csp' => 3],
    'coif' => ['level' => 2, 'items' => ['rope' => 1], 'gold' => 45, 'csp' => 5],
    'helmet' => ['level' => 3, 'items' => ['iron_ore' => 3, 'coal' => 2], 'gold' => 90, 'csp' => 8],
    'nasal_helmet' => ['level' => 4, 'items' => ['iron_ore' => 4, 'coal' => 3], 'gold' => 130, 'csp' => 10],
    'cheek_helmet' => ['level' => 5, 'items' => ['iron_ore' => 5, 'coal' => 4], 'gold' => 170, 'csp' => 11],
    'great_helmet' => ['level' => 6, 'items' => ['iron_ore' => 7, 'coal' => 5], 'gold' => 230, 'csp' => 13],
    'carron_helmet' => ['level' => 8, 'items' => ['iron_ore' => 8, 'coal' => 6], 'gold' => 300, 'csp' => 15],
    'plumed_helmet' => ['level' => 9, 'items' => ['iron_ore' => 9, 'coal' => 7], 'gold' => 420, 'csp' => 17],
    'crown_helmet' => ['level' => 10, 'items' => ['iron_ore' => 11, 'coal' => 8], 'gold' => 650, 'csp' => 20],
    'shield' => ['level' => 2, 'items' => ['log' => 2, 'iron_ore' => 2, 'coal' => 1], 'gold' => 70, 'csp' => 6],
    'banded_shield' => ['level' => 4, 'items' => ['log' => 2, 'iron_ore' => 4, 'coal' => 2], 'gold' => 120, 'csp' => 9],
    'iron_shield' => ['level' => 6, 'items' => ['iron_ore' => 8, 'coal' => 5], 'gold' => 220, 'csp' => 13],
    'carron_shield' => ['level' => 8, 'items' => ['iron_ore' => 9, 'coal' => 6], 'gold' => 320, 'csp' => 16],
    'lion_shield' => ['level' => 10, 'items' => ['iron_ore' => 12, 'coal' => 8], 'gold' => 650, 'csp' => 20],
    'foot_wraps' => ['level' => 1, 'items' => ['rope' => 1], 'gold' => 15, 'csp' => 2],
    'boots' => ['level' => 1, 'items' => ['rope' => 1], 'gold' => 40, 'csp' => 3],
    'leather_boots' => ['level' => 2, 'items' => ['rope' => 1], 'gold' => 60, 'csp' => 5],
    'studded_boots' => ['level' => 4, 'items' => ['iron_ore' => 3, 'coal' => 2], 'gold' => 100, 'csp' => 8],
    'steel_boots' => ['level' => 6, 'items' => ['iron_ore' => 5, 'coal' => 4], 'gold' => 180, 'csp' => 11],
    'mail_boots' => ['level' => 7, 'items' => ['iron_ore' => 6, 'coal' => 5], 'gold' => 230, 'csp' => 13],
    'ornate_boots' => ['level' => 9, 'items' => ['iron_ore' => 8, 'coal' => 6], 'gold' => 380, 'csp' => 16],
    'winged_boots' => ['level' => 10, 'items' => ['iron_ore' => 9, 'coal' => 7], 'gold' => 600, 'csp' => 19],
];
/** Régi mentések: a 0.31 előtt az új tárgyfajtákhoz is ennyi tervlap kellett. Már csak a frissítések használják. */
const GAME_PLAN_ITEMS = [
    'dagger' => 1, 'hatchet' => 1, 'machete' => 2, 'bush_knife' => 2, 'sickle' => 2, 'blade_staff' => 2, 'flanged_mace' => 2, 'scimitar' => 3, 'mace' => 3, 'broad_sword' => 3, 'rapier' => 3, 'battle_axe' => 4, 'augur_staff' => 4, 'flail' => 4, 'warhammer' => 4, 'war_mace' => 5,
    'gambeson' => 1, 'chain_shirt' => 3, 'chainmail' => 3, 'breastplate' => 3, 'knight_armor' => 4, 'plate' => 4, 'ornate_plate' => 5, 'royal_plate' => 6,
    'coif' => 1, 'helmet' => 2, 'nasal_helmet' => 2, 'cheek_helmet' => 2, 'great_helmet' => 3, 'carron_helmet' => 3, 'plumed_helmet' => 4, 'crown_helmet' => 5,
    'shield' => 2, 'banded_shield' => 2, 'iron_shield' => 3, 'carron_shield' => 3, 'lion_shield' => 5,
    'leather_boots' => 1, 'studded_boots' => 2, 'steel_boots' => 2, 'mail_boots' => 3, 'ornate_boots' => 4, 'winged_boots' => 5,
];
/** Ezeknek a daraboknak a színeihez a legfelső fokozatokban eggyel több tervlap kell. */
const GAME_PLAN_HEAVY = ['war_bow', 'master_bow', 'rune_bow', 'dragon_bow', 'battle_axe', 'augur_staff', 'flail', 'warhammer', 'war_mace', 'mace', 'chainmail', 'breastplate', 'knight_armor', 'plate', 'ornate_plate', 'royal_plate', 'great_helmet', 'carron_helmet', 'plumed_helmet', 'crown_helmet', 'iron_shield', 'carron_shield', 'lion_shield', 'steel_boots', 'mail_boots', 'ornate_boots', 'winged_boots'];

// ---------------------------------------------------------------- A közös tárgyadatok (data/items.json)

function game_items_path(): string
{
    return dirname(__DIR__, 2) . '/data/items.json';
}

/** @return array<string,array{base?:array<string,float>,plus?:array<string,float>,color?:array<string,float>,text?:string,note?:string}> amit a tulajdonos átírt */
function game_items_custom(bool $again = false): array
{
    static $list = null;
    if ($list === null || $again) $list = json_decode(is_file(game_items_path()) ? (string) @file_get_contents(game_items_path()) : '', true) ?: [];
    return $list;
}

/** Egy tárgy lapjának mentése minden játékosnak. A null törli az egyéni értékeket. */
function game_items_save(string $slug, ?array $data): void
{
    $lock = fopen(game_items_path() . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('A tárgyadatok most nem menthetők.');
    $list = game_items_custom(true);
    if ($data === null) unset($list[$slug]); else $list[$slug] = $data;
    $new = game_items_path() . '.uj';
    if (file_put_contents($new, json_encode((object) $list, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false || !rename($new, game_items_path())) throw new RuntimeException('A tárgyadatok mentése nem sikerült.');
    flock($lock, LOCK_UN);
    fclose($lock);
    game_items_custom(true);
}

/**
 * Egy alaptárgy érvényes adatai. base: az alapérték; plus: ennyi jár még minden + után; color: ennyi jár még minden szín után.
 * @return array{base:array<string,float>,plus:array<string,float>,color:array<string,float>,text:string,note:string}
 */
function game_item_sheet(string $slug): array
{
    $keys = array_keys(GAME_ITEM_STATS);
    $own = game_items_custom()[$slug] ?? [];
    $base = array_combine($keys, (GAME_SMITH_BASES[$slug] ?? GAME_RINGS[$slug] ?? [])['base'] ?? [0, 0, 0, 0, 0, 0]);
    $zero = array_fill_keys($keys, 0);
    return ['base' => ($own['base'] ?? []) + $base, 'plus' => ($own['plus'] ?? []) + $zero, 'color' => ($own['color'] ?? []) + $zero, 'text' => $own['text'] ?? (GAME_SMITH_BASES[$slug] ?? GAME_RINGS[$slug] ?? [])['text'] ?? '', 'note' => $own['note'] ?? ''];
}

/** Egy tárgy vagy változata minden értéke: alap + szabályos fejlődés + a lap ráadása. @return array<string,float> */
function game_item_stats(string $slug): array
{
    $g = game_gear($slug);
    $sheet = game_item_sheet($g['base']);
    $step = $g['color'] === '' ? 0 : 1 + (int) array_search($g['color'], array_keys(GAME_SMITH_COLORS), true);
    $gain = array_combine(['strength', 'defense', 'speed'], game_gear_gain($g['base'], $g['color'], $g['plus']));
    $list = [];
    $fit = GAME_FITS[$g['fit']]['stats'] ?? [];
    foreach (array_keys(GAME_ITEM_STATS) as $k) $list[$k] = round($sheet['base'][$k] + ($gain[$k] ?? 0) + $sheet['plus'][$k] * $g['plus'] + $sheet['color'][$k] * $step + ($fit[$k] ?? 0), 2);
    return $list;
}
