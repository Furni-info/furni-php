<?php

declare(strict_types=1);

namespace Furni\Results\Market;

use DateTimeImmutable;
use Furni\Results\ResultContext;
use Furni\Results\ResultList;

/**
 * One consistent walk of a sweep-based collection (`offers()->snapshot()`, `ltd()->snapshot()`):
 * every page carried the same `meta.freshness.as_of`, so the set is one sweep's, without the
 * duplicates or gaps a walk across a rollover can have (a cursor is a position,
 * not a snapshot).
 *
 * - `restarts` counts the walks begun again because `as_of` moved; each restart re-reads every page.
 * - `complete` is false when any page said its served set was incomplete; each page's reason is in
 *   its own response, the first page's in `meta()->availability`.
 * - `meta()` and `response()` are the consistent walk's first page; `execution()` covers every walk.
 *
 * @template-covariant T
 *
 * @extends ResultList<T>
 */
final readonly class BookSnapshot extends ResultList
{
    /**
     * @internal
     *
     * @param list<T> $items
     */
    public function __construct(
        array $items,
        ResultContext $context,
        /** The sweep every page described. */
        public DateTimeImmutable $asOf,
        public int $restarts,
        public int $pages,
        public bool $complete,
    ) {
        parent::__construct($items, $context);
    }
}
