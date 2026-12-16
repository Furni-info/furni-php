<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use DateTimeImmutable;
use Furni\Enums\EarliestKnownPrecision;
use Furni\Hydration\Reader;

/**
 * The `observations` group (observed, not published). `firstSeenAt` is when the catalogue entry
 * first entered Furni.info's catalogue, up to four hours after publication, not the item's
 * release. `latestRevisionAt` is null when no revision time is known. `earliestKnownAt` is the earliest
 * moment Furni.info knows the item existed (an archive may have seen it before Furni.info did; see
 * `earliestKnownPrecision`): never a release date, and it can move earlier, never later.
 */
final readonly class FurniObservations
{
    public function __construct(
        /** Wire `first_seen_at`. */
        public DateTimeImmutable $firstSeenAt,
        /** Wire `revision_count`. */
        public int $revisionCount,
        /** Wire `latest_revision_at`. */
        public ?DateTimeImmutable $latestRevisionAt,
        /** Wire `earliest_known_at`; null when unknown. @since 1.0.0-beta.4 */
        public ?DateTimeImmutable $earliestKnownAt = null,
        /** Wire `earliest_known_precision`; null with `earliestKnownAt`. @since 1.0.0-beta.4 */
        public ?EarliestKnownPrecision $earliestKnownPrecision = null,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            $r->timestamp('first_seen_at'),
            $r->int('revision_count'),
            $r->nullableTimestamp('latest_revision_at'),
            $r->nullableTimestamp('earliest_known_at'),
            $r->nullableEnum('earliest_known_precision', EarliestKnownPrecision::class),
        );
    }
}
