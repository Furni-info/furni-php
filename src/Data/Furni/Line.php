<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/**
 * A furniline with its item count (`/furni/lines`). On a hotel context the count covers only items
 * that hotel carries. `firstReleaseYear` is a derived estimate, null when unknown.
 */
final readonly class Line
{
    public function __construct(
        public string $line,
        /** Wire `item_count`. */
        public int $itemCount,
        /** Wire `first_release_year`: the earliest estimated art year among the line's items (not a launch year); null when none has one. */
        public ?int $firstReleaseYear,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('line'), $r->int('item_count'), $r->nullableInt('first_release_year'));
    }
}
