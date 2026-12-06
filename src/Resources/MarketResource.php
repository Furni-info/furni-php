<?php

declare(strict_types=1);

namespace Furni\Resources;

use Furni\Context\QueryContext;
use Furni\Hotel;
use Furni\Query\Insights\DealsQuery;
use Furni\Query\Insights\MoversQuery;
use Furni\Query\Insights\StatsQuery;
use Furni\Query\Insights\TrendingQuery;
use Furni\Query\Insights\VolumeQuery;
use Furni\Query\Market\LtdLinesQuery;
use Furni\Query\Market\MarketEventsQuery;
use Furni\Query\Market\OffersQuery;
use Furni\Query\Market\PricesQuery;
use Furni\Query\QuerySpec;

/**
 * `$client->hotel(Hotel::NL)->market()`: the hotel's marketplace. Economies are separate per
 * hotel, so the market exists only on a hotel context; one item's market across hotels is
 * `->furni()->item($cn)->market()`. Getting the resource makes no request.
 *
 * ```php
 * $market = $client->hotel(Hotel::NL)->market();
 * $market->prices()->filter(state: PriceState::Priced)->page(limit: 100);   // price heads
 * $market->offers()->filter(ltd: true)->page(limit: 50);                     // the open book
 * $market->ltd()->filter(openOnly: true)->page();                            // the LTD registry
 * ```
 */
final class MarketResource
{
    /** @internal */
    public function __construct(
        private readonly QueryContext $context,
        public readonly Hotel $hotel,
    ) {}

    /** Every item's price head on the hotel, with its state: `page()`, `stream()`, `watch()`. */
    public function prices(): PricesQuery
    {
        return new PricesQuery($this->context, $this->spec('market.prices'));
    }

    /** The open offer book as of the latest sweep: groups and LTD listings. */
    public function offers(): OffersQuery
    {
        return new OffersQuery($this->context, $this->spec('market.offers'));
    }

    /** The LTD registry: per limited line, the serials seen and what is open now. */
    public function ltd(): LtdLinesQuery
    {
        return new LtdLinesQuery($this->context, $this->spec('market.ltd'));
    }

    /** The hotel's market log: price and offer-count changes and listings, newest first (cost 2 per page). */
    public function events(): MarketEventsQuery
    {
        return new MarketEventsQuery($this->context, $this->spec('market.events'));
    }

    /** The biggest price movers over a window (cost 2 per page). */
    public function movers(): MoversQuery
    {
        return new MoversQuery($this->context, $this->spec('insights.movers'));
    }

    /** The hotel's headline market numbers (cost 1). */
    public function stats(): StatsQuery
    {
        return new StatsQuery($this->context, $this->spec('market.stats'));
    }

    /** Items listed well under their recent reference price (cost 2 per page). */
    public function deals(): DealsQuery
    {
        return new DealsQuery($this->context, $this->spec('insights.deals'));
    }

    /** Items whose sales velocity is rising against their own baseline (cost 2 per page). */
    public function trending(): TrendingQuery
    {
        return new TrendingQuery($this->context, $this->spec('insights.trending'));
    }

    /** Volume leaders over a window (cost 2 per page). */
    public function volume(): VolumeQuery
    {
        return new VolumeQuery($this->context, $this->spec('insights.volume'));
    }

    private function spec(string $operation): QuerySpec
    {
        return new QuerySpec($operation, ['hotel' => $this->hotel->value]);
    }
}
