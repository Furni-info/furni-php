<?php

declare(strict_types=1);

/**
 * The live market (docs/guides/12-market.md): price heads by state, the offer book's two kinds,
 * one item across hotels, and delta polling.
 *
 *     FURNI_API_KEY=… php examples/guides/market.php
 *
 * Network: 1 request for the prices page, 1 for the book, 1 for the groups probe, 1 for the
 * item's heads, and 1 per delta poll (2) plus 1 for the expired walk. Cost about 15.
 */

use Furni\Client;
use Furni\Data\Market\GroupEntry;
use Furni\Data\Market\ListingEntry;
use Furni\Data\Market\PriceHead;
use Furni\Enums\PriceState;
use Furni\Exceptions\DataUnavailableException;
use Furni\Furni;
use Furni\Hotel;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$deltaClient = isset($deltaClient) && $deltaClient instanceof Client ? $deltaClient : $client;
$market = $client->hotel(Hotel::NL)->market();

// A head means what its state says. Never test currentPrice === null alone.
$label = static fn(PriceHead $head): string => match ($head->state) {
    PriceState::Priced => "{$head->currentPrice} credits ({$head->openOffers} open)",
    PriceState::NoOffers => 'no offers',
    PriceState::Unknown => 'stock unknown',
    PriceState::Expired => 'last seen '.$head->freshness->asOf->format('Y-m-d'),
    default => 'unavailable',
};
foreach ($market->prices()->page(limit: 4) as $row) {
    echo "{$row->classname()}: {$label($row->head)}\n";
}

// The book: groups (ordinary variants) and listings (LTD copies).
foreach ($market->offers()->page(limit: 2) as $entry) {
    echo match (true) {
        $entry instanceof GroupEntry => "group {$entry->classname()} from {$entry->price}".($entry->countIsCurrent() ? ", {$entry->offerCount} listed" : '')."\n",
        $entry instanceof ListingEntry => "listing {$entry->classname()} #{$entry->serial} at {$entry->price}\n",
        default => "another kind of entry\n",
    };
}

// Groups are not collected everywhere yet: the answer says so, with a typed reason.
try {
    $market->offers()->filter(ltd: false)->page();
} catch (DataUnavailableException $e) {
    echo 'Groups: '.($e->availability()?->reasonCode->value ?? 'unavailable')."\n";
}

// One item on every hotel.
$heads = $client->furni()->item('throne')->market()->get();
echo 'throne on COM: '.$label($heads->on(Hotel::COM) ?? throw new LogicException('priced on COM')).'; on DE: '.($heads->on(Hotel::DE) === null ? 'never priced' : 'priced')."\n";

// Delta polling: store the watermark between runs; the SDK never uses your clock.
$prices = $deltaClient->hotel(Hotel::NL)->market()->prices();
$first = $prices->watch()->poll();
echo 'First poll: '.count($first).' heads, next from '.$first->watermark->toString()."\n";
$next = $prices->watch($first->watermark)->poll();
echo 'Next poll: '.implode(', ', array_map(static fn($row): string => $row->classname(), $next->rows))."\n";
echo 'Expired since: '.implode(', ', $prices->watch($next->watermark)->expired()->map(static fn($row): string => $row->classname()))."\n";
