<?php

declare(strict_types=1);

namespace Furni\Data\Insights;

use DateTimeImmutable;
use Furni\Enums\MoveDirection;
use Furni\Enums\MoverWindow;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Freshness;
use Furni\Meta\Ref;

/**
 * An item whose price moved over a window. `change` is relative (`(priceTo − priceFrom) / priceFrom`).
 * `soldCountWindow` is the published sales in the window from closed days: null for `Hours24`, where
 * no 24-hour sales fact exists (and no sales filter applies). `freshness` is that of `priceTo`.
 *
 * For `Days7` and `Days30` the two prices are daily averages of closed days, not current prices:
 * `fromDay` is the day `priceFrom` averages and `toDay` the day `priceTo` averages. Both are null for
 * `Hours24`, where `priceFrom` is the price at the start of the window and `priceTo` the current price.
 */
final readonly class Mover
{
    public function __construct(
        public Ref $furni,
        public Hotel $hotel,
        public MoverWindow $window,
        public int $priceFrom,
        public int $priceTo,
        /** The day `priceFrom` averages (7- and 30-day windows); null for `Hours24`. Since 1.0.0-beta.2. */
        public ?DateTimeImmutable $fromDay,
        /** The day `priceTo` averages; null for `Hours24`. Since 1.0.0-beta.2. */
        public ?DateTimeImmutable $toDay,
        public float $change,
        public MoveDirection $direction,
        public ?int $soldCountWindow,
        public Freshness $freshness,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            furni: Ref::fromReader($r->object('furni')),
            hotel: $r->enum('hotel', Hotel::class),
            window: $r->enum('window', MoverWindow::class),
            priceFrom: $r->int('price_from'),
            priceTo: $r->int('price_to'),
            fromDay: $r->nullableDate('from_day'),
            toDay: $r->nullableDate('to_day'),
            change: $r->float('change'),
            direction: $r->enum('direction', MoveDirection::class),
            soldCountWindow: $r->nullableInt('sold_count_window'),
            freshness: Freshness::fromReader($r->object('freshness')),
        );
    }
}
