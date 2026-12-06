<?php

declare(strict_types=1);

namespace Furni\Query\Bundles;

use Furni\Execution\FanOut;
use Furni\Meta\Ref;
use Furni\Query\PaginatedQuery;
use Furni\Query\QuerySpec;
use Furni\Query\Stream;
use Furni\Results\Bundles\Bundle;
use Furni\Results\Bundles\BundleEntry;
use Furni\Results\Bundles\BundleResult;
use Furni\Results\Page;
use Furni\Results\ResultMap;
use Furni\Support\Deadline;

/**
 * `$client->bundles()` / `$client->hotel(Hotel::NL)->bundles()`: the room bundles.
 *
 * ```php
 * $page   = $client->hotel(Hotel::NL)->bundles()->filter(inShop: true)->page(limit: 20);
 * $bundle = $client->hotel(Hotel::NL)->bundles()->get('rotating_roomdeal10');   // with an NL valuation
 * ```
 *
 * Bundle contents, prices and shop presence are observed on NL; a hotel context localizes names
 * and adds a valuation on that hotel to details — it does not turn NL observations into that
 * hotel's. Unbounded: `page()`, `stream()`, `first()`, `take(n)->list()`, no `list()`.
 *
 * @extends PaginatedQuery<BundleEntry>
 */
final class BundlesQuery extends PaginatedQuery
{
    use BundleModifiers;

    /** At most `n` entries: makes the list bounded, which offers `list()`. */
    public function take(int $n): BoundedBundlesQuery
    {
        return new BoundedBundlesQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request, plus its relations).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<BundleEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every entry, lazily, 200 per request as you iterate. No request until iteration starts.
     *
     * @return Stream<BundleEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first entry, or null: exactly one request with `limit=1` (an empty page with a next cursor is refused, not followed). */
    public function first(): ?BundleEntry
    {
        return $this->firstItem();
    }

    /**
     * The bundle by code, root first, then its relations.
     *
     * @throws \Furni\Exceptions\NotFoundException when there is none
     */
    public function get(string|Ref|BundleResult $code): Bundle
    {
        return $this->lookup(self::keyOf($code))->lookup(false) ?? throw new \LogicException('get() never returns null.');
    }

    /** Like `get()`, but null when **it** is not found (404 on the root); every other failure still throws. */
    public function find(string|Ref|BundleResult $code): ?Bundle
    {
        return $this->lookup(self::keyOf($code))->lookup(true);
    }

    /**
     * Several at once, concurrently, one request per distinct code (plus relations). Throws if any is not found.
     *
     * @param iterable<string|Ref|BundleResult> $keys
     *
     * @return ResultMap<Bundle>
     */
    public function getMany(iterable $keys): ResultMap
    {
        return $this->many($keys, false);
    }

    /**
     * Several at once, concurrently, deduplicated; one that is not found maps to null.
     *
     * @param iterable<string|Ref|BundleResult> $keys
     *
     * @return ResultMap<Bundle>
     */
    public function findMany(iterable $keys): ResultMap
    {
        return $this->many($keys, true);
    }

    private static function keyOf(string|Ref|BundleResult $item): string
    {
        return match (true) {
            is_string($item) => $item,
            $item instanceof Ref => $item->id,
            $item instanceof BundleResult => $item->code,
        };
    }

    private function lookup(string $key): BundleLookup
    {
        return new BundleLookup($this->context, $this->derivedSpec('bundles.show', 'get() and find()', "the bundle list's", '->bundles()', keepRelations: true, pathParams: ['code' => $key]));
    }

    /**
     * @param iterable<string|Ref|BundleResult> $keys
     *
     * @return ResultMap<Bundle>
     */
    private function many(iterable $keys, bool $missingIsNull): ResultMap
    {
        $distinct = [];
        foreach ($keys as $key) {
            $distinct[self::keyOf($key)] = true;
        }

        return $this->lookUpMany(
            array_map('strval', array_keys($distinct)),
            fn(string $key): QuerySpec => new QuerySpec('bundles.show', ['code' => $key], relations: $this->spec->relations, fanOutLimit: $this->spec->fanOutLimit),
            fn(string $key, FanOut $fanOut, Deadline $deadline): ?Bundle => $this->lookup($key)->lookup($missingIsNull, $fanOut, $deadline),
        );
    }
}
