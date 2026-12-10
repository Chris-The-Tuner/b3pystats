<?php
/*
 * b3pystats push endpoint: the xlrsync plugin of each b3py bot POSTs its changes here.
 * Signed string: "b3pystats\n<server id>\n<timestamp>\n<nonce>\n<sha256(body)>", HMAC-SHA256 with the server key.
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

const MAX_BODY = 16 * 1024 * 1024;
const MAX_JSON = 64 * 1024 * 1024;

function answer(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

function fail(int $status, string $error): never
{
    answer($status, ['ok' => false, 'error' => $error]);
}

function cast($v, string $type)
{
    return match ($type) {
        'i' => (int)$v,
        'f' => (float)$v,
        default => mb_substr((string)$v, 0, 64),
    };
}

try {
    $cfg = cfg();
} catch (Throwable $e) {
    fail(500, 'server misconfigured');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    fail(405, 'POST only');
}

// ------------------------------------------------------------------ authentication
$sid = (string)($_SERVER['HTTP_X_B3_SERVER'] ?? '');
$ts = (string)($_SERVER['HTTP_X_B3_TIME'] ?? '');
$nonce = (string)($_SERVER['HTTP_X_B3_NONCE'] ?? '');
$sig = strtolower((string)($_SERVER['HTTP_X_B3_SIGNATURE'] ?? ''));
$server = $cfg['servers'][$sid] ?? null;
if ($server === null) {
    fail(403, 'unknown server id');
}
if (strlen((string)$server['key']) < 32) {
    fail(500, 'key in config.php is missing or shorter than 32 characters');
}
if (!ctype_digit($ts) || abs(time() - (int)$ts) > (int)$cfg['max_clock_skew']) {
    fail(401, 'timestamp out of range (check the clocks / NTP)');
}
if (!preg_match('/^[0-9a-f]{16,64}$/', $nonce) || !preg_match('/^[0-9a-f]{64}$/', $sig)) {
    fail(401, 'bad signature headers');
}
$body = file_get_contents('php://input', false, null, 0, MAX_BODY + 1);
if ($body === false || strlen($body) > MAX_BODY) {
    fail(413, 'request too large');
}
$expected = hash_hmac('sha256', implode("\n", ['b3pystats', $sid, $ts, $nonce, hash('sha256', $body)]),
                      (string)$server['key']);
if (!hash_equals($expected, $sig)) {
    fail(401, 'unauthorized (key differs?)');
}

$pdo = db();
try {
    $pdo->prepare('INSERT INTO nonces (nonce, time) VALUES (?, ?)')->execute([$nonce, time()]);
} catch (PDOException $e) {
    fail(401, 'nonce already used');
}

if (($_SERVER['HTTP_X_B3_GZIP'] ?? '') === '1') {
    if (!function_exists('gzdecode')) {
        fail(400, 'PHP zlib missing - set "gzip": false in plugin_xlrsync.json');
    }
    $body = @gzdecode($body, MAX_JSON);
    if ($body === false) {
        fail(400, 'bad gzip data');
    }
}
$data = json_decode($body, true);
if (!is_array($data) || ($data['v'] ?? 0) !== 1) {
    fail(400, 'bad payload or unsupported protocol version - update b3pystats');
}

// ------------------------------------------------------------------ store
$now = time();
$full = false;
$pdo->beginTransaction();
try {
    $pdo->prepare('DELETE FROM nonces WHERE time < ?')->execute([$now - 3600]);

    $epoch = mb_substr((string)($data['epoch'] ?? ''), 0, 32);
    $row = q1('SELECT epoch, last_map FROM servers WHERE id = ?', [$sid]);
    if ($row === null || $row['epoch'] !== $epoch) {
        // new server or the bot's database was replaced: drop the old copy and ask for everything
        foreach (array_merge(array_keys(SYNC_TABLES), LOCAL_TABLES) as $t) {
            $pdo->prepare("DELETE FROM $t WHERE server = ?")->execute([$sid]);
        }
        $pdo->prepare('INSERT OR REPLACE INTO servers (id, epoch, last_push, last_map, status) VALUES (?, ?, 0, \'\', \'{}\')')
            ->execute([$sid, $epoch]);
        $row = ['epoch' => $epoch, 'last_map' => ''];
        $full = true;
    }

    // rows
    $rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
    $today = date('Y-m-d');
    $hist = $pdo->prepare('INSERT INTO history (server, player_id, day, skill, kills, deaths) VALUES (?,?,?,?,?,?)
                           ON CONFLICT(server, player_id, day) DO UPDATE
                           SET skill = excluded.skill, kills = excluded.kills, deaths = excluded.deaths');
    foreach (SYNC_TABLES as $name => $t) {
        if (empty($rows[$name]) || !is_array($rows[$name])) {
            continue;
        }
        $cols = $t['keys'] + $t['cols'];
        $st = $pdo->prepare("INSERT OR REPLACE INTO $name (server, " . implode(', ', array_keys($cols))
                            . ') VALUES (?' . str_repeat(', ?', count($cols)) . ')');
        foreach ($rows[$name] as $r) {
            if (!is_array($r)) {
                continue;
            }
            $vals = [$sid];
            foreach ($cols as $c => $type) {
                $vals[] = cast($r[$c] ?? 0, $type);
            }
            $st->execute($vals);
            if ($name === 'players') {
                $hist->execute([$sid, (int)$r['id'], $today, (float)($r['skill'] ?? 0), (int)($r['kills'] ?? 0),
                                (int)($r['deaths'] ?? 0)]);
            }
        }
    }

    // deletes
    $deletes = is_array($data['deletes'] ?? null) ? $data['deletes'] : [];
    foreach (SYNC_TABLES as $name => $t) {
        if (empty($deletes[$name]) || !is_array($deletes[$name])) {
            continue;
        }
        $keys = $t['keys'];
        $where = implode(' AND ', array_map(fn($k) => "$k = ?", array_keys($keys)));
        $st = $pdo->prepare("DELETE FROM $name WHERE server = ? AND $where");
        foreach ($deletes[$name] as $k) {
            $k = is_array($k) ? array_values($k) : [$k];
            if (count($k) !== count($keys)) {
                continue;
            }
            $vals = [$sid];
            $i = 0;
            foreach ($keys as $type) {
                $vals[] = cast($k[$i++], $type);
            }
            $st->execute($vals);
            if ($name === 'players') {
                $pdo->prepare('DELETE FROM history WHERE server = ? AND player_id = ?')->execute([$sid, $vals[1]]);
            }
        }
    }

    // status: map, players online
    $status = is_array($data['server'] ?? null) ? $data['server'] : [];
    $clean = [
        'hostname' => mb_substr((string)($status['hostname'] ?? ''), 0, 120),
        'map' => mb_substr((string)($status['map'] ?? ''), 0, 64),
        'gametype' => mb_substr((string)($status['gametype'] ?? ''), 0, 16),
        'address' => mb_substr((string)($status['address'] ?? ''), 0, 64),
        'version' => mb_substr((string)($status['version'] ?? ''), 0, 16),
        'xlr_active' => (bool)($status['xlr_active'] ?? false),
        'players' => [],
    ];
    $humans = 0;
    foreach (array_slice(is_array($status['players'] ?? null) ? $status['players'] : [], 0, 64) as $p) {
        if (!is_array($p)) {
            continue;
        }
        $bot = (bool)($p['bot'] ?? false);
        $clean['players'][] = ['id' => (int)($p['id'] ?? 0), 'name' => mb_substr((string)($p['name'] ?? ''), 0, 40),
                               'team' => mb_substr((string)($p['team'] ?? ''), 0, 12), 'bot' => $bot];
        $humans += $bot ? 0 : 1;
    }
    if ($clean['map'] !== '' && $clean['map'] !== $row['last_map']) {
        $pdo->prepare('INSERT INTO recent_maps (server, map, gametype, time) VALUES (?,?,?,?)')
            ->execute([$sid, $clean['map'], $clean['gametype'], $now]);
        $pdo->prepare('DELETE FROM recent_maps WHERE server = ? AND id NOT IN
                       (SELECT id FROM recent_maps WHERE server = ? ORDER BY id DESC LIMIT 30)')->execute([$sid, $sid]);
    }
    $pdo->prepare('INSERT INTO online (server, hour, players) VALUES (?,?,?) ON CONFLICT(server, hour)
                   DO UPDATE SET players = MAX(players, excluded.players)')
        ->execute([$sid, intdiv($now, 3600) * 3600, $humans]);
    if (random_int(1, 50) === 1) {
        $pdo->prepare('DELETE FROM online WHERE hour < ?')->execute([$now - 40 * 86400]);
    }
    $pdo->prepare('UPDATE servers SET last_push = ?, last_map = ?, status = ? WHERE id = ?')
        ->execute([$now, $clean['map'], json_encode($clean), $sid]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('b3pystats push: ' . $e->getMessage());
    fail(500, 'database error');
}

answer(200, ['ok' => true, 'full' => $full]);
