<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use DateTimeImmutable;
use Furni\Enums\EarliestKnownPrecision;
use Furni\Hydration\Reader;

/**
 * The `observations` group on a row of the catalogue list (`/furni`): the same three fields as
 * {@see FurniObservations}, each null when Furni.info holds neither a first observation nor an archive
 * capture of the item (the three are null together). Neither time is a release date: `earliestKnownAt`
 * says the item **existed by** then, and it can move earlier, never later.
 *
 * @since 1.0.0-beta.4
 */
final readonly class FurniListObservations
{
    public function __construct(
        /** Wire `first_seen_at`: when the catalogue entry was first observed, up to four hours after publication. */
        public ?DateTimeImmutable $firstSeenAt,
        /** Wire `earliest_known_at`. */
        public ?DateTimeImmutable $earliestKnownAt,
        /** Wire `earliest_known_precision`. */
        public ?EarliestKnownPrecision $earliestKnownPrecision,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableTimestamp('first_seen_at'), $r->nullableTimestamp('earliest_known_at'), $r->nullableEnum('earliest_known_precision', EarliestKnownPrecision::class));
    }
}
