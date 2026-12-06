<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use DateTimeImmutable;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * One bundle containing the item.
 *
 * - `quantity` is how many copies of this item the bundle holds.
 * - `furniCount` is the number of **distinct** items in the bundle, as the API defines it; the
 *   SDK relays it and never recomputes it.
 * - `firstReleaseSeenAt` is an observed or archive-captured bound on the first release, never a
 *   published date; null when unknown.
 */
final readonly class BundleMembership
{
    public function __construct(
        /** `kind: bundle`; open it with the bundles family. */
        public Ref $bundle,
        public string $name,
        public int $quantity,
        /** Wire `furni_count`. */
        public int $furniCount,
        public ?BundlePrice $price,
        /** Wire `exclusive_count`: bundle-exclusive items in it. */
        public int $exclusiveCount,
        /** Wire `first_release_seen_at`. */
        public ?DateTimeImmutable $firstReleaseSeenAt,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            Ref::fromReader($r->object('bundle')),
            $r->string('name'),
            $r->int('quantity'),
            $r->int('furni_count'),
            $r->has('price') ? BundlePrice::fromReader($r->object('price')) : null,
            $r->int('exclusive_count'),
            $r->nullableTimestamp('first_release_seen_at'),
        );
    }
}
