<?php
declare(strict_types=1);

// ================================================================
// VÁROSOK ÉS HELYŐRSÉGEK A TÉRKÉPEN
// Minden hely valódi római város vagy tábor, a mai földrajzi helyén.
// kind: 'capital' = Róma, 'city' = nagyváros, 'fort' = tábor, erőd vagy kisebb helyőrségi város.
// ================================================================

/** @return list<array{0:string,1:string,2:float,3:float,4:string}> név, mai név, hosszúság, szélesség, fajta */
function game_places(): array
{
    return [
        ['Roma', 'Róma', 12.48, 41.90, 'capital'],
        // Gallia
        ['Lutetia', 'Párizs', 2.35, 48.86, 'city'], ['Lugdunum', 'Lyon', 4.83, 45.76, 'city'], ['Burdigala', 'Bordeaux', -0.58, 44.84, 'city'],
        ['Tolosa', 'Toulouse', 1.44, 43.60, 'city'], ['Narbo Martius', 'Narbonne', 3.00, 43.18, 'city'], ['Nemausus', 'Nîmes', 4.36, 43.84, 'city'],
        ['Massalia', 'Marseille', 5.37, 43.30, 'city'], ['Augustodunum', 'Autun', 4.30, 46.95, 'city'], ['Durocortorum', 'Reims', 4.03, 49.25, 'city'],
        ['Augusta Treverorum', 'Trier', 6.64, 49.76, 'city'], ['Vesontio', 'Besançon', 6.02, 47.24, 'city'], ['Augustonemetum', 'Clermont-Ferrand', 3.08, 45.78, 'city'],
        ['Noviodunum', 'Nevers', 3.16, 46.99, 'fort'], ['Cenabum', 'Orléans', 1.90, 47.90, 'fort'], ['Caesarodunum', 'Tours', 0.69, 47.39, 'fort'],
        ['Limonum', 'Poitiers', 0.34, 46.58, 'fort'], ['Augustoritum', 'Limoges', 1.26, 45.83, 'fort'], ['Aunedonnacum', 'Aulnay', -0.35, 46.02, 'fort'],
        ['Aquae Nerii', 'Néris-les-Bains', 2.66, 46.29, 'fort'], ['Agedincum', 'Sens', 3.28, 48.20, 'fort'], ['Castra Mirebellum', 'Mirebeau-sur-Bèze', 5.32, 47.40, 'fort'],
        ['Condate Redonum', 'Rennes', -1.68, 48.11, 'fort'], ['Portus Namnetum', 'Nantes', -1.55, 47.22, 'fort'], ['Rotomagus', 'Rouen', 1.10, 49.44, 'fort'],
        ['Samarobriva', 'Amiens', 2.30, 49.90, 'fort'], ['Gesoriacum', 'Boulogne-sur-Mer', 1.60, 50.73, 'fort'], ['Divodurum', 'Metz', 6.18, 49.12, 'fort'],
        ['Cularo', 'Grenoble', 5.72, 45.19, 'fort'], ['Genava', 'Genf', 6.14, 46.20, 'fort'],
        // Germania, Raetia, Noricum
        ['Colonia Agrippina', 'Köln', 6.96, 50.94, 'city'], ['Castra Vetera', 'Xanten', 6.45, 51.66, 'fort'], ['Traiectum', 'Utrecht', 5.12, 52.09, 'fort'],
        ['Mogontiacum', 'Mainz', 8.27, 50.00, 'fort'], ['Argentorate', 'Strasbourg', 7.75, 48.58, 'fort'], ['Vindonissa', 'Windisch', 8.22, 47.48, 'fort'],
        ['Augusta Vindelicorum', 'Augsburg', 10.90, 48.37, 'city'], ['Castra Regina', 'Regensburg', 12.10, 49.02, 'fort'], ['Brigantium', 'Bregenz', 9.75, 47.50, 'fort'],
        ['Batavis', 'Passau', 13.46, 48.57, 'fort'], ['Lauriacum', 'Enns', 14.48, 48.21, 'fort'], ['Virunum', 'Klagenfurt', 14.36, 46.70, 'city'],
        // Pannonia, Dalmatia
        ['Vindobona', 'Bécs', 16.37, 48.21, 'fort'], ['Brigetio', 'Szőny', 18.15, 47.73, 'fort'], ['Aquincum', 'Budapest', 19.05, 47.55, 'fort'],
        ['Savaria', 'Szombathely', 16.62, 47.23, 'city'], ['Sopianae', 'Pécs', 18.23, 46.07, 'city'], ['Poetovio', 'Ptuj', 15.87, 46.42, 'fort'],
        ['Siscia', 'Sziszek', 16.37, 45.47, 'city'], ['Sirmium', 'Szávaszentdemeter', 19.60, 44.97, 'city'], ['Salona', 'Split', 16.48, 43.54, 'city'],
        ['Burnum', 'Kistanje', 16.00, 44.05, 'fort'], ['Narona', 'Vid', 17.63, 43.08, 'fort'],
        // Dacia, Moesia, Thracia
        ['Apulum', 'Gyulafehérvár', 23.58, 46.07, 'fort'], ['Potaissa', 'Torda', 23.78, 46.57, 'fort'], ['Porolissum', 'Mojgrád', 23.16, 47.18, 'fort'],
        ['Ulpia Traiana', 'Várhely', 22.79, 45.51, 'city'], ['Drobeta', 'Szörényvár', 22.66, 44.63, 'fort'], ['Singidunum', 'Belgrád', 20.46, 44.80, 'fort'],
        ['Viminacium', 'Kostolac', 21.20, 44.74, 'fort'], ['Naissus', 'Niš', 21.90, 43.32, 'city'], ['Scupi', 'Szkopje', 21.43, 42.00, 'city'],
        ['Oescus', 'Gigen', 24.46, 43.70, 'fort'], ['Novae', 'Szvistov', 25.35, 43.62, 'fort'], ['Durostorum', 'Szilisztra', 27.26, 44.12, 'fort'],
        ['Troesmis', 'Turcoaia', 28.20, 45.15, 'fort'], ['Tomis', 'Konstanca', 28.65, 44.17, 'city'], ['Serdica', 'Szófia', 23.32, 42.70, 'city'],
        ['Philippopolis', 'Plovdiv', 24.75, 42.14, 'city'], ['Hadrianopolis', 'Edirne', 26.56, 41.68, 'city'], ['Byzantium', 'Isztambul', 28.98, 41.01, 'city'],
        // Macedonia, Epirus, Achaia, Kréta
        ['Dyrrachium', 'Durrës', 19.45, 41.32, 'city'], ['Thessalonica', 'Szaloniki', 22.94, 40.64, 'city'], ['Philippi', 'Filippi', 24.28, 41.01, 'fort'],
        ['Nicopolis', 'Preveza', 20.73, 39.01, 'city'], ['Athenae', 'Athén', 23.73, 37.98, 'city'], ['Corinthus', 'Korinthosz', 22.88, 37.90, 'city'],
        ['Sparta', 'Spárta', 22.43, 37.08, 'fort'], ['Gortyna', 'Gortys', 24.95, 35.06, 'city'],
        // Italia és a szigetek
        ['Mediolanum', 'Milánó', 9.19, 45.46, 'city'], ['Augusta Taurinorum', 'Torino', 7.68, 45.07, 'fort'], ['Genua', 'Genova', 8.93, 44.41, 'city'],
        ['Verona', 'Verona', 10.99, 45.44, 'city'], ['Aquileia', 'Aquileia', 13.37, 45.77, 'city'], ['Ravenna', 'Ravenna', 12.20, 44.42, 'fort'],
        ['Florentia', 'Firenze', 11.25, 43.77, 'city'], ['Ancona', 'Ancona', 13.50, 43.60, 'fort'], ['Neapolis', 'Nápoly', 14.25, 40.84, 'city'],
        ['Brundisium', 'Brindisi', 17.94, 40.63, 'city'], ['Rhegium', 'Reggio Calabria', 15.65, 38.11, 'fort'], ['Syracusae', 'Szirakuza', 15.28, 37.07, 'city'],
        ['Panormus', 'Palermo', 13.36, 38.12, 'city'], ['Carales', 'Cagliari', 9.11, 39.22, 'city'], ['Aleria', 'Aléria', 9.51, 42.10, 'fort'],
        // Hispania
        ['Tarraco', 'Tarragona', 1.25, 41.12, 'city'], ['Barcino', 'Barcelona', 2.17, 41.38, 'city'], ['Caesaraugusta', 'Zaragoza', -0.88, 41.65, 'city'],
        ['Valentia', 'Valencia', -0.38, 39.47, 'city'], ['Carthago Nova', 'Cartagena', -0.98, 37.60, 'city'], ['Toletum', 'Toledo', -4.02, 39.86, 'city'],
        ['Legio', 'León', -5.57, 42.60, 'fort'], ['Lucus Augusti', 'Lugo', -7.56, 43.01, 'fort'], ['Bracara Augusta', 'Braga', -8.43, 41.55, 'city'],
        ['Numantia', 'Soria', -2.44, 41.81, 'fort'], ['Pompaelo', 'Pamplona', -1.64, 42.82, 'fort'], ['Emerita Augusta', 'Mérida', -6.35, 38.92, 'city'],
        ['Olisipo', 'Lisszabon', -9.14, 38.72, 'city'], ['Corduba', 'Córdoba', -4.78, 37.89, 'city'], ['Hispalis', 'Sevilla', -5.98, 37.39, 'city'],
        ['Gades', 'Cádiz', -6.29, 36.53, 'city'], ['Malaca', 'Málaga', -4.42, 36.72, 'fort'], ['Palma', 'Palma', 2.80, 39.60, 'fort'],
        // Britannia
        ['Londinium', 'London', -0.10, 51.51, 'city'], ['Camulodunum', 'Colchester', 0.90, 51.89, 'fort'], ['Lindum', 'Lincoln', -0.54, 53.23, 'fort'],
        ['Eboracum', 'York', -1.08, 53.96, 'fort'], ['Deva', 'Chester', -2.89, 53.19, 'fort'], ['Isca Augusta', 'Caerleon', -2.96, 51.61, 'fort'],
        ['Isca Dumnoniorum', 'Exeter', -3.53, 50.72, 'fort'], ['Vindolanda', 'Bardon Mill', -2.36, 54.95, 'fort'],
        // Africa
        ['Carthago', 'Karthágó', 10.32, 36.85, 'city'], ['Hadrumetum', 'Szúsza', 10.64, 35.83, 'city'], ['Cirta', 'Konstantin', 6.61, 36.36, 'city'],
        ['Lambaesis', 'Lambèse', 6.26, 35.49, 'fort'], ['Theveste', 'Tébessa', 8.12, 35.40, 'fort'], ['Gemellae', 'El Kasbat', 5.50, 34.63, 'fort'],
        ['Oea', 'Tripoli', 13.19, 32.88, 'city'], ['Leptis Magna', 'Homsz', 14.29, 32.64, 'city'], ['Gholaia', 'Bu Njem', 15.40, 30.58, 'fort'],
        ['Sitifis', 'Szetif', 5.41, 36.19, 'fort'], ['Caesarea Mauretaniae', 'Cherchell', 2.19, 36.61, 'city'], ['Portus Magnus', 'Bethioua', -0.26, 35.80, 'fort'],
        ['Tingis', 'Tanger', -5.81, 35.77, 'city'], ['Volubilis', 'Volubilis', -5.55, 34.07, 'city'],
        // Cyrenaica, Aegyptus
        ['Cyrene', 'Sahhat', 21.86, 32.82, 'city'], ['Berenice', 'Bengázi', 20.07, 32.12, 'fort'], ['Alexandria', 'Alexandria', 29.90, 31.20, 'city'],
        ['Memphis', 'Memphisz', 31.25, 29.85, 'city'], ['Pelusium', 'Tell el-Farama', 32.55, 31.04, 'fort'], ['Oxyrhynchus', 'el-Bahnasza', 30.65, 28.54, 'city'],
        ['Thebae', 'Luxor', 32.64, 25.70, 'fort'], ['Syene', 'Asszuán', 32.90, 24.09, 'fort'], ['Myos Hormos', 'Kuszeir', 34.24, 26.15, 'fort'],
        // Kelet
        ['Petra', 'Petra', 35.44, 30.33, 'city'], ['Aila', 'Akaba', 35.00, 29.53, 'fort'], ['Bostra', 'Boszra', 36.48, 32.52, 'fort'],
        ['Hierosolyma', 'Jeruzsálem', 35.22, 31.78, 'fort'], ['Caesarea Maritima', 'Caesarea', 34.90, 32.50, 'city'], ['Berytus', 'Bejrút', 35.50, 33.89, 'city'],
        ['Damascus', 'Damaszkusz', 36.30, 33.51, 'city'], ['Palmyra', 'Palmüra', 38.27, 34.55, 'city'], ['Raphanea', 'Rafnije', 36.50, 34.93, 'fort'],
        ['Antiochia', 'Antakya', 36.16, 36.20, 'city'], ['Zeugma', 'Belkıs', 37.87, 37.06, 'fort'], ['Samosata', 'Samsat', 38.48, 37.55, 'fort'],
        ['Dura-Europos', 'Szálihíja', 40.73, 34.75, 'fort'], ['Tarsus', 'Tarsus', 34.90, 36.92, 'city'], ['Salamis', 'Famagusta', 33.90, 35.18, 'city'],
        ['Ephesus', 'Selçuk', 27.34, 37.94, 'city'], ['Pergamum', 'Bergama', 27.18, 39.13, 'city'], ['Laodicea', 'Denizli', 29.10, 37.84, 'fort'],
        ['Attalia', 'Antalya', 30.70, 36.90, 'city'], ['Nicomedia', 'İzmit', 29.92, 40.77, 'city'], ['Ancyra', 'Ankara', 32.85, 39.93, 'city'],
        ['Iconium', 'Konya', 32.48, 37.87, 'fort'], ['Sinope', 'Sinop', 35.15, 42.02, 'city'], ['Caesarea Mazaca', 'Kayseri', 35.49, 38.73, 'city'],
        ['Melitene', 'Malatya', 38.35, 38.42, 'fort'], ['Satala', 'Sadak', 39.60, 40.03, 'fort'], ['Trapezus', 'Trabzon', 39.72, 41.00, 'fort'],
        ['Artaxata', 'Artasat', 44.50, 39.90, 'fort'], ['Nisibis', 'Nusaybin', 41.22, 37.07, 'fort'], ['Singara', 'Szindzsár', 41.85, 36.32, 'fort'],
        ['Edessa', 'Şanlıurfa', 38.79, 37.16, 'city'], ['Hatra', 'el-Hadr', 42.72, 35.59, 'fort'], ['Arbela', 'Erbíl', 44.00, 36.19, 'fort'],
        ['Ctesiphon', 'Ktésziphón', 44.58, 33.09, 'city'],
    ];
}

/** Földrajzi hely -> a hexa sorszáma. @return array{0:int,1:int} */
function game_place_hex(float $lon, float $lat): array
{
    [$x, $y] = game_gallia_point($lon, $lat);
    $r = (int) round($y / 1.5);
    return [(int) round($x / sqrt(3) - $r / 2) + 50, $r + 50];
}

/**
 * A városok és helyőrségek elhelyezése a térképen (új játéknál és a v12-es frissítésnél).
 * A már felfedezett helyőrség a helyén marad, és a legközelebbi valódi hely nevét kapja; a kapcsolat
 * és a kölcsön megmarad. A még ismeretlenek átköltöznek egy valódi helyre.
 */
function player_game_place_settlements(PDO $pdo): void
{
    $distance = static fn (int $q, int $r, int $q2, int $r2): int => max(abs($q - $q2), abs($r - $r2), abs(($q + $r) - ($q2 + $r2)));
    $places = [];
    foreach (game_places() as [$name, $modern, $lon, $lat, $kind]) $places[] = [$name, $modern, $kind, ...game_place_hex($lon, $lat)];
    $free = [];
    foreach ($pdo->query('SELECT q,r,terrain,discovered FROM map_hexes WHERE is_home=0 AND NOT EXISTS(SELECT 1 FROM map_expeditions e WHERE e.q=map_hexes.q AND e.r=map_hexes.r)')->fetchAll(PDO::FETCH_NUM) as [$q, $r, $terrain, $known]) {
        if (!(int) $known && game_empire_province((int) $q, (int) $r)) $free[(int) $r][(int) $q] = true;
    }
    $taken = [[50, 50]];
    $spare = [];
    foreach ($pdo->query('SELECT g.*,h.discovered FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r')->fetchAll(PDO::FETCH_ASSOC) as $g) {
        $q = (int) $g['q']; $r = (int) $g['r'];
        if (isset($free[$r][$q])) {
            $terrain = game_gallia_terrain($q, $r);
            $pdo->prepare('DELETE FROM npc_garrisons WHERE q=? AND r=?')->execute([$q, $r]);
            $pdo->prepare("UPDATE map_hexes SET terrain=?,npc_name='',place_name=? WHERE q=? AND r=?")->execute([$terrain, $terrain === 'forest' ? player_game_roman_name('forest') : '', $q, $r]);
            $spare[] = [$q, $r, (int) $g['relation_id'], $g['commander_name']];
            continue;
        }
        $taken[] = [$q, $r];
        $best = null; $near = 5;
        foreach ($places as $key => [, , $kind, $pq, $pr]) {
            $d = $distance($q, $r, $pq, $pr);
            if ($kind !== 'capital' && $d < $near) { $near = $d; $best = $key; }
        }
        if ($best === null) continue;
        [$name, $modern, $kind] = $places[$best];
        unset($places[$best]);
        $pdo->prepare('UPDATE npc_garrisons SET name=?,modern_name=?,kind=? WHERE q=? AND r=?')->execute([$name, $modern, $kind, $q, $r]);
        $pdo->prepare('UPDATE map_hexes SET npc_name=?,place_name=? WHERE q=? AND r=?')->execute([$name, $name, $q, $r]);
    }

    $spots = [];
    foreach ($places as $key => [, , , $pq, $pr]) {
        $best = null; $near = 4;
        for ($r = $pr - 3; $r <= $pr + 3; $r++) for ($q = $pq - 3; $q <= $pq + 3; $q++) {
            $d = $distance($q, $r, $pq, $pr);
            if ($d >= $near || !isset($free[$r][$q])) continue;
            foreach ($taken as [$tq, $tr]) if ($distance($q, $r, $tq, $tr) < 2) continue 2;
            $best = [$q, $r]; $near = $d;
        }
        if ($best) { $spots[$key] = $best; $taken[] = $best; }
    }
    // A régi, ismeretlen helyőrségek kapcsolata a legközelebbi új helyé lesz.
    $inherit = [];
    foreach ($spare as [$q, $r, $relation, $commander]) {
        $best = null; $near = PHP_INT_MAX;
        foreach ($spots as $key => [$sq, $sr]) if (!isset($inherit[$key]) && ($d = $distance($q, $r, $sq, $sr)) < $near) { $near = $d; $best = $key; }
        if ($best !== null) $inherit[$best] = [$relation, $commander];
    }
    foreach ($spots as $key => [$q, $r]) {
        [$name, $modern, $kind] = $places[$key];
        [$relation, $commander] = $inherit[$key] ?? [0, player_game_roman_name('commander')];
        if (!$relation) {
            $pdo->prepare('INSERT INTO diplomacy_relations(name,score) VALUES(?,0)')->execute([$name]);
            $relation = (int) $pdo->lastInsertId();
        }
        $troops = $kind === 'capital' ? 5000 : ($kind === 'city' ? random_int(60, 180) : random_int(20, 80));
        $pdo->prepare("UPDATE map_hexes SET terrain='garrison',npc_name=?,place_name=? WHERE q=? AND r=?")->execute([$name, $name, $q, $r]);
        $pdo->prepare('INSERT INTO npc_garrisons(q,r,name,commander_name,troop_count,relation_id,kind,modern_name) VALUES(?,?,?,?,?,?,?,?)')->execute([$q, $r, $name, $commander, $troops, $relation, $kind, $modern]);
    }
}
