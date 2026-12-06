<?php

declare(strict_types=1);

/**
 * Getting started (docs/guides/01-getting-started.md): one client, three calls.
 *
 *     FURNI_API_KEY=… php examples/guides/getting-started.php
 *
 * Network: 3 requests the first time (health is keyless and free; the other two are keyed).
 * Run the furni lookup again in the same process and it is served from the cache: no request.
 */

use Furni\Client;
use Furni\Furni;
use Furni\Hotel;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

// Create the client once and reuse it: it owns the connections, the cache and the rate-limit picture.
$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));

// 1. Is the platform up? (keyless)
$health = $client->meta()->health()->get();
echo "API status: {$health->api->value}\n";

// 2. One furni, with Dutch names: a hotel context is inherited by everything built from it.
$nl = $client->hotel(Hotel::NL);
$throne = $nl->furni()->get('throne');
echo "{$throne->classname} is called “{$throne->name}” on NL\n";

// When Furni.info observed this data (not when your app fetched it):
echo 'Observed at: '.$throne->meta()->freshness->asOf->format('Y-m-d H:i').' UTC'."\n";

// 3. The same item again: a fresh cache hit, no request, nothing charged.
$again = $nl->furni()->get('throne');
echo 'Second lookup came from: '.$again->response()->cache()->status->value."\n";
