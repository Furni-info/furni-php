<?php

declare(strict_types=1);

/*
 * Starts V2 on PHP's built-in server: `composer serve` → http://127.0.0.1:8090/
 * (V1 uses 8080, so both can run side by side.) Options: --port=8095
 *
 * TLS is always verified. PHP reads its CA bundle only at start-up, so when config.local.php has a
 * 'ca_bundle' (or FURNI_CA_BUNDLE is set), it is passed to the server here.
 *
 * Note: PHP's built-in server handles one request at a time on Windows. Autocomplete requests
 * therefore queue behind each other and behind page loads; a production server (PHP-FPM, Apache)
 * handles them in parallel.
 */

$root = dirname(__DIR__);
$port = 8090;
// The $argv global is not guaranteed to exist (it depends on register_argc_argv): read $_SERVER.
$arguments = is_array($_SERVER['argv'] ?? null) ? array_slice($_SERVER['argv'], 1) : [];
foreach ($arguments as $arg) {
    if (is_string($arg) && preg_match('/^--port=(\d{2,5})$/', $arg, $m)) {
        $port = (int) $m[1];
    }
}

$config = is_file($root.'/config.local.php') ? require $root.'/config.local.php' : [];
$ca = getenv('FURNI_CA_BUNDLE') ?: (is_array($config) && is_string($config['ca_bundle'] ?? null) ? $config['ca_bundle'] : null);

$command = [PHP_BINARY];
if ($ca !== null) {
    if (! is_file($ca)) {
        fwrite(STDERR, "The CA bundle does not exist: {$ca}\n");
        exit(1);
    }
    array_push($command, '-d', 'curl.cainfo='.$ca, '-d', 'openssl.cafile='.$ca);
}
array_push($command, '-S', '127.0.0.1:'.$port, '-t', $root.'/public');

$mode = is_array($config) && is_string($config['mode'] ?? null) ? $config['mode'] : 'fixture';
fwrite(STDOUT, "Furni Club V2 ({$mode} mode) on http://127.0.0.1:{$port}/  (Ctrl+C to stop)\n");

$process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes);
exit(is_resource($process) ? proc_close($process) : 1);
