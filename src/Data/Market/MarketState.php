<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use Furni\Hydration\Reader;

/** One side of an item-level market event: its open offers and current price (each null when the side does not carry it). */
final readonly class MarketState
{
    public function __construct(
        public ?int $openOffers,
        public ?int $currentPrice,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableInt('open_offers'), $r->nullableInt('current_price'));
    }
}
