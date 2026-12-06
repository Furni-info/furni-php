<?php

declare(strict_types=1);

namespace Furni\Data\Achievements;

use Furni\Hydration\Reader;

/** One rung of an achievement's ladder: the score a level needs. */
final readonly class AchievementLevel
{
    public function __construct(
        public int $level,
        public int $requiredScore,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('level'), $r->int('required_score'));
    }
}
