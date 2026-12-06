<?php

declare(strict_types=1);

namespace Furni\Results\Furni;

use ArrayIterator;
use Countable;
use Furni\Results\Market\Watermark;
use Furni\Results\Result;
use Furni\Results\ResultContext;
use IteratorAggregate;
use Traversable;

/**
 * One complete delta walk of the catalogue (`furni()->watch($since)->poll()`): every entry whose
 * catalogue entry or revision changed after `since`, once per classname, and the watermark to
 * start the next poll from.
 *
 * The overlap repeats entries from the previous poll, so upsert by classname. An entry can appear
 * because it was re-stamped without a visible change. `meta()` and `response()` are the first
 * page's; `execution()` covers every page.
 *
 * @implements IteratorAggregate<int, FurniEntry>
 */
final readonly class FurniDelta extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<FurniEntry> $entries
     */
    public function __construct(
        public array $entries,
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
        return $this->entries === [];
    }

    /** @return Traversable<int, FurniEntry> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->entries);
    }

    public function count(): int
    {
        return count($this->entries);
    }
}
