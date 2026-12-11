<p align="center"><img src="assets/favicon.svg" width="96" height="96" alt="b3pystats logo"></p>

# b3pystats – public XLRstats website for b3py

A modern, dark stats website for [b3py](https://github.com/Chris-The-Tuner/b3py) bots, in the spirit of the old
XLRstats web front end. One installation shows **any number of bots** (server switcher in the header).

```
 b3py bot ──(xlrsync plugin: signed HTTPS push, every minute)──▶ push.php ──▶ SQLite copy ◀── visitors (index.php)
```

* **Push only**: the bot sends its changes to the website. Nothing connects to the bot, no port is opened on the
  game server.
* The website keeps its **own copy** in SQLite and serves every page from it – visitors never cause load on the bot.
  Only changed rows are sent (SQLite triggers on the bot side), a full resend happens automatically when needed.
* Requests are signed with HMAC-SHA256 (timestamp + one-time nonce, no replay). IPs and GUIDs never leave the bot.
* Plain PHP, no framework, no JavaScript, no external fonts or CDNs. Charts are server-side SVG.

## Pages

| Page | What it shows |
|---|---|
| Overview | Server live/offline, map, game type, players online (with skill), players per hour (24 h), top 10, awards, popular weapons, recently played maps |
| Ranking | Sortable by skill, kills, K/D, assists, best streak, rounds, last seen; paging; player search |
| Player | Rank, skill, K/D, streaks …, **skill history chart**, weapons, **hit zones** (kills and deaths per body part), favourite victims, nemesis, flag captures, maps |
| Weapons / weapon | Kills, share, team kills, suicides, best player per weapon; top 25 per weapon |
| Maps / map | Times played, kills, kills per round; top 25 per map |

Awards: Top gun, Killing machine, Headhunter, Butcher (knife), Sniper, Demolition expert, Kung fu master (boot/goomba),
Flag runner, Unstoppable (streak), Team player (assists), Veteran (rounds), Friendly fire.

Players hidden in the game with `!xlrhide` are not shown anywhere. Rankings and awards only list players with at
least `min_confrontations` kills + deaths (and optionally seen in the last `max_days` days).

## Requirements

* PHP 8.1+ with `pdo_sqlite` and `zlib` (standard on Plesk and most hosters), HTTPS recommended
* Each bot: b3py **1.5.0+** with the `xlrsync` plugin enabled (the `xlrstats` plugin must be enabled as well)
* Both machines with a correct clock (NTP) – pushes older than 5 minutes are rejected

## Installation

### 1. Web side – get the files

**a) git (recommended, easy updates)**

```bash
cd /var/www/vhosts/example.com/httpdocs
git clone https://github.com/Chris-The-Tuner/b3pystats.git
```

**b) Plesk Git extension** – *Websites & Domains → Git → Add repository*: remote repository
`https://github.com/Chris-The-Tuner/b3pystats.git`, deployment path e.g. `httpdocs/stats`.

**c) ZIP** – download the ZIP from GitHub, unpack it and upload the folder with FTP / the Plesk file manager.

A subdomain such as `stats.example.com` pointing to the folder works just as well.

### 2. Web side – configuration

```bash
cp config.sample.php config.php
openssl rand -hex 32        # one key per bot
```

Edit `config.php`:

```php
'title'    => 'My Clan Stats',
'data_dir' => '/var/www/vhosts/example.com/b3pystats-data',   // outside httpdocs, writable by PHP
'servers'  => [
    ['id' => 'main', 'name' => 'Public CTF', 'key' => '<key 1>'],
    ['id' => 'cw',   'name' => 'Clanwar',    'key' => '<key 2>'],
],
```

* `id`: short and unique (letters, digits, `-`, `_`). It is the same value as `server_id` on the bot.
* `data_dir`: create the folder first if PHP may not create it. The default (`data/` inside b3pystats) works too and
  is protected by `.htaccess`.
* Other settings: `min_confrontations`, `max_days`, `per_page`, `offline_after`, `timezone`, `date_format` –
  explained in `config.sample.php`.

### 3. Bot side (on each game server)

Update b3py to 1.5.0 or newer (`./update.sh`). Enable the plugin in **your** `conf/b3.json`:

```json
{ "plugins": [ {"name": "xlrsync", "enabled": true} ] }
```

Create `conf/plugin_xlrsync.json`:

```json
{
  "settings": {
    "url": "https://stats.example.com/push.php",
    "server_id": "main",
    "key": "<the same key as in config.php>"
  }
}
```

Restart the bot. Within a minute the first push arrives and the website shows the server. On the first start the bot
sends all existing XLRstats data (spread over a few pushes on big databases). In the game, `!xlrsync` shows the
last result, `!xlrsync now` pushes immediately and `!xlrsync full` resends everything.

All plugin settings (interval, batch size, gzip, …) are described in `CONFIG.md` of b3py.

## Updating

| Installed with | Update |
|---|---|
| git | `cd b3pystats && git pull` |
| Plesk Git | *Git → Pull updates* |
| ZIP | upload the new files over the old folder – `config.php` and `data/` are not in the ZIP |

The database is upgraded automatically.

## How the data gets there

* On the bot, SQLite triggers note the key of every changed XLRstats row in a queue table (only while the plugin
  runs). Every minute the plugin sends the current content of those rows in batches of 500, plus the server status
  (host name, map, game type, players online). Deleted rows are sent as deletions.
* The bot generates a random **epoch** once. If the website does not know the epoch (new installation, database
  deleted, bot database replaced), it drops its copy of that server and asks the bot for a full resend.
* The website builds the skill history itself (one point per player and day) and counts the players online per hour.
  Both start when the website starts receiving data.
* Extra statistics collected by `xlrsync` while XLRstats is active: opponents (who killed whom), the body part of
  the final hit (kills and deaths) and actions such as flag captures.

## Protecting files

`.htaccess` files block `config.php`, `lib/` and `data/` on Apache (Plesk default). With **nginx only** add to the
nginx directives (Plesk: *Apache & nginx Settings → Additional nginx directives*):

```nginx
location ~ ^/stats/(lib|data)/ { deny all; }
location ~ ^/stats/config(\.sample)?\.php$ { deny all; }
```

Best: `data_dir` outside the web root.

## Troubleshooting

`!xlrsync` in the game (or the bot log) shows the answer of the website:

| Message | Cause |
|---|---|
| `unknown server id` | `server_id` of the bot is not in `servers` of `config.php` |
| `unauthorized (key differs?)` | `key` in `config.php` differs from the bot's `plugin_xlrsync.json` |
| `timestamp out of range` | Clock of web server or game server is wrong – enable NTP (`timedatectl set-ntp true`) |
| `key in config.php is missing or shorter than 32 characters` | Use `openssl rand -hex 32` |
| `PHP zlib missing` | Set `"gzip": false` in `plugin_xlrsync.json` or enable zlib |
| `error: <urlopen error …>` | Wrong `url`, website down, or the game server cannot reach it |
| `database error` | `data_dir` not writable – see the PHP error log |
| Log says `settings.url is not set` / `settings.key …` | The plugin pushes nothing until url, key and server_id are set |

## License

GPL-2.0, like b3py.
