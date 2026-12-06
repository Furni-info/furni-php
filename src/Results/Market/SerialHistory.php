<?php

declare(strict_types=1);

namespace Furni\Results\Market;

use ArrayIterator;
use Countable;
use Furni\Data\Market\SerialSighting;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;
use IteratorAggregate;
use Traversable;

/**
 * Every serial of an LTD seen listed on one hotel (`/furni/{cn}/market/serials`, every page), with
 * the stretch each listing was seen. History starts at `meta()->coverage->since`.
 *
 * A `known_empty` answer has no sightings: `not-limited-edition` (the item carries no serials) or
 * `no-serials-seen` (none was ever listed while sweeps ran); read
 * `meta()->availability->reasonCode`. `meta()` and `response()` are the first page's.
 *
 * @implements IteratorAggregate<int, SerialSighting>
 */
final readonly class SerialHistory extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<SerialSighting>    $sightings
     * @param array<array-key, mixed> $raw       the first page's `data`
     */
    public function __construct(
        public Ref $furni,
        public Hotel $hotel,
        public ?int $serialOf,
        /** Serials ever seen listed: a lower bound on the number in existence. */
        public int $distinctSerialsSeen,
        public array $sightings,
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
        $sightings = [];
        foreach ($pages as $page) {
            array_push($sightings, ...$page->listOf('sightings', SerialSighting::fromReader(...)));
        }

        return new self(
            furni: Ref::fromReader($first->object('furni')),
            hotel: $first->enum('hotel', Hotel::class),
            serialOf: $first->nullableInt('serial_of'),
            distinctSerialsSeen: $first->int('distinct_serials_seen'),
            sightings: $sightings,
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
        return $this->sightings === [];
    }

    /** @return Traversable<int, SerialSighting> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->sightings);
    }

    public function count(): int
    {
        return count($this->sightings);
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
