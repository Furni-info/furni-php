<?php

declare(strict_types=1);

namespace Furni\Data\Achievements;

use DateTimeImmutable;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * One achievement of a hotel's catalogue (`/achievements`). Ids are hotel-scoped: the same
 * achievement can have different ids on different hotels.
 */
final readonly class AchievementSummary
{
    /**
     * @param list<AchievementLevel>  $levels
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public int $achievementId,
        public Hotel $hotel,
        public string $name,
        public string $category,
        /** Habbo's published state, verbatim (a free string, e.g. `enabled`). */
        public string $state,
        public ?DateTimeImmutable $createdAt,
        public array $levels,
        /** The level badges' common base, e.g. `ACH_RoomEntry`. */
        public ?string $badgeBase,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            achievementId: $r->int('achievement_id'),
            hotel: $r->enum('hotel', Hotel::class),
            name: $r->string('name'),
            category: $r->string('category'),
            state: $r->string('state'),
            createdAt: $r->nullableTimestamp('created_at'),
            levels: $r->listOf('levels', AchievementLevel::fromReader(...)),
            badgeBase: $r->nullableString('badge_base'),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
