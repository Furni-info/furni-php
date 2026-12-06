<?php

declare(strict_types=1);

namespace Furni\Query\Recipes;

use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Recipes\RecipeEntry;
use Furni\Results\ResultList;

/**
 * The recipes.index list bounded by `take(n)`: at most `n` entries, so `list()` is offered. Each
 * request asks for `min(remaining, 500)`; it stops as soon as it has `n` or there is no next page.
 *
 * @extends PaginatedQuery<RecipeEntry>
 */
final class BoundedRecipesQuery extends PaginatedQuery
{
    use RecipeModifiers;

    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` entries, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
     *
     * @return ResultList<RecipeEntry>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<RecipeEntry> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?RecipeEntry
    {
        return $this->firstItem();
    }
}
