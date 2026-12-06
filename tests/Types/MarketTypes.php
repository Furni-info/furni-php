<?php

declare(strict_types=1);

namespace Furni\Tests\Types;

use Furni\Client;
use Furni\Data\Market\GroupEntry;
use Furni\Data\Market\ListingEntry;
use Furni\Enums\PriceState;
use Furni\Hotel;

use function PHPStan\Testing\assertType;

/**
 * Static type assertions, checked by PHPStan (never executed): the market is typed end to end, so
 * a consumer switches on `state` and on the entry class with autocomplete.
 */
function marketTypes(Client $client): void
{
    $market = $client->hotel(Hotel::NL)->market();
    assertType('Furni\Resources\MarketResource', $market);

    $prices = $market->prices()->filter(state: PriceState::Priced)->page(limit: 100);
    assertType('Furni\Results\Page<Furni\Data\Market\PriceRow>', $prices);
    foreach ($prices as $row) {
        assertType('Furni\Enums\PriceState', $row->head->state);
        assertType('int|null', $row->head->currentPrice);
        assertType('string', $row->classname());
    }
    assertType('Furni\Results\ResultList<Furni\Data\Market\PriceRow>', $market->prices()->take(10)->list());
    assertType('Furni\Enums\AvailabilityReason|null', $prices->meta()->availability->completenessReason);

    foreach ($market->offers()->filter(ltd: true)->stream() as $entry) {
        assertType('Furni\Data\Market\MarketEntry', $entry);
        if ($entry instanceof GroupEntry) {
            assertType('int|null', $entry->offerCount);
            assertType('bool', $entry->countIsCurrent());
        } elseif ($entry instanceof ListingEntry) {
            assertType('int', $entry->serial);
        }
    }
    assertType('Furni\Data\Market\LtdLine|null', $market->ltd()->first());

    $delta = $market->prices()->watch()->poll();
    assertType('Furni\Results\Market\PriceDelta', $delta);
    assertType('list<Furni\Data\Market\PriceRow>', $delta->rows);
    assertType('string', $delta->watermark->toString());
    assertType('Furni\Results\ResultList<Furni\Data\Market\PriceRow>', $market->prices()->watch($delta->watermark)->expired());
    assertType('Furni\Results\Market\BookSnapshot<Furni\Data\Market\MarketEntry>', $market->offers()->snapshot());
    assertType('Furni\Results\Market\BookSnapshot<Furni\Data\Market\LtdLine>', $market->ltd()->snapshot(maxRestarts: 0));

    $item = $client->hotel(Hotel::NL)->furni()->item('throne')->market();
    assertType('Furni\Results\Market\FurniMarket', $item->get());
    assertType('Furni\Data\Market\PriceHead|null', $item->get()->on(Hotel::COM));
    assertType('Furni\Results\Market\ItemBook', $item->offers()->get());
    assertType('list<Furni\Data\Market\MarketEntry>', $item->offers()->get()->offers);
    assertType('Furni\Results\Market\SerialHistory', $item->serials()->get());
    assertType('Furni\Results\Page<Furni\Data\Market\SerialSighting>', $item->serials()->page());
}

function settledTypes(Client $client): void
{
    $results = $client->concurrentlySettled(
        static fn() => $client->furni()->item('throne')->market()->get(),
    );
    assertType('Furni\ConcurrentResults<Furni\Exceptions\FurniException|Furni\Results\Market\FurniMarket>', $results);
}
