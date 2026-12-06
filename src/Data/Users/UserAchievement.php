<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * A user's progress on one achievement (`/users/{id}/achievements`), as of `observedAt`. Scores
 * only ever undercount, and only achievements with progress are listed.
 */
final readonly class UserAchievement
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        /** `kind: achievement`; its id is hotel-scoped. */
        public Ref $achievement,
        /** Null when the catalogue does not hold the achievement: never a placeholder. */
        public ?string $name,
        public ?string $category,
        public int $level,
        public int $score,
        public ?int $maxLevel,
        /** The score the next level needs; null at the top. */
        public ?int $nextLevelScore,
        public DateTimeImmutable $observedAt,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            achievement: Ref::fromReader($r->object('achievement')),
            name: $r->nullableString('name'),
            category: $r->nullableString('category'),
            level: $r->int('level'),
            score: $r->int('score'),
            maxLevel: $r->nullableInt('max_level'),
            nextLevelScore: $r->nullableInt('next_level_score'),
            observedAt: $r->timestamp('observed_at'),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
