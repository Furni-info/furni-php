<?php

declare(strict_types=1);

namespace Furni\Results;

/**
 * One page of a paginated query, from `->page(limit:, cursor:)`. Pure data: it holds no client and
 * can never fetch anything. To continue, ask the query again, and only when
 * there is more: `cursor: null` means "the first page", so an unguarded call would start over:
 *
 * ```php
 * $page = $client->meta()->changelog()->page(limit: 20);
 * $next = $page->hasMore ? $client->meta()->changelog()->page(limit: 20, cursor: $page->nextCursor) : null;
 * ```
 *
 * - `nextCursor` is opaque: store it and pass it back unchanged; never parse or build one. It only
 *   continues the exact query that produced it.
 * - `total` is present only when the endpoint publishes an exact count; it is never estimated.
 * - `meta()`, `response()` and `execution()` describe this page's one request.
 *
 * @template-covariant T
 *
 * @extends ResultList<T>
 */
final readonly class Page extends ResultList
{
    /** Whether a following page exists (`nextCursor !== null`). A short or empty page can still have more. */
    public bool $hasMore;

    /**
     * @internal
     *
     * @param list<T> $items
     */
    public function __construct(
        array $items,
        ResultContext $context,
        public ?string $nextCursor,
        public ?int $total,
    ) {
        parent::__construct($items, $context);
        $this->hasMore = $nextCursor !== null;
    }
}
