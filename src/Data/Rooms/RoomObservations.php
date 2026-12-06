<?php

declare(strict_types=1);

namespace Furni\Data\Rooms;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/** When Furni.info saw a room. */
final readonly class RoomObservations
{
    public function __construct(
        /** Null for a room known from a collected room list, until ownership events fill it. */
        public ?DateTimeImmutable $firstSeenAt,
        public ?DateTimeImmutable $lastSeenAt,
        public ?DateTimeImmutable $ratingAsOf,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableTimestamp('first_seen_at'), $r->nullableTimestamp('last_seen_at'), $r->nullableTimestamp('rating_as_of'));
    }
}
