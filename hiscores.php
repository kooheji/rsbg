<?php
declare(strict_types=1);

const RSBG_URLS = [
    'rs3' => 'https://secure.runescape.com/m=hiscore/index_lite.ws',
    'osrs' => 'https://secure.runescape.com/m=hiscore_oldschool/index_lite.ws',
];
const RSBG_SKILL_ROWS = ['rs3' => 30, 'osrs' => 25];
const RSBG_MAX_BODY = 65536;
const RSBG_CLIENT_LIMIT = 60;
const RSBG_UPSTREAM_LIMIT = 30;
const RSBG_IN_FLIGHT = 3;
const RSBG_CACHE_LIMIT = 512;

function rsbg_parse_query(string $query): ?array
{
    if (strlen($query) > 256 || $query === '') {
        return null;
    }

    $values = [];
    foreach (explode('&', $query) as $part) {
        [$key, $value] = array_pad(explode('=', $part, 2), 2, null);
        if (!in_array($key, ['player', 'game'], true) || isset($values[$key]) || $value === null) {
            return null;
        }
        $values[$key] = urldecode($value);
    }
    $player = strtolower(trim(str_replace('_', ' ', $values['player'] ?? ''), ' '));
    $game = strtolower($values['game'] ?? 'rs3');
    if (!isset(RSBG_URLS[$game]) || !preg_match('/\A[a-z0-9 -]{1,12}\z/', $player) ||
        !preg_match('/[a-z0-9]/', $player)) {
        return null;
    }
    return [$player, $game];
}

function rsbg_client_key(string $ip): string
{
    $packed = @inet_pton($ip);
    if ($packed === false) {
        return 'unknown';
    }
    // Treat IPv4-mapped IPv6 as IPv4, and group IPv6 addresses by /64.
    if (strlen($packed) === 16) {
        $packed = str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")
            ? substr($packed, 12) : substr($packed, 0, 8);
    }
    return hash('sha256', $packed);
}

function rsbg_state_path(string $appDir, string $documentRoot): string
{
    $dir = getenv('RSBG_STATE_DIR');
    if ($dir === false || $dir === '') {
        $dir = sys_get_temp_dir() . '/rsbg-' . substr(hash('sha256', $appDir), 0, 20);
    }
    if (!str_starts_with($dir, '/')) {
        throw new RuntimeException('RSBG_STATE_DIR must be an absolute path');
    }
    if (is_link($dir) || (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir))) {
        throw new RuntimeException('State directory is unavailable');
    }
    $real = realpath($dir);
    if ($real === false || !is_writable($real) || (fileperms($real) & 0077) !== 0) {
        throw new RuntimeException('State directory must be writable and private (mode 0700)');
    }
    foreach ([$appDir, $documentRoot] as $root) {
        $root = $root === '' ? false : realpath($root);
        if ($root !== false && str_starts_with($real . '/', rtrim($root, '/') . '/')) {
            throw new RuntimeException('State directory must be outside the web root');
        }
    }
    $path = $real . '/hiscores-v1.sqlite3';
    if (is_link($path)) {
        throw new RuntimeException('Unexpected state file');
    }
    return $path;
}

final class RsbgState
{
    private PDO $db;

    public function __construct(string $path)
    {
        $this->db = new PDO('sqlite:' . $path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->exec('PRAGMA busy_timeout = 150');
        if ((int)$this->db->query('PRAGMA user_version')->fetchColumn() === 0) {
            $this->atomic(function (): void {
                $this->db->exec('CREATE TABLE IF NOT EXISTS rates (
                    bucket TEXT PRIMARY KEY, hits INTEGER NOT NULL, expires INTEGER NOT NULL
                ); CREATE TABLE IF NOT EXISTS cache (
                    player_key TEXT PRIMARY KEY, status INTEGER NOT NULL, body TEXT NOT NULL,
                    fresh INTEGER NOT NULL, expires INTEGER NOT NULL
                ); CREATE TABLE IF NOT EXISTS leases (
                    player_key TEXT PRIMARY KEY, token TEXT NOT NULL, expires INTEGER NOT NULL
                ); PRAGMA user_version = 1');
            });
        }
    }

    private function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    private function atomic(callable $operation): mixed
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $result = $operation();
            $this->db->exec('COMMIT');
            return $result;
        } catch (Throwable $error) {
            $this->db->exec('ROLLBACK');
            throw $error;
        }
    }

    private function take(string $bucket, int $limit, int $end): bool
    {
        $stmt = $this->query('INSERT INTO rates VALUES (?, 1, ?)
            ON CONFLICT(bucket) DO UPDATE SET hits = hits + 1 WHERE hits < CAST(? AS INTEGER)',
            [$bucket, $end, $limit]);
        return $stmt->rowCount() === 1;
    }

    public function admit(string $client, string $key, int $now): array
    {
        return $this->atomic(function () use ($client, $key, $now): array {
            $end = (intdiv($now, 60) + 1) * 60;
            $bucket = 'client:' . $client;
            $this->query('DELETE FROM rates WHERE expires <= ?', [$now]);
            if (!$this->query('SELECT 1 FROM rates WHERE bucket = ?', [$bucket])->fetchColumn() &&
                (int)$this->db->query("SELECT count(*) FROM rates WHERE bucket LIKE 'client:%'")->fetchColumn() >= 4096) {
                return ['status' => 503, 'retry' => $end - $now];
            }
            if (!$this->take($bucket, RSBG_CLIENT_LIMIT, $end)) {
                return ['status' => 429, 'retry' => $end - $now];
            }

            $cached = $this->query('SELECT * FROM cache WHERE player_key = ? AND expires > ?', [$key, $now])
                ->fetch(PDO::FETCH_ASSOC);
            if ($cached && $cached['fresh'] > $now) {
                return self::cached($cached, $now);
            }
            $unavailable = static fn (int $retry): array => $cached && $cached['status'] === 200
                ? self::cached($cached, $now) : ['status' => 503, 'retry' => $retry];

            $cooldown = $this->query("SELECT expires FROM rates WHERE bucket = 'upstream:cooldown'")->fetchColumn();
            if ($cooldown !== false) {
                return $unavailable((int)$cooldown - $now);
            }

            $this->query('DELETE FROM leases WHERE expires <= ?', [$now]);
            if ($this->query('SELECT 1 FROM leases WHERE player_key = ?', [$key])->fetchColumn() ||
                (int)$this->db->query('SELECT count(*) FROM leases')->fetchColumn() >= RSBG_IN_FLIGHT) {
                return $unavailable(2);
            }
            if (!$this->take('upstream:global', RSBG_UPSTREAM_LIMIT, $end)) {
                return $unavailable($end - $now);
            }
            $token = bin2hex(random_bytes(12));
            $this->query('INSERT INTO leases VALUES (?, ?, ?)', [$key, $token, $now + 10]);
            return ['token' => $token, 'fallback' => $cached ?: null];
        });
    }

    public function complete(string $key, string $token, array $result, int $now): void
    {
        $this->atomic(function () use ($key, $token, $result, $now): void {
            $removed = $this->query('DELETE FROM leases WHERE player_key = ? AND token = ?', [$key, $token]);
            if ($removed->rowCount() !== 1) {
                return;
            }
            if (in_array($result['status'], [200, 404], true)) {
                $ok = $result['status'] === 200;
                $this->query('DELETE FROM cache WHERE expires <= ?', [$now]);
                $this->query('REPLACE INTO cache VALUES (?, ?, ?, ?, ?)', [
                    $key, $result['status'], $result['body'] ?? '', $now + ($ok ? 300 : 45), $now + ($ok ? 3600 : 45),
                ]);
                $this->db->exec('DELETE FROM cache WHERE player_key IN (
                    SELECT player_key FROM cache ORDER BY expires DESC LIMIT -1 OFFSET ' . RSBG_CACHE_LIMIT . '
                )');
            } else {
                $this->query("INSERT INTO rates VALUES ('upstream:cooldown', 1, ?)
                    ON CONFLICT(bucket) DO UPDATE SET expires = max(expires, excluded.expires)",
                    [$now + $result['retry']]);
            }
        });
    }

    public static function cached(array $entry, int $now): array
    {
        $remaining = (int)$entry['fresh'] - $now;
        return [
            'status' => (int)$entry['status'], 'body' => $entry['body'],
            'cache' => $remaining > 0 ? 'HIT' : 'STALE', 'ttl' => max(0, $remaining),
        ];
    }
}

function rsbg_valid_csv(string $body, string $game): bool
{
    $rows = explode("\n", trim($body), RSBG_SKILL_ROWS[$game] + 1);
    if (count($rows) < RSBG_SKILL_ROWS[$game]) {
        return false;
    }
    for ($i = 0; $i < RSBG_SKILL_ROWS[$game]; $i++) {
        if (!preg_match('/\A-?[0-9]+,-?[0-9]+,-?[0-9]+\r?\z/', $rows[$i])) {
            return false;
        }
    }
    return true;
}

function rsbg_fetch(string $player, string $game): array
{
    $body = '';
    $url = RSBG_URLS[$game] . '?player=' . rawurlencode($player);
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT_MS => 2000,
        CURLOPT_TIMEOUT_MS => 5000,
        CURLOPT_USERAGENT => 'RuneScape Banner Generator (https://github.com/kooheji/rsbg)',
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > RSBG_MAX_BODY) {
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    $ok = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

    if ($ok !== false && $status === 200 && rsbg_valid_csv($body, $game)) {
        return ['status' => 200, 'body' => $body, 'cache' => 'MISS', 'ttl' => 300];
    }
    if ($ok !== false && $status === 404) {
        return ['status' => 404, 'cache' => 'MISS', 'ttl' => 45];
    }
    return ['status' => 503, 'retry' => $status === 429 ? 30 : 10];
}

function rsbg_lookup(RsbgState $state, string $client, string $player, string $game, callable $fetch): array
{
    $key = $game . ':' . $player;
    $admission = $state->admit($client, $key, time());
    if (!isset($admission['token'])) {
        return $admission;
    }

    $result = $fetch($player, $game);
    $now = time();
    $state->complete($key, $admission['token'], $result, $now);
    $fallback = $admission['fallback'];
    if ($result['status'] === 503 && $fallback !== null && $fallback['expires'] > $now) {
        return RsbgState::cached($fallback, $now);
    }
    return $result;
}
