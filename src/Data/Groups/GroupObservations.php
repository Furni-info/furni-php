<?php

declare(strict_types=1);

namespace Furni\Data\Groups;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/** When Furni.info saw a group: its first sighting, and the last complete member walk. */
final readonly class GroupObservations
{
    public function __construct(
        public DateTimeImmutable $firstSeenAt,
        /** The last complete walk that counted the members; can be months old; null: never walked. */
        public ?DateTimeImmutable $memberCountAsOf,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->timestamp('first_seen_at'), $r->nullableTimestamp('member_count_as_of'));
    }
}
