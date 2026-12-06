<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * A recipe's value on one hotel (group `valuation`, derived). `complete` is false when any
 * ingredient is unpriced: then `ingredientCost` is a lower bound (or null).
 */
final readonly class RecipeValuation
{
    public function __construct(
        public Hotel $hotel,
        /** Wire `ingredient_cost`. */
        public ?int $ingredientCost,
        /** Wire `output_price`. */
        public ?int $outputPrice,
        public bool $complete,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->enum('hotel', Hotel::class), $r->nullableInt('ingredient_cost'), $r->nullableInt('output_price'), $r->bool('complete'));
    }
}
