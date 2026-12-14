<?php

declare(strict_types=1);

namespace Furni\Data\Search;

/**
 * One kind's part of a hotel-wide search: at most `take` hits in that kind's own order, whether the
 * kind's query found more than it returned, and the URL of that kind's own search for more.
 *
 * @template-covariant T of object
 *
 * @since 1.0.0-beta.2
 */
final readonly class SearchSection
{
    /**
     * @param list<T> $items
     */
    public function __construct(
        public array $items,
        /** The kind found more hits than were returned. Never a count, and not a promise that 25 more exist. */
        public bool $hasMore,
        /** The kind's own search for the same text (limit 25): the way to see more. */
        public string $searchUrl,
    ) {}
}
