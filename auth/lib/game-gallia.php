<?php
declare(strict_types=1);

/**
 * [A BIRODALOM TÉRKÉPE] A világtérkép földrajza.
 *
 * A hexák a Római Birodalom legnagyobb, Traianus kori (117) területét fedik le.
 * Partvonal, limes, provinciák, hegyek és erdőségek: mind valódi (hosszúság,
 * szélesség) koordinátákból számolódik. A saját helyőrség (50,50) Gallia közepén,
 * Avaricum (a mai Bourges) környékén áll; innen indul a hexák számozása, ezért a
 * nyugati és északi hexák sorszáma kisebb, akár negatív is lehet.
 *
 * Egy hexa oldala nagyjából 20 km. A böngésző a rácsot 15 fokkal elforgatva
 * rajzolja; a földrajz ezt itt ellensúlyozza, ezért a képernyőn észak felfelé van.
 */
const GAME_GALLIA_HOME_LON = 2.4;
const GAME_GALLIA_HOME_LAT = 47.0;
const GAME_GALLIA_KM_PER_UNIT = 20.0;
/** A rács elforgatása a képernyőn, fokban. Az index.php ugyanezt az értéket kapja meg. */
const GAME_GALLIA_YAW = 15.0;
/** A kiszámolt sorok; a birodalmon túl is, hogy a térkép széle ne legyen üres. */
const GAME_MAP_ROW_MIN = -70;
const GAME_MAP_ROW_MAX = 210;

/**
 * Partvonalak, [hosszúság, szélesség]. A beltengerek (Fekete-, Vörös-, Kaszpi-tenger, Perzsa-öböl)
 * lyukként szerepelnek a szárazföldben.
 */
function game_gallia_coasts(): array
{
    return [
        // Európa, Ázsia és Afrika: Jütlandtól a Földközi-tenger körül az Atlanti-óceánig, majd a világ peremén vissza.
        [[8.1,57.0],[8.1,55.6],[8.6,54.9],[8.9,54.1],[8.6,53.9],[8.0,53.7],[7.1,53.6],[6.2,53.4],[5.4,53.2],[4.9,52.9],[4.6,52.4],[4.1,51.95],[3.6,51.5],[3.1,51.3],[2.5,51.1],[1.85,50.95],[1.6,50.75],[1.55,50.3],[1.4,50.05],[1.0,49.9],[0.2,49.7],[0.1,49.5],[0.3,49.43],[-0.1,49.3],[-1.1,49.35],[-1.25,49.6],[-1.6,49.65],[-1.9,49.7],[-1.8,49.35],[-1.55,48.75],[-2.0,48.65],[-2.7,48.55],[-3.1,48.85],[-3.9,48.7],[-4.75,48.5],[-4.7,48.3],[-4.3,48.3],[-4.6,48.1],[-4.7,48.03],[-4.3,47.85],[-3.9,47.85],[-3.3,47.7],[-2.9,47.55],[-2.5,47.4],[-2.1,47.25],[-2.1,47.05],[-1.9,46.7],[-1.5,46.35],[-1.1,46.2],[-1.1,45.8],[-1.1,45.55],[-1.2,45.2],[-1.25,44.6],[-1.4,43.7],[-1.8,43.4],[-2.9,43.4],[-4.5,43.4],[-5.8,43.6],[-7.7,43.75],[-9.2,43.1],[-8.8,42.1],[-8.7,41.0],[-9.4,38.8],[-8.8,38.4],[-8.9,37.0],[-7.4,37.2],[-6.3,36.7],[-5.6,36.0],[-4.4,36.7],[-2.2,36.75],[-1.6,37.4],[-0.7,37.6],[-0.3,38.5],[0.2,38.75],[-0.3,39.4],[0.1,40.1],[0.8,40.75],[2.1,41.3],[3.2,41.9],[3.2,42.4],[3.05,42.6],[3.05,43.0],[3.5,43.3],[4.0,43.55],[4.6,43.4],[5.0,43.35],[5.35,43.3],[5.9,43.1],[6.4,43.15],[6.65,43.3],[7.0,43.55],[7.5,43.8],[8.2,44.0],[8.9,44.4],[9.8,44.1],[10.3,43.5],[10.5,42.9],[11.2,42.4],[12.3,41.7],[13.6,41.2],[14.3,40.8],[15.7,40.0],[16.1,38.8],[15.7,38.0],[16.6,38.4],[17.1,39.0],[16.6,39.7],[17.0,40.5],[18.4,39.9],[18.4,40.3],[16.9,41.1],[16.0,41.8],[15.0,42.0],[14.0,42.7],[13.5,43.6],[12.4,44.2],[12.4,45.1],[13.2,45.7],[13.8,45.5],[13.6,45.0],[13.9,44.8],[14.3,45.3],[14.9,45.0],[15.2,44.2],[16.0,43.5],[17.4,43.0],[18.5,42.4],[19.4,41.9],[19.5,41.2],[19.4,40.4],[20.0,39.7],[20.7,38.95],[21.1,38.4],[22.4,38.42],[23.1,38.15],[22.95,37.97],[22.0,38.25],[21.6,38.2],[21.2,37.9],[21.6,37.3],[21.7,36.8],[22.15,37.0],[22.4,36.5],[22.8,36.75],[23.1,36.45],[23.0,37.2],[22.8,37.5],[23.4,37.4],[23.15,37.8],[23.4,37.95],[23.7,37.85],[24.05,37.65],[24.1,38.2],[23.5,38.45],[23.0,38.85],[22.9,39.3],[23.3,39.2],[22.8,39.9],[22.6,40.4],[22.9,40.5],[23.4,40.2],[23.5,39.95],[24.0,40.1],[24.3,40.2],[23.8,40.5],[23.9,40.75],[24.5,40.9],[25.9,40.85],[26.1,40.6],[26.7,40.5],[26.2,40.1],[26.1,39.5],[26.9,39.5],[26.8,38.9],[26.9,38.4],[26.3,38.3],[27.2,37.8],[27.3,37.0],[28.2,36.7],[28.9,36.7],[29.3,36.2],[30.4,36.3],[30.7,36.85],[31.3,36.8],[32.4,36.1],[33.6,36.15],[34.5,36.7],[35.6,36.6],[36.1,36.6],[35.8,35.8],[35.9,34.8],[35.5,33.7],[35.0,32.8],[34.5,31.6],[33.8,31.1],[32.4,31.2],[31.0,31.55],[30.0,31.25],[29.0,30.85],[27.3,31.3],[25.2,31.6],[23.9,32.0],[23.1,32.4],[21.7,32.9],[20.6,32.6],[20.05,31.9],[20.1,30.9],[19.3,30.3],[18.0,30.5],[16.0,31.2],[15.3,32.3],[14.2,32.7],[12.3,32.85],[11.1,33.3],[10.1,33.9],[10.1,34.3],[10.8,34.9],[11.1,35.3],[10.6,35.9],[10.6,36.4],[11.05,37.05],[10.3,36.85],[9.8,37.3],[8.6,36.95],[7.3,37.1],[5.5,36.75],[4.0,36.9],[3.0,36.8],[1.2,36.5],[-0.1,35.8],[-1.3,35.5],[-2.1,35.1],[-3.0,35.3],[-4.0,35.2],[-5.3,35.6],[-5.3,35.88],[-5.9,35.75],[-6.8,34.0],[-8.5,33.2],[-9.8,31.5],[-9.7,30.0],[-11.5,28.2],[-16.0,23.0],[-16.0,5.0],[90.0,5.0],[90.0,75.0],[28.0,75.0],[28.0,60.0],[23.0,59.0],[21.0,57.0],[21.0,55.3],[19.5,54.4],[16.5,54.4],[14.0,54.0],[11.0,54.3],[10.0,55.0],[10.5,57.5]],
        // Pontus Euxinus a Maeotisszal, Propontis
        [[29.0,41.25],[31.3,41.2],[33.3,42.0],[35.1,42.05],[36.3,41.3],[38.5,40.95],[40.2,41.0],[41.5,41.5],[41.6,42.4],[40.0,43.4],[38.0,44.5],[36.8,45.2],[35.4,45.0],[34.0,44.4],[33.4,44.6],[32.6,45.4],[33.5,46.1],[31.5,46.6],[30.6,46.0],[29.6,45.0],[28.7,44.2],[28.6,43.4],[27.9,42.7],[28.0,42.0]],
        [[35.0,45.6],[35.2,46.3],[38.0,47.0],[39.0,47.1],[37.8,46.0],[36.9,45.45]],
        [[27.0,40.5],[27.6,40.95],[28.9,40.95],[29.2,40.7],[28.0,40.4],[27.3,40.4]],
        // Sinus Arabicus, Sinus Persicus, Mare Caspium
        [[32.5,29.9],[33.2,28.4],[34.0,26.8],[34.9,25.0],[35.6,23.9],[37.2,21.0],[39.0,15.0],[41.5,15.0],[39.5,20.5],[37.2,24.5],[35.5,27.9],[35.0,29.5],[34.5,28.1],[34.2,27.8],[33.3,28.9],[32.7,29.9]],
        [[48.0,30.0],[49.5,30.1],[51.5,27.8],[55.0,26.8],[56.0,25.0],[51.0,24.3],[50.0,26.5],[48.2,29.3]],
        [[47.5,43.0],[49.5,40.5],[49.0,38.0],[51.0,36.8],[54.0,37.0],[53.0,42.0],[51.0,46.5],[48.0,46.0]],
        // Scandinavia
        [[11.5,58.0],[12.8,56.0],[13.0,55.4],[14.3,55.5],[16.5,56.5],[18.0,59.0],[17.2,61.0],[21.0,64.0],[24.0,75.0],[14.0,75.0],[12.0,66.0],[8.5,63.3],[5.0,62.0],[5.3,59.0],[7.5,58.0]],
        // Britannia, Hibernia
        [[1.4,51.15],[0.3,50.75],[-1.2,50.7],[-2.4,50.6],[-3.5,50.3],[-3.7,50.2],[-4.2,50.35],[-5.2,50.0],[-5.7,50.1],[-4.6,50.9],[-4.2,51.2],[-3.0,51.25],[-2.7,51.55],[-3.2,51.4],[-4.3,51.65],[-5.2,51.8],[-4.2,52.4],[-4.6,52.85],[-4.4,53.3],[-3.0,53.4],[-2.9,54.1],[-3.5,54.6],[-3.3,54.95],[-4.9,54.7],[-5.0,56.0],[-6.0,57.5],[-5.0,58.6],[-3.0,58.6],[-2.0,57.6],[-2.5,56.2],[-1.5,55.1],[-0.2,54.1],[0.1,53.5],[0.3,53.0],[1.3,52.93],[1.75,52.5],[1.3,51.85],[0.7,51.5],[1.4,51.35]],
        [[-6.0,52.2],[-9.8,51.5],[-10.0,53.5],[-8.5,54.3],[-8.0,55.2],[-6.0,55.2],[-5.6,54.5],[-6.1,53.4]],
        // Corsica, Sardinia, Baleares, Sicilia
        [[9.4,43.0],[8.6,42.4],[8.8,41.6],[9.2,41.4],[9.5,42.1]],
        [[9.2,41.25],[8.2,40.9],[8.4,39.0],[9.5,39.1],[9.8,40.5]],
        [[2.4,39.6],[3.1,39.95],[3.4,39.7],[3.0,39.3]],
        [[12.5,38.0],[15.6,38.2],[15.1,36.7]],
        // Creta, Cyprus, Euboea, Lesbos, Rhodus
        [[23.6,35.55],[24.7,35.45],[26.3,35.25],[25.7,34.95],[23.6,35.2]],
        [[32.3,35.0],[33.0,35.35],[34.5,35.65],[33.9,34.95],[32.9,34.6]],
        [[23.1,39.0],[24.2,38.6],[24.6,38.0],[23.7,38.5]],
        [[25.9,39.35],[26.5,39.3],[26.4,38.95],[26.0,39.05]],
        [[27.7,36.2],[28.2,36.5],[28.1,35.9]],
    ];
}

/** A birodalom határa: a kontinens (limes a Rajnánál, a Dunánál, Daciában, keleten és Afrikában) és Britannia. */
function game_empire_borders(): array
{
    return [
        [[3.0,52.7],[1.8,51.05],[0.0,50.3],[-3.0,49.5],[-12.0,48.8],[-12.0,33.7],[-7.0,33.7],[-5.0,33.7],[-3.5,34.2],[-2.0,34.4],[0.0,34.5],[2.0,34.7],[4.0,34.4],[5.5,34.2],[7.0,33.8],[8.5,33.0],[9.5,32.2],[10.5,31.0],[12.5,30.3],[14.0,30.1],[16.0,30.1],[18.5,29.5],[20.0,29.8],[22.0,30.6],[24.0,30.4],[26.0,30.0],[28.5,29.6],[30.0,28.8],[30.1,27.5],[30.8,26.2],[31.8,25.0],[32.2,23.7],[34.5,23.5],[36.4,23.5],[36.2,27.5],[37.0,29.4],[37.5,31.0],[38.0,32.5],[38.8,33.7],[40.0,34.2],[42.0,33.5],[44.0,31.8],[46.0,30.8],[47.6,29.8],[48.6,30.4],[47.2,32.5],[45.8,34.3],[45.6,35.6],[44.8,37.2],[45.2,38.8],[45.8,40.2],[44.8,41.2],[42.8,41.8],[41.8,42.7],[38.0,43.8],[34.0,43.6],[31.8,45.2],[30.8,46.4],[29.4,46.3],[28.2,45.6],[27.0,45.9],[26.2,46.5],[25.5,47.4],[24.0,47.7],[22.8,47.3],[21.9,46.5],[21.0,46.0],[20.3,45.3],[19.6,45.4],[19.0,46.0],[19.05,47.0],[19.15,47.5],[18.9,47.85],[17.8,47.8],[17.1,48.15],[16.4,48.35],[15.0,48.45],[13.5,48.65],[12.1,49.05],[11.3,49.0],[9.8,48.95],[9.4,49.7],[8.8,50.4],[8.0,50.4],[7.5,50.55],[7.0,51.0],[6.6,51.5],[6.1,51.95],[5.2,52.1],[4.4,52.3]],
        [[-6.5,49.6],[-1.5,50.1],[1.3,50.9],[2.5,52.0],[1.0,54.0],[-1.3,55.1],[-3.5,55.0],[-5.5,54.2],[-5.8,51.0]],
    ];
}

/**
 * Provinciák: név és néhány mintapont. Minden hexa ahhoz a provinciához tartozik,
 * amelyiknek a mintapontja a legközelebb esik hozzá. Új pont felvételével a határ eltolható.
 */
function game_empire_provinces(): array
{
    return [
        1 => ['Britannia', [[-1.5,52.5],[-2.5,54.3],[-4.0,50.6],[-1.2,51.2],[0.7,51.4],[0.6,52.6]]],
        ['Gallia Lugdunensis', [[-3.5,48.2],[-0.5,48.5],[1.6,48.6],[3.4,48.0],[4.4,46.5],[0.0,47.7],[1.6,47.8]]],
        ['Gallia Aquitania', [[-0.6,44.8],[0.3,46.4],[2.2,46.7],[2.8,45.2],[0.2,43.7],[0.9,45.4]]],
        ['Gallia Belgica', [[3.0,50.4],[4.4,49.4],[6.0,49.3],[5.6,48.3],[1.9,50.2]]],
        ['Gallia Narbonensis', [[2.6,43.3],[4.5,43.9],[5.8,43.6],[5.4,45.2],[1.5,43.4]]],
        ['Germania Inferior', [[5.4,51.6],[6.3,50.8]]],
        ['Germania Superior', [[7.8,49.8],[7.8,48.6],[6.3,47.3],[7.3,46.9],[9.0,49.2]]],
        ['Alpes', [[6.7,44.4],[6.9,45.3],[7.4,46.1]]],
        ['Raetia', [[9.7,46.9],[10.8,48.2],[9.7,48.0],[11.7,47.5]]],
        ['Noricum', [[13.5,47.3],[14.6,47.9],[14.5,46.9],[13.2,48.2]]],
        ['Pannonia Superior', [[16.4,47.6],[16.3,46.4],[15.9,45.5]]],
        ['Pannonia Inferior', [[18.4,46.8],[18.5,45.6],[18.3,47.5]]],
        ['Dalmatia', [[16.3,44.3],[18.0,43.8],[19.4,43.6],[15.4,44.8],[19.6,42.5]]],
        ['Dacia', [[23.5,46.2],[21.7,45.6],[24.2,44.7],[25.3,46.3],[26.0,45.2]]],
        ['Moesia Superior', [[21.3,43.8],[21.5,42.5],[22.3,44.0]]],
        ['Moesia Inferior', [[25.0,43.3],[27.4,43.7],[28.6,45.4],[23.7,43.4],[30.3,46.2]]],
        ['Thracia', [[25.5,42.0],[26.9,41.4],[24.2,42.0],[27.3,42.1]]],
        ['Macedonia', [[22.0,41.0],[23.6,41.0],[20.4,41.0],[22.0,39.7]]],
        ['Epirus', [[20.6,39.5],[21.2,38.8]]],
        ['Achaia', [[22.3,37.6],[22.6,38.6],[23.9,38.1],[24.2,38.5]]],
        ['Italia', [[11.2,44.0],[9.2,45.2],[12.3,46.0],[12.7,42.6],[14.6,41.5],[16.5,40.8],[16.3,39.2],[8.3,44.4],[7.9,45.2],[10.5,45.9]]],
        ['Sicilia', [[14.2,37.6]]],
        ['Sardinia et Corsica', [[9.0,40.0],[9.1,42.2]]],
        ['Hispania Tarraconensis', [[-8.0,42.6],[-4.0,42.3],[-1.0,41.7],[1.5,41.7],[-3.0,40.3],[-0.9,39.3],[-2.3,38.6],[-1.5,37.9],[3.0,39.6]]],
        ['Lusitania', [[-8.2,39.5],[-6.2,39.6],[-5.9,40.7],[-8.2,38.2]]],
        ['Baetica', [[-5.3,37.4],[-4.0,37.3],[-5.3,38.4],[-6.6,37.7]]],
        ['Mauretania Tingitana', [[-5.5,34.7],[-4.0,34.8]]],
        ['Mauretania Caesariensis', [[3.0,36.0],[0.0,35.3],[5.0,35.6],[-1.5,34.8]]],
        ['Africa Proconsularis', [[9.5,36.0],[9.5,34.2],[7.2,36.1],[6.8,34.8],[12.0,31.8],[15.5,30.9]]],
        ['Creta et Cyrenaica', [[21.5,32.0],[23.2,31.6],[20.6,30.8],[24.8,35.2]]],
        ['Aegyptus', [[30.6,30.4],[31.0,28.3],[32.7,26.2],[26.8,30.7],[33.5,24.8],[33.0,30.4]]],
        ['Arabia Petraea', [[36.2,30.6],[34.9,29.8],[36.7,32.2],[34.0,29.0]]],
        ['Iudaea', [[35.0,31.7],[35.2,32.6]]],
        ['Syria', [[36.6,34.0],[37.4,35.5],[39.4,34.9],[37.6,36.6],[36.0,33.4]]],
        ['Cilicia', [[35.0,37.1],[33.4,36.6]]],
        ['Cyprus', [[33.2,35.0]]],
        ['Lycia et Pamphylia', [[29.8,36.7],[31.0,37.1]]],
        ['Asia', [[28.0,38.3],[29.5,38.6],[27.3,39.6],[28.1,37.4],[28.0,36.3]]],
        ['Bithynia et Pontus', [[30.0,40.5],[32.6,41.3],[35.3,41.4],[28.8,40.1]]],
        ['Galatia', [[32.5,39.5],[31.6,38.2],[33.9,40.2]]],
        ['Cappadocia', [[35.5,38.6],[38.0,39.2],[37.5,40.5],[39.8,40.5],[41.3,41.3]]],
        ['Armenia', [[42.5,39.8],[44.2,40.0],[42.2,38.9],[44.4,39.0]]],
        ['Mesopotamia', [[40.0,36.8],[41.8,36.0],[43.6,33.4],[46.0,31.7],[41.0,34.9]]],
        ['Assyria', [[43.9,36.3],[45.0,35.0]]],
    ];
}

/**
 * Tájak: [terep, esély százalékban, sugár km-ben, gerincvonal pontjai].
 * Az első találat számít, ezért a hegységek állnak elöl.
 */
function game_gallia_regions(): array
{
    return [
        ['mountain', 82, 65, [[7.3,44.1],[6.8,45.2],[7.6,46.1],[9.5,46.6],[12.0,47.0],[14.0,47.2]]], // Alpes
        ['mountain', 82, 36, [[-1.3,43.0],[0.6,42.7],[2.4,42.5]]],                          // Pyrenaei
        ['mountain', 62, 50, [[2.8,45.6],[2.9,44.9],[3.7,44.3]]],                           // Arvernia, Cebenna
        ['mountain', 70, 24, [[5.8,46.3],[7.0,47.2]]],                                      // Iura
        ['mountain', 65, 22, [[6.9,47.9],[7.2,48.5]]],                                      // Vosegus
        ['mountain', 60, 30, [[-7.0,42.9],[-3.5,43.0]]],                                    // Cantabria
        ['mountain', 50, 28, [[-6.0,40.3],[-3.3,41.1]]],                                    // Carpetania
        ['mountain', 50, 30, [[-2.8,42.0],[-1.2,40.4]]],                                    // Idubeda
        ['mountain', 65, 28, [[-4.8,36.9],[-2.6,37.2]]],                                    // Solorius mons
        ['mountain', 60, 32, [[8.5,44.5],[10.5,44.2],[13.0,42.7],[14.5,41.4],[16.0,40.0],[16.2,38.8]]], // Appenninus
        ['mountain', 45, 30, [[-4.0,52.3],[-3.5,53.0]]],                                    // Cambria
        ['mountain', 40, 24, [[-2.1,53.5],[-2.4,54.7]]],                                    // Pennini
        ['mountain', 62, 45, [[14.8,45.4],[16.5,44.2],[18.5,43.2],[20.0,42.4]]],            // Dalmatia hegyei
        ['mountain', 60, 36, [[20.4,41.3],[21.2,40.0],[21.8,38.9]]],                        // Pindus
        ['mountain', 50, 24, [[22.2,37.8],[22.4,37.0]]],                                    // Peloponnesus
        ['mountain', 60, 28, [[22.6,43.3],[24.5,42.75],[26.5,42.8]]],                       // Haemus
        ['mountain', 55, 26, [[23.3,41.9],[24.8,41.6]]],                                    // Rhodope
        ['mountain', 72, 42, [[22.6,45.3],[24.5,45.5],[25.8,45.6],[25.4,47.0]]],            // Carpates
        ['mountain', 66, 42, [[29.9,36.9],[31.5,37.3],[33.5,36.9],[35.5,37.8],[38.0,38.0],[41.0,38.3]]], // Taurus
        ['mountain', 62, 34, [[33.0,41.3],[36.5,40.6],[39.5,40.6],[41.5,41.0]]],            // Pontus hegyei
        ['mountain', 65, 70, [[41.5,39.5],[44.5,39.8]]],                                    // Armenia
        ['mountain', 65, 40, [[43.5,37.4],[45.2,36.2],[46.0,34.8]]],                        // Zagrus
        ['mountain', 55, 22, [[35.9,33.3],[36.2,34.4]]],                                    // Libanus
        ['mountain', 55, 35, [[-5.2,33.9],[-3.5,34.7]]],                                    // Atlas
        ['mountain', 50, 32, [[0.5,34.8],[3.5,35.0],[6.5,35.3],[8.3,35.5]]],                // Aurasius
        ['mountain', 50, 26, [[34.0,28.6],[35.5,30.4]]],                                    // Sinai, Petra
        ['mountain', 45, 40, [[32.9,27.6],[34.2,25.0]]],                                    // Porphyrites
        ['forest', 75, 55, [[4.6,49.9],[6.2,50.2]]],                                        // Arduenna silva
        ['forest', 75, 60, [[8.3,48.2],[9.0,49.9],[11.5,50.5]]],                            // Hercynia silva
        ['forest', 60, 34, [[1.4,47.9],[2.5,47.9]]],                                        // A carnutesek erdeje
        ['forest', 55, 30, [[4.0,47.1],[4.1,47.3]]],                                        // Morvan, Bibracte
        ['forest', 50, 30, [[0.3,48.5],[0.9,48.6]]],                                        // Perche
        ['forest', 50, 30, [[-3.5,48.25],[-2.2,48.05]]],                                    // Armorica belseje
        ['forest', 50, 60, [[15.5,46.6],[17.5,46.2]]],                                      // Pannonia erdői
        ['forest', 55, 60, [[19.5,44.2],[21.5,43.8]]],                                      // Moesia erdői
        ['forest', 55, 70, [[22.5,46.3],[24.5,46.6]]],                                      // Dacia erdői
        ['forest', 45, 60, [[-1.0,51.0],[0.2,51.2]]],                                       // Anderida silva
        ['forest', 40, 35, [[36.0,41.0],[41.0,41.3]]],                                      // Pontus erdői
    ];
}

/** Földrajzi hely -> síkbeli pont a rács saját tengelyein (egység: a hexa oldala). */
function game_gallia_point(float $lon, float $lat): array
{
    $x = ($lon - GAME_GALLIA_HOME_LON) * 111.32 * cos(deg2rad(GAME_GALLIA_HOME_LAT)) / GAME_GALLIA_KM_PER_UNIT;
    $y = (GAME_GALLIA_HOME_LAT - $lat) * 111.32 / GAME_GALLIA_KM_PER_UNIT;
    $a = deg2rad(GAME_GALLIA_YAW);
    return [$x * cos($a) + $y * sin($a), $y * cos($a) - $x * sin($a)];
}

/** Egy hexa közepe a rács tengelyein. */
function game_gallia_hex(int $q, int $r): array
{
    return [sqrt(3) * ($q - 50 + ($r - 50) / 2), 1.5 * ($r - 50)];
}

/**
 * Soronként (r) a partvonal metszéspontjai növekvő sorrendben.
 * Egy hexa szárazföld, ha tőle balra páratlan számú metszéspont van.
 * A rácson túli sorok csak a térkép szélének kirajzolásához kellenek.
 */
function game_gallia_rows(): array
{
    static $rows = null;
    if ($rows !== null) return $rows;
    $coasts = array_map(static fn (array $c): array => array_map(static fn (array $p): array => game_gallia_point($p[0], $p[1]), $c), game_gallia_coasts());
    $rows = [];
    for ($r = GAME_MAP_ROW_MIN; $r <= GAME_MAP_ROW_MAX; $r++) {
        // Az apró eltolás miatt a sor sosem megy át pontosan egy csúcson.
        $y = 1.5 * ($r - 50) + 0.00137;
        $row = [];
        foreach ($coasts as $coast) {
            $count = count($coast);
            for ($i = 0; $i < $count; $i++) {
                [$x1, $y1] = $coast[$i];
                [$x2, $y2] = $coast[($i + 1) % $count];
                if (($y1 > $y) !== ($y2 > $y)) $row[] = round($x1 + ($y - $y1) * ($x2 - $x1) / ($y2 - $y1), 2);
            }
        }
        sort($row);
        $rows[$r] = $row;
    }
    return $rows;
}

function game_gallia_is_sea(int $q, int $r): bool
{
    $x = sqrt(3) * ($q - 50 + ($r - 50) / 2);
    $crossings = 0;
    foreach (game_gallia_rows()[$r] ?? [] as $edge) if ($edge < $x) $crossings++;
    return $crossings % 2 === 0;
}

/** Melyik sokszög belsejébe esik a pont (páros-páratlan szabály). */
function game_polygons_contain(array $polygons, float $x, float $y): bool
{
    foreach ($polygons as $polygon) {
        $inside = false;
        for ($i = 0, $j = count($polygon) - 1; $i < count($polygon); $j = $i++) {
            [$x1, $y1] = $polygon[$i];
            [$x2, $y2] = $polygon[$j];
            if (($y1 > $y) !== ($y2 > $y) && $x < $x1 + ($y - $y1) * ($x2 - $x1) / ($y2 - $y1)) $inside = !$inside;
        }
        if ($inside) return true;
    }
    return false;
}

/**
 * A játszható hexák: [r => [q => provincia sorszáma]]. Ami nincs benne, az tenger vagy
 * a birodalmon kívüli föld.
 */
function game_empire_hexes(): array
{
    static $hexes = null;
    if ($hexes !== null) return $hexes;
    // A számítás fél másodperc, ezért az eredmény fájlba kerül; e fájl módosításakor magától újraszámolódik.
    $cache = dirname(__DIR__, 2) . '/data/terkep-gyorsitotar.json';
    $stamp = md5_file(__FILE__);
    $saved = is_file($cache) ? json_decode((string) file_get_contents($cache), true) : null;
    if (is_array($saved) && ($saved['stamp'] ?? '') === $stamp && !empty($saved['hexes'])) return $hexes = $saved['hexes'];
    $project = static fn (array $p): array => game_gallia_point($p[0], $p[1]);
    $borders = array_map(static fn (array $b): array => array_map($project, $b), game_empire_borders());
    $seeds = [];
    foreach (game_empire_provinces() as $id => [, $points]) foreach ($points as $p) $seeds[] = [...$project($p), $id];
    $xs = array_merge(...array_map(static fn (array $b): array => array_column($b, 0), $borders));
    $ys = array_merge(...array_map(static fn (array $b): array => array_column($b, 1), $borders));
    $hexes = [];
    for ($r = (int) floor(min($ys) / 1.5) + 50; $r <= max($ys) / 1.5 + 51; $r++) {
        $first = (int) floor(min($xs) / sqrt(3) + 50 - ($r - 50) / 2);
        $last = (int) ceil(max($xs) / sqrt(3) + 50 - ($r - 50) / 2);
        for ($q = $first; $q <= $last; $q++) {
            if (game_gallia_is_sea($q, $r)) continue;
            [$x, $y] = game_gallia_hex($q, $r);
            if (!game_polygons_contain($borders, $x, $y)) continue;
            // Enyhe hullámzás, hogy a provinciahatár ne legyen vonalzóval húzott.
            $wx = $x + 0.7 * sin($y * 0.6);
            $wy = $y + 0.7 * sin($x * 0.55 + 1);
            $best = INF; $province = 0;
            foreach ($seeds as [$sx, $sy, $id]) {
                $d = ($wx - $sx) ** 2 + ($wy - $sy) ** 2;
                if ($d < $best) { $best = $d; $province = $id; }
            }
            $hexes[$r][$q] = $province;
        }
    }
    // Ha a mappa nem írható, a játék gyorsítótár nélkül is működik.
    @file_put_contents($cache, json_encode(['stamp' => $stamp, 'hexes' => $hexes], JSON_FORCE_OBJECT), LOCK_EX);
    return $hexes;
}

/** A hexa provinciájának sorszáma, vagy 0, ha a birodalmon kívül esik. */
function game_empire_province(int $q, int $r): int
{
    return game_empire_hexes()[$r][$q] ?? 0;
}

/** A provinciák tömören a böngészőnek: soronként [első q, hossz, provincia] szakaszok. */
function game_empire_runs(): array
{
    $rows = [];
    foreach (game_empire_hexes() as $r => $row) {
        $runs = [];
        foreach ($row as $q => $id) {
            $last = count($runs) - 1;
            if ($last >= 0 && $runs[$last][2] === $id && $runs[$last][0] + $runs[$last][1] === $q) $runs[$last][1]++;
            else $runs[] = [$q, 1, $id];
        }
        $rows[$r] = $runs;
    }
    return $rows;
}

/** Egy szárazföldi hexa terepe: a tájra jellemző eséllyel hegy vagy erdő, egyébként vegyes vidék. */
function game_gallia_terrain(int $q, int $r): string
{
    static $regions = null;
    $regions ??= array_map(static fn (array $g): array => [$g[0], $g[1], $g[2] / GAME_GALLIA_KM_PER_UNIT, array_map(static fn (array $p): array => game_gallia_point($p[0], $p[1]), $g[3])], game_gallia_regions());
    [$x, $y] = game_gallia_hex($q, $r);
    // Délen kevés az erdő: a sivatag peremén már csak ligetek akadnak.
    $a = deg2rad(GAME_GALLIA_YAW);
    $lat = GAME_GALLIA_HOME_LAT - ($x * sin($a) + $y * cos($a)) * GAME_GALLIA_KM_PER_UNIT / 111.32;
    $woods = $lat > 43 ? 18 : ($lat > 36.5 ? 12 : 3);
    foreach ($regions as [$terrain, $chance, $radius, $line]) {
        for ($i = 1; $i < count($line); $i++) {
            [$ax, $ay] = $line[$i - 1];
            $dx = $line[$i][0] - $ax;
            $dy = $line[$i][1] - $ay;
            $t = max(0.0, min(1.0, (($x - $ax) * $dx + ($y - $ay) * $dy) / ($dx * $dx + $dy * $dy)));
            if (hypot($x - $ax - $t * $dx, $y - $ay - $t * $dy) > $radius) continue;
            if (random_int(1, 100) <= $chance) return $terrain;
            return random_int(1, 100) <= $woods * 2 ? 'forest' : 'plains';
        }
    }
    $roll = random_int(1, 100);
    return $roll <= $woods ? 'forest' : ($roll <= $woods + 4 ? 'mountain' : 'plains');
}

/** v9 -> v10: a régi, csak Galliát ábrázoló térkép lépése; a munkát ma már a v11 végzi el. */
function player_game_migrate_v9_to_v10(PDO $pdo): void
{
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([10]);
}

/**
 * v10 -> v11: a térkép az egész birodalomra kiterjed.
 * A felfedezett mezők, az úton lévő szakaszok céljai és a helyőrségek terepe nem változik.
 * A birodalmon kívülre vagy tengerbe eső ismeretlen helyőrségek a legközelebbi szabad helyre költöznek.
 */
function player_game_migrate_v10_to_v11(PDO $pdo): void
{
    $kept = "(discovered=1 OR is_home=1 OR EXISTS(SELECT 1 FROM map_expeditions e WHERE e.q=map_hexes.q AND e.r=map_hexes.r))";
    $pdo->exec("DELETE FROM map_hexes WHERE terrain<>'garrison' AND NOT $kept");
    $occupied = [];
    foreach ($pdo->query('SELECT q,r FROM map_hexes')->fetchAll(PDO::FETCH_NUM) as [$q, $r]) $occupied[(int) $r][(int) $q] = true;
    $insert = $pdo->prepare('INSERT INTO map_hexes(q,r,terrain,discovered,is_home,npc_name,place_name) VALUES(?,?,?,0,0,?,?)');
    $free = [];
    foreach (game_empire_hexes() as $r => $row) {
        foreach ($row as $q => $province) {
            if (isset($occupied[$r][$q])) continue;
            $terrain = game_gallia_terrain($q, $r);
            $insert->execute([$q, $r, $terrain, '', $terrain === 'forest' ? player_game_roman_name('forest') : '']);
            $free[] = [$q, $r];
        }
    }

    $garrisons = $pdo->query("SELECT q,r,npc_name,place_name FROM map_hexes WHERE terrain='garrison' AND NOT $kept")->fetchAll(PDO::FETCH_NUM);
    $taken = array_map(static fn (array $h): array => [(int) $h[0], (int) $h[1]], $pdo->query("SELECT q,r FROM map_hexes WHERE terrain='garrison'")->fetchAll(PDO::FETCH_NUM));
    $distance = static fn (int $q, int $r, int $q2, int $r2): int => max(abs($q - $q2), abs($r - $r2), abs(($q + $r) - ($q2 + $r2)));
    foreach ($garrisons as [$q, $r, $npc, $place]) {
        $q = (int) $q; $r = (int) $r;
        if (game_empire_province($q, $r)) continue;
        $best = null; $bestDistance = PHP_INT_MAX;
        foreach ($free as [$fq, $fr]) {
            $d = $distance($q, $r, $fq, $fr);
            if ($d >= $bestDistance) continue;
            foreach ($taken as [$tq, $tr]) if ([$tq, $tr] !== [$q, $r] && $distance($fq, $fr, $tq, $tr) < 3) continue 2;
            $best = [$fq, $fr]; $bestDistance = $d;
        }
        if ($best === null) continue;
        $taken[] = $best;
        $pdo->prepare("UPDATE map_hexes SET terrain='garrison',npc_name=?,place_name=? WHERE q=? AND r=?")->execute([$npc, $place, $best[0], $best[1]]);
        $pdo->prepare('UPDATE npc_garrisons SET q=?,r=? WHERE q=? AND r=?')->execute([$best[0], $best[1], $q, $r]);
        $pdo->prepare('DELETE FROM map_hexes WHERE q=? AND r=?')->execute([$q, $r]);
    }
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([11]);
}
