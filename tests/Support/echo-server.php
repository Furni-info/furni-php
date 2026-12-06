<?php

declare(strict_types=1);

// Router for `php -S`: a tiny stand-in server for transport wiring tests. Never a Furni.info mock.

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// ECHO_LOG: append one line per request ("path authorization=yes|no"), so a test can prove what
// reached this origin (e.g. that a redirect was not followed here, credentials or not).
$log = getenv('ECHO_LOG');
if (is_string($log) && $log !== '') {
    file_put_contents($log, $path.' authorization='.(isset($_SERVER['HTTP_AUTHORIZATION']) ? 'yes' : 'no').'
', FILE_APPEND);
}

// Any `…/stream` path is the SSE route, so a client's tails can open here.
if (str_ends_with($path, '/stream')) {
    $path = '/v1/sse';
}

switch ($path) {
    case '/v1/echo':
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
            }
        }
        header('Content-Type: application/json');
        header('X-Request-Id: 01ECHOECHOECHOECHOECHOECHO');
        echo json_encode(['data' => ['headers' => $headers, 'query' => $_SERVER['QUERY_STRING'] ?? ''], 'meta' => [
            'generated_at' => '2026-09-17T10:00:00Z',
            'freshness' => ['as_of' => '2026-09-17T10:00:00Z', 'as_of_kind' => 'observed', 'cadence_class' => 'realtime', 'cadence_s' => 10, 'next_expected_at' => null, 'age_s' => 0],
            'provenance' => ['default' => 'observed'],
            'availability' => ['state' => 'available'],
        ]]);
        break;

    case '/v1/cached':
        // A cacheable answer, for tests of what a cache hit reports.
        header('Content-Type: application/json');
        header('Cache-Control: public, max-age=300');
        header('ETag: W/"c-0123456789abcdef0123456789abcdef"');
        echo json_encode(['data' => ['cached' => true], 'meta' => [
            'generated_at' => '2026-09-17T10:00:00Z',
            'freshness' => ['as_of' => '2026-09-17T10:00:00Z', 'as_of_kind' => 'observed', 'cadence_class' => 'warm', 'cadence_s' => null, 'next_expected_at' => null, 'age_s' => 0],
            'provenance' => ['default' => 'observed'],
            'availability' => ['state' => 'available'],
        ]]);
        break;

    case '/v1/gzip':
        header('Content-Type: application/json');
        header('Content-Encoding: gzip');
        echo gzencode('{"compressed":true}');
        break;

    case '/v1/redirect':
        header('Location: https://login.example.test/', true, 302);
        break;

    case '/v1/redirect-to':
        // A redirect to another origin, given as ?to=… (e.g. a second local server).
        header('Location: '.(string) ($_GET['to'] ?? 'https://login.example.test/'), true, 302);
        break;

    case '/v1/sse':
        // A text/event-stream for streaming-transport tests: `frames` frames `gap_ms` apart, after
        // `stall_ms`, then the end of the body. Each frame is flushed as it is written.
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-store, no-transform');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        echo ": open\n\n";   // the headers leave with the first output, as an SSE server's opening comment
        flush();
        usleep(1000 * (int) ($_GET['stall_ms'] ?? 0));
        for ($i = 1, $n = (int) ($_GET['frames'] ?? 3); $i <= $n; ++$i) {
            echo "event: fixture.tick\nid: {$i}\ndata: {\"n\":{$i}}\n\n";
            flush();
            if ($i < $n) {
                usleep(1000 * (int) ($_GET['gap_ms'] ?? 0));
            }
        }
        break;

    default:
        http_response_code(404);
        header('Content-Type: application/problem+json');
        echo '{"type":"https://api.furni.info/errors/not-found","title":"Not found","status":404,"detail":"No route."}';
}
