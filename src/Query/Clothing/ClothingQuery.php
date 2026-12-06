<?php

declare(strict_types=1);

namespace Furni\Query\Clothing;

use Furni\Execution\FanOut;
use Furni\Meta\Ref;
use Furni\Query\PaginatedQuery;
use Furni\Query\QuerySpec;
use Furni\Query\Stream;
use Furni\Results\Clothing\ClothingEntry;
use Furni\Results\Clothing\ClothingItem;
use Furni\Results\Clothing\ClothingResult;
use Furni\Results\Furni\FurniResult;
use Furni\Results\Page;
use Furni\Results\ResultMap;
use Furni\Support\Deadline;

/**
 * `$client->clothing()` / `$client->hotel(Hotel::NL)->clothing()`: the wearables. Building and
 * modifying make no request; terminals do.
 *
 * ```php
 * $page  = $client->hotel(Hotel::NL)->clothing()->filter(part: 'hr', gender: Gender::Unisex)->page(limit: 24);
 * $hair  = $client->hotel(Hotel::NL)->clothing()->get('clothing_harajukuhair');   // ClothingItem
 * $parts = $client->clothing()->parts()->list();                                 // hotel-independent
 * ```
 *
 * On a hotel context the list is **that hotel's** (localized names, only items it carries); a
 * detail is localized but returned whether or not the hotel carries it. Unbounded: `page()`,
 * `stream()`, `first()`, `take(n)->list()`, no `list()`.
 *
 * On a hotel context it is a {@see HotelClothingQuery}, which adds the item's wear statistics.
 *
 * @extends PaginatedQuery<ClothingEntry>
 */
class ClothingQuery extends PaginatedQuery
{
    use ClothingModifiers;

    /** At most `n` entries: makes the list bounded, which offers `list()`. */
    public function take(int $n): BoundedClothingQuery
    {
        return new BoundedClothingQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request, plus its relations).
     *
     * @param int|null    $limit  1–500; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<ClothingEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every entry, lazily, 500 per request as you iterate. No request until iteration starts.
     *
     * @return Stream<ClothingEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first entry, or null: exactly one request with `limit=1` (an empty page with a next cursor is refused, not followed). */
    public function first(): ?ClothingEntry
    {
        return $this->firstItem();
    }

    /**
     * The clothingItem by classname, root first, then its relations.
     *
     * @throws \Furni\Exceptions\NotFoundException when there is none
     */
    public function get(string|Ref|ClothingResult|FurniResult $cn): ClothingItem
    {
        return $this->lookup(self::keyOf($cn))->lookup(false) ?? throw new \LogicException('get() never returns null.');
    }

    /** Like `get()`, but null when **it** is not found (404 on the root); every other failure still throws. */
    public function find(string|Ref|ClothingResult|FurniResult $cn): ?ClothingItem
    {
        return $this->lookup(self::keyOf($cn))->lookup(true);
    }

    /**
     * Several at once, concurrently, one request per distinct classname (plus relations). Throws if any is not found.
     *
     * @param iterable<string|Ref|ClothingResult|FurniResult> $keys
     *
     * @return ResultMap<ClothingItem>
     */
    public function getMany(iterable $keys): ResultMap
    {
        return $this->many($keys, false);
    }

    /**
     * Several at once, concurrently, deduplicated; one that is not found maps to null.
     *
     * @param iterable<string|Ref|ClothingResult|FurniResult> $keys
     *
     * @return ResultMap<ClothingItem>
     */
    public function findMany(iterable $keys): ResultMap
    {
        return $this->many($keys, true);
    }

    /** The figure part types (codes, names, wardrobe sections, which are base body parts). Hotel-independent. */
    public function parts(): ClothingPartsQuery
    {
        return new ClothingPartsQuery($this->context, $this->derivedSpec('clothing.parts', 'parts()', "the clothing list's", '->clothing()'));
    }

    private static function keyOf(string|Ref|ClothingResult|FurniResult $item): string
    {
        return match (true) {
            is_string($item) => $item,
            $item instanceof Ref => $item->id,
            $item instanceof ClothingResult, $item instanceof FurniResult => $item->classname,
        };
    }

    private function lookup(string $key): ClothingLookup
    {
        return new ClothingLookup($this->context, $this->derivedSpec('clothing.show', 'get() and find()', "the clothing list's", '->clothing()', keepRelations: true, pathParams: ['cn' => $key]));
    }

    /**
     * @param iterable<string|Ref|ClothingResult|FurniResult> $keys
     *
     * @return ResultMap<ClothingItem>
     */
    private function many(iterable $keys, bool $missingIsNull): ResultMap
    {
        $distinct = [];
        foreach ($keys as $key) {
            $distinct[self::keyOf($key)] = true;
        }

        return $this->lookUpMany(
            array_map('strval', array_keys($distinct)),
            fn(string $key): QuerySpec => new QuerySpec('clothing.show', ['cn' => $key], relations: $this->spec->relations, fanOutLimit: $this->spec->fanOutLimit),
            fn(string $key, FanOut $fanOut, Deadline $deadline): ?ClothingItem => $this->lookup($key)->lookup($missingIsNull, $fanOut, $deadline),
        );
    }
}
