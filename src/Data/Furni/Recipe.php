<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/** One recipe: ingredients crafted at a table into an output. `valuation` is present only on a hotel context. */
final readonly class Recipe
{
    /**
     * @param list<Ingredient> $ingredients
     */
    public function __construct(
        public Ref $output,
        /** Wire `output_quantity`. */
        public int $outputQuantity,
        /** The crafting table. */
        public Ref $table,
        public array $ingredients,
        public ?RecipeValuation $valuation,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            Ref::fromReader($r->object('output')),
            $r->int('output_quantity'),
            Ref::fromReader($r->object('table')),
            $r->listOf('ingredients', Ingredient::fromReader(...)),
            $r->has('valuation') ? RecipeValuation::fromReader($r->object('valuation')) : null,
        );
    }
}
