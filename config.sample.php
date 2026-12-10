<?php
/*
 * b3pystats configuration. Copy this file to config.php and adjust it.
 */
return [
    // Shown in the browser title and the header
    'title' => 'Server Stats',

    // Folder for the SQLite database (the copy of the stats). Best outside the web root,
    // e.g. '/var/www/vhosts/example.com/b3pystats-data'. Must be writable by PHP.
    'data_dir' => __DIR__ . '/data',

    // Your b3py bots. "id" = settings.server_id and "key" = settings.key in the bot's conf/plugin_xlrsync.json.
    // Generate a key with: openssl rand -hex 32
    'servers' => [
        [
            'id'   => 'main',
            'name' => 'My UrT Server',
            'key'  => 'PASTE-THE-KEY-FROM-plugin_xlrsync.json',
        ],
        // ['id' => 'cw', 'name' => 'Clanwar Server', 'key' => '...'],
    ],

    // Players need at least this many kills + deaths to appear in rankings and awards
    // (same idea as Kswitch_confrontations in the bot)
    'min_confrontations' => 50,

    // Only players seen in the last N days appear in rankings and awards (0 = everybody)
    'max_days' => 0,

    // Rows per page in the ranking
    'per_page' => 50,

    // Show a server as offline when no push arrived for this many seconds (push interval is 1 min by default)
    'offline_after' => 300,

    // Time zone and date format for all dates
    'timezone' => 'Europe/Berlin',
    'date_format' => 'Y-m-d H:i',

    // Allowed difference between the bot's and the web server's clock (both should use NTP)
    'max_clock_skew' => 300,
];
