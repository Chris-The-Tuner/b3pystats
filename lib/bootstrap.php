<?php
declare(strict_types=1);

const B3PYSTATS_VERSION = '1.0.0';

require __DIR__ . '/db.php';

function cfg(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $file = dirname(__DIR__) . '/config.php';
    if (!is_file($file)) {
        throw new RuntimeException('config.php is missing - copy config.sample.php to config.php');
    }
    $cfg = require $file;
    $cfg += ['title' => 'Server Stats', 'data_dir' => dirname(__DIR__) . '/data', 'servers' => [],
             'min_confrontations' => 50, 'max_days' => 0, 'per_page' => 50, 'offline_after' => 300,
             'timezone' => 'UTC', 'date_format' => 'Y-m-d H:i', 'max_clock_skew' => 300];
    $servers = [];
    foreach ($cfg['servers'] as $s) {
        if (!isset($s['id'], $s['key']) || !preg_match('/^[A-Za-z0-9_-]{1,32}$/', (string)$s['id'])) {
            continue;
        }
        $s += ['name' => $s['id']];
        $servers[$s['id']] = $s;
    }
    $cfg['servers'] = $servers;
    @date_default_timezone_set((string)$cfg['timezone']) || date_default_timezone_set('UTC');
    return $cfg;
}

function security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; "
         . "script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
}
