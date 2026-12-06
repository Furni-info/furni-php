<?php

declare(strict_types=1);

/*
 * Fixture mode only: a stand-in for the Furni.info API's market route, so the embed demo's browser
 * code has something to talk to with no network. It does what the real API is documented to do for
 * publishable keys: answer only from the origins on the key's allow-list (403 forbidden-origin
 * otherwise), read only, and the CORS headers a browser needs. It is not the API: it is the same
 * sample answer for every furni, and the two keys below exist nowhere else.
 *
 *   pk_fixture_allowed   : allowed from this site's own origin
 *   pk_fixture_elsewhere : allowed only from https://other.example, so this site is refused
 *   sk_fixture_secret    : a secret key has no origin check: it answers from anywhere, which is exactly
 *                          why it must never be put in a page
 */

use Furni\Testing\MarketFixtures;

require __DIR__.'/../bootstrap.php';

if (! is_fixture_mode()) {
    http_response_code(404);
    echo 'The stand-in API exists in fixture mode only.';
    exit;
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? null;
$origin = is_string($origin) && preg_match('~^https?://[A-Za-z0-9.\-]+(?::\d+)?$~', $origin) === 1 ? $origin : null;
$host = $_SERVER['HTTP_HOST'] ?? '';
$self = (($_SERVER['HTTPS'] ?? '') !== '' ? 'https' : 'http').'://'.(is_string($host) ? $host : '');

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Vary: Origin');
if ($origin !== null) {
    // The sample answers carry the permission to read them, including the refusals, so a page can say why.
    header('Access-Control-Allow-Origin: '.$origin);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    header('Access-Control-Allow-Methods: GET');
    header('Access-Control-Allow-Headers: Authorization, Accept');
    header('Access-Control-Max-Age: 600');
    http_response_code(204);
    exit;
}

/** A problem+json answer, and the end of the request. */
function embed_problem(int $status, string $slug, string $title, string $detail): never
{
    http_response_code($status);
    header('Content-Type: application/problem+json');
    echo json_encode(['type' => 'https://furni.info/problems/'.$slug, 'title' => $title, 'status' => $status, 'detail' => $detail], JSON_THROW_ON_ERROR);
    exit;
}

$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$key = is_string($auth) && str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : '';
$allowed = ['pk_fixture_allowed' => [$self], 'pk_fixture_elsewhere' => ['https://other.example']];
if (! isset($allowed[$key]) && $key !== 'sk_fixture_secret') {
    embed_problem(401, 'unauthorized', 'Unauthorized', 'The key is missing, malformed, revoked or expired.');
}
if (isset($allowed[$key]) && ($origin === null || ! in_array($origin, $allowed[$key], true))) {
    embed_problem(403, 'forbidden-origin', 'Forbidden origin', 'This publishable key may not be used from this origin.');
}
$path = $_SERVER['PATH_INFO'] ?? '';
$path = is_string($path) ? $path : '';
if ($path === '/v1/meta/quota') {
    // Cost 0: what the key itself may do. These limits are the stand-in's own, not the API's.
    header('Content-Type: application/json');
    echo json_encode(['data' => ['key' => ['id' => 'key_fixture', 'name' => 'Fixture key', 'env' => 'test', 'exposure' => $key === 'sk_fixture_secret' ? 'secret' : 'publishable'],
        'limits' => ['burst_capacity' => $key === 'sk_fixture_secret' ? 25 : 5, 'burst_refill_per_s' => $key === 'sk_fixture_secret' ? 0.6 : 0.1, 'daily_requests' => $key === 'sk_fixture_secret' ? 10000 : 1000, 'streams' => 0, 'upstream_daily' => 0]]], JSON_THROW_ON_ERROR);
    exit;
}
if (preg_match('~^/v1/furni/([^/]+)/market$~', $path, $m) !== 1 || rawurldecode($m[1]) !== 'throne') {
    embed_problem(404, 'not-found', 'Not found', 'The stand-in API knows only the throne.');
}
header('Content-Type: application/json');
echo MarketFixtures::itemMarket()->body;
