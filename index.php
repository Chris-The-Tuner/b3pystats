<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/view.php';
require __DIR__ . '/lib/pages.php';

security_headers();
try {
    $cfg = cfg();
    db();
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('b3pystats: ' . $e->getMessage());
}
if (!$cfg['servers']) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('b3pystats: no servers in config.php');
}

$sid = (string)($_GET['s'] ?? '');
if (!isset($cfg['servers'][$sid])) {
    $sid = (string)array_key_first($cfg['servers']);
}
$GLOBALS['SERVER_ID'] = $sid;
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=30');

$id = (int)($_GET['id'] ?? 0);
match ((string)($_GET['p'] ?? 'home')) {
    'players' => page_players($sid),
    'player' => page_player($sid, $id),
    'weapons' => page_weapons($sid),
    'weapon' => page_weapon($sid, $id),
    'maps' => page_maps($sid),
    'map' => page_map($sid, $id),
    default => page_home($sid),
};
