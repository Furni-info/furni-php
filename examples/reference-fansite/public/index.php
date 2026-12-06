<?php

declare(strict_types=1);

/*
 * The document root's only PHP file. Configuration, credentials, the cache and logs all live
 * outside public/. Under `php -S` this file is also the router: existing asset files are served
 * as they are.
 */

if (PHP_SAPI === 'cli-server') {
    $asset = __DIR__.parse_url(is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
    if (is_file($asset) && realpath($asset) !== __FILE__) {
        return false;
    }
}

$root = dirname(__DIR__);
if (! is_file($root.'/vendor/autoload.php')) {
    http_response_code(500);
    echo 'Run "composer install" in examples/reference-fansite first.';

    return;
}
require $root.'/vendor/autoload.php';

try {
    $site = new FurniClub\Site(FurniClub\Config::load($root));
    $site->handle(FurniClub\Request::fromGlobals())->send();
} catch (Throwable $e) {
    // Only reached when the site cannot start at all (for example, config.local.php has a syntax
    // error). Details go to the server log, never to the page.
    error_log('Furni Club could not start: '.$e::class.': '.$e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "The site could not start. Check the server's error log; details are not shown here.";
}
