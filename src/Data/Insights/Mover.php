<?php

declare(strict_types=1);

namespace Furni\Data\Insights;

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
 */
final readonly class Mover
{
    public function __construct(
        public Ref $furni,
        public Hotel $hotel,
        public MoverWindow $window,
        public int $priceFrom,
        public int $priceTo,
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
            change: $r->float('change'),
            direction: $r->enum('direction', MoveDirection::class),
            soldCountWindow: $r->nullableInt('sold_count_window'),
            freshness: Freshness::fromReader($r->object('freshness')),
        );
    }
}
