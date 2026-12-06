<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/**
 * The `observations` group (observed, not published). `firstSeenAt` is when the catalogue entry
 * first entered Furni.info's catalogue, up to four hours after publication, not the item's
 * release. `latestRevisionAt` is null when no revision time is known.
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
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->timestamp('first_seen_at'), $r->int('revision_count'), $r->nullableTimestamp('latest_revision_at'));
    }
}
