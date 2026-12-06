<?php

declare(strict_types=1);

/*
 * Starts the site on PHP's built-in web server:
 *
 *     composer serve                 (http://127.0.0.1:8080)
 *     php bin/serve.php --port=8181
 *
 * TLS certificates are always verified. PHP reads its CA bundle only at start-up
 * (`curl.cainfo` / `openssl.cafile` cannot be changed by a running script), so when
 * `config.local.php` names a `ca_bundle`, or FURNI_CA_BUNDLE is set, this script passes it to
 * the server process. That is the usual fix on Windows, where PHP ships without one.
 */

$root = dirname(__DIR__);
$port = 8080;
$host = '127.0.0.1';
// The $argv global is not guaranteed to exist (it depends on register_argc_argv): read $_SERVER.
$arguments = is_array($_SERVER['argv'] ?? null) ? array_slice($_SERVER['argv'], 1) : [];
foreach ($arguments as $arg) {
    if (! is_string($arg)) {
        continue;
    }
    if (preg_match('/^--port=(\d{2,5})$/', $arg, $m)) {
        $port = (int) $m[1];
    } elseif (preg_match('/^--host=([\w.\-:]+)$/', $arg, $m)) {
        $host = $m[1];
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
} elseif (PHP_OS_FAMILY === 'Windows' && (string) ini_get('curl.cainfo') === '' && (string) ini_get('openssl.cafile') === '') {
    fwrite(STDERR, "Note: this PHP has no CA bundle configured. Live mode will fail TLS verification until you set\n"
        ."      'ca_bundle' in config.local.php (e.g. Git for Windows' mingw64/etc/ssl/certs/ca-bundle.crt). Fixture mode is unaffected.\n");
}
array_push($command, '-S', "{$host}:{$port}", '-t', $root.'/public', $root.'/public/index.php');

$mode = is_array($config) && is_string($config['mode'] ?? null) ? $config['mode'] : 'fixture';
fwrite(STDOUT, "Furni Club ({$mode} mode) on http://{$host}:{$port}/  (Ctrl+C to stop)\n");

$process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes);
exit(is_resource($process) ? proc_close($process) : 1);
