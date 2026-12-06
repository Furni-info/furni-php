<?php

declare(strict_types=1);

namespace Furni\Query\Recipes;

use DateTimeInterface;
use Furni\Data\Recipes\RecipeSummary;
use Furni\Execution\Relations\CatalogueRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Enrichable;
use Furni\Query\Furni\FurniQuery;
use Furni\RecipeData;
use Furni\RecipeSort;
use Furni\Results\Furni\FurniResult;
use Furni\Results\Recipes\RecipeEntry;
use Furni\Results\ResultContext;

/**
 * The modifiers and rows of the recipes.index list, shared by its unbounded and bounded queries.
 * Immutable and I/O-free; documented vocabularies are validated where they are written.
 *
 * @internal
 */
trait RecipeModifiers
{
    use Enrichable;

    /**
     * Narrows the recipe graph (`/recipes` filters); calls merge, null means "not set". Each accepts
     * a classname, a `Ref` or a furni result.
     *
     * @param DateTimeInterface|string|null $changedSince
     */
    public function filter(
        string|Ref|FurniResult|null $table = null,
        string|Ref|FurniResult|null $ingredient = null,
        string|Ref|FurniResult|null $output = null,
        DateTimeInterface|string|null $changedSince = null,
    ): static {
        $cn = static fn(string|Ref|FurniResult|null $v): ?string => $v === null ? null : FurniQuery::classnameOf($v);

        return $this->filtered(['table' => $cn($table), 'ingredient' => $cn($ingredient), 'output' => $cn($output), 'changed_since' => $changedSince]);
    }

    /** Orders the list: `RecipeSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(RecipeSort|string $sort): static
    {
        $wire = $sort instanceof RecipeSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('recipes.index'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated. */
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
        return new RecipeEntry($root instanceof RecipeSummary ? $root : throw new \LogicException('A row is a RecipeSummary.'), $context, $relations);
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return CatalogueRelations::recipes();
    }
}
