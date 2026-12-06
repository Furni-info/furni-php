<?php

declare(strict_types=1);

/**
 * Pagination, bounded lists and lazy streaming (docs/guides/04-pagination-and-streaming.md).
 *
 *     FURNI_API_KEY=… php examples/guides/pagination.php
 *
 * Network: 1 request for the page, 1 for the bounded list, and for the stream only the pages
 * actually consumed (stopping early stops fetching).
 */

use Furni\Client;
use Furni\Furni;
use Furni\Hotel;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$catalogue = $client->hotel(Hotel::NL)->furni();

// A page, for a web page with "Next": one request. Keep the cursor, never build one.
$page = $catalogue->page(limit: 24);
echo 'Page 1: '.count($page).' items'.($page->nextCursor === null ? ', no more pages' : ', more available')."\n";
if ($page->nextCursor !== null) {
    $page2 = $catalogue->page(limit: 24, cursor: $page->nextCursor);
    echo 'Page 2: '.count($page2)." items\n";
}

// "The first 10", whatever the page size: take(n)->list() makes the requests it needs, no more.
$top = $catalogue->take(10)->list();
echo 'First 10: '.implode(', ', $top->map(static fn($entry): string => $entry->classname))."\n";

// Everything, lazily: pages are fetched as you iterate (at the maximum page size), and stopping
// early fetches nothing more. A stream is single-use.
$stream = $catalogue->stream();
$seen = 0;
foreach ($stream as $entry) {
    if (++$seen === 600) {
        break;
    }
}
echo "Streamed {$seen} items using ".$stream->execution()->requests." request(s)\n";
