<?php

declare(strict_types=1);

namespace Furni\Results\Market;

use ArrayIterator;
use Countable;
use Furni\Data\Market\PriceRow;
use Furni\Results\Result;
use Furni\Results\ResultContext;
use IteratorAggregate;
use Traversable;

/**
 * One complete delta walk of a hotel's prices (`prices()->watch($since)->poll()`): every head
 * whose `freshness.as_of` is later than `since`, once per classname, and the watermark to start
 * the next poll from.
 *
 * - A head can appear because it was re-stamped, not only because its price moved; the overlap
 *   also repeats heads from the previous poll. Upsert by classname.
 * - An expiry keeps `as_of`, so it never appears here: walk `watch()->expired()` (or refresh in
 *   full) on your own schedule.
 * - `meta()` and `response()` are the first page's; `execution()` covers every page.
 *
 * @implements IteratorAggregate<int, PriceRow>
 */
final readonly class PriceDelta extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<PriceRow> $rows
     */
    public function __construct(
        public array $rows,
        /** Pass it to the next `watch()`; store it with `toString()`. */
        public Watermark $watermark,
        /** The watermark this walk started from; null for a first, full walk. */
        public ?Watermark $since,
        /** Pages walked. */
        public int $pages,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }

    /** @return Traversable<int, PriceRow> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->rows);
    }

    public function count(): int
    {
        return count($this->rows);
    }
}
