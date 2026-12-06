<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Enums\PresenceTracking;
use Furni\Hydration\Reader;
use Furni\Meta\Timing;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * Whether a user is online now (`/users/{id}/presence`): the cheap poll target.
 *
 * `tracking` says how good the answer is: `Minute` for users in the presence set (re-confirmed every
 * few minutes; `stale` with `presence-stale` beyond 15), `Sweep` for everyone else (as of the last
 * sweep that saw them, hours apart). A logout can take up to 15 minutes to show.
 *
 * Presence is served only while the API has confirmed the profile public within the last 24 hours.
 * Otherwise `get()` throws `DataUnavailableException` (`NotCollected`, reason
 * `PublicStatusUnconfirmed`): the status is unknown, never offline. A private profile's presence
 * is `PrivateProfileException`.
 */
final readonly class UserPresence extends Result
{
    public function __construct(
        public string $habboId,
        /** Null: the API does not know; never read it as offline. */
        public ?bool $online,
        public ?DateTimeImmutable $lastSeenOnlineAt,
        /** The first poll that saw the current session; up to one poll cycle after the real login. */
        public ?DateTimeImmutable $sessionStartedAt,
        public Timing $timing,
        public PresenceTracking $tracking,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            habboId: $r->string('habbo_id'),
            online: $r->nullableBool('online'),
            lastSeenOnlineAt: $r->nullableTimestamp('last_seen_online_at'),
            sessionStartedAt: $r->nullableTimestamp('session_started_at'),
            timing: Timing::fromReader($r->object('timing')),
            tracking: $r->enum('tracking', PresenceTracking::class),
            context: $context,
        );
    }
}
