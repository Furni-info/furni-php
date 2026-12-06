<?php

declare(strict_types=1);

/**
 * The shop (docs/guides/16-shop.md): the catalogue tree with its publication, one page's offers
 * with honest prices, the limited counters, and an item's presence history.
 *
 *     FURNI_API_KEY=… php examples/guides/shop.php
 *
 * Network: 1 request each for the tree, the page, the limited list and the history; 4 cost units.
 * NL only: on any other hotel every call throws DataUnavailableException.
 */

use Furni\Client;
use Furni\Data\Shop\ShopPrice;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Hotel;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$classname = isset($classname) && is_string($classname) ? $classname : 'seaside_c26_chestb';
$shop = $client->hotel(Hotel::NL)->shop();

// The tree: page ids belong to this publication, so keep them together. Its meta() says how old the
// observation is, whether it is overdue, and why page names are missing.
$tree = $shop->pages()->get();
$index = $tree->meta()->availability->group('page_index');
echo 'Publication of '.$tree->publicationObservedAt->format('Y-m-d H:i').': '.count($tree->pages).' top-level pages'
    .($index === null ? '' : " (names not archived: {$index->reason})")
    .', observed '.$tree->meta()->freshness->asOf->format('H:i').($tree->meta()->availability->isStale() ? ', overdue' : '')."\n";

// A page: find a leaf with offers, read its prices honestly.
$price = static fn(ShopPrice $p): string => $p->credits === 0 && $p->points === 0 ? 'free'
    : trim(($p->credits > 0 ? "{$p->credits} credits" : '').($p->points > 0 ? " + {$p->points} ".($p->pointType->value ?? 'points') : ''), ' +');
$target = null;
$queue = $tree->pages;   // depth first: the first page, in catalogue order, that lists offers
while ($target === null && ($next = array_shift($queue)) !== null) {
    $target = $next->offerCount > 0 ? $next : null;
    $queue = [...$next->children ?? [], ...$queue];
}
try {
    $page = $target === null ? null : $shop->page($target->pageId)->get();
    foreach ($page->offers ?? [] as $offer) {
        echo "  {$offer->name}: {$price($offer->price)}".($offer->isBundle() ? ' (bundle of '.count($offer->products).')' : '')
            .($offer->clubLevel > 0 ? ", club {$offer->clubLevel}" : '')."\n";
    }
} catch (NotFoundException) {
    echo "  That page was renumbered by a republish: re-read the tree.\n";
}

// Limited: counters as old as the observation.
$limited = $shop->limited()->take(3)->list();
foreach ($limited as $ltd) {
    $left = $ltd->offer->limited->remaining ?? 0;
    echo "LTD {$ltd->offer->name}: ".($left === 0 ? 'sold out' : "{$left} left").' as of '.$limited->meta()->freshness->asOf->format('H:i')."\n";
}

// History: each interval is one price; appearance is known to a window.
foreach ($shop->history($classname)->take(5)->list() as $interval) {
    echo "In the shop {$interval->firstSeenAt->format('Y-m-d')} → ".($interval->open ? 'now' : $interval->lastSeenAt->format('Y-m-d'))
        ." at {$price($interval->price)}".($interval->timing->earliest === null ? '' : ' (appeared after '.$interval->timing->earliest->format('Y-m-d').')')."\n";
}
