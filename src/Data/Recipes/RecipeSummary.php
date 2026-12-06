<?php

declare(strict_types=1);

namespace Furni\Data\Recipes;

use Furni\Data\Furni\Ingredient;
use Furni\Data\Furni\RecipeValuation;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * One recipe: ingredients crafted at a table into an output (schema 08 RecipeSummary).

 * - `outputQuantity` is how many the recipe makes; each ingredient has its own `quantity`.
 * - `valuation` is present only on a hotel context; `complete: false` means an ingredient had no
 *   price, so `ingredientCost` is a lower bound (or null). Unknown prices stay null.
 * - An output can have several recipes (at different tables, or with different ingredients); each
 *   is its own summary, never merged.
 */
final readonly class RecipeSummary
{
    /**
     * @param list<Ingredient>        $ingredients
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public Ref $output,
        /** Wire `output_quantity`. */
        public int $outputQuantity,
        /** The crafting table. */
        public Ref $table,
        /** Wire `ingredient_count`. */
        public int $ingredientCount,
        public array $ingredients,
        public ?RecipeValuation $valuation,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            Ref::fromReader($r->object('output')),
            $r->int('output_quantity'),
            Ref::fromReader($r->object('table')),
            $r->int('ingredient_count'),
            $r->listOf('ingredients', Ingredient::fromReader(...)),
            $r->has('valuation') ? RecipeValuation::fromReader($r->object('valuation')) : null,
            $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
