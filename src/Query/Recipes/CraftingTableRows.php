<?php

declare(strict_types=1);

namespace Furni\Query\Recipes;

use Furni\Data\Recipes\RecipeSummary;
use Furni\Execution\Relations\CatalogueRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Hydration\Reader;
use Furni\Query\Enrichable;
use Furni\RecipeData;
use Furni\Results\Recipes\RecipeEntry;
use Furni\Results\ResultContext;

/**
 * The rows and modifiers of one crafting table's recipe pages, shared by its queries.
 *
 * @internal
 */
trait CraftingTableRows
{
    use Enrichable;

    /** Attach data to every recipe of a page (`page()`, `stream()`, `take(n)->list()`); calls accumulate. */
    public function with(RecipeData ...$data): static
    {
        return $this->withRelationKeys(array_values($data));
    }

    protected function row(Reader $r): RecipeSummary
    {
        return RecipeSummary::fromReader($r);
    }

    protected function attach(mixed $root, array $relations, ResultContext $context): RecipeEntry
    {
        return new RecipeEntry($root instanceof RecipeSummary ? $root : throw new \LogicException('A table row is a RecipeSummary.'), $context, $relations);
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return CatalogueRelations::recipes();
    }
}
