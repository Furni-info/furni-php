<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Enums\RarityTier;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Meta\Timing;

/**
 * One badge a user holds (`/users/{id}/badges`), named in the hotel's language.
 *
 * `firstSeenAt` is Furni.info's first sighting, never the earn date (Habbo publishes none). The
 * badge was earned between `timing->earliest` (a collection at which it was absent) and
 * `timing->latest`; `earliest` is null when the badge was among the first collected, so for a user
 * first collected today every badge is "first seen today". A badge the user removed stays listed.
 */
final readonly class UserBadge
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public Ref $badge,
        public ?string $name,
        public ?string $description,
        /** For achievement badges: the achievement and level. */
        public ?BadgeAchievement $achievement,
        /** From the hotel's official owner count; null when that was never fetched. */
        public ?RarityTier $rarityTier,
        public DateTimeImmutable $firstSeenAt,
        public Timing $timing,
        /** Showcased on the profile. */
        public bool $selected,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $achievement = $r->nullableObject('achievement');

        return new self(
            badge: Ref::fromReader($r->object('badge')),
            name: $r->nullableString('name'),
            description: $r->nullableString('description'),
            achievement: $achievement === null ? null : BadgeAchievement::fromReader($achievement),
            rarityTier: $r->nullableEnum('rarity_tier', RarityTier::class),
            firstSeenAt: $r->timestamp('first_seen_at'),
            timing: Timing::fromReader($r->object('timing')),
            selected: $r->bool('selected'),
            raw: $r->data(),
        );
    }

    /** The badge code, e.g. `ACH_Login100`. */
    public function code(): string
    {
        return $this->badge->id;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
