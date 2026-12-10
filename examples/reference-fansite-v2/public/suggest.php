<?php

declare(strict_types=1);

/*
 * Suggestions for the search box, as JSON: /suggest.php?q=thr&hotel=nl
 *
 * The browser never talks to Furni.info: it asks this page, which uses the SDK's ranked furni search
 * with the server-side key. Only what a suggestion needs is sent back: a name, a category, a link
 * and a picture.
 *
 *   200 {"query": "thr", "hotel": "nl", "suggestions": [{"name", "classname", "category", "url", "image"}, …]}
 *   400 {"error": "too-short"}
 *   503 {"error": "busy" | "unavailable" | "setup", "retryAfter": seconds|null}
 */

use Furni\Exceptions\FurniException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Profile;

require __DIR__.'/../bootstrap.php';

const SUGGESTIONS = 8;

$handlerStarted = hrtime(true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$q = input('q', 60);
$hotel = current_hotel();
if ($q === null || mb_strlen($q) < 2) {
    http_response_code(400);
    echo json_encode(['error' => 'too-short']);
    exit;
}

// The same prefix typed by anyone within half a minute is answered from here, not the API.
micro_cache('suggest', [$hotel->value, mb_strtolower($q)], 30);

$sdkStarted = hrtime(true);
try {
    // [how-this-page-works]
    // Suggestions never retry: the next keystroke asks again soon enough, and a struggling API
    // shouldn't get a second request. The same client (key, headers, cache), with no retries.
    $noRetries = Profile::interactive()->with(name: 'autocomplete', transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);
    $matches = furni_client()->withProfile($noRetries)->hotel($hotel)->furni()->search($q)->take(SUGGESTIONS)->list();
    // [/how-this-page-works]
} catch (FurniException $e) {
    log_failure($e);
    $failure = describe_failure($e);
    // One dispatch (no SDK retries, see above) and no automatic retry in the browser: a busy or
    // failing API must not turn fast typing into a storm of requests. retryAfter tells the box how
    // long to pause.
    $retryAfter = $e instanceof RateLimitExceededException ? ($e->retryAfter() ?? 5) : null;
    http_response_code($failure['kind'] === 'missing' ? 404 : 503);
    echo json_encode(['query' => $q, 'hotel' => $hotel->value, 'error' => $failure['kind'] === 'busy' ? 'busy' : ($failure['kind'] === 'setup' ? 'setup' : 'unavailable'), 'retryAfter' => $retryAfter]);
    exit;
}
$sdkMs = (hrtime(true) - $sdkStarted) / 1e6;

$suggestions = [];
foreach ($matches as $match) {
    $suggestions[] = [
        'name' => $match->name !== '' ? $match->name : $match->classname,
        'classname' => $match->classname,
        'category' => ucfirst(str_replace('_', ' ', $match->category)),
        'url' => url('/item.php', ['cn' => $match->classname], $hotel),
        'image' => furni_image($match->classname),
    ];
}
$body = ['query' => $q, 'hotel' => $hotel->value, 'suggestions' => $suggestions];

// Development-only timing (config.local.php: 'dev' => ['timing' => true]). It contains counts and
// durations only: no key, headers, request ids or raw responses.
if (site_config()['dev_timing']) {
    $execution = $matches->execution();
    $handlerMs = (hrtime(true) - $handlerStarted) / 1e6;
    $body['timing'] = [
        'sdkMs' => round($sdkMs, 1),
        'handlerMs' => round($handlerMs, 1),
        'dispatched' => $execution->network,
        'cacheHits' => $execution->cacheHits,
        'cache' => $matches->response()->cache()->status->value,
        'cost' => $execution->cost,
        'cacheControl' => $matches->response()->header('Cache-Control'),   // how long the SDK may reuse it
    ];
    header(sprintf('Server-Timing: sdk;dur=%.1f, handler;dur=%.1f', $sdkMs, $handlerMs));
}

echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
