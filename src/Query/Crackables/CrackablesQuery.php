<?php

declare(strict_types=1);

namespace Furni\Query\Crackables;

use Furni\Execution\FanOut;
use Furni\Meta\Ref;
use Furni\Query\PaginatedQuery;
use Furni\Query\QuerySpec;
use Furni\Query\Stream;
use Furni\Results\Crackables\Crackable;
use Furni\Results\Crackables\CrackableEntry;
use Furni\Results\Crackables\CrackableResult;
use Furni\Results\Furni\FurniResult;
use Furni\Results\Page;
use Furni\Results\ResultMap;
use Furni\Support\Deadline;

/**
 * `$client->crackables()` / `$client->hotel(Hotel::NL)->crackables()`: crackable containers and
 * their loot.
 *
 * ```php
 * $page  = $client->crackables()->sortBy(CrackableSort::UniqueDropsDesc)->page(limit: 20);
 * $chest = $client->hotel(Hotel::NL)->crackables()->get('seaside_c26_chest');   // loot table + NL valuation
 * ```
 *
 * Loot pools are learned on NL (or come from an archive). Odds are null unless known; openings are
 * not observed. A valuation prices pack contents, not expected returns. Unbounded: `page()`,
 * `stream()`, `first()`, `take(n)->list()`, no `list()`.
 *
 * @extends PaginatedQuery<CrackableEntry>
 */
final class CrackablesQuery extends PaginatedQuery
{
    use CrackableModifiers;

    /** At most `n` entries: makes the list bounded, which offers `list()`. */
    public function take(int $n): BoundedCrackablesQuery
    {
        return new BoundedCrackablesQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request, plus its relations).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<CrackableEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every entry, lazily, 200 per request as you iterate. No request until iteration starts.
     *
     * @return Stream<CrackableEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first entry, or null: exactly one request with `limit=1` (an empty page with a next cursor is refused, not followed). */
    public function first(): ?CrackableEntry
    {
        return $this->firstItem();
    }

    /**
     * The crackable by classname, root first, then its relations.
     *
     * @throws \Furni\Exceptions\NotFoundException when there is none
     */
    public function get(string|Ref|CrackableResult|FurniResult $cn): Crackable
    {
        return $this->lookup(self::keyOf($cn))->lookup(false) ?? throw new \LogicException('get() never returns null.');
    }

    /** Like `get()`, but null when **it** is not found (404 on the root); every other failure still throws. */
    public function find(string|Ref|CrackableResult|FurniResult $cn): ?Crackable
    {
        return $this->lookup(self::keyOf($cn))->lookup(true);
    }

    /**
     * Several at once, concurrently, one request per distinct classname (plus relations). Throws if any is not found.
     *
     * @param iterable<string|Ref|CrackableResult|FurniResult> $keys
     *
     * @return ResultMap<Crackable>
     */
    public function getMany(iterable $keys): ResultMap
    {
        return $this->many($keys, false);
    }

    /**
     * Several at once, concurrently, deduplicated; one that is not found maps to null.
     *
     * @param iterable<string|Ref|CrackableResult|FurniResult> $keys
     *
     * @return ResultMap<Crackable>
     */
    public function findMany(iterable $keys): ResultMap
    {
        return $this->many($keys, true);
    }

    private static function keyOf(string|Ref|CrackableResult|FurniResult $item): string
    {
        return match (true) {
            is_string($item) => $item,
            $item instanceof Ref => $item->id,
            $item instanceof CrackableResult, $item instanceof FurniResult => $item->classname,
        };
    }

    private function lookup(string $key): CrackableLookup
    {
        return new CrackableLookup($this->context, $this->derivedSpec('crackables.show', 'get() and find()', "the crackable list's", '->crackables()', keepRelations: true, pathParams: ['cn' => $key]));
    }

    /**
     * @param iterable<string|Ref|CrackableResult|FurniResult> $keys
     *
     * @return ResultMap<Crackable>
     */
    private function many(iterable $keys, bool $missingIsNull): ResultMap
    {
        $distinct = [];
        foreach ($keys as $key) {
            $distinct[self::keyOf($key)] = true;
        }

        return $this->lookUpMany(
            array_map('strval', array_keys($distinct)),
            fn(string $key): QuerySpec => new QuerySpec('crackables.show', ['cn' => $key], relations: $this->spec->relations, fanOutLimit: $this->spec->fanOutLimit),
            fn(string $key, FanOut $fanOut, Deadline $deadline): ?Crackable => $this->lookup($key)->lookup($missingIsNull, $fanOut, $deadline),
        );
    }
}
