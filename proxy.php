<?php
declare(strict_types=1);

require_once __DIR__ . '/hiscores.php';

header('Content-Type: text/plain; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo 'Use GET for HiScores lookups.';
    exit;
}

$query = rsbg_parse_query($_SERVER['QUERY_STRING'] ?? '');
if ($query === null) {
    http_response_code(400);
    echo 'Use a valid player name (1–12 characters) and game (rs3 or osrs).';
    exit;
}

[$player, $game] = $query;
try {
    $path = rsbg_state_path(__DIR__, $_SERVER['DOCUMENT_ROOT'] ?? '');
    // Only the web server may resolve a trusted reverse proxy to a client address.
    $client = rsbg_client_key($_SERVER['REMOTE_ADDR'] ?? '');
    $result = rsbg_lookup(new RsbgState($path), $client, $player, $game, 'rsbg_fetch');
} catch (Throwable $error) {
    // Avoid flooding logs during expected SQLite contention.
    if (!$error instanceof PDOException || !in_array($error->errorInfo[1] ?? null, [5, 6], true)) {
        error_log('RSBG HiScores proxy: ' . $error->getMessage());
    }
    $result = ['status' => 503, 'retry' => 10];
}

$status = $result['status'];
http_response_code($status);
if (isset($result['cache'])) {
    header('X-RSBG-Cache: ' . $result['cache']);
}
if ($status === 200 && $result['ttl'] > 0) {
    header('Cache-Control: public, max-age=' . $result['ttl']);
}
if (isset($result['retry'])) {
    header('Retry-After: ' . $result['retry']);
}

echo match ($status) {
    200 => $result['body'],
    404 => 'Player not found in the selected game.',
    429 => 'Too many lookups. Try again shortly.',
    default => 'HiScores temporarily unavailable. Try again shortly.',
};
