<?php

declare(strict_types=1);

namespace Furni\Query\Recipes;

use Furni\Data\Recipes\RecipeTable;
use Furni\Execution\FanOut;
use Furni\Meta\Ref;
use Furni\Query\Furni\FurniQuery;
use Furni\Query\PaginatedQuery;
use Furni\Query\QuerySpec;
use Furni\Query\Stream;
use Furni\Results\Furni\FurniResult;
use Furni\Results\Page;
use Furni\Results\Recipes\Recipe;
use Furni\Results\Recipes\RecipeEntry;
use Furni\Results\Recipes\RecipeResult;
use Furni\Results\ResultMap;
use Furni\Support\Deadline;

/**
 * `$client->recipes()` / `$client->hotel(Hotel::NL)->recipes()`: the crafting graph.
 *
 * ```php
 * $uses   = $client->hotel(Hotel::NL)->recipes()->filter(ingredient: 'bazaar_c17_dyeblue')->take(20)->list();
 * $recipe = $client->hotel(Hotel::NL)->recipes()->get('bazaar_c17_curtainblue');   // with its alternatives
 * $table  = $client->hotel(Hotel::NL)->recipes()->table('bazaar_c17_colourbucket')->get();   // every recipe
 * ```
 *
 * Recipes are observed on NL and the same on every hotel; a hotel context localizes names and adds
 * valuations on that hotel. An output can have several recipes: they are listed separately, and a
 * detail keeps them all as `alternatives`. Unbounded: `page()`, `stream()`, `first()`,
 * `take(n)->list()`, no `list()`.
 *
 * @extends PaginatedQuery<RecipeEntry>
 */
final class RecipesQuery extends PaginatedQuery
{
    use RecipeModifiers;

    /** At most `n` entries: makes the list bounded, which offers `list()`. */
    public function take(int $n): BoundedRecipesQuery
    {
        return new BoundedRecipesQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request, plus its relations).
     *
     * @param int|null    $limit  1–500; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<RecipeEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every entry, lazily, 500 per request as you iterate. No request until iteration starts.
     *
     * @return Stream<RecipeEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first entry, or null: exactly one request with `limit=1` (an empty page with a next cursor is refused, not followed). */
    public function first(): ?RecipeEntry
    {
        return $this->firstItem();
    }

    /**
     * The recipe by output classname, root first, then its relations.
     *
     * @throws \Furni\Exceptions\NotFoundException when there is none
     */
    public function get(string|Ref|RecipeResult|FurniResult $output): Recipe
    {
        return $this->lookup(self::keyOf($output))->lookup(false) ?? throw new \LogicException('get() never returns null.');
    }

    /** Like `get()`, but null when **it** is not found (404 on the root); every other failure still throws. */
    public function find(string|Ref|RecipeResult|FurniResult $output): ?Recipe
    {
        return $this->lookup(self::keyOf($output))->lookup(true);
    }

    /**
     * Several at once, concurrently, one request per distinct output classname (plus relations). Throws if any is not found.
     *
     * @param iterable<string|Ref|RecipeResult|FurniResult> $keys
     *
     * @return ResultMap<Recipe>
     */
    public function getMany(iterable $keys): ResultMap
    {
        return $this->many($keys, false);
    }

    /**
     * Several at once, concurrently, deduplicated; one that is not found maps to null.
     *
     * @param iterable<string|Ref|RecipeResult|FurniResult> $keys
     *
     * @return ResultMap<Recipe>
     */
    public function findMany(iterable $keys): ResultMap
    {
        return $this->many($keys, true);
    }

    /** The crafting tables with their recipe counts (0 means "not read yet", not "crafts nothing"). */
    public function tables(): RecipeTablesQuery
    {
        return new RecipeTablesQuery($this->context, $this->derivedSpec('recipes.tables', 'tables()', "the recipe graph's", '->recipes()'));
    }

    /** One crafting table's recipes: `get()` for all of them, or `page()` / `stream()`. */
    public function table(string|Ref|FurniResult|RecipeTable $table): CraftingTableQuery
    {
        $cn = $table instanceof RecipeTable ? $table->table->id : FurniQuery::classnameOf($table);

        return new CraftingTableQuery($this->context, $this->derivedSpec('recipes.table', 'table()', "the recipe graph's", '->recipes()', keepRelations: true, pathParams: ['cn' => $cn]));
    }

    private static function keyOf(string|Ref|RecipeResult|FurniResult $item): string
    {
        return match (true) {
            is_string($item) => $item,
            $item instanceof Ref => $item->id,
            $item instanceof RecipeResult => $item->output->id,
            $item instanceof FurniResult => $item->classname,
        };
    }

    private function lookup(string $key): RecipeLookup
    {
        return new RecipeLookup($this->context, $this->derivedSpec('recipes.show', 'get() and find()', "the recipe graph's", '->recipes()', keepRelations: true, pathParams: ['output' => $key]));
    }

    /**
     * @param iterable<string|Ref|RecipeResult|FurniResult> $keys
     *
     * @return ResultMap<Recipe>
     */
    private function many(iterable $keys, bool $missingIsNull): ResultMap
    {
        $distinct = [];
        foreach ($keys as $key) {
            $distinct[self::keyOf($key)] = true;
        }

        return $this->lookUpMany(
            array_map('strval', array_keys($distinct)),
            fn(string $key): QuerySpec => new QuerySpec('recipes.show', ['output' => $key], relations: $this->spec->relations, fanOutLimit: $this->spec->fanOutLimit),
            fn(string $key, FanOut $fanOut, Deadline $deadline): ?Recipe => $this->lookup($key)->lookup($missingIsNull, $fanOut, $deadline),
        );
    }
}
