<?php

declare(strict_types=1);

/*
 * A tiny non-blocking HTTP server for concurrency tests (never a Furni.info mock of behaviour):
 *
 *   php delayed-server.php <port>
 *
 * - GET /v1/delay/{ms}/{id}  answers a Furni-shaped JSON envelope after {ms} milliseconds, without
 *   blocking other connections (one stream_select loop, many sockets);
 * - GET /v1/stats            {"max_open": n, "log": [{id, start, end, open_at_start}]}: the most
 *   requests it held open at once (overlap instrumentation), with each request's timeline;
 * - GET /v1/reset            clears the statistics.
 *
 * Every response closes its connection.
 */

$port = (int) ($argv[1] ?? 0);
$server = stream_socket_server("tcp://127.0.0.1:{$port}", $errno, $errstr);
if ($server === false) {
    fwrite(STDERR, "cannot listen: {$errstr}\n");
    exit(1);
}
stream_set_blocking($server, false);

/** @var array<int, array{sock: resource, buf: string, due: ?float, body: ?string, id: ?string}> $clients */
$clients = [];
$open = 0;
$maxOpen = 0;
$log = [];
$next = 0;

$envelope = static function (array $data): string {
    return (string) json_encode(['data' => $data, 'meta' => [
        'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'freshness' => ['as_of' => gmdate('Y-m-d\TH:i:s\Z'), 'as_of_kind' => 'observed', 'cadence_class' => 'realtime', 'cadence_s' => 10, 'next_expected_at' => null, 'age_s' => 0],
        'provenance' => ['default' => 'observed'],
        'availability' => ['state' => 'available'],
    ]]);
};
$respond = static function ($sock, string $body, string $requestId): void {
    $head = "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nX-Request-Id: {$requestId}\r\nCache-Control: no-store\r\nContent-Length: ".strlen($body)."\r\nConnection: close\r\n\r\n";
    stream_set_blocking($sock, true);
    fwrite($sock, $head.$body);
    fclose($sock);
};

while (true) {
    $now = microtime(true);
    $read = [$server];
    $wait = 0.05;
    foreach ($clients as $client) {
        if ($client['due'] === null) {
            $read[] = $client['sock'];
        } else {
            $wait = min($wait, max(0.0, $client['due'] - $now));
        }
    }
    $write = null;
    $except = null;
    if (@stream_select($read, $write, $except, 0, (int) ($wait * 1_000_000)) === false) {
        usleep(1000);
    }

    foreach ($read as $sock) {
        if ($sock === $server) {
            $conn = @stream_socket_accept($server, 0);
            if ($conn !== false) {
                stream_set_blocking($conn, false);
                $clients[$next++] = ['sock' => $conn, 'buf' => '', 'due' => null, 'body' => null, 'id' => null];
            }

            continue;
        }
        foreach ($clients as $key => $client) {
            if ($client['sock'] !== $sock) {
                continue;
            }
            $chunk = fread($sock, 8192);
            if ($chunk === '' || $chunk === false) {
                if (feof($sock)) {
                    fclose($sock);
                    unset($clients[$key]);
                }

                break;
            }
            $clients[$key]['buf'] .= $chunk;
            if (! str_contains($clients[$key]['buf'], "\r\n\r\n")) {
                break;
            }
            $path = (string) (explode(' ', (string) strtok($clients[$key]['buf'], "\r\n"))[1] ?? '/');
            $path = (string) parse_url($path, PHP_URL_PATH);
            if ($path === '/v1/stats') {
                $respond($sock, $envelope(['max_open' => $maxOpen, 'log' => $log]), 'stats');
                unset($clients[$key]);
            } elseif ($path === '/v1/reset') {
                $maxOpen = 0;
                $log = [];
                $respond($sock, $envelope(['reset' => true]), 'reset');
                unset($clients[$key]);
            } elseif (preg_match('#^/v1/delay/(\d+)/([\w-]+)$#', $path, $m) === 1) {
                $open++;
                $maxOpen = max($maxOpen, $open);
                $clients[$key]['due'] = microtime(true) + ((int) $m[1]) / 1000;
                $clients[$key]['id'] = $m[2];
                $log[$m[2]] = ['id' => $m[2], 'start' => microtime(true), 'end' => null, 'open_at_start' => $open];
            } else {
                $respond($sock, $envelope(['error' => 'no route']), 'none');
                unset($clients[$key]);
            }

            break;
        }
    }

    $now = microtime(true);
    foreach ($clients as $key => $client) {
        if ($client['due'] !== null && $client['due'] <= $now) {
            $id = (string) $client['id'];
            $log[$id]['end'] = microtime(true);
            $respond($client['sock'], $envelope(['id' => $id, 'started' => $log[$id]['start'], 'finished' => $log[$id]['end']]), "01DELAY{$id}");
            $open--;
            unset($clients[$key]);
        }
    }
}
