<?php
declare(strict_types=1);

// ================================================================
// LEVELEK
// Csak a legfontosabb hírek: betörések, kutatások, hazatérő hadjáratok, római levelek, elmaradt zsold.
// A többi a naplóba megy (game_log_event). Egy levél a következő belépéskor vagy kattintáskor egyszer
// a képernyő közepén nyílik meg (popped), utána a bal felső borítéknál olvasható.
// ================================================================

/** Ennyi levél marad meg. */
const GAME_MAIL_KEEP = 40;

/**
 * kind: raid, alarm, research, rome, campaign, urgent, warn, story; ettől függ az ikonja.
 * page: hová visz a gombja; data: raid esetén a teljes csatajelentés.
 */
function game_mail(PDO $pdo, string $at, string $kind, string $title, string $body, string $page = '', array $data = []): void
{
    $day = game_state_int($pdo, 'day_counter');
    $pdo->prepare('INSERT INTO letters(day,at,kind,title,body,page,data) VALUES(?,?,?,?,?,?,?)')->execute([$day, $at, $kind, $title, $body, $page, $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : '']);
    $pdo->exec('DELETE FROM letters WHERE id<=(SELECT MAX(id) FROM letters)-' . GAME_MAIL_KEEP);
    // A részletes csatajelentésből három elég, a régebbieknél az összefoglaló marad.
    $pdo->exec("UPDATE letters SET data='' WHERE data<>'' AND id NOT IN (SELECT id FROM letters WHERE data<>'' ORDER BY id DESC LIMIT 3)");
}

/** A felületnek: a csatajelentés nélkül, legfrissebb elöl. */
function game_mail_list(PDO $pdo): array
{
    return $pdo->query("SELECT id,day,at,kind,title,body,page,popped,seen,data<>'' report FROM letters ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
}

/** Egy levél megnyitása: olvasottá válik. */
function game_mail_open(PDO $pdo, int $id): array
{
    $q = $pdo->prepare('SELECT * FROM letters WHERE id=?');
    $q->execute([$id]);
    $l = $q->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('Ez a levél már nincs meg.');
    $pdo->prepare('UPDATE letters SET popped=1,seen=1 WHERE id=?')->execute([$id]);
    $l['data'] = $l['data'] !== '' ? json_decode($l['data'], true) : null;
    return $l;
}

/** A betörés jelentése rövid szövegként. */
function game_raid_story(array $r): string
{
    $text = $r['demo'] ? ($r['won'] ? 'Az őrség elűzte a magányos portyázót.' : 'A magányos portyázó átjutott az őrségen.')
        : ($r['won'] ? 'Visszavertétek a támadást' : 'A támadók betörtek a helyőrségbe') . ': ' . $r['tribe'] . ', ' . $r['strength'] . ' harcos, közülük ' . $r['slain'] . ' elesett.';
    $text .= ($r['won'] ? ' Eredmény: ' : ' Veszteség: ') . implode(', ', $r['lines']) . '.';
    return $text . ($r['wounded'] ? ' Kórházba került: ' . implode(', ', array_column($r['wounded'], 'name')) . '.' : ' Senki sem került kórházba.');
}

// ---------------------------------------------------------------- v23 -> v24

function player_game_v24_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE letters(id INTEGER PRIMARY KEY AUTOINCREMENT,day INTEGER NOT NULL,at TEXT NOT NULL,kind TEXT NOT NULL,title TEXT NOT NULL,body TEXT NOT NULL,page TEXT NOT NULL DEFAULT '',data TEXT NOT NULL DEFAULT '',popped INTEGER NOT NULL DEFAULT 0,seen INTEGER NOT NULL DEFAULT 0)");
}

function player_game_v24_content(PDO $pdo): void
{
    $add = $pdo->prepare('INSERT OR IGNORE INTO game_buildings(building_key,name,level,base_capacity,capacity_per_level,unlocked) VALUES(?,?,0,0,0,1)');
    foreach (['research' => 'Kutatósátor', 'bath' => 'Fürdőház', 'sawmill' => 'Fűrésztelep'] as $key => $name) $add->execute([$key, $name]);
    game_set_state($pdo, 'research', json_encode(['done' => [], 'run' => []]));
}

function player_game_migrate_v23_to_v24(PDO $pdo): void
{
    player_game_v24_schema($pdo);
    player_game_v24_content($pdo);
    // A favágás már egyben fizetendő: a megkezdett befizetés visszajár.
    $paid = (int) $pdo->query("SELECT COALESCE(SUM(paid),0) FROM work_progress WHERE job LIKE 'wood:%'")->fetchColumn();
    $pdo->exec("DELETE FROM work_progress WHERE job LIKE 'wood:%'");
    if ($paid) game_set_state($pdo, 'csp', (string) (game_state_int($pdo, 'csp') + $paid));
    // A legutóbbi betörés jelentése is levél lesz; ha még nem láttad, középen is megjelenik.
    $raid = $pdo->query("SELECT id,arrive_at,report FROM raids WHERE status IN ('won','lost') AND report IS NOT NULL ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($raid && $r = json_decode((string) $raid['report'], true)) {
        game_mail($pdo, (string) $raid['arrive_at'], 'raid', $r['won'] ? 'Visszavert barbár betörés' : 'Barbárok törtek be a helyőrségbe', game_raid_story($r), 'defence', $r);
        if (game_state_int($pdo, 'raid_seen') >= (int) $raid['id']) $pdo->exec('UPDATE letters SET popped=1,seen=1');
    }
    $pdo->prepare('INSERT INTO game_schema_migrations(version) VALUES (?)')->execute([24]);
}
