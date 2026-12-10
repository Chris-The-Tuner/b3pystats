<?php
declare(strict_types=1);

/** WHERE part for players that appear in rankings and awards (alias p). */
function eligible(string $alias = 'p'): string
{
    $cfg = cfg();
    $sql = "$alias.server = :s AND $alias.hide = 0 AND ($alias.kills + $alias.deaths) >= " . (int)$cfg['min_confrontations'];
    if ((int)$cfg['max_days'] > 0) {
        $sql .= " AND $alias.last_seen >= " . (time() - 86400 * (int)$cfg['max_days']);
    }
    return $sql;
}

function server_status(string $sid): array
{
    $row = q1('SELECT * FROM servers WHERE id = ?', [$sid]);
    if ($row === null) {
        return ['known' => false];
    }
    $st = json_decode($row['status'], true) ?: [];
    $st['known'] = true;
    $st['last_push'] = (int)$row['last_push'];
    $st['online'] = $row['last_push'] && time() - (int)$row['last_push'] <= (int)cfg()['offline_after'];
    return $st;
}

function not_found(string $text): void
{
    http_response_code(404);
    layout_start('Not found', '');
    echo '<section class="panel">' . empty_state($text) . '</section>';
    layout_end();
}

// ====================================================================== overview
function page_home(string $sid): void
{
    $server = cfg()['servers'][$sid];
    $st = server_status($sid);
    $s = [':s' => $sid];
    layout_start('', 'home');

    if (!$st['known']) {
        echo '<section class="panel">' . empty_state('No data yet. Enable the xlrsync plugin on the bot – the first '
            . 'push arrives within a minute.') . '</section>';
        layout_end();
        return;
    }

    $tot = q1('SELECT COUNT(*) AS players, COALESCE(SUM(kills),0) AS kills, COALESCE(SUM(assists),0) AS assists
               FROM players WHERE server = :s AND hide = 0', $s);
    $rounds = (int)qv('SELECT COALESCE(SUM(rounds),0) FROM maps WHERE server = :s', $s);
    $headshots = (int)qv("SELECT COALESCE(SUM(kills),0) FROM bodyparts WHERE server = :s AND part IN ('head','helmet')", $s);
    $hostname = $st['hostname'] ?: $server['name'];

    // ---------------------------------------------------------------- hero
    echo '<section class="hero"><div class="hero-main">'
        . '<div class="status ' . ($st['online'] ? 'on' : 'off') . '"><i></i>' . ($st['online'] ? 'Live' : 'Offline')
        . '<span class="muted"> · updated ' . h(ago($st['last_push'])) . '</span></div>'
        . '<h1>' . q3($hostname) . '</h1>'
        . '<div class="hero-meta">';
    if ($st['map'] ?? '') {
        echo '<span><b>' . h(map_label($st['map'])) . '</b> <span class="muted mono">' . h($st['map']) . '</span></span>';
    }
    if ($st['gametype'] ?? '') {
        echo '<span>' . h(gametype_label($st['gametype'])) . '</span>';
    }
    if ($st['address'] ?? '') {
        echo '<span class="mono">' . h($st['address']) . '</span>';
    }
    echo '</div></div><div class="kpis">'
        . '<div><b>' . num($tot['players']) . '</b><span>Players</span></div>'
        . '<div><b>' . num($tot['kills']) . '</b><span>Kills</span></div>'
        . '<div><b>' . num($rounds) . '</b><span>Maps played</span></div>'
        . '<div><b>' . pct($headshots, max(1, (int)$tot['kills'])) . '</b><span>Headshot kills</span></div>'
        . '</div></section>';

    echo '<div class="grid g-2-1">';

    // ---------------------------------------------------------------- top players
    $top = q('SELECT * FROM players p WHERE ' . eligible() . ' ORDER BY skill DESC LIMIT 10', $s);
    echo '<section class="panel"><div class="ph"><h2>Top players</h2><a href="' . h(url('players')) . '">Full ranking →</a></div>';
    if (!$top) {
        echo empty_state('Nobody is ranked yet. Players need ' . (int)cfg()['min_confrontations']
            . ' kills + deaths to show up here.');
    } else {
        echo '<table class="t"><thead><tr><th class="c">#</th><th>Player</th><th class="r">Skill</th>'
            . '<th class="r hide-s">Kills</th><th class="r">K/D</th></tr></thead><tbody>';
        foreach ($top as $i => $p) {
            echo '<tr><td class="c rank r' . ($i + 1) . '">' . ($i + 1) . '</td><td>' . player_link($p) . '</td>'
                . '<td class="r strong">' . dec($p['skill'], 1) . '</td><td class="r hide-s">' . num($p['kills'])
                . '</td><td class="r">' . kd($p['kills'], $p['deaths']) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section>';

    // ---------------------------------------------------------------- right column: online now
    echo '<div class="stack"><section class="panel"><div class="ph"><h2>Online now</h2>';
    $online = array_values(array_filter($st['players'] ?? [], fn($p) => !$p['bot']));
    echo '<span class="pill">' . count($online) . '</span></div>';
    if (!$st['online']) {
        echo empty_state('Server offline or no current data.');
    } elseif (!$online) {
        echo empty_state('Nobody is playing right now.');
    } else {
        $known = [];
        $ids = array_filter(array_column($online, 'id'));
        if ($ids) {
            $in = implode(',', array_map('intval', $ids));
            foreach (q("SELECT id, skill, hide FROM players WHERE server = :s AND id IN ($in)", $s) as $r) {
                $known[$r['id']] = $r;
            }
        }
        usort($online, fn($a, $b) => strcmp($a['team'], $b['team']));
        echo '<ul class="online">';
        foreach ($online as $p) {
            $k = $known[$p['id']] ?? null;
            $name = $k && !$k['hide'] ? player_link(['id' => $p['id'], 'name' => $p['name']]) : q3($p['name']);
            echo '<li><i class="team ' . h($p['team']) . '" title="' . h($p['team']) . '"></i>' . $name
                . ($k && !$k['hide'] ? '<span class="muted">' . dec($k['skill'], 0) . '</span>' : '') . '</li>';
        }
        echo '</ul>';
    }
    echo '</section>';

    $hours = [];
    foreach (q('SELECT hour, players FROM online WHERE server = :s AND hour >= :h', $s + [':h' => time() - 86400]) as $r) {
        $hours[(int)$r['hour']] = (int)$r['players'];
    }
    echo '<section class="panel"><div class="ph"><h2>Last 24 hours</h2><span class="muted small">peak players per hour</span></div>'
        . svg_online($hours) . '</section></div>';
    echo '</div>';

    // ---------------------------------------------------------------- awards
    $awards = awards($sid);
    if ($awards) {
        echo '<section class="panel"><div class="ph"><h2>Awards</h2><span class="muted small">best of all ranked players</span></div><div class="awards">';
        foreach ($awards as $a) {
            echo '<div class="award"><div class="aw-icon">' . $a['icon'] . '</div><div><h3>' . h($a['title'])
                . '</h3><div class="aw-name">' . player_link($a['player']) . '</div><div class="muted small">'
                . h($a['value']) . '</div></div></div>';
        }
        echo '</div></section>';
    }

    // ---------------------------------------------------------------- weapons + maps
    echo '<div class="grid g-1-1">';
    $weapons = q('SELECT * FROM weapons WHERE server = :s AND kills > 0 ORDER BY kills DESC LIMIT 8', $s);
    echo '<section class="panel"><div class="ph"><h2>Popular weapons</h2><a href="' . h(url('weapons')) . '">All weapons →</a></div>';
    if (!$weapons) {
        echo empty_state('No kills yet.');
    } else {
        $max = (int)$weapons[0]['kills'];
        echo '<table class="t"><tbody>';
        foreach ($weapons as $w) {
            echo '<tr><td><a href="' . h(url('weapon', ['id' => $w['id']])) . '">' . h(weapon_label($w['name']))
                . '</a></td><td class="w50">' . bar($w['kills'], $max) . '</td><td class="r">' . num($w['kills']) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section>';

    $recent = q('SELECT map, gametype, time FROM recent_maps WHERE server = :s ORDER BY id DESC LIMIT 8', $s);
    echo '<section class="panel"><div class="ph"><h2>Recently played</h2><a href="' . h(url('maps')) . '">All maps →</a></div>';
    if (!$recent) {
        echo empty_state('No map changes recorded yet.');
    } else {
        $mapids = [];
        foreach (q('SELECT id, name FROM maps WHERE server = :s', $s) as $m) {
            $mapids[$m['name']] = $m['id'];
        }
        echo '<table class="t"><tbody>';
        foreach ($recent as $m) {
            $label = h(map_label($m['map']));
            if (isset($mapids[$m['map']])) {
                $label = '<a href="' . h(url('map', ['id' => $mapids[$m['map']]])) . '">' . $label . '</a>';
            }
            echo '<tr><td>' . $label . '</td><td class="muted">' . h(gametype_label($m['gametype']))
                . '</td><td class="r muted">' . h(ago($m['time'])) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section></div>';
    layout_end();
}

/** Award winners among the ranked players. */
function awards(string $sid): array
{
    $s = [':s' => $sid];
    $el = eligible();
    $out = [];
    $icons = [
        'skill' => '<svg viewBox="0 0 24 24"><path d="M12 2l2.9 6.6 7.1.6-5.4 4.7 1.6 7L12 17.3 5.8 21l1.6-7L2 9.2l7.1-.6z"/></svg>',
        'kills' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8" fill="none" stroke-width="2.4"/><circle cx="12" cy="12" r="2.4"/><path d="M12 1v6M12 17v6M1 12h6M17 12h6" stroke-width="2.4"/></svg>',
        'head' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="9" r="6"/><path d="M5 22c0-4 3-7 7-7s7 3 7 7z"/></svg>',
        'blade' => '<svg viewBox="0 0 24 24"><path d="M20 2L9 13l2 2L22 4zM9 13l-5 5 2 2 5-5z"/></svg>',
        'scope' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="none" stroke-width="2"/><path d="M12 3v18M3 12h18" stroke-width="1.6"/></svg>',
        'flag' => '<svg viewBox="0 0 24 24"><path d="M5 2h2v20H5zM8 3h12l-3 5 3 5H8z"/></svg>',
        'boom' => '<svg viewBox="0 0 24 24"><path d="M12 1l2 6 6-3-3 6 6 2-6 2 3 6-6-3-2 6-2-6-6 3 3-6-6-2 6-2-3-6 6 3z"/></svg>',
        'streak' => '<svg viewBox="0 0 24 24"><path d="M13 1L4 14h7l-2 9 9-13h-7z"/></svg>',
        'team' => '<svg viewBox="0 0 24 24"><circle cx="8" cy="8" r="4"/><circle cx="17" cy="9" r="3"/><path d="M1 21c0-4 3-7 7-7s7 3 7 7zM15 21c0-3-1-5-2-6 4-1 9 1 9 6z"/></svg>',
        'boot' => '<svg viewBox="0 0 24 24"><path d="M6 2h6v10l9 4v5H3v-4l3-2z"/></svg>',
        'veteran' => '<svg viewBox="0 0 24 24"><path d="M12 1l3 7h-6zM5 9h14l-2 13H7z"/></svg>',
        'oops' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M8 9h.01M16 9h.01M8 17c2-2 6-2 8 0" stroke="var(--bg)" stroke-width="2.2" fill="none"/></svg>',
    ];
    $add = function (string $icon, string $title, ?array $row, string $value) use (&$out, $icons) {
        if ($row && ($row['v'] ?? 0) > 0) {
            $out[] = ['icon' => $icons[$icon], 'title' => $title, 'player' => $row, 'value' => $value];
        }
    };
    $weapon = function (array $names) use ($el, $s) {
        $in = implode(',', array_map(fn($n) => db()->quote($n), $names));
        return q1("SELECT p.id, p.name, SUM(u.kills) AS v FROM weaponusage u JOIN weapons w ON w.server = u.server
                   AND w.id = u.weapon_id JOIN players p ON p.server = u.server AND p.id = u.player_id
                   WHERE $el AND w.name IN ($in) GROUP BY p.id ORDER BY v DESC LIMIT 1", $s);
    };

    $r = q1("SELECT id, name, skill AS v FROM players p WHERE $el ORDER BY skill DESC LIMIT 1", $s);
    $add('skill', 'Top gun', $r, $r ? 'Skill ' . dec($r['v'], 1) : '');
    $r = q1("SELECT id, name, kills AS v FROM players p WHERE $el ORDER BY kills DESC LIMIT 1", $s);
    $add('kills', 'Killing machine', $r, $r ? num($r['v']) . ' kills' : '');
    $r = q1("SELECT p.id, p.name, SUM(b.kills) AS v FROM bodyparts b JOIN players p ON p.server = b.server
             AND p.id = b.player_id WHERE $el AND b.part IN ('head','helmet') GROUP BY p.id ORDER BY v DESC LIMIT 1", $s);
    $add('head', 'Headhunter', $r, $r ? num($r['v']) . ' headshot kills' : '');
    $r = $weapon(['UT_MOD_KNIFE', 'UT_MOD_KNIFE_THROWN']);
    $add('blade', 'Butcher', $r, $r ? num($r['v']) . ' knife kills' : '');
    $r = $weapon(['UT_MOD_SR8', 'UT_MOD_PSG1', 'UT_MOD_FRF1']);
    $add('scope', 'Sniper', $r, $r ? num($r['v']) . ' sniper kills' : '');
    $r = $weapon(['UT_MOD_HEGRENADE', 'UT_MOD_HK69', 'UT_MOD_HK69_HIT']);
    $add('boom', 'Demolition expert', $r, $r ? num($r['v']) . ' explosive kills' : '');
    $r = $weapon(['UT_MOD_KICKED', 'UT_MOD_GOOMBA']);
    $add('boot', 'Kung fu master', $r, $r ? num($r['v']) . ' boot & goomba kills' : '');
    $r = q1("SELECT p.id, p.name, a.count AS v FROM actions a JOIN players p ON p.server = a.server
             AND p.id = a.player_id WHERE $el AND a.action = 'flag_captured' ORDER BY v DESC LIMIT 1", $s);
    $add('flag', 'Flag runner', $r, $r ? num($r['v']) . ' flags captured' : '');
    $r = q1("SELECT id, name, winstreak AS v FROM players p WHERE $el ORDER BY winstreak DESC LIMIT 1", $s);
    $add('streak', 'Unstoppable', $r, $r ? num($r['v']) . ' kills without dying' : '');
    $r = q1("SELECT id, name, assists AS v FROM players p WHERE $el ORDER BY assists DESC LIMIT 1", $s);
    $add('team', 'Team player', $r, $r ? num($r['v']) . ' assists' : '');
    $r = q1("SELECT id, name, rounds AS v FROM players p WHERE $el ORDER BY rounds DESC LIMIT 1", $s);
    $add('veteran', 'Veteran', $r, $r ? num($r['v']) . ' rounds played' : '');
    $r = q1("SELECT id, name, teamkills AS v FROM players p WHERE $el ORDER BY teamkills DESC LIMIT 1", $s);
    $add('oops', 'Friendly fire', $r, $r ? num($r['v']) . ' team kills' : '');
    return $out;
}

// ====================================================================== ranking
function page_players(string $sid): void
{
    $cfg = cfg();
    $sorts = ['skill' => 'Skill', 'kills' => 'Kills', 'ratio' => 'K/D', 'assists' => 'Assists',
              'winstreak' => 'Best streak', 'rounds' => 'Rounds', 'last_seen' => 'Last seen'];
    $sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'skill';
    $qtext = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 40));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = max(10, min(200, (int)$cfg['per_page']));
    $s = [':s' => $sid];

    if ($qtext !== '') {
        $where = 'p.server = :s AND p.hide = 0 AND p.name LIKE :q ESCAPE \'\\\'';
        $s[':q'] = '%' . addcslashes($qtext, '%_\\') . '%';
        $title = 'Search';
    } else {
        $where = eligible();
        $title = 'Ranking';
    }
    $total = (int)qv("SELECT COUNT(*) FROM players p WHERE $where", $s);
    $pages = max(1, (int)ceil($total / $per));
    $page = min($page, $pages);
    $order = $sort === 'ratio' ? 'ratio DESC, kills DESC' : "$sort DESC";
    $rows = q("SELECT * FROM players p WHERE $where ORDER BY $order, skill DESC LIMIT $per OFFSET " . (($page - 1) * $per), $s);

    // global skill rank for the shown players
    $ranks = [];
    if ($rows) {
        $el = eligible();
        foreach ($rows as $p) {
            if ($qtext !== '' || $sort !== 'skill') {
                $ranks[$p['id']] = (int)qv("SELECT COUNT(*) + 1 FROM players p WHERE $el AND p.skill > :sk",
                                          [':s' => $sid, ':sk' => $p['skill']]);
            }
        }
    }

    layout_start($title, 'players');
    echo '<div class="pagehead"><h1>' . ($qtext !== '' ? 'Players matching “' . h($qtext) . '”' : 'Ranking') . '</h1>'
        . '<span class="muted">' . num($total) . ' player' . ($total === 1 ? '' : 's') . '</span></div>';
    if ($qtext === '') {
        echo '<p class="muted small hint">Ranked: at least ' . (int)$cfg['min_confrontations'] . ' kills + deaths'
            . ((int)$cfg['max_days'] > 0 ? ', seen in the last ' . (int)$cfg['max_days'] . ' days' : '') . '.</p>';
    }
    echo '<div class="tabs">';
    foreach ($sorts as $k => $label) {
        echo '<a href="' . h(url('players', ['sort' => $k === 'skill' ? null : $k, 'q' => $qtext])) . '"'
            . ($k === $sort ? ' class="on"' : '') . '>' . $label . '</a>';
    }
    echo '</div><section class="panel flush">';
    if (!$rows) {
        echo empty_state($qtext !== '' ? 'No player found.' : 'Nobody is ranked yet.');
    } else {
        echo '<div class="scroll"><table class="t big"><thead><tr><th class="c">#</th><th>Player</th>'
            . '<th class="r">Skill</th><th class="r">Kills</th><th class="r hide-s">Deaths</th><th class="r">K/D</th>'
            . '<th class="r hide-m">Assists</th><th class="r hide-m">Best streak</th><th class="r hide-m">Rounds</th>'
            . '<th class="r hide-s">Last seen</th></tr></thead><tbody>';
        foreach ($rows as $i => $p) {
            $rank = $ranks[$p['id']] ?? (($page - 1) * $per + $i + 1);
            $ranked = ($p['kills'] + $p['deaths']) >= (int)$cfg['min_confrontations'];
            echo '<tr><td class="c rank r' . $rank . '">' . ($ranked ? $rank : '–') . '</td><td>' . player_link($p) . '</td>'
                . '<td class="r strong' . ($sort === 'skill' ? ' hl' : '') . '">' . dec($p['skill'], 1) . '</td>'
                . '<td class="r' . ($sort === 'kills' ? ' hl' : '') . '">' . num($p['kills']) . '</td>'
                . '<td class="r hide-s">' . num($p['deaths']) . '</td>'
                . '<td class="r' . ($sort === 'ratio' ? ' hl' : '') . '">' . kd($p['kills'], $p['deaths']) . '</td>'
                . '<td class="r hide-m' . ($sort === 'assists' ? ' hl' : '') . '">' . num($p['assists']) . '</td>'
                . '<td class="r hide-m' . ($sort === 'winstreak' ? ' hl' : '') . '">' . num($p['winstreak']) . '</td>'
                . '<td class="r hide-m' . ($sort === 'rounds' ? ' hl' : '') . '">' . num($p['rounds']) . '</td>'
                . '<td class="r hide-s muted nowrap">' . h(ago($p['last_seen'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
    if ($pages > 1) {
        echo '<nav class="pager">';
        $link = fn($n, $label) => '<a href="' . h(url('players', ['sort' => $sort === 'skill' ? null : $sort,
                                  'q' => $qtext, 'page' => $n > 1 ? $n : null])) . '">' . $label . '</a>';
        if ($page > 1) {
            echo $link($page - 1, '← Prev');
        }
        echo '<span>Page ' . $page . ' of ' . $pages . '</span>';
        if ($page < $pages) {
            echo $link($page + 1, 'Next →');
        }
        echo '</nav>';
    }
    layout_end();
}

// ====================================================================== player profile
function page_player(string $sid, int $id): void
{
    $cfg = cfg();
    $p = q1('SELECT * FROM players WHERE server = ? AND id = ? AND hide = 0', [$sid, $id]);
    if ($p === null) {
        not_found('This player does not exist or has hidden his stats.');
        return;
    }
    $s = [':s' => $sid, ':id' => $id];
    $ranked = ($p['kills'] + $p['deaths']) >= (int)$cfg['min_confrontations'];
    $rank = $ranked ? (int)qv('SELECT COUNT(*) + 1 FROM players p WHERE ' . eligible() . ' AND p.skill > :sk',
                              [':s' => $sid, ':sk' => $p['skill']]) : 0;
    $nranked = (int)qv('SELECT COUNT(*) FROM players p WHERE ' . eligible(), [':s' => $sid]);
    $st = server_status($sid);
    $isOnline = $st['online'] && in_array($id, array_column($st['players'] ?? [], 'id'), true);

    layout_start(strip_q3($p['name']), 'players');

    // ---------------------------------------------------------------- header
    echo '<section class="profile"><div class="avatar">' . h(mb_strtoupper(mb_substr(strip_q3($p['name']) ?: '?', 0, 1)))
        . '</div><div class="grow"><h1>' . q3($p['name']) . '</h1><div class="muted">'
        . ($isOnline ? '<span class="status on inline"><i></i>playing now</span> · ' : '')
        . 'Last seen ' . h(ago($p['last_seen'])) . ' · first seen ' . h(when($p['first_seen']))
        . ' · ' . num($p['connections']) . ' visits</div></div>'
        . '<div class="rankbox">' . ($ranked ? '<b>#' . $rank . '</b><span>of ' . num($nranked) . '</span>'
            : '<b>–</b><span>not ranked yet<br>' . max(0, (int)$cfg['min_confrontations'] - $p['kills'] - $p['deaths'])
              . ' to go</span>') . '</div></section>';

    echo '<div class="kpis wide">'
        . '<div><b class="acc">' . dec($p['skill'], 1) . '</b><span>Skill</span></div>'
        . '<div><b>' . num($p['kills']) . '</b><span>Kills</span></div>'
        . '<div><b>' . num($p['deaths']) . '</b><span>Deaths</span></div>'
        . '<div><b>' . kd($p['kills'], $p['deaths']) . '</b><span>K/D</span></div>'
        . '<div><b>' . num($p['assists']) . '</b><span>Assists</span></div>'
        . '<div><b>' . num($p['winstreak']) . '</b><span>Best streak</span></div>'
        . '<div><b>' . num($p['rounds']) . '</b><span>Rounds</span></div>'
        . '<div><b>' . num($p['teamkills']) . '</b><span>Team kills</span></div>'
        . '</div>';

    // ---------------------------------------------------------------- skill history
    $hist = q('SELECT day, skill FROM history WHERE server = :s AND player_id = :id ORDER BY day DESC LIMIT 120', $s);
    $points = array_map(fn($r) => [strtotime($r['day'] . ' 12:00'), (float)$r['skill']], array_reverse($hist));
    echo '<section class="panel"><div class="ph"><h2>Skill history</h2><span class="muted small">one point per day</span></div>'
        . svg_line($points, 'Skill history', 0) . '</section>';

    echo '<div class="grid g-1-1">';

    // ---------------------------------------------------------------- weapons
    $weapons = q('SELECT w.id, w.name, u.kills, u.deaths, u.teamkills FROM weaponusage u JOIN weapons w
                  ON w.server = u.server AND w.id = u.weapon_id WHERE u.server = :s AND u.player_id = :id
                  AND (u.kills > 0 OR u.deaths > 0) ORDER BY u.kills DESC, u.deaths DESC LIMIT 15', $s);
    echo '<section class="panel"><div class="ph"><h2>Weapons</h2></div>';
    if (!$weapons) {
        echo empty_state('No weapon stats yet.');
    } else {
        $max = max(1, max(array_column($weapons, 'kills')));
        echo '<table class="t"><thead><tr><th>Weapon</th><th></th><th class="r">Kills</th><th class="r">Deaths</th></tr></thead><tbody>';
        foreach ($weapons as $w) {
            echo '<tr><td><a href="' . h(url('weapon', ['id' => $w['id']])) . '">' . h(weapon_label($w['name'])) . '</a></td>'
                . '<td class="w40">' . bar($w['kills'], $max) . '</td><td class="r">' . num($w['kills'])
                . '</td><td class="r muted">' . num($w['deaths']) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section>';

    // ---------------------------------------------------------------- hit zones
    $kp = $dp = [];
    foreach (q('SELECT part, kills, deaths FROM bodyparts WHERE server = :s AND player_id = :id', $s) as $r) {
        $kp[$r['part']] = (int)$r['kills'];
        $dp[$r['part']] = (int)$r['deaths'];
    }
    echo '<section class="panel"><div class="ph"><h2>Hit zones</h2><span class="muted small">body part of the final hit</span></div>';
    if (!array_sum($kp) && !array_sum($dp)) {
        echo empty_state('No hit zone data yet.');
    } else {
        $hs = ($kp['head'] ?? 0) + ($kp['helmet'] ?? 0);
        echo '<div class="bodies"><figure>' . svg_body($kp, 'k') . '<figcaption><b>' . pct($hs, array_sum($kp))
            . '</b> head kills<br><span class="muted">his kills</span></figcaption></figure>'
            . '<figure>' . svg_body($dp, 'd') . '<figcaption><b>' . pct(($dp['head'] ?? 0) + ($dp['helmet'] ?? 0), array_sum($dp))
            . '</b> head deaths<br><span class="muted">his deaths</span></figcaption></figure></div>';
        unset($kp['body']);
        arsort($kp);
        echo '<div class="chips">';
        foreach (array_slice(array_filter($kp), 0, 6, true) as $part => $n) {
            echo '<span>' . h(part_label($part)) . ' <b>' . num($n) . '</b></span>';
        }
        echo '</div>';
    }
    echo '</section></div>';

    // ---------------------------------------------------------------- opponents
    $victims = q('SELECT p.id, p.name, o.kills FROM opponents o JOIN players p ON p.server = o.server AND p.id = o.victim_id
                  WHERE o.server = :s AND o.killer_id = :id AND p.hide = 0 ORDER BY o.kills DESC LIMIT 6', $s);
    $nemesis = q('SELECT p.id, p.name, o.kills FROM opponents o JOIN players p ON p.server = o.server AND p.id = o.killer_id
                  WHERE o.server = :s AND o.victim_id = :id AND p.hide = 0 ORDER BY o.kills DESC LIMIT 6', $s);
    echo '<div class="grid g-1-1-1">';
    foreach ([['Favourite victims', $victims, 'killed', 'k'], ['Nemesis', $nemesis, 'killed by', 'd']] as [$t, $list, $verb, $cls]) {
        echo '<section class="panel"><div class="ph"><h2>' . $t . '</h2></div>';
        if (!$list) {
            echo empty_state('Nobody yet.');
        } else {
            echo '<ol class="opp ' . $cls . '">';
            foreach ($list as $o) {
                echo '<li>' . player_link($o) . '<span class="muted">' . $verb . ' <b>' . num($o['kills']) . '×</b></span></li>';
            }
            echo '</ol>';
        }
        echo '</section>';
    }

    // ---------------------------------------------------------------- actions + details
    $actions = q('SELECT action, count FROM actions WHERE server = :s AND player_id = :id AND count > 0 ORDER BY count DESC', $s);
    echo '<section class="panel"><div class="ph"><h2>Details</h2></div><dl class="facts">'
        . '<dt>Suicides</dt><dd>' . num($p['suicides']) . '</dd>'
        . '<dt>Killed by team</dt><dd>' . num($p['teamdeaths']) . '</dd>'
        . '<dt>Worst streak</dt><dd>' . num(abs((int)$p['losestreak'])) . ' deaths</dd>'
        . '<dt>Current streak</dt><dd>' . ((int)$p['curstreak'] >= 0 ? '+' : '') . num($p['curstreak']) . '</dd>'
        . '<dt>Skill from assists</dt><dd>' . dec($p['assistskill'], 1) . '</dd>';
    foreach ($actions as $a) {
        echo '<dt>' . h(action_label($a['action'])) . '</dt><dd>' . num($a['count']) . '</dd>';
    }
    echo '</dl></section></div>';

    // ---------------------------------------------------------------- maps
    $maps = q('SELECT m.id, m.name, pm.kills, pm.deaths, pm.rounds FROM playermaps pm JOIN maps m
               ON m.server = pm.server AND m.id = pm.map_id WHERE pm.server = :s AND pm.player_id = :id
               ORDER BY pm.rounds DESC, pm.kills DESC LIMIT 20', $s);
    echo '<section class="panel"><div class="ph"><h2>Maps</h2></div>';
    if (!$maps) {
        echo empty_state('No map stats yet.');
    } else {
        echo '<div class="scroll"><table class="t"><thead><tr><th>Map</th><th class="r">Rounds</th><th class="r">Kills</th>'
            . '<th class="r">Deaths</th><th class="r">K/D</th></tr></thead><tbody>';
        foreach ($maps as $m) {
            echo '<tr><td><a href="' . h(url('map', ['id' => $m['id']])) . '">' . h(map_label($m['name'])) . '</a></td>'
                . '<td class="r">' . num($m['rounds']) . '</td><td class="r">' . num($m['kills']) . '</td>'
                . '<td class="r">' . num($m['deaths']) . '</td><td class="r">' . kd($m['kills'], $m['deaths']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
    layout_end();
}

// ====================================================================== weapons and maps
function page_weapons(string $sid): void
{
    $s = [':s' => $sid];
    $rows = q('SELECT * FROM weapons WHERE server = :s AND (kills > 0 OR suicides > 0 OR teamkills > 0) ORDER BY kills DESC', $s);
    $total = array_sum(array_column($rows, 'kills'));
    $max = $rows ? max(1, (int)$rows[0]['kills']) : 1;
    // best player per weapon
    $best = [];
    foreach (q('SELECT u.weapon_id, p.id, p.name, u.kills FROM weaponusage u JOIN players p ON p.server = u.server
                AND p.id = u.player_id WHERE u.server = :s AND p.hide = 0 AND u.kills > 0
                ORDER BY u.weapon_id, u.kills DESC', $s) as $r) {
        $best[$r['weapon_id']] ??= $r;
    }
    layout_start('Weapons', 'weapons');
    echo '<div class="pagehead"><h1>Weapons</h1><span class="muted">' . num($total) . ' kills</span></div>'
        . '<section class="panel flush">';
    if (!$rows) {
        echo empty_state('No weapon stats yet.');
    } else {
        echo '<div class="scroll"><table class="t big"><thead><tr><th>Weapon</th><th class="hide-s"></th><th class="r">Kills</th>'
            . '<th class="r">Share</th><th class="r hide-m">Team kills</th><th class="r hide-m">Suicides</th>'
            . '<th class="hide-s">Best player</th></tr></thead><tbody>';
        foreach ($rows as $w) {
            $b = $best[$w['id']] ?? null;
            echo '<tr><td><a href="' . h(url('weapon', ['id' => $w['id']])) . '">' . h(weapon_label($w['name'])) . '</a>'
                . '<div class="muted mono tiny">' . h($w['name']) . '</div></td>'
                . '<td class="w30 hide-s">' . bar($w['kills'], $max) . '</td><td class="r strong">' . num($w['kills']) . '</td>'
                . '<td class="r">' . pct($w['kills'], $total) . '</td><td class="r hide-m">' . num($w['teamkills']) . '</td>'
                . '<td class="r hide-m">' . num($w['suicides']) . '</td><td class="hide-s">'
                . ($b ? player_link($b) . ' <span class="muted">' . num($b['kills']) . '</span>' : '<span class="muted">–</span>')
                . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
    layout_end();
}

function page_weapon(string $sid, int $id): void
{
    $w = q1('SELECT * FROM weapons WHERE server = ? AND id = ?', [$sid, $id]);
    if ($w === null) {
        not_found('Unknown weapon.');
        return;
    }
    $total = (int)qv('SELECT COALESCE(SUM(kills),0) FROM weapons WHERE server = ?', [$sid]);
    $top = q('SELECT p.id, p.name, u.kills, u.deaths FROM weaponusage u JOIN players p ON p.server = u.server
              AND p.id = u.player_id WHERE u.server = :s AND u.weapon_id = :w AND p.hide = 0 AND u.kills > 0
              ORDER BY u.kills DESC LIMIT 25', [':s' => $sid, ':w' => $id]);
    layout_start(weapon_label($w['name']), 'weapons');
    echo '<div class="pagehead"><a class="back" href="' . h(url('weapons')) . '">← Weapons</a><h1>'
        . h(weapon_label($w['name'])) . '</h1><span class="muted mono">' . h($w['name']) . '</span></div>'
        . '<div class="kpis"><div><b>' . num($w['kills']) . '</b><span>Kills</span></div>'
        . '<div><b>' . pct($w['kills'], $total) . '</b><span>of all kills</span></div>'
        . '<div><b>' . num($w['teamkills']) . '</b><span>Team kills</span></div>'
        . '<div><b>' . num($w['suicides']) . '</b><span>Suicides</span></div></div>';
    echo '<section class="panel"><div class="ph"><h2>Best players</h2></div>';
    ranked_list($top, 'kills', 'deaths', 'Kills', 'Killed by it');
    echo '</section>';
    layout_end();
}

function page_maps(string $sid): void
{
    $rows = q('SELECT * FROM maps WHERE server = :s ORDER BY rounds DESC, kills DESC', [':s' => $sid]);
    $max = $rows ? max(1, max(array_column($rows, 'rounds'))) : 1;
    layout_start('Maps', 'maps');
    echo '<div class="pagehead"><h1>Maps</h1><span class="muted">' . count($rows) . ' maps</span></div>'
        . '<section class="panel flush">';
    if (!$rows) {
        echo empty_state('No map stats yet.');
    } else {
        echo '<div class="scroll"><table class="t big"><thead><tr><th>Map</th><th class="hide-s"></th><th class="r">Played</th>'
            . '<th class="r">Kills</th><th class="r hide-s">Kills / round</th><th class="r hide-m">Team kills</th>'
            . '<th class="r hide-m">Suicides</th></tr></thead><tbody>';
        foreach ($rows as $m) {
            echo '<tr><td><a href="' . h(url('map', ['id' => $m['id']])) . '">' . h(map_label($m['name'])) . '</a>'
                . '<div class="muted mono tiny">' . h($m['name']) . '</div></td>'
                . '<td class="w30 hide-s">' . bar($m['rounds'], $max, 'blue') . '</td><td class="r strong">' . num($m['rounds']) . '</td>'
                . '<td class="r">' . num($m['kills']) . '</td><td class="r hide-s">'
                . ($m['rounds'] ? dec($m['kills'] / $m['rounds'], 1) : '–') . '</td>'
                . '<td class="r hide-m">' . num($m['teamkills']) . '</td><td class="r hide-m">' . num($m['suicides']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
    layout_end();
}

function page_map(string $sid, int $id): void
{
    $m = q1('SELECT * FROM maps WHERE server = ? AND id = ?', [$sid, $id]);
    if ($m === null) {
        not_found('Unknown map.');
        return;
    }
    $top = q('SELECT p.id, p.name, pm.kills, pm.deaths, pm.rounds FROM playermaps pm JOIN players p ON p.server = pm.server
              AND p.id = pm.player_id WHERE pm.server = :s AND pm.map_id = :m AND p.hide = 0 AND pm.kills > 0
              ORDER BY pm.kills DESC LIMIT 25', [':s' => $sid, ':m' => $id]);
    layout_start(map_label($m['name']), 'maps');
    echo '<div class="pagehead"><a class="back" href="' . h(url('maps')) . '">← Maps</a><h1>' . h(map_label($m['name']))
        . '</h1><span class="muted mono">' . h($m['name']) . '</span></div>'
        . '<div class="kpis"><div><b>' . num($m['rounds']) . '</b><span>Played</span></div>'
        . '<div><b>' . num($m['kills']) . '</b><span>Kills</span></div>'
        . '<div><b>' . ($m['rounds'] ? dec($m['kills'] / $m['rounds'], 1) : '–') . '</b><span>Kills / round</span></div>'
        . '<div><b>' . num($m['teamkills']) . '</b><span>Team kills</span></div></div>';
    echo '<section class="panel"><div class="ph"><h2>Best players on this map</h2></div>';
    ranked_list($top, 'kills', 'deaths', 'Kills', 'Deaths');
    echo '</section>';
    layout_end();
}

function ranked_list(array $rows, string $a, string $b, string $la, string $lb): void
{
    if (!$rows) {
        echo empty_state('Nobody yet.');
        return;
    }
    $max = max(1, (int)$rows[0][$a]);
    echo '<table class="t"><thead><tr><th class="c">#</th><th>Player</th><th class="hide-s"></th><th class="r">' . $la
        . '</th><th class="r">' . $lb . '</th><th class="r">K/D</th></tr></thead><tbody>';
    foreach ($rows as $i => $r) {
        echo '<tr><td class="c rank r' . ($i + 1) . '">' . ($i + 1) . '</td><td>' . player_link($r) . '</td>'
            . '<td class="w40 hide-s">' . bar($r[$a], $max) . '</td><td class="r strong">' . num($r[$a]) . '</td>'
            . '<td class="r muted">' . num($r[$b]) . '</td><td class="r">' . kd($r['kills'], $r['deaths']) . '</td></tr>';
    }
    echo '</tbody></table>';
}
