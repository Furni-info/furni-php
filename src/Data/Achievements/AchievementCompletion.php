<?php

declare(strict_types=1);

namespace Furni\Data\Achievements;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/**
 * How many users reached each level, **over the users whose achievements are collected**: an
 * activity-weighted subset (`meta()->population` says its size), never hotel totals.
 */
final readonly class AchievementCompletion
{
    /**
     * @param array<int, int> $perLevel users at each level, keyed by level
     */
    public function __construct(
        public int $usersWithProgress,
        public array $perLevel,
        public int $maxLevelUsers,
        public DateTimeImmutable $asOf,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $perLevel = [];
        foreach ($r->listOf('per_level', static fn(Reader $row): array => [$row->int('level'), $row->int('users')]) as [$level, $users]) {
            $perLevel[$level] = $users;
        }

        return new self($r->int('users_with_progress'), $perLevel, $r->int('max_level_users'), $r->timestamp('as_of'));
    }
}
