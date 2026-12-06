<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use Furni\Hydration\Reader;

/**
 * The achievement an `ACH_` badge code stands for, parsed from the code: its base
 * (`ACH_Login`) and level (`ACH_Login100` → 100). `level` is null when the code carries no level
 * number: unknown, never 0.
 */
final readonly class BadgeAchievement
{
    public function __construct(
        public string $base,
        public ?int $level,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('base'), $r->nullableInt('level'));
    }
}
