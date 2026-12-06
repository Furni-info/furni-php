<?php

declare(strict_types=1);

namespace Furni\Query\Recipes;

use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Recipes\RecipeEntry;
use Furni\Results\ResultList;

/**
 * One crafting table's recipes bounded by `take(n)`.
 *
 * @extends PaginatedQuery<RecipeEntry>
 */
final class BoundedCraftingTableQuery extends PaginatedQuery
{
    use CraftingTableRows;

    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /** @return ResultList<RecipeEntry> */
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
