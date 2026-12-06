<?php

declare(strict_types=1);

namespace Furni\Data\Shop;

use Furni\Enums\PointType;
use Furni\Hydration\Reader;

/** A shop price on the NL catalogue: credits and points; `pointType` is null exactly when `points` is 0. */
final readonly class ShopPrice
{
    public function __construct(
        public int $credits,
        public int $points,
        public ?PointType $pointType,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('credits'), $r->int('points'), $r->nullableEnum('point_type', PointType::class));
    }
}
