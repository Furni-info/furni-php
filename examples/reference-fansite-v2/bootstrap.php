<?php

declare(strict_types=1);

/*
 * Every page starts with `require __DIR__.'/../bootstrap.php';`.
 *
 * It loads Composer's autoloader (the SDK and lib/*.php), and turns any uncaught exception into a
 * friendly error page: "not found", "Furni.info is unavailable", "not configured", ... with the
 * right HTTP status. Pages therefore only catch the failures they want to handle differently.
 * The page is buffered, so an error found halfway replaces it rather than being appended.
 */

require __DIR__.'/vendor/autoload.php';

// Errors go to var/log and PHP's error log, never into the page (they can contain file paths).
ini_set('display_errors', '0');

ob_start();

// The per-visitor limit comes first: a visitor over it costs nothing but this check.
guard_admit_request();

set_exception_handler(static function (Throwable $e): void {
    log_failure($e);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    try {
        error_page($e);
    } catch (Throwable $alsoBroken) {
        log_failure($alsoBroken);
        http_response_code(500);
        echo 'Something went wrong. The details have been logged.';
    }
});
