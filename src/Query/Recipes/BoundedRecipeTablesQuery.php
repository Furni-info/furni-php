<?php

declare(strict_types=1);

namespace Furni\Query\Recipes;

use Furni\Data\Recipes\RecipeTable;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * The crafting tables bounded by `take(n)`.
 *
 * @extends PaginatedQuery<RecipeTable>
 */
final class BoundedRecipeTablesQuery extends PaginatedQuery
{
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /** @return ResultList<RecipeTable> */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<RecipeTable> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?RecipeTable
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): RecipeTable
    {
        return RecipeTable::fromReader($r);
    }
}
