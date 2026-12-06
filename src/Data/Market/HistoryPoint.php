<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use DateTimeImmutable;
use Furni\Enums\HistorySource;
use Furni\Hydration\Reader;

/**
 * One bucket of an item's market history on one hotel (`/furni/{cn}/market/history`), ascending
 * by `bucket`. The series is sparse: an hour with no observation (or a day without published
 * sales) has no point, and a missing bucket is never a zero. An observed hour is always a point,
 * even with nothing listed: `openOffers` 0 and the prices null.
 *
 * - **Hourly** (`HourlyPoint`): the price range and the open-offer stock seen in the hour.
 *   `averagePrice`, `soldCount` and `creditVolume` are always null: Habbo publishes sales per closed
 *   day only, so no hourly sales figure exists. `openOffers` is the stock at the hour's last
 *   observation; `samples` is how many observations fed the bucket.
 * - **Daily** (not served yet: `daily-not-collected`): Habbo's published statistics for a closed
 *   day with sales; `openOffers` is the offers listed that day, and `minPrice`, `maxPrice` and
 *   `samples` are null. `source` is on every point: `furni.info`, or `habboapi.site` for a day
 *   relayed from the third-party archive, which also carries a `credit` to keep with the row.
 */
final readonly class HistoryPoint
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        /** The hour start (hourly) or the day at midnight UTC (daily) the point covers. */
        public DateTimeImmutable $bucket,
        /** Always null on an hourly point. */
        public ?int $averagePrice,
        /** Always null on an hourly point; at least 1 on a daily one. */
        public ?int $soldCount,
        /** Credits traded, as Habbo published it; always null on an hourly point. */
        public ?int $creditVolume,
        public ?int $openOffers,
        /** The lowest published current price in the hour; null on a daily point. */
        public ?int $minPrice,
        /** The highest published current price in the hour; null on a daily point. */
        public ?int $maxPrice,
        /** Observations that fed the hour; null on a daily point. */
        public ?int $samples,
        /** Who collected the point: always `FurniInfo` on an hourly one. */
        public HistorySource $source,
        /** The credit text to keep with an archived row (`Collected by QDave, habboapi.site`); null otherwise. Part of the data: keep it if you store or show the point. */
        public ?string $credit,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $bucket = $r->string('bucket');

        return new self(
            bucket: strlen($bucket) === 10 ? $r->date('bucket') : $r->timestamp('bucket'),
            averagePrice: $r->nullableInt('average_price'),
            soldCount: $r->nullableInt('sold_count'),
            creditVolume: $r->nullableInt('credit_volume'),
            openOffers: $r->nullableInt('open_offers'),
            minPrice: $r->nullableInt('min_price'),
            maxPrice: $r->nullableInt('max_price'),
            samples: $r->nullableInt('samples'),
            source: $r->nullableString('source') === null ? HistorySource::FurniInfo : $r->enum('source', HistorySource::class),   // absent only in a pre- body: our own point
            credit: $r->nullableString('credit'),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> the point exactly as received */
    public function raw(): array
    {
        return $this->raw;
    }
}
