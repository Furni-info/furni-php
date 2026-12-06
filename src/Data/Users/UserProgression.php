<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/**
 * The `progression` group of a profile: Habbo's level fields, from the last profile collection.
 * Each value is null when Habbo published none (a known null), never 0.
 */
final readonly class UserProgression
{
    public function __construct(
        public ?int $level,
        public ?int $levelPercent,
        public ?int $experience,
        public ?int $starGems,
        public ?DateTimeImmutable $lastAccessAt,
        public DateTimeImmutable $asOf,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableInt('level'), $r->nullableInt('level_percent'), $r->nullableInt('experience'), $r->nullableInt('star_gems'), $r->nullableTimestamp('last_access_at'), $r->timestamp('as_of'));
    }
}
