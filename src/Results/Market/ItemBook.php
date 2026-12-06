<?php

declare(strict_types=1);

namespace Furni\Results\Market;

use ArrayIterator;
use Countable;
use Furni\Data\Market\MarketEntry;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;
use IteratorAggregate;
use Traversable;

/**
 * One item's open book on one hotel (`/furni/{cn}/market/offers`, every page): its grouped
 * variants for an ordinary item, or its individual listings with serials for a limited edition.
 * An item's entries are all of one kind.
 *
 * - `offerCount` is the listings in the book at the latest sweep: the listings, or the groups'
 *   counts **only when every count is current**. Otherwise it is null: a historical count is never
 *   summed as stock. Each group keeps its own count and `countedAt`.
 * - `cheapest` is the lowest price over every entry, null iff there are none.
 * - `meta()->availability->complete` is false when an entry whose item cannot be identified yet was
 *   omitted (`unresolved-listings-omitted`).
 * - `meta()` and `response()` are the first page's; `execution()` covers every page.
 *
 * @implements IteratorAggregate<int, MarketEntry>
 */
final readonly class ItemBook extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<MarketEntry>       $offers
     * @param array<array-key, mixed> $raw    the first page's `data`
     */
    public function __construct(
        public Ref $furni,
        public Hotel $hotel,
        /** Whether the entries are LTD listings (wire `ltd` is an object) rather than groups. */
        public bool $limitedEdition,
        /** The series size on this hotel (wire `ltd.serial_of`); null for groups or when unknown. */
        public ?int $serialOf,
        public ?int $offerCount,
        public ?int $cheapest,
        public array $offers,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /**
     * @internal
     *
     * @param non-empty-list<Reader> $pages each page's `data`, in order
     */
    public static function fromPages(array $pages, ResultContext $context): self
    {
        $first = $pages[0];
        $offers = [];
        foreach ($pages as $page) {
            array_push($offers, ...$page->listOf('offers', MarketEntry::fromReader(...)));
        }
        $ltd = $first->nullableObject('ltd');

        return new self(
            furni: Ref::fromReader($first->object('furni')),
            hotel: $first->enum('hotel', Hotel::class),
            limitedEdition: $ltd !== null,
            serialOf: $ltd?->nullableInt('serial_of'),
            offerCount: $first->nullableInt('offer_count'),
            cheapest: $first->nullableInt('cheapest'),
            offers: $offers,
            raw: $first->data(),
            context: $context,
        );
    }

    public function classname(): string
    {
        return $this->furni->id;
    }

    public function isEmpty(): bool
    {
        return $this->offers === [];
    }

    /** @return Traversable<int, MarketEntry> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->offers);
    }

    public function count(): int
    {
        return count($this->offers);
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
