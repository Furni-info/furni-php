<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Enums\OutfitTotalReason;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * The `valuation` group of an outfit: `current_price` summed over the parts whose head is
 * `priced`, once per classname. Base body parts, untradeable items and parts whose head is not
 * priced are unpriced. `total` is null when nothing is priced (never 0); `totalReason` says why.
 */
final readonly class OutfitValuation
{
    public function __construct(
        public Hotel $hotel,
        public ?int $total,
        public int $pricedParts,
        public int $unpricedParts,
        public DateTimeImmutable $asOf,
        /** Why `total` is null: `no-tradeable-parts` or `no-current-prices`; null while `total` is a number. @since 1.0.0-beta.3 */
        public ?OutfitTotalReason $totalReason = null,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->enum('hotel', Hotel::class), $r->nullableInt('total'), $r->int('priced_parts'), $r->int('unpriced_parts'), $r->timestamp('as_of'), $r->nullableEnum('total_reason', OutfitTotalReason::class));
    }
}
