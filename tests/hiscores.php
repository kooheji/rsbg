<?php
declare(strict_types=1);

require __DIR__ . '/../hiscores.php';

function check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('Failed: ' . $label);
    }
    echo "OK $label\n";
}

$base = sys_get_temp_dir() . '/rsbg-test-' . bin2hex(random_bytes(6));
mkdir($base, 0700);
register_shutdown_function(static function () use ($base): void {
    foreach (glob($base . '/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($base);
});

check(rsbg_parse_query('game=OSRS&player=  A_B-2  ') === ['a b-2', 'osrs'], 'Normalize player and game');
check(rsbg_parse_query('player=One+Name') === ['one name', 'rs3'], 'Default game and decoded space');
foreach (['', 'player[]=x', 'player=x&player=y', 'player=test&game=x', 'player=test&url=other',
    'player=1234567890123', 'player=x%00', 'player=%FF', 'player=___', str_repeat('x', 257)] as $bad) {
    check(rsbg_parse_query($bad) === null, 'Reject malformed query ' . substr($bad, 0, 28));
}
check(rsbg_client_key('192.0.2.1') === rsbg_client_key('::ffff:192.0.2.1'), 'IPv4-mapped IPv6 normalizes');
check(rsbg_client_key('2001:db8:1:2::1') === rsbg_client_key('2001:db8:1:2::2'), 'IPv6 subnet shares limit');
check(rsbg_client_key('2001:db8:1:2::1') !== rsbg_client_key('2001:db8:1:3::1'), 'Separate IPv6 subnets');
$csv = str_repeat("123,99,10000\r\n", 30);
check(rsbg_valid_csv($csv . "99,100\n", 'rs3'), 'Accept CRLF skill rows and trailing activity rows');
check(rsbg_valid_csv(str_repeat("123,99,10000\n", 25), 'osrs'), 'Accept OSRS including Sailing');
check(!rsbg_valid_csv(str_repeat("123,99,10000\n", 24), 'osrs'), 'Reject missing skill row');
check(!rsbg_valid_csv("<html>error</html>", 'rs3'), 'Reject HTML body');

putenv('RSBG_STATE_DIR=' . $base);
check(rsbg_state_path(__DIR__, dirname(__DIR__)) === realpath($base) . '/hiscores-v1.sqlite3', 'Private state path');
try {
    rsbg_state_path(dirname($base), '');
    throw new LogicException('Writable path in document root was accepted');
} catch (RuntimeException $expected) {
    check(str_contains($expected->getMessage(), 'outside the web root'), 'Reject state inside the web root');
}
putenv('RSBG_STATE_DIR');

$now = 600;
$state = new RsbgState($base . '/basic');
$lease = $state->admit('client', 'rs3:alice', $now);
check(isset($lease['token']), 'Reserve lookup lease');
check($state->admit('other', 'rs3:alice', $now) === ['status' => 503, 'retry' => 2], 'Deduplicate a pending lookup');
$state->complete('rs3:alice', $lease['token'], ['status' => 200, 'body' => $csv], $now);
$hit = $state->admit('client', 'rs3:alice', $now + 5);
check($hit['body'] === $csv && $hit['ttl'] === 295 && $hit['cache'] === 'HIT', 'Cached success with remaining TTL');

$lease = $state->admit('client', 'osrs:missing', $now + 10);
$state->complete('osrs:missing', $lease['token'], ['status' => 404], $now + 10);
check($state->admit('client', 'osrs:missing', $now + 11)['status'] === 404, 'Cache upstream 404');
check(isset($state->admit('client', 'osrs:missing', $now + 55)['token']), 'Negative cache expires');

$lease = $state->admit('client', 'rs3:alice', $now + 301);
check($lease['fallback']['status'] === 200, 'Expired freshness provides a successful fallback');
$state->complete('rs3:alice', $lease['token'], ['status' => 503, 'retry' => 30], $now + 301);
check($state->admit('client', 'rs3:alice', $now + 302)['cache'] === 'STALE', 'Serve stale during upstream cooldown');
check($state->admit('client', 'rs3:other', $now + 302) === ['status' => 503, 'retry' => 29], 'Cooldown blocks upstream');
check(isset($state->admit('client', 'rs3:other', $now + 332)['token']), 'Cooldown expires');
check($state->admit('client', 'rs3:alice', $now + 3600)['fallback'] === null, 'Stale cache hard expiry');

$state = new RsbgState($base . '/parallel');
for ($i = 0; $i < RSBG_IN_FLIGHT; $i++) {
    if (!isset($state->admit('client', "rs3:user$i", $now)['token'])) {
        throw new RuntimeException('Expected an in-flight slot');
    }
}
check($state->admit('client', 'rs3:extra', $now)['status'] === 503, 'Cap parallel upstream work');
check(isset($state->admit('client', 'rs3:extra', $now + 10)['token']), 'Recover expired leases');

$state = new RsbgState($base . '/upstream');
for ($i = 0; $i < RSBG_UPSTREAM_LIMIT; $i++) {
    $key = "osrs:user$i";
    $lease = $state->admit('client', $key, $now);
    $state->complete($key, $lease['token'], ['status' => 404], $now);
}
check($state->admit('other', 'osrs:extra', $now)['status'] === 503, 'Enforce shared upstream budget');
check($state->admit('other', 'osrs:user0', $now)['status'] === 404, 'Cache remains available with no miss budget');

$state = new RsbgState($base . '/client');
$lease = $state->admit('client', 'rs3:alice', $now);
$state->complete('rs3:alice', $lease['token'], ['status' => 200, 'body' => $csv], $now);
for ($i = 1; $i < RSBG_CLIENT_LIMIT; $i++) {
    if ($state->admit('client', 'rs3:alice', $now)['status'] !== 200) {
        throw new RuntimeException('Expected a client slot');
    }
}
check($state->admit('client', 'rs3:alice', $now)['status'] === 429, 'Enforce client budget on cache hits');
check($state->admit('other', 'rs3:alice', $now)['status'] === 200, 'Separate clients have separate budgets');
check($state->admit('client', 'rs3:alice', $now + 60)['status'] === 200, 'Client bucket rolls over');
