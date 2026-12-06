<?php

declare(strict_types=1);

namespace Furni\Query\Recipes;

use Furni\Data\Recipes\CraftingTable;
use Furni\Exceptions\NotFoundException;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;
use Furni\Results\Recipes\RecipeEntry;
use InvalidArgumentException;

/**
 * `->recipes()->table('bazaar_c17_colourbucket')`: one crafting table's recipes, in output order.
 *
 * ```php
 * $table = $client->hotel(Hotel::NL)->recipes()->table('bazaar_c17_colourbucket')->get();   // every recipe
 * if ($table->recipesNotRead()) { echo 'Not read yet.'; }                                    // not "crafts nothing"
 * ```
 *
 * `get()` follows every page (at 200) under one wall budget and returns the whole table, or
 * fails: a page that serves no data throws `DataUnavailableException`, never a partial table.
 * `page()`, `stream()` and `take(n)->list()` give recipe entries, which `with(RecipeData::Details)`
 * can enrich. A classname that is not a crafting table is `NotFoundException`.
 *
 * @extends PaginatedQuery<RecipeEntry>
 */
final class CraftingTableQuery extends PaginatedQuery
{
    use CraftingTableRows;

    /**
     * The table and all its recipes (every page).
     *
     * @throws NotFoundException when the classname is not a crafting table
     */
    public function get(): CraftingTable
    {
        $this->refuseRelations();

        return $this->completely(CraftingTable::fromPages(...));
    }

    /**
     * Like `get()`, but null when the classname is not a crafting table: a 404 on the **first**
     * page. A failure on a later page, a 404 included, means the table could not be retrieved
     * completely, and throws with that page's response.
     */
    public function find(): ?CraftingTable
    {
        $this->refuseRelations();

        return $this->completely(CraftingTable::fromPages(...), missingIsNull: true);
    }

    private function refuseRelations(): void
    {
        if ($this->spec->relations !== []) {
            throw new InvalidArgumentException('get() and find() return the table with its recipe summaries; with() applies to page(), stream() and take(n)->list(), whose entries it enriches.');
        }
    }

    /** At most `n` recipes: offers `list()`. */
    public function take(int $n): BoundedCraftingTableQuery
    {
        return new BoundedCraftingTableQuery($this->context, $this->bounded($n));
    }

    /**
     * @param int|null $limit 1–200; omitted: the server's default (50)
     *
     * @return Page<RecipeEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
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
