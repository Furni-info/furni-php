<?php

declare(strict_types=1);

namespace Furni\Results\Market;

use ArrayIterator;
use Countable;
use Furni\Data\Market\HistoryPoint;
use Furni\Enums\HistoryResolution;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;
use IteratorAggregate;
use Traversable;

/**
 * One item's market history on one hotel (`/furni/{cn}/market/history`, every page of the window),
 * ascending by bucket. See {@see HistoryPoint} for what a point means at each resolution.
 *
 * - `meta()->freshness->asOf` is the item's newest closed bucket, and `ageSeconds` its age; a quiet
 *   item's newest bucket can be old while the dataset is current.
 * - `meta()->availability` is `Stale` (`buckets-not-closed`) when the **hotel's** newest bucket is
 *   late: more than four hours (hourly) or four days (daily).
 * - A daily window with no sales is `KnownEmpty` (`no-activity-in-window`): `points` is empty.
 *   Hourly is never `KnownEmpty`: no hourly points means the item was not observed.
 * - `meta()` and `response()` are the first page's; `execution()` covers every page.
 *
 * @implements IteratorAggregate<int, HistoryPoint>
 */
final readonly class MarketHistory extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<HistoryPoint>      $points
     * @param array<array-key, mixed> $raw    the first page's `data`
     */
    public function __construct(
        public Ref $furni,
        public Hotel $hotel,
        public HistoryResolution $resolution,
        public array $points,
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
        $points = [];
        foreach ($pages as $page) {
            array_push($points, ...$page->listOf('points', HistoryPoint::fromReader(...)));
        }

        return new self(
            furni: Ref::fromReader($first->object('furni')),
            hotel: $first->enum('hotel', Hotel::class),
            resolution: HistoryResolution::fromWire($first->string('resolution')),
            points: $points,
            raw: $first->data(),
            context: $context,
        );
    }

    public function count(): int
    {
        return count($this->points);
    }

    /** @return Traversable<int, HistoryPoint> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->points);
    }

    /** @return array<array-key, mixed> the first page's `data` exactly as received */
    public function raw(): array
    {
        return $this->raw;
    }
}
