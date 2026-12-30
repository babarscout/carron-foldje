<?php
declare(strict_types=1);

// ================================================================
// CSP-NKÉNT FIZETHETŐ MUNKÁK, ÉS A JÁTÉK ALAPHELYZETBE ÁLLÍTÁSA
// Ami egynél több CSP-be kerül, azt részletekben is ki lehet fizetni: minden
// gombnyomás egy CSP. A befizetett rész a work_progress táblában marad, így a
// munka bármikor félbehagyható, és később onnan folytatható.
// ================================================================

function game_step_paid(PDO $pdo, string $job): int
{
    $q = $pdo->prepare('SELECT paid FROM work_progress WHERE job=?');
    $q->execute([$job]);
    return (int) $q->fetchColumn();
}

/**
 * Egy CSP befizetése. Igazat ad, ha ezzel a munka teljesen ki van fizetve; ilyenkor a számláló törlődik.
 * Ha közben olcsóbb lett a munka, a már befizetett rész is elég lehet.
 */
function game_pay_step(PDO $pdo, string $job, int $cost): bool
{
    $paid = game_step_paid($pdo, $job);
    if (game_free_work()) $cost = 0;
    if ($paid < $cost) {
        game_spend($pdo, 'csp', 1, 'Elfogyott a CSP. A munka megmarad, holnap folytathatod.');
        $paid++;
    }
    if ($paid >= $cost) {
        $pdo->prepare('DELETE FROM work_progress WHERE job=?')->execute([$job]);
        return true;
    }
    $pdo->prepare('INSERT INTO work_progress(job,paid) VALUES(?,?) ON CONFLICT(job) DO UPDATE SET paid=excluded.paid')->execute([$job, $paid]);
    return false;
}

/** Az alapanyag a munka első gombnyomásakor fogy el. @param array<string,int> $items tárgy => darab */
function game_take_materials(PDO $pdo, string $job, array $items): void
{
    if (game_free_work() || game_step_paid($pdo, $job) > 0) return;
    foreach ($items as $slug => $n) {
        if ($n < 1) continue;
        $q = $pdo->prepare('UPDATE items SET qty=qty-? WHERE slug=? AND qty>=?');
        $q->execute([$n, $slug, $n]);
        if ($q->rowCount() === 1) continue;
        $name = $pdo->prepare('SELECT name FROM items WHERE slug=?');
        $name->execute([$slug]);
        throw new RuntimeException('Nincs elég alapanyag: ' . $n . ' ' . mb_strtolower((string) $name->fetchColumn()) . ' kell.');
    }
}

/** Admin módban a fejlesztések ingyenesek és azonnal elkészülnek. Az index.php kapcsolja be egy-egy műveletre (FREE_ACTIONS). */
function game_free_work(?bool $on = null): bool
{
    static $free = false;
    return $free = $on ?? $free;
}

// ---------------------------------------------------------------- Alaphelyzet

/**
 * Új játék kezdése ugyanazzal a fiókkal: 0. nap, két nyolcfős szakasz, csak a kezdő térkép.
 * A régi mentés átkerül a data/player_backups mappába. Hívás előtt minden nyitott kapcsolatot le kell zárni.
 * @return string a félretett mentés fájlneve
 */
function player_game_reset(string $gameKey): string
{
    $path = player_game_path($gameKey);
    if (!is_file($path)) throw new RuntimeException('A játékmentés nem található.');
    $dir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'player_backups';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('A mentések mappája nem hozható létre.');
    $name = 'alaphelyzet-elott-' . date('Y-m-d-His') . '-' . bin2hex(random_bytes(3)) . '.sqlite';
    $kept = $dir . DIRECTORY_SEPARATOR . $name;
    gc_collect_cycles();
    if (!@rename($path, $kept)) throw new RuntimeException('A mentés most használatban van. Zárd be a játék többi lapját, és próbáld újra.');
    try {
        player_game_create($gameKey);
    } catch (Throwable $error) {
        if (!is_file($path)) rename($kept, $path);
        throw $error;
    }
    return $name;
}

// ---------------------------------------------------------------- v13 -> v14

function player_game_v14_schema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE work_progress(job TEXT PRIMARY KEY,paid INTEGER NOT NULL CHECK(paid>0))');
    // Az állat megmaradt életereje, 1 = sértetlen. A sebzett állat a következő rohamnál is sebzett marad.
    $pdo->exec('ALTER TABLE forest_encounters ADD COLUMN life REAL NOT NULL DEFAULT 1');
    // Az erdei és hegyi úton is több ló vihető.
    $pdo->exec('CREATE TABLE journey_horses(horse_id INTEGER PRIMARY KEY,FOREIGN KEY(horse_id) REFERENCES horses(id) ON DELETE CASCADE)');
    $pdo->exec("INSERT INTO journey_horses SELECT horse_id FROM journey WHERE status='active' AND horse_id IN (SELECT id FROM horses)");
    $pdo->exec('UPDATE journey SET horse_id=NULL');
}

function player_game_migrate_v13_to_v14(PDO $pdo): void
{
    player_game_v14_schema($pdo);
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([14]);
}
