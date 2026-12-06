<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/** The `observations` group of a wearable: when its catalogue entry was first observed. */
final readonly class ClothingObservations
{
    public function __construct(
        /** Wire `first_seen_at`. */
        public DateTimeImmutable $firstSeenAt,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->timestamp('first_seen_at'));
    }
}
