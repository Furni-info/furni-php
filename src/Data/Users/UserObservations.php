<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Enums\ActivityClass;
use Furni\Hydration\Reader;

/**
 * When Furni.info saw a user (OBJECTS UserCard `observations`). Sightings, never Habbo's own
 * dates: `firstSeenAt` is the first sighting, not the account's creation (`memberSince` on the card).
 * The online-derived fields, `lastSeenOnlineAt` and `activityClass`, are null when online presence
 * could not be determined (a private profile, or a public status not confirmed for 24 hours):
 * unknown, never "inactive".
 */
final readonly class UserObservations
{
    public function __construct(
        public DateTimeImmutable $firstSeenAt,
        /** The latest observation of any kind, including collections that carry no card fields. */
        public ?DateTimeImmutable $lastSeenAt,
        public ?DateTimeImmutable $lastSeenOnlineAt,
        /** The latest accepted change to a card field (confirmed by two sightings). */
        public ?DateTimeImmutable $lastChangedAt,
        /** When `profileVisible` was last checked (at least every ~30 days). */
        public ?DateTimeImmutable $visibilityCheckedAt,
        /** Null when online presence could not be determined: unknown, never inactive. */
        public ?ActivityClass $activityClass,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            firstSeenAt: $r->timestamp('first_seen_at'),
            lastSeenAt: $r->nullableTimestamp('last_seen_at'),
            lastSeenOnlineAt: $r->nullableTimestamp('last_seen_online_at'),
            lastChangedAt: $r->nullableTimestamp('last_changed_at'),
            visibilityCheckedAt: $r->nullableTimestamp('visibility_checked_at'),
            activityClass: $r->nullableEnum('activity_class', ActivityClass::class),
        );
    }
}
