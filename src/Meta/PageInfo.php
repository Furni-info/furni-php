<?php

declare(strict_types=1);

namespace Furni\Meta;

use Furni\Hydration\Reader;

/**
 * Pagination facts for one page.
 *
 * `nextCursor` is opaque: store it and pass it back, never parse or build one. `total` is present
 * only when the endpoint publishes an exact, cheap count; it is never estimated.
 */
final readonly class PageInfo
{
    private function __construct(
        public int $count,
        public int $limit,
        public ?string $nextCursor,
        public ?string $prevCursor,
        public ?int $total,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self(
            count: $r->int('count'),
            limit: $r->int('limit'),
            nextCursor: $r->nullableString('next_cursor'),
            prevCursor: $r->nullableString('prev_cursor'),
            total: $r->nullableInt('total'),
        );
    }

    public function hasMore(): bool
    {
        return $this->nextCursor !== null;
    }
}
