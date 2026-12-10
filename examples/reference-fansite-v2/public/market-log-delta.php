<?php

declare(strict_types=1);

/*
 * Newer changes for the market log (JSON): /market-log-delta.php?since=2026-09-17T10:06:12Z&kind=prices&cn=throne
 *
 * `since` is the watermark the page (or the previous answer) handed out. The answer holds the next
 * watermark and every change since it, oldest first, each with its id and its <li>. The log repeats
 * its last two minutes on purpose, so some of these the page already shows: it skips them by id.
 *
 *     {"hotel": "nl", "watermark": "…", "events": [{"id": "01J8…", "html": "<li>…"}], "notes": []}
 */

use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Profile;
use Furni\Results\Market\Watermark;

require __DIR__.'/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$hotel = current_hotel();
try {
    $since = Watermark::fromString(input('since', 30) ?? '');
} catch (InvalidArgumentException) {
    http_response_code(400);
    echo json_encode(['error' => 'bad-watermark']);
    exit;
}
if (guard_watermark_stale($since->asOf)) {
    http_response_code(400);
    echo json_encode(['error' => 'bad-watermark']);
    exit;
}
$kind = input('kind') ?? '';
$kind = isset(MARKET_LOG_KINDS[$kind]) ? $kind : null;
$cn = input('cn', 100);
if ($cn !== null && ! preg_match('~^[\w*.\-]{1,100}$~', $cn)) {
    http_response_code(400);
    echo json_encode(['error' => 'bad-classname']);
    exit;
}

micro_cache('market-log-delta', [$hotel->value, $since->toString(), $kind, $cn]);

try {
    // [how-this-page-works]
    // One catch-up from the watermark (all pages, oldest first). No retries: the visitor can ask
    // again, and a failed check leaves the page's watermark where it was.
    $noRetries = Profile::interactive()->with(name: 'market-log', transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);
    $query = furni_client()->withProfile($noRetries)->hotel($hotel)->market()->events()->filter(classname: $cn);
    if ($kind !== null) {
        $query = $query->types(...MARKET_LOG_KINDS[$kind]['types']);
    }
    $delta = $query->watch($since)->poll();
    // [/how-this-page-works]
} catch (DataUnavailableException $e) {
    echo json_encode([
        'hotel' => $hotel->value,
        'watermark' => $since->toString(),
        'events' => [],
        'notes' => $e->availability() === null ? [] : array_column(availability_notes($e->availability()), 'text'),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
} catch (FurniException $e) {
    log_failure($e);
    $failure = describe_failure($e);
    http_response_code($failure['kind'] === 'missing' ? 404 : 503);
    echo json_encode([
        'hotel' => $hotel->value,
        'error' => $failure['kind'] === 'busy' ? 'busy' : 'unavailable',
        'retryAfter' => $e instanceof RateLimitExceededException ? ($e->retryAfter() ?? 60) : null,
    ]);
    exit;
}

$events = [];
foreach ($delta as $event) {
    $events[] = ['id' => $event->id, 'html' => market_event_row($event)];
}

echo json_encode([
    'hotel' => $hotel->value,
    'watermark' => ($delta->watermark ?? $since)->toString(),
    'events' => $events,
    'notes' => [],   // a catch-up carries no meta: the page already says the log's state
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
