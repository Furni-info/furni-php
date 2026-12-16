<?php

declare(strict_types=1);

namespace Furni\Data\Insights;

use DateTimeImmutable;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * A hotel's headline market numbers (`/hotels/{hotel}/market/stats`). The `trades*` and
 * `creditVolume*` figures are Habbo's published sold counts summed over its own day boundary:
 * lower bounds whenever `meta()->availability->complete` is false (a closed day without a verified
 * acquisition record). Each of the four sums is null when there is no data for its day: the boundary
 * day (24h), or every one of the seven days (7d), has no row for the hotel in Furni.info's data, whether
 * Habbo published nothing or Furni.info has a gap in its own archive. Null means "no data for that
 * day", never zero, and never "there were no trades"; the answer is then also incomplete (`history-acquisition-unverified`).
 * `openOffers` is null until every group's count was observed at the latest
 * sweep: historical counts are never summed as current stock. `meta()->credits` carries the credit
 * texts of archived days the sums read, available to show with the figures (not required).
 */
final readonly class MarketStats extends Result
{
    public function __construct(
        public Hotel $hotel,
        public ?int $trades24h,
        public ?int $trades7d,
        public ?int $creditVolume24h,
        public ?int $creditVolume7d,
        /** Heads in state `priced`: a usable current price. */
        public int $pricedItems,
        /** Entries in the book at the latest sweep (grouped variants plus LTD listings). */
        public int $openEntries,
        public ?int $openOffers,
        /** Items with at least one sale in the last published day. */
        public int $activeItems24h,
        public DateTimeImmutable $computedAt,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            hotel: $r->enum('hotel', Hotel::class),
            trades24h: $r->nullableInt('trades_24h'),
            trades7d: $r->nullableInt('trades_7d'),
            creditVolume24h: $r->nullableInt('credit_volume_24h'),
            creditVolume7d: $r->nullableInt('credit_volume_7d'),
            pricedItems: $r->int('priced_items'),
            openEntries: $r->int('open_entries'),
            openOffers: $r->nullableInt('open_offers'),
            activeItems24h: $r->int('active_items_24h'),
            computedAt: $r->timestamp('computed_at'),
            context: $context,
        );
    }
}
