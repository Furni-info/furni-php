<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Context\QueryContext;
use Furni\Enums\HistoryResolution;
use Furni\Query\QuerySpec;
use Furni\Results\Market\FurniMarket;

/**
 * One item's market (`->furni()->item('throne')->market()`). Getting the scope makes no request.
 *
 * ```php
 * $client->furni()->item('throne')->market()->get();           // FurniMarket: a head per hotel
 * $nl->furni()->item('throne')->market()->get()->on(Hotel::NL); // NL's head only (a hotel context filters)
 * $nl->furni()->item('throne')->market()->offers()->get();     // ItemBook on NL
 * $nl->furni()->item($ltd)->market()->serials()->get();        // SerialHistory on NL
 * $nl->furni()->item('throne')->market()->history()->resolution(HistoryResolution::Hourly)->get(); // MarketHistory on NL
 * ```
 *
 * `offers()`, `serials()`, `events()` and `history()` are per hotel: from the client (no hotel), their terminals throw
 * `HotelContextRequiredException` before any request.
 */
final class FurniMarketScope
{
    /** @internal */
    public function __construct(
        private readonly QueryContext $context,
        /** The classname this scope names. */
        public readonly string $classname,
    ) {}

    /**
     * The item's price heads: every hotel from the client, the context's hotel from a hotel context.
     *
     * @throws \Furni\Exceptions\NotFoundException when the item does not exist
     */
    public function get(): FurniMarket
    {
        return (new FurniMarketQuery($this->context, $this->spec('furni.market')))->get();
    }

    /** The item's open book on the context's hotel: `get()` for all of it, or `page()` / `stream()`. */
    public function offers(): ItemOffersQuery
    {
        return new ItemOffersQuery($this->context, $this->spec('furni.market.offers'));
    }

    /** Every serial seen listed on the context's hotel (LTDs): `get()`, `page()`, `stream()`. */
    public function serials(): SerialsQuery
    {
        return new SerialsQuery($this->context, $this->spec('furni.market.serials'));
    }

    /** The item's market log on the context's hotel, newest first: `page()`, `stream()`, `watch()`. */
    public function events(): ItemMarketEventsQuery
    {
        return new ItemMarketEventsQuery($this->context, $this->spec('furni.market.events'));
    }

    /**
     * The item's market history on the context's hotel, ascending: `get()`, `page()`, `stream()`.
     * Hourly unless you say otherwise (the server's own default is daily): `resolution(HistoryResolution::Daily)`
     * gives Habbo's published statistics per closed day, hourly the asking prices and stock of the last 90 days.
     */
    public function history(): MarketHistoryQuery
    {
        return new MarketHistoryQuery($this->context, $this->spec('furni.market.history')->withFilters(['resolution' => HistoryResolution::Hourly->value]));
    }

    private function spec(string $operation): QuerySpec
    {
        return new QuerySpec($operation, ['cn' => $this->classname]);
    }
}
