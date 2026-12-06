<?php

declare(strict_types=1);

namespace Furni\Data\Bundles;

use DateTimeImmutable;
use Furni\Data\Furni\BundlePrice;
use Furni\Hydration\Reader;

/**
 * A room bundle as the list returns it (schema 08 BundleSummary).
 *
 * - `furniCount` is the number of **distinct** items (not a sum of quantities); the SDK relays it.
 * - `price` and `inShop` are NL observations (the bundle catalogue is observed on NL), whatever
 *   the hotel context; only names are localized.
 * - `firstReleaseSeenAt` / `latestReleaseSeenAt` are observed or archive-captured **bounds** on
 *   the releases, never published dates; null when unknown.
 */
final readonly class BundleSummary
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        /** The canonical id. */
        public string $code,
        public string $name,
        /** Wire `furni_count`: distinct items. */
        public int $furniCount,
        /** At the last observation; null when not priced. */
        public ?BundlePrice $price,
        /** Wire `exclusive_count`: items obtainable only through bundles. */
        public int $exclusiveCount,
        /** Wire `first_release_seen_at`. */
        public ?DateTimeImmutable $firstReleaseSeenAt,
        /** Wire `latest_release_seen_at`. */
        public ?DateTimeImmutable $latestReleaseSeenAt,
        /** Wire `in_shop`: present in the last observed (NL) catalogue. */
        public bool $inShop,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            code: $r->string('code'),
            name: $r->string('name'),
            furniCount: $r->int('furni_count'),
            price: $r->has('price') ? BundlePrice::fromReader($r->object('price')) : null,
            exclusiveCount: $r->int('exclusive_count'),
            firstReleaseSeenAt: $r->nullableTimestamp('first_release_seen_at'),
            latestReleaseSeenAt: $r->nullableTimestamp('latest_release_seen_at'),
            inShop: $r->bool('in_shop'),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
