<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Enums\FurniType;
use Furni\Execution\FanOut;
use Furni\Meta\Ref;
use Furni\Query\PaginatedQuery;
use Furni\Query\QuerySpec;
use Furni\Query\Stream;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\Furni\FurniItem;
use Furni\Results\Furni\FurniResult;
use Furni\Results\Furni\ResolvedFurni;
use Furni\Results\Market\Watermark;
use Furni\Results\Page;
use Furni\Results\ResultMap;
use Furni\Support\Deadline;

/**
 * `$client->furni()` / `$client->hotel(Hotel::NL)->furni()`: the furni catalogue and every way into
 * it. Building and modifying makes no request; terminals do.
 *
 * ```php
 * $nl = $client->hotel(Hotel::NL)->furni();
 *
 * $page    = $nl->filter(rare: true)->sortBy(FurniSort::ReleaseDesc)->page(limit: 24);   // one page
 * $matches = $nl->search('troon')->list();                                               // ranked, bounded
 * $item    = $nl->with(FurniData::Names, FurniData::Revisions)->find('throne');          // exact, or null
 * $items   = $nl->findMany(['throne', 'rare_dragonlamp*3']);                             // concurrent, deduplicated
 * $history = $nl->item('throne')->revisions()->get();                                    // a sub-resource
 * ```
 *
 * The catalogue itself is unbounded (about 18,000 items): it offers `page()`, `stream()`,
 * `first()` and `take(n)`, and no `list()`. On a hotel context it is **that hotel's catalogue**:
 * names are localized and only items the hotel carries are listed. Exact lookups on a hotel context
 * localize without filtering: an item the hotel does not carry is still returned.
 *
 * @extends PaginatedQuery<FurniEntry>
 */
final class FurniQuery extends PaginatedQuery
{
    use CatalogueModifiers;
    use CatalogueRows;

    /** At most `n` entries: makes the catalogue bounded, which offers `list()`. */
    public function take(int $n): BoundedFurniQuery
    {
        return new BoundedFurniQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request, plus its relations).
     *
     * @param int|null    $limit  1–500; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<FurniEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every entry, lazily, 500 per request as you iterate. No request until iteration starts. With
     * relations each page is enriched before its entries are yielded; an unbounded enriched stream
     * needs `withoutFanOutLimit()`.
     *
     * @return Stream<FurniEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /**
     * Delta polling of the catalogue from a watermark (null: the first, full walk). Makes no
     * request; the watch's `poll()` walks. It keeps this query's filters except `nameContains`
     * (a renamed item would move in or out of it unseen) and `changedSince` (the watch owns it),
     * refuses any sort but the classname (the walk's order is pinned to it), and refuses `with()`:
     * attach data to the entries a poll returns, which bounds the fan-out to the changes.
     *
     * @param Watermark|string|null $since a delta's `watermark`, or one stored with `toString()`
     */
    public function watch(Watermark|string|null $since = null): CatalogueWatch
    {
        foreach (['q' => 'nameContains', 'changed_since' => 'changedSince'] as $wire => $name) {
            if (isset($this->spec->filters[$wire])) {
                throw new \InvalidArgumentException("watch() cannot keep filter({$name}:). Filter the delta's entries instead.");
            }
        }
        if ($this->spec->sort !== null && $this->spec->sort !== 'classname') {
            throw new \InvalidArgumentException("watch() walks by classname; drop sortBy('{$this->spec->sort}').");
        }
        if ($this->spec->relations !== []) {
            throw new \InvalidArgumentException('watch() does not attach relations: request them for the entries a poll returns.');
        }
        $since = is_string($since) ? Watermark::fromString($since) : $since;

        return new CatalogueWatch($this->context, $this->spec->withSort('classname')->withFilters(['changed_since' => $since?->asOf]));
    }

    /** The first entry, or null: exactly one request with `limit=1` (plus its relations). */
    public function first(): ?FurniEntry
    {
        return $this->firstItem();
    }

    /**
     * Ranked, fuzzy search across every localization (`/furni/search`): a bounded sample, not an
     * enumeration. On a hotel context names are localized and ranking prefers that hotel's names;
     * results are **not** limited to items the hotel carries. Exact classnames belong in `get()`.
     * Relations requested with `with()` carry over.
     */
    public function search(string $text): FurniSearch
    {
        return new FurniSearch($this->context, $this->derived('furni.search', 'search()', keepRelations: true)->withFilters(['q' => $text]));
    }

    /**
     * The item by exact classname: its detail, then the requested relations (concurrently, only
     * after the item was found). A misspelt classname costs one 404 and nothing else.
     *
     * @throws \Furni\Exceptions\NotFoundException when no item has that classname (or the deployment does not serve furni)
     */
    public function get(string|Ref|FurniResult|ResolvedFurni $classname): FurniItem
    {
        return $this->lookup(self::classnameOf($classname))->lookup(false) ?? throw new \LogicException('get() never returns null.');
    }

    /**
     * Like `get()`, but null when the **item** is not found (404 on the root). Anything else still
     * throws: a failed relation, an outage, a missing key, a rate limit.
     */
    public function find(string|Ref|FurniResult|ResolvedFurni $classname): ?FurniItem
    {
        return $this->lookup(self::classnameOf($classname))->lookup(true);
    }

    /**
     * Several items by classname, concurrently, one request per distinct classname (plus
     * relations). Throws if any is not found.
     *
     * @param iterable<string|Ref|FurniResult|ResolvedFurni> $classnames
     *
     * @return ResultMap<FurniItem>
     */
    public function getMany(iterable $classnames): ResultMap
    {
        return $this->many($classnames, false);
    }

    /**
     * Several items by classname, concurrently, deduplicated; an item that is not found maps to
     * null. Other failures still throw.
     *
     * @param iterable<string|Ref|FurniResult|ResolvedFurni> $classnames
     *
     * @return ResultMap<FurniItem>
     */
    public function findMany(iterable $classnames): ResultMap
    {
        return $this->many($classnames, true);
    }

    /**
     * An item scope: names one item without fetching it, for its sub-resources. Accepts a classname,
     * a `Ref`, any furni result or a resolved id.
     */
    public function item(string|Ref|FurniResult|ResolvedFurni $classname): FurniItemScope
    {
        return new FurniItemScope($this->context, self::classnameOf($classname), $this->derived('furni.show', 'item()', keepRelations: true));
    }

    /**
     * The classname a hotel's numeric furni id belongs to. Needs a hotel context, because every
     * hotel numbers items differently: `$client->hotel(Hotel::NL)->furni()->resolve(18277)`.
     *
     * Floor and wall items are numbered separately, so one id can name both. Without `$type` such an
     * id is {@see \Furni\Exceptions\AmbiguousIdentifierException} (its `candidates()` lists both);
     * pass `FurniType::Floor` or `FurniType::Wall` (or `'floor'` / `'wall'`) to say which.
     *
     * @param FurniType|string|null $type `Floor` or `Wall`; null: the id must be unambiguous
     *
     * @throws \InvalidArgumentException                                 for a type other than floor or wall (before any request)
     * @throws \Furni\Exceptions\HotelContextRequiredException          without a hotel context (before any request)
     * @throws \Furni\Exceptions\NotFoundException                      when no classname carries that id on that hotel (in `$type`, when given)
     * @throws \Furni\Exceptions\AmbiguousIdentifierException           when `$type` is null and the id names a floor and a wall item
     */
    public function resolve(int $id, FurniType|string|null $type = null): ResolvedFurni
    {
        $wire = $type instanceof FurniType ? $type->value : $type;
        if ($wire !== null && ! in_array($wire, ['floor', 'wall'], true)) {
            throw new \InvalidArgumentException(sprintf('resolve() takes the type "floor" or "wall"; "%s" is neither.', $wire));
        }

        return (new ResolveQuery($this->context, $this->derived('furni.resolve', 'resolve()')->withFilters(['id' => $id, 'type' => $wire])))->get();
    }

    /** Items in the catalogue that were never released yet (never priced, never in the observed shop). Newest first. */
    public function upcoming(): UpcomingQuery
    {
        return new UpcomingQuery($this->context, $this->derived('furni.upcoming', 'upcoming()', keepRelations: true));
    }

    /** The furnilines with their item counts (on a hotel context, counted over that hotel's items). */
    public function lines(): LinesQuery
    {
        return new LinesQuery($this->context, $this->derived('furni.lines', 'lines()'));
    }

    /** The items of one furniline. */
    public function line(string $line): LineQuery
    {
        return new LineQuery($this->context, new QuerySpec('furni.line', ['line' => $line], relations: $this->derived('furni.line', 'line()', keepRelations: true)->relations, fanOutLimit: $this->spec->fanOutLimit, partial: $this->spec->partial));
    }

    /** The catalogue categories with their item counts (bounded: about 36). */
    public function categories(): CategoriesQuery
    {
        return new CategoriesQuery($this->context, $this->derived('furni.categories', 'categories()'));
    }

    /** @internal the classname of any accepted item reference */
    public static function classnameOf(string|Ref|FurniResult|ResolvedFurni $item): string
    {
        return match (true) {
            is_string($item) => $item,
            $item instanceof Ref => $item->id,
            $item instanceof ResolvedFurni => $item->classname,
            default => $item->classname,
        };
    }

    private function lookup(string $classname): FurniLookup
    {
        $derived = $this->derived('furni.show', 'get() and find()', keepRelations: true);

        return new FurniLookup($this->context, new QuerySpec('furni.show', ['cn' => $classname], relations: $derived->relations, fanOutLimit: $derived->fanOutLimit, partial: $derived->partial));
    }

    private function derived(string $operation, string $what, bool $keepRelations = false): QuerySpec
    {
        return $this->derivedSpec($operation, $what, "the catalogue's", '->furni()', $keepRelations);
    }

    /**
     * @param iterable<string|Ref|FurniResult|ResolvedFurni> $classnames
     *
     * @return ResultMap<FurniItem>
     */
    private function many(iterable $classnames, bool $missingIsNull): ResultMap
    {
        $keys = [];
        foreach ($classnames as $classname) {
            $keys[self::classnameOf($classname)] = true;
        }

        return $this->lookUpMany(
            array_map('strval', array_keys($keys)),
            fn(string $cn): QuerySpec => new QuerySpec('furni.show', ['cn' => $cn], relations: $this->spec->relations, fanOutLimit: $this->spec->fanOutLimit),
            fn(string $cn, FanOut $fanOut, Deadline $deadline): ?FurniItem => $this->lookup($cn)->lookup($missingIsNull, $fanOut, $deadline),
        );
    }
}
