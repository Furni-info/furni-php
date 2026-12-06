<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/** The `collected` group of a profile: when each deep dataset was last collected; null = never. */
final readonly class UserCollected
{
    public function __construct(
        public ?DateTimeImmutable $profileAt,
        public ?DateTimeImmutable $badgesAt,
        public ?DateTimeImmutable $roomsAt,
        public ?DateTimeImmutable $achievementsAt,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableTimestamp('profile_at'), $r->nullableTimestamp('badges_at'), $r->nullableTimestamp('rooms_at'), $r->nullableTimestamp('achievements_at'));
    }
}
