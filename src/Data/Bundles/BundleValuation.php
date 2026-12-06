<?php

declare(strict_types=1);

namespace Furni\Data\Bundles;

use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * A bundle's value on one hotel (group `valuation`, derived). When `complete` is false some
 * tradeable item had no current price, so `totalValue` is a lower bound (or null), not the
 * bundle's market value. `pricedItems` is how many items had a price.
 */
final readonly class BundleValuation
{
    public function __construct(
        public Hotel $hotel,
        /** Wire `total_value`. */
        public ?int $totalValue,
        public bool $complete,
        /** Wire `priced_items`. */
        public int $pricedItems,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->enum('hotel', Hotel::class), $r->nullableInt('total_value'), $r->bool('complete'), $r->int('priced_items'));
    }
}
