<?php

declare(strict_types=1);

/**
 * A catalogue grid in plain PHP: `catalogue-grid.php?line=rare`, with a "Next" link.
 *
 * - On a hotel context the catalogue is that hotel's catalogue: names in its language, and only
 *   the items it carries.
 * - `page(limit:, cursor:)` is exactly one page. The next page is asked for with the cursor the
 *   previous page returned, passed back unchanged; a null cursor means "the first page", so the
 *   link is only shown when there is a next page.
 * - `with(FurniData::Revisions)` fetches every item's history after the page, together. A page of
 *   48 items with one relation stays under the SDK's fan-out limit (100 requests); ask for more
 *   and the SDK stops before sending anything, with the fix in the message.
 */

use Furni\Client;
use Furni\Furni;
use Furni\FurniData;
use Furni\FurniSort;
use Furni\Hotel;

require_once dirname(__DIR__).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$e = static fn(?string $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');

$line = is_string($_GET['line'] ?? null) && $_GET['line'] !== '' ? $_GET['line'] : null;
$cursor = is_string($_GET['cursor'] ?? null) && $_GET['cursor'] !== '' ? $_GET['cursor'] : null;

$page = $client->hotel(Hotel::NL)->furni()
    ->filter(line: $line)
    ->sortBy(FurniSort::ReleaseDesc)
    ->with(FurniData::Revisions)
    ->page(limit: 48, cursor: $cursor);

echo '<div class="grid">';
foreach ($page as $entry) {
    printf(
        '<a class="tile" href="detail-page.php?classname=%s">%s%s <small>%s · %d rev.</small></a>',
        rawurlencode($entry->classname),
        $e($entry->name),
        $entry->summary->capabilities->rare ? ' <span class="badge">Rare</span>' : '',
        $entry->summary->releaseYear ?? '?',
        count($entry->revisions),
    );
}
echo '</div>';

if ($page->total !== null) {
    echo '<p>'.$page->total.' items in total</p>';
}
if ($page->nextCursor !== null) {
    echo '<a href="?'.$e(http_build_query(['line' => $line, 'cursor' => $page->nextCursor])).'">Next</a>';
}
