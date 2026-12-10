<?php
declare(strict_types=1);

/*
 * Tables pushed by the bot: name => [key columns, data columns with type (i = int, f = float, s = text)].
 * Every table also has the column "server" (the server id from config.php).
 */
const SYNC_TABLES = [
    'players' => [
        'keys' => ['id' => 'i'],
        'cols' => ['name' => 's', 'kills' => 'i', 'deaths' => 'i', 'teamkills' => 'i', 'teamdeaths' => 'i',
                   'suicides' => 'i', 'ratio' => 'f', 'skill' => 'f', 'assists' => 'i', 'assistskill' => 'f',
                   'curstreak' => 'i', 'winstreak' => 'i', 'losestreak' => 'i', 'rounds' => 'i', 'hide' => 'i',
                   'connections' => 'i', 'first_seen' => 'i', 'last_seen' => 'i'],
    ],
    'weapons' => [
        'keys' => ['id' => 'i'],
        'cols' => ['name' => 's', 'kills' => 'i', 'suicides' => 'i', 'teamkills' => 'i'],
    ],
    'maps' => [
        'keys' => ['id' => 'i'],
        'cols' => ['name' => 's', 'kills' => 'i', 'suicides' => 'i', 'teamkills' => 'i', 'rounds' => 'i'],
    ],
    'weaponusage' => [
        'keys' => ['player_id' => 'i', 'weapon_id' => 'i'],
        'cols' => ['kills' => 'i', 'deaths' => 'i', 'suicides' => 'i', 'teamkills' => 'i', 'teamdeaths' => 'i'],
    ],
    'playermaps' => [
        'keys' => ['player_id' => 'i', 'map_id' => 'i'],
        'cols' => ['kills' => 'i', 'deaths' => 'i', 'teamkills' => 'i', 'teamdeaths' => 'i', 'suicides' => 'i',
                   'rounds' => 'i'],
    ],
    'opponents' => [
        'keys' => ['killer_id' => 'i', 'victim_id' => 'i'],
        'cols' => ['kills' => 'i'],
    ],
    'bodyparts' => [
        'keys' => ['player_id' => 'i', 'part' => 's'],
        'cols' => ['kills' => 'i', 'deaths' => 'i'],
    ],
    'actions' => [
        'keys' => ['player_id' => 'i', 'action' => 's'],
        'cols' => ['count' => 'i'],
    ],
];

/** Tables only the website fills (cleared together with the pushed data). */
const LOCAL_TABLES = ['history', 'online', 'recent_maps'];

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $dir = rtrim((string)cfg()['data_dir'], '/');
    if (!is_dir($dir) && !@mkdir($dir, 0770, true)) {
        throw new RuntimeException("data_dir $dir does not exist and cannot be created");
    }
    $pdo = new PDO('sqlite:' . $dir . '/b3pystats.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA synchronous = NORMAL');

    $sql = "CREATE TABLE IF NOT EXISTS servers (
                id TEXT PRIMARY KEY, epoch TEXT NOT NULL DEFAULT '', last_push INTEGER NOT NULL DEFAULT 0,
                last_map TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT '{}');
            CREATE TABLE IF NOT EXISTS nonces (nonce TEXT PRIMARY KEY, time INTEGER NOT NULL);
            CREATE TABLE IF NOT EXISTS history (
                server TEXT NOT NULL, player_id INTEGER NOT NULL, day TEXT NOT NULL,
                skill REAL NOT NULL, kills INTEGER NOT NULL, deaths INTEGER NOT NULL,
                PRIMARY KEY (server, player_id, day));
            CREATE TABLE IF NOT EXISTS online (
                server TEXT NOT NULL, hour INTEGER NOT NULL, players INTEGER NOT NULL, PRIMARY KEY (server, hour));
            CREATE TABLE IF NOT EXISTS recent_maps (
                id INTEGER PRIMARY KEY AUTOINCREMENT, server TEXT NOT NULL, map TEXT NOT NULL,
                gametype TEXT NOT NULL DEFAULT '', time INTEGER NOT NULL);
            CREATE INDEX IF NOT EXISTS idx_recent_maps ON recent_maps(server, time);\n";
    foreach (SYNC_TABLES as $name => $t) {
        $cols = ['server TEXT NOT NULL'];
        foreach ($t['keys'] + $t['cols'] as $c => $type) {
            $cols[] = $c . ' ' . ['i' => 'INTEGER NOT NULL DEFAULT 0', 'f' => 'REAL NOT NULL DEFAULT 0',
                                  's' => "TEXT NOT NULL DEFAULT ''"][$type];
        }
        $cols[] = 'PRIMARY KEY (server, ' . implode(', ', array_keys($t['keys'])) . ')';
        $sql .= "CREATE TABLE IF NOT EXISTS $name (" . implode(', ', $cols) . ");\n";
    }
    $sql .= "CREATE INDEX IF NOT EXISTS idx_players_skill ON players(server, skill);
             CREATE INDEX IF NOT EXISTS idx_players_name ON players(server, name);
             CREATE INDEX IF NOT EXISTS idx_wu_weapon ON weaponusage(server, weapon_id);
             CREATE INDEX IF NOT EXISTS idx_pm_map ON playermaps(server, map_id);
             CREATE INDEX IF NOT EXISTS idx_opp_victim ON opponents(server, victim_id);";
    $pdo->exec($sql);
    return $pdo;
}

function q(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function q1(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $r = $st->fetch();
    return $r === false ? null : $r;
}

function qv(string $sql, array $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}
