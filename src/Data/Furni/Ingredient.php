<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/** One ingredient of a recipe. `price` is the current price on the context's hotel, inside a valuation only; null otherwise or when unpriced. */
final readonly class Ingredient
{
    public function __construct(
        public Ref $furni,
        public int $quantity,
        public ?int $price,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(Ref::fromReader($r->object('furni')), $r->int('quantity'), $r->nullableInt('price'));
    }
}
