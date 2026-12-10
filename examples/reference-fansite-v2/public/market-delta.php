<?php

declare(strict_types=1);

/*
 * Live updates for the market table (JSON): /market-delta.php?since=2026-09-28T10:10:02Z&cn=throne,sofa_silo
 *
 * `since` is the watermark the page (or the previous update) handed out; `cn` lists the rows the
 * page shows (at most 50). The answer holds the next watermark and, for each of those rows that
 * changed, its new <tr>. Rows the page doesn't show are only counted.
 *
 *     {"hotel": "nl", "watermark": "…", "changed": 3, "rows": {"throne": "<tr …>"}, "notes": []}
 */

use Furni\Exceptions\FurniException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Profile;
use Furni\Results\Market\Watermark;

require __DIR__.'/../bootstrap.php';

const MAX_ROWS = 50;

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
$visible = array_slice(explode(',', input('cn', 5200) ?? ''), 0, MAX_ROWS);
foreach ($visible as $cn) {
    if (! preg_match('~^[\w*.\-]{1,100}$~', $cn)) {
        http_response_code(400);
        echo json_encode(['error' => 'bad-classname']);
        exit;
    }
}

micro_cache('market-delta', [$hotel->value, $since->toString(), implode(',', $visible)]);

try {
    // [how-this-page-works]
    // One complete delta walk since the watermark, deduplicated by the SDK. No retries: the next
    // poll comes soon enough, and a failed one leaves the page's watermark where it was.
    $noRetries = Profile::interactive()->with(name: 'market-live', transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);
    $delta = furni_client()->withProfile($noRetries)->hotel($hotel)->market()->prices()->watch($since)->poll();
    // [/how-this-page-works]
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

$rows = [];
foreach ($delta as $row) {
    if (in_array($row->classname(), $visible, true)) {
        $rows[$row->classname()] = price_row($row, $hotel);
    }
}

echo json_encode([
    'hotel' => $hotel->value,
    'watermark' => $delta->watermark->toString(),
    'changed' => count($delta),
    'rows' => (object) $rows,
    'notes' => array_column(availability_notes($delta->meta()->availability), 'text'),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
