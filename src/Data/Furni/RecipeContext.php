<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * An item's crafting context (`/furni/{cn}/recipes`): recipes that produce it, recipes that
 * consume it, and, for a crafting table, the table's own recipes.
 *
 * It is a meaningful object even when every list is empty: then `meta()->availability` is
 * `known_empty` (`no-crafting-relations`), which is data, not absence. Recipes are observed on NL
 * (see `meta()->coverage`). On a hotel context every recipe carries a `valuation`.
 */
final readonly class RecipeContext extends Result
{
    /**
     * @param list<Recipe>            $asOutput
     * @param list<Recipe>            $asIngredient
     * @param list<Recipe>            $tableRecipes
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public Ref $furni,
        /** The item is the output of a recipe. */
        public bool $craftable,
        /** Wire `is_ingredient`. */
        public bool $isIngredient,
        /** Wire `is_table`. */
        public bool $isTable,
        /** Wire `as_output`: recipes producing this item. */
        public array $asOutput,
        /** Wire `as_ingredient`: recipes consuming this item. */
        public array $asIngredient,
        /** Wire `table_recipes`: this table's own recipes. */
        public array $tableRecipes,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            Ref::fromReader($r->object('furni')),
            $r->bool('craftable'),
            $r->bool('is_ingredient'),
            $r->bool('is_table'),
            $r->listOf('as_output', Recipe::fromReader(...)),
            $r->listOf('as_ingredient', Recipe::fromReader(...)),
            $r->listOf('table_recipes', Recipe::fromReader(...)),
            $r->data(),
            $context,
        );
    }

    /** Whether no recipe involves the item (the lists are empty; availability says whether that is known). */
    public function isEmpty(): bool
    {
        return $this->asOutput === [] && $this->asIngredient === [] && $this->tableRecipes === [];
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
