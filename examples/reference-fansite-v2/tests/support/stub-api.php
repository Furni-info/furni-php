<?php

declare(strict_types=1);

/*
 * A stand-in for the Furni.info API in live-mode tests (php -S … stub-api.php): it wants the key it was
 * started with (STUB_KEY), answers from the sample dataset, and can be made to fail by the item it is
 * asked about. It writes what it saw (never the key) to STUB_LOG.
 */

use Furni\Http\Headers;
use Furni\Http\Request;
use FurniClubV2\Fixtures\FixtureApi;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$path = (string) parse_url($uri, PHP_URL_PATH);
$log = getenv('STUB_LOG');
$auth = is_string($_SERVER['HTTP_AUTHORIZATION'] ?? null) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
$keyed = $auth === 'Bearer '.getenv('STUB_KEY');
if (is_string($log) && $log !== '') {
    $method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
    file_put_contents($log, $method.' '.$path.' '.($keyed ? 'keyed' : ($auth === '' ? 'no-auth' : 'wrong-auth'))."\n", FILE_APPEND | LOCK_EX);
}

$problem = static function (int $status, string $slug, string $detail): never {
    http_response_code($status);
    header('Content-Type: application/problem+json');
    echo json_encode(['type' => 'https://api.furni.info/errors/'.$slug, 'title' => $slug, 'status' => $status, 'detail' => $detail]);
    exit;
};

if (preg_match('~^/v1/(?:render/|badges/[^/]+/image)~', $path) === 1) {
    header('Content-Type: image/png');
    echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    exit;
}
if (! $keyed && str_starts_with($path, '/v1/') && ! str_contains($path, '/render/')) {
    // Keyless operations exist, but every page in these tests asks for keyed ones.
    if (! preg_match('~^/v1/(?:meta/health|furni/[^/]+/names)~', $path)) {
        $problem(401, 'unauthorized', 'The API key is missing or not valid.');
    }
}
if (str_contains($path, 'sample_boom')) {
    $problem(500, 'internal-error', 'Fixture scenario: the API failed.');
}
if (str_contains($path, 'sample_reflect')) {
    // The worst a server can do: put the credential it was sent into its own error text.
    $problem(401, 'unauthorized', 'Rejected credential: '.$auth.' (key '.substr($auth, 7).'; the app also holds '.getenv('STUB_OTHER_KEY').')');
}

$request = new Request(is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET', 'http://stub.invalid'.$uri, new Headers());
$response = FixtureApi::transport(dirname(__DIR__, 2).'/fixtures/dataset.json', sys_get_temp_dir().'/furni-club-stub-composed-'.getmypid().'.json')->send($request);
http_response_code($response->status);
foreach ($response->headers->all() as $name => $values) {
    foreach ($values as $value) {
        header($name.': '.$value, false);
    }
}
echo $response->body;
