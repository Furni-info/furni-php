<?php

declare(strict_types=1);

namespace Furni\Data\Insights;

use DateTimeImmutable;
use Furni\Enums\DealConfidence;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Freshness;
use Furni\Meta\Ref;

/**
 * An item listed well under its recent reference price, with the inputs behind the verdict. A
 * computation over published statistics, not advice. `discount` is `1 − currentPrice /
 * referencePrice`, reproducible from the row (3 decimals). `freshness` is that of `currentPrice`: a
 * deal can be gone before the next refresh.
 */
final readonly class Deal
{
    public function __construct(
        public Ref $furni,
        public Hotel $hotel,
        public int $currentPrice,
        /** The interpolated median of the daily average price over the sold days of the 30 closed days, rounded to an integer. */
        public int $referencePrice,
        public float $discount,
        /** Days with published sales in the window (at least 3). */
        public int $soldDays30d,
        public int $soldCount30d,
        /** The head's open-offer stock; at least 1. */
        public int $openOffers,
        public DealConfidence $confidence,
        public Freshness $freshness,
        public DateTimeImmutable $computedAt,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            furni: Ref::fromReader($r->object('furni')),
            hotel: $r->enum('hotel', Hotel::class),
            currentPrice: $r->int('current_price'),
            referencePrice: $r->int('reference_price'),
            discount: $r->float('discount'),
            soldDays30d: $r->int('sold_days_30d'),
            soldCount30d: $r->int('sold_count_30d'),
            openOffers: $r->int('open_offers'),
            confidence: $r->enum('confidence', DealConfidence::class),
            freshness: Freshness::fromReader($r->object('freshness')),
            computedAt: $r->timestamp('computed_at'),
        );
    }
}
