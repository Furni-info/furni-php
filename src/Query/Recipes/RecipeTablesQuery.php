<?php

declare(strict_types=1);

namespace Furni\Query\Recipes;

use Furni\Data\Recipes\RecipeTable;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `->recipes()->tables()`: the crafting tables with their recipe counts, in classname order (the
 * only order, so no `sortBy()`). A count of 0 means the table's recipes have not been read yet.
 *
 * @extends PaginatedQuery<RecipeTable>
 */
final class RecipeTablesQuery extends PaginatedQuery
{
    /** At most `n` tables: offers `list()`. */
    public function take(int $n): BoundedRecipeTablesQuery
    {
        return new BoundedRecipeTablesQuery($this->context, $this->bounded($n));
    }

    /**
     * @param int|null $limit 1–200; omitted: the server's default (50)
     *
     * @return Page<RecipeTable>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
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
