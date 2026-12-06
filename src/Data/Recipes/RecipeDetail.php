<?php

declare(strict_types=1);

namespace Furni\Data\Recipes;

use Furni\Data\Furni\Ingredient;
use Furni\Data\Furni\RecipeValuation;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * The recipe for an output (`/recipes/{output}`), with every **alternative** recipe for the same
 * output as served: the SDK never picks one or merges them.

 * - `outputQuantity` is how many the recipe makes; each ingredient has its own `quantity`.
 * - `valuation` is present only on a hotel context; `complete: false` means an ingredient had no
 *   price, so `ingredientCost` is a lower bound (or null). Unknown prices stay null.
 */
final readonly class RecipeDetail extends Result
{
    /**
     * @param list<Ingredient>        $ingredients
     * @param list<RecipeSummary>     $alternatives other recipes producing the same output
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public Ref $output,
        /** Wire `output_quantity`. */
        public int $outputQuantity,
        public Ref $table,
        /** Wire `ingredient_count`. */
        public int $ingredientCount,
        public array $ingredients,
        public ?RecipeValuation $valuation,
        public array $alternatives,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            Ref::fromReader($r->object('output')),
            $r->int('output_quantity'),
            Ref::fromReader($r->object('table')),
            $r->int('ingredient_count'),
            $r->listOf('ingredients', Ingredient::fromReader(...)),
            $r->has('valuation') ? RecipeValuation::fromReader($r->object('valuation')) : null,
            $r->listOf('alternatives', RecipeSummary::fromReader(...)),
            $r->data(),
            $context,
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
