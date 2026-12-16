<?php

declare(strict_types=1);

/*
 * The scrape guard: what keeps this demo from being a cheap way to read Furni.info in bulk.
 * The rules and their defaults are in docs/SCRAPE-GUARD.md; the mechanics are in src/Guard.
 */

use Furni\Http\Transport;
use FurniClubV2\Guard\Guard;
use FurniClubV2\Guard\GuardedTransport;
use FurniClubV2\Guard\Limits;
use FurniClubV2\Guard\Refusal;
use FurniClubV2\Guard\Store;

/** Routes that answer JSON (a refusal is JSON there, not a page). */
const GUARD_JSON_ROUTES = ['suggest.php', 'market-delta.php', 'market-log-delta.php', 'embed-api.php'];

/**
 * The guard for this request, or null when it is off (it is on in live mode, and in tests that ask).
 * Visitors are told apart by a salted hash of their address: the address itself is never stored.
 */
function site_guard(): ?Guard
{
    /** @var array{0: ?Guard}|null $guard */
    static $guard = null;
    if ($guard !== null) {
        return $guard[0];
    }
    $config = site_config()['guard'];
    if (! $config['enabled']) {
        $guard = [null];

        return null;
    }
    $dir = $config['dir'];
    if (! is_dir($dir)) {
        @mkdir($dir, 0o775, true);
    }
    $saltFile = $dir.'/salt';
    $salt = is_file($saltFile) ? (string) file_get_contents($saltFile) : '';
    if ($salt === '') {
        $salt = bin2hex(random_bytes(16));
        file_put_contents($saltFile, $salt);
    }
    $guard = [new Guard(new Store($dir), Limits::fromConfig($config['limits']), substr(hash('sha256', $salt.'|'.guard_address($config['proxy_header'])), 0, 20), static fn(): float => microtime(true))];

    return $guard[0];
}

/**
 * The visitor's address: the connection's, unless the operator names a header their own proxy sets
 * (and strips from outside requests), in which case that header's value if it is an address.
 */
function guard_address(?string $proxyHeader): string
{
    $remote = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
    if ($proxyHeader !== null) {
        $value = $_SERVER['HTTP_'.strtoupper(str_replace('-', '_', $proxyHeader))] ?? null;
        $first = is_string($value) ? trim(explode(',', $value)[0]) : '';
        if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
            return $first;
        }
    }

    return $remote;
}

/** Called by every page's bootstrap: one visitor's request bucket (and the deep bucket for a request that pages deeper). */
function guard_admit_request(): void
{
    $guard = site_guard();
    if ($guard === null || PHP_SAPI === 'cli') {
        return;
    }
    // A picture through the image proxy has its own bucket: a page of thumbnails is dozens of them.
    if (basename(page_path()) === 'render-proxy.php') {
        $proxy = $guard->admitProxy();
        if ($proxy !== null) {
            guard_refuse($proxy);
        }

        return;
    }
    $deep = (is_string($_GET['cursor'] ?? null) && $_GET['cursor'] !== '') || (is_string($_GET['page'] ?? null) && $_GET['page'] !== '' && $_GET['page'] !== '1');
    $refusal = $guard->admitRequest($deep);
    if ($refusal !== null) {
        guard_refuse($refusal);
    }
}

/** Called by the routes that store or delete something, after they have decided to go ahead. */
function guard_admit_write(): void
{
    $refusal = site_guard()?->admitWrite();
    if ($refusal !== null) {
        guard_refuse($refusal);
    }
}

/** Wraps the real transport so every call that leaves the process is reserved first. A no-op when the guard is off. */
function guard_transport(Transport $inner): Transport
{
    $guard = site_guard();

    return $guard === null ? $inner : new GuardedTransport($inner, $guard, static function (Refusal $refusal): void {
        guard_refuse($refusal);
    });
}

/** Answers a refused request and ends it: 429 with Retry-After, or 503 "busy" when the day's budget is gone. */
function guard_refuse(Refusal $refusal): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $script = basename(page_path());
    http_response_code($refusal->status());
    header('Retry-After: '.$refusal->retryAfter);
    header('Cache-Control: no-store');
    $busy = $refusal->kind === 'busy';
    if (in_array($script, GUARD_JSON_ROUTES, true)) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $busy ? 'busy' : 'rate-limited', 'retryAfter' => $refusal->retryAfter]);
        exit;
    }
    if (! str_ends_with($script, '.php') || in_array($script, ['studio-room-image.php', 'render-proxy.php'], true)) {
        header('Content-Type: text/plain; charset=utf-8');
        echo $busy ? 'Busy right now. Try again later.' : 'Too many requests. Try again in a moment.';
        exit;
    }
    page_start($busy ? 'Busy right now' : 'Slow down a little');
    ?>
<section class="oops oops--busy">
  <p class="eyebrow"><?= $busy ? 'Busy' : 'Too many requests' ?></p>
  <h1><?= $busy ? 'This demo is busy right now' : 'Slow down a little' ?></h1>
  <p class="lede"><?= $busy
      ? 'The demo has used its share of Furni.info for today, so it is not asking for anything new. Pages it already knows still work. Please try again later.'
      : 'You have asked for a lot in a short time. The demo shares one key, so it paces every visitor. Try again in about '.e($refusal->retryAfter).' seconds.' ?></p>
  <p><a class="button" href="<?= e(url('/')) ?>">Back to discoveries</a></p>
</section>
<?php
    page_end();
    exit;
}

/**
 * A short server-side cache for a JSON answer that is the same for everyone asking the same thing: the
 * live updates. Call it once the parameters are validated, with a key made only from them. If a fresh
 * answer is stored it is sent and the request ends; otherwise the answer this request makes is stored
 * when it finishes with 200, so the next identical request spends nothing.
 *
 * @param array<array-key, scalar|null> $parts the validated, normalised parameters
 */
function micro_cache(string $route, array $parts, int $ttl = 5): void
{
    $guard = site_config()['guard'];
    if (! $guard['enabled'] || $ttl <= 0) {
        return;
    }
    $file = $guard['dir'].'/answer-'.hash('sha256', $route.'|'.json_encode($parts)).'.json';
    if (is_file($file) && time() - (int) filemtime($file) < $ttl) {
        $body = file_get_contents($file);
        if (is_string($body) && $body !== '') {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            // Only JSON answers are stored here; a hit says so itself rather than relying on the route having said it first.
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            header('X-Demo-Cache: hit');
            echo $body;
            exit;
        }
    }
    register_shutdown_function(static function () use ($file): void {
        $body = ob_get_level() > 0 ? ob_get_contents() : false;
        if (http_response_code() === 200 && is_string($body) && $body !== '') {
            @file_put_contents($file, $body);
        }
    });
}

/** How far back a live-update poll may start: a tab left open longer reloads instead of walking the whole backlog. */
const GUARD_MAX_WATERMARK_AGE = 3600;

/** Whether a watermark is too old (or in the future) for a live-update poll to be answered. */
function guard_watermark_stale(DateTimeInterface $asOf, ?int $now = null): bool
{
    if ($now === null && ! site_config()['guard']['enabled']) {
        return false;   // preview mode's sample watermarks are fixed dates
    }
    $age = ($now ?? time()) - $asOf->getTimestamp();

    return $age > GUARD_MAX_WATERMARK_AGE || $age < -300;
}
