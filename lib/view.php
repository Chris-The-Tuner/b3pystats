<?php
declare(strict_types=1);

// ====================================================================== formatting
function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Quake 3 colour codes (^1 red ...) as HTML. */
function q3($text): string
{
    static $colors = ['0' => '#8a8f98', '1' => '#ff5d5d', '2' => '#4fe07c', '3' => '#ffd84a', '4' => '#5b8cff',
                      '5' => '#45e0f0', '6' => '#ef6af5', '7' => 'inherit', '8' => '#ff9b3d', '9' => '#a0a6ae'];
    $text = (string)$text;
    if (!str_contains($text, '^')) {
        return h($text);
    }
    $out = '';
    $open = false;
    foreach (preg_split('/(\^[0-9])/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
        if (preg_match('/^\^([0-9])$/', $part, $m)) {
            if ($open) {
                $out .= '</span>';
            }
            $out .= '<span style="color:' . $colors[$m[1]] . '">';
            $open = true;
        } else {
            $out .= h($part);
        }
    }
    return $out . ($open ? '</span>' : '');
}

function strip_q3($text): string
{
    return preg_replace('/\^[0-9]/', '', (string)$text);
}

function num($n): string
{
    return number_format((float)$n, 0, '.', ',');
}

function dec($n, int $d = 2): string
{
    return number_format((float)$n, $d, '.', ',');
}

function pct($part, $total): string
{
    return $total > 0 ? dec(100 * $part / $total, 1) . '%' : '–';
}

function kd($k, $d): string
{
    return $d > 0 ? dec($k / $d) : ($k > 0 ? dec($k) : '–');
}

function when($ts): string
{
    return $ts ? date(cfg()['date_format'], (int)$ts) : '–';
}

function ago($ts): string
{
    if (!$ts) {
        return 'never';
    }
    $d = time() - (int)$ts;
    if ($d < 60) {
        return 'just now';
    }
    foreach ([[86400 * 365, 'year'], [86400 * 30, 'month'], [86400 * 7, 'week'], [86400, 'day'], [3600, 'hour'],
              [60, 'minute']] as [$s, $label]) {
        if ($d >= $s) {
            $n = intdiv($d, $s);
            return $n . ' ' . $label . ($n > 1 ? 's' : '') . ' ago';
        }
    }
    return 'just now';
}

// ====================================================================== game names
function weapon_label(string $name): string
{
    static $names = [
        'UT_MOD_KNIFE' => 'Knife', 'UT_MOD_KNIFE_THROWN' => 'Thrown knife', 'UT_MOD_BERETTA' => 'Beretta 92G',
        'UT_MOD_DEAGLE' => 'Desert Eagle', 'UT_MOD_SPAS' => 'SPAS-12', 'UT_MOD_UMP45' => 'UMP45',
        'UT_MOD_MP5K' => 'MP5K', 'UT_MOD_LR300' => 'LR-300', 'UT_MOD_G36' => 'G36', 'UT_MOD_PSG1' => 'PSG-1',
        'UT_MOD_HK69' => 'HK69', 'UT_MOD_HK69_HIT' => 'HK69 (direct hit)', 'UT_MOD_BLED' => 'Bleeding',
        'UT_MOD_KICKED' => 'Boot', 'UT_MOD_HEGRENADE' => 'HE grenade', 'UT_MOD_SR8' => 'SR-8',
        'UT_MOD_AK103' => 'AK-103', 'UT_MOD_NEGEV' => 'Negev', 'UT_MOD_M4' => 'M4A1', 'UT_MOD_GLOCK' => 'Glock',
        'UT_MOD_COLT1911' => 'Colt 1911', 'UT_MOD_MAC11' => 'MAC-11', 'UT_MOD_FRF1' => 'FR-F1',
        'UT_MOD_BENELLI' => 'Benelli M4', 'UT_MOD_P90' => 'P90', 'UT_MOD_MAGNUM' => '.44 Magnum',
        'UT_MOD_TOD50' => 'TOD-50', 'UT_MOD_FLAG' => 'Flag', 'UT_MOD_GOOMBA' => 'Goomba stomp',
        'UT_MOD_SLAPPED' => 'Slapped', 'UT_MOD_SMITED' => 'Smited', 'UT_MOD_NUKED' => 'Nuked',
        'UT_MOD_BOMBED' => 'Bomb', 'UT_MOD_SPLODED' => 'Exploded', 'MOD_FALLING' => 'Falling',
        'MOD_WATER' => 'Drowning', 'MOD_LAVA' => 'Lava', 'MOD_TELEFRAG' => 'Telefrag',
        'MOD_TRIGGER_HURT' => 'World', 'MOD_SUICIDE' => 'Suicide', 'MOD_CHANGE_TEAM' => 'Team change',
    ];
    if (isset($names[$name])) {
        return $names[$name];
    }
    $s = preg_replace('/^(UT_)?MOD_/', '', $name);
    return ucfirst(strtolower(str_replace('_', ' ', $s)));
}

function map_label(string $name): string
{
    $s = preg_replace('/^ut4?_/i', '', $name);
    return ucwords(str_replace('_', ' ', $s));
}

function part_label(string $part): string
{
    static $names = ['head' => 'Head', 'helmet' => 'Helmet', 'torso' => 'Torso', 'vest' => 'Vest',
                     'left_arm' => 'Left arm', 'right_arm' => 'Right arm', 'groin' => 'Groin', 'butt' => 'Butt',
                     'left_upper_leg' => 'Left thigh', 'right_upper_leg' => 'Right thigh',
                     'left_lower_leg' => 'Left shin', 'right_lower_leg' => 'Right shin',
                     'left_foot' => 'Left foot', 'right_foot' => 'Right foot', 'body' => 'Unknown'];
    return $names[$part] ?? ucfirst(str_replace('_', ' ', $part));
}

function action_label(string $a): string
{
    static $names = ['flag_captured' => 'Flags captured', 'flag_returned' => 'Flags returned',
                     'flag_dropped' => 'Flags dropped', 'team_CTF_redflag' => 'Red flag taken',
                     'team_CTF_blueflag' => 'Blue flag taken', 'bomb_planted' => 'Bombs planted',
                     'bomb_defused' => 'Bombs defused', 'bomb_holder_spawn' => 'Spawned as bomb carrier',
                     'bomb_collected' => 'Bomb picked up', 'bomb_tossed' => 'Bomb tossed', 'melted' => 'Melted'];
    return $names[$a] ?? ucfirst(str_replace('_', ' ', $a));
}

function gametype_label(string $g): string
{
    static $names = ['ffa' => 'Free for All', 'lms' => 'Last Man Standing', 'dm' => 'Deathmatch',
                     'tdm' => 'Team Deathmatch', 'ts' => 'Team Survivor', 'ftl' => 'Follow the Leader',
                     'cah' => 'Capture and Hold', 'ctf' => 'Capture the Flag', 'bm' => 'Bomb Mode',
                     'jump' => 'Jump', 'freeze' => 'Freeze Tag', 'gungame' => 'Gun Game'];
    return $names[$g] ?? strtoupper($g);
}

// ====================================================================== links and layout
function url(string $page = 'home', array $params = []): string
{
    $p = [];
    if ($page !== 'home') {
        $p['p'] = $page;
    }
    $s = $GLOBALS['SERVER_ID'] ?? null;
    if ($s !== null && count(cfg()['servers']) > 1 && !array_key_exists('s', $params)) {
        $p['s'] = $s;
    }
    $p += array_filter($params, fn($v) => $v !== null && $v !== '');
    return 'index.php' . ($p ? '?' . http_build_query($p) : '');
}

function player_link(array $p): string
{
    return '<a class="pl" href="' . h(url('player', ['id' => $p['id']])) . '">' . q3($p['name']) . '</a>';
}

function layout_start(string $title, string $page): void
{
    $cfg = cfg();
    $v = B3PYSTATS_VERSION;
    $nav = ['home' => 'Overview', 'players' => 'Ranking', 'weapons' => 'Weapons', 'maps' => 'Maps'];
    $sid = $GLOBALS['SERVER_ID'] ?? '';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h(($title !== '' ? $title . ' · ' : '') . $cfg['title']) . '</title>'
        . '<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">'
        . '<link rel="stylesheet" href="assets/app.css?v=' . $v . '"></head><body>'
        . '<header class="top"><div class="top-in">'
        . '<a class="brand" href="' . h(url()) . '"><img src="assets/favicon.svg" alt="">'
        . '<span>' . h($cfg['title']) . '</span></a><nav class="nav">';
    foreach ($nav as $k => $label) {
        echo '<a href="' . h(url($k)) . '"' . ($k === $page ? ' class="on"' : '') . '>' . $label . '</a>';
    }
    echo '</nav><form class="search" method="get" action="index.php"><input type="hidden" name="p" value="players">';
    if (count($cfg['servers']) > 1) {
        echo '<input type="hidden" name="s" value="' . h($sid) . '">';
    }
    echo '<input type="search" name="q" placeholder="Find player…" value="' . h($_GET['q'] ?? '') . '" maxlength="40">'
        . '</form></div>';
    if (count($cfg['servers']) > 1) {
        echo '<div class="servers">';
        foreach ($cfg['servers'] as $id => $s) {
            echo '<a href="' . h(url('home', ['s' => $id])) . '"' . ($id === $sid ? ' class="on"' : '') . '>'
                . h($s['name']) . '</a>';
        }
        echo '</div>';
    }
    echo '</header><main>';
}

function layout_end(): void
{
    echo '</main><footer>Stats by <a href="https://github.com/Chris-The-Tuner/b3pystats">b3pystats</a> '
        . h(B3PYSTATS_VERSION) . ' · data from <a href="https://github.com/Chris-The-Tuner/b3py">b3py</a> XLRstats'
        . '</footer></body></html>';
}

function empty_state(string $text): string
{
    return '<div class="empty">' . h($text) . '</div>';
}

/** Horizontal share bar. */
function bar($value, $max, string $cls = ''): string
{
    $w = $max > 0 ? max(1.5, min(100, 100 * $value / $max)) : 0;
    return '<span class="bar ' . $cls . '"><i style="width:' . dec($w, 1) . '%"></i></span>';
}

// ====================================================================== charts (SVG, no JavaScript)
/**
 * Line chart. $points = [[x (timestamp), y], ...]
 */
function svg_line(array $points, string $label = '', int $decimals = 0): string
{
    if (count($points) < 2) {
        return '<div class="chart-empty">Not enough data yet – the chart fills up day by day.</div>';
    }
    $W = 760; $H = 220; $l = 52; $r = 14; $t = 14; $b = 28;
    $xs = array_column($points, 0);
    $ys = array_column($points, 1);
    [$x0, $x1] = [min($xs), max($xs)];
    [$y0, $y1] = [min($ys), max($ys)];
    if ($y1 - $y0 < 1e-9) {
        $y0 -= 1; $y1 += 1;
    }
    $pad = ($y1 - $y0) * 0.12;
    $y0 -= $pad; $y1 += $pad;
    $sx = fn($x) => $l + ($x1 > $x0 ? ($x - $x0) / ($x1 - $x0) : 0.5) * ($W - $l - $r);
    $sy = fn($y) => $t + (1 - ($y - $y0) / ($y1 - $y0)) * ($H - $t - $b);
    $svg = '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . h($label) . '">'
         . '<defs><linearGradient id="g1" x1="0" y1="0" x2="0" y2="1">'
         . '<stop offset="0" stop-color="var(--accent)" stop-opacity=".35"/>'
         . '<stop offset="1" stop-color="var(--accent)" stop-opacity="0"/></linearGradient></defs>';
    for ($i = 0; $i <= 4; $i++) {
        $v = $y0 + ($y1 - $y0) * $i / 4;
        $y = $sy($v);
        $svg .= '<line class="grid" x1="' . $l . '" x2="' . ($W - $r) . '" y1="' . dec($y, 1) . '" y2="' . dec($y, 1) . '"/>'
              . '<text class="ax" x="' . ($l - 8) . '" y="' . dec($y + 4, 1) . '" text-anchor="end">'
              . number_format($v, $decimals, '.', '') . '</text>';
    }
    $path = '';
    foreach ($points as $i => [$x, $y]) {
        $path .= ($i ? 'L' : 'M') . dec($sx($x), 1) . ' ' . dec($sy($y), 1);
    }
    $area = $path . 'L' . dec($sx($x1), 1) . ' ' . ($H - $b) . 'L' . dec($sx($x0), 1) . ' ' . ($H - $b) . 'Z';
    $svg .= '<path d="' . str_replace(',', '', $area) . '" fill="url(#g1)"/>'
          . '<path d="' . str_replace(',', '', $path) . '" class="line"/>';
    $step = max(1, intdiv(count($points), 40));
    foreach ($points as $i => [$x, $y]) {
        if ($i % $step && $i !== count($points) - 1) {
            continue;
        }
        $svg .= '<circle class="dot" cx="' . str_replace(',', '', dec($sx($x), 1)) . '" cy="'
              . str_replace(',', '', dec($sy($y), 1)) . '" r="3"><title>' . date('Y-m-d', (int)$x) . ': '
              . number_format($y, $decimals, '.', ',') . '</title></circle>';
    }
    $svg .= '<text class="ax" x="' . $l . '" y="' . ($H - 8) . '">' . date('M j', (int)$x0) . '</text>'
          . '<text class="ax" x="' . ($W - $r) . '" y="' . ($H - 8) . '" text-anchor="end">' . date('M j', (int)$x1) . '</text>';
    return $svg . '</svg>';
}

/** Players online per hour for the last 24 hours. $rows = [hour => players] */
function svg_online(array $rows): string
{
    $W = 380; $H = 110; $b = 18; $t = 6;
    $now = intdiv(time(), 3600) * 3600;
    $max = max(1, ...array_values($rows ?: [0]));
    $bw = $W / 24;
    $svg = '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Players online, last 24 hours">';
    for ($i = 0; $i < 24; $i++) {
        $hour = $now - (23 - $i) * 3600;
        $v = $rows[$hour] ?? 0;
        $bh = ($H - $b - $t) * $v / $max;
        $x = $i * $bw + 1;
        $svg .= '<rect class="' . ($v ? 'col' : 'col0') . '" x="' . dec($x, 1) . '" y="' . dec($H - $b - max($bh, 2), 1)
              . '" width="' . dec($bw - 2, 1) . '" height="' . dec(max($bh, 2), 1) . '" rx="2"><title>'
              . date('H:00', $hour) . ': ' . $v . ' player' . ($v === 1 ? '' : 's') . '</title></rect>';
        if ($i % 4 === 3) {
            $svg .= '<text class="ax" x="' . dec($x + ($bw - 2) / 2, 1) . '" y="' . ($H - 5) . '" text-anchor="middle">'
                  . date('H:00', $hour) . '</text>';
        }
    }
    return str_replace(',', '', $svg) . '</svg>';
}

/** Body silhouette coloured by hits per zone. $parts = [part => count] */
function svg_body(array $parts, string $cls): string
{
    // zone => list of SVG shapes (front view, the player's left is on the right side of the picture)
    $zones = [
        'helmet' => ['<path d="M44 14a16 16 0 0 1 32 0v6H44z"/>'],
        'head' => ['<path d="M44 20h32v6a16 16 0 0 1-32 0z"/>'],
        'vest' => ['<rect x="44" y="47" width="32" height="34" rx="4"/>'],
        'torso' => ['<path d="M38 47h6v34h32V47h6l2 50H36z"/>'],
        'right_arm' => ['<path d="M36 48l-14 6-8 52 9 2 10-44z"/>'],
        'left_arm' => ['<path d="M84 48l14 6 8 52-9 2-10-44z"/>'],
        'groin' => ['<path d="M52 97h16l-4 14h-8z"/>'],
        'butt' => ['<path d="M36 97h16l4 14H38zM84 97H68l-4 14h18z"/>'],
        'right_upper_leg' => ['<path d="M38 111h18l2 50H40z"/>'],
        'left_upper_leg' => ['<path d="M82 111H64l-2 50h18z"/>'],
        'right_lower_leg' => ['<path d="M40 163h18l-1 46H43z"/>'],
        'left_lower_leg' => ['<path d="M80 163H62l1 46h14z"/>'],
        'right_foot' => ['<path d="M43 211h14v10H33z"/>'],
        'left_foot' => ['<path d="M77 211H63v10h24z"/>'],
    ];
    $total = array_sum($parts);
    $max = max(1, ...array_values($parts ?: [0]));
    $svg = '<svg class="body ' . $cls . '" viewBox="0 0 120 226" role="img">'
         . '<rect x="56" y="40" width="8" height="8" class="neck"/>';
    foreach ($zones as $zone => $shapes) {
        $n = $parts[$zone] ?? 0;
        $a = $n > 0 ? 0.18 + 0.82 * ($n / $max) : 0;
        $title = part_label($zone) . ': ' . num($n) . ($total ? ' (' . pct($n, $total) . ')' : '');
        foreach ($shapes as $s) {
            $s = preg_replace('/^<(\w+)/', '<$1 class="zone" style="fill-opacity:' . dec(0.08 + $a * 0.92, 2) . '"', $s);
            $svg .= str_replace('/>', '><title>' . h($title) . '</title></' . strtok(substr($s, 1), ' ') . '>', $s);
        }
    }
    return $svg . '</svg>';
}
