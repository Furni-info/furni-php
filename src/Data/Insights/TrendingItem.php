<?php

declare(strict_types=1);

namespace Furni\Data\Insights;

use DateTimeImmutable;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/** An item whose sales velocity (sales per day over the last 3 closed days) is rising against its own baseline (the prior 28 days). */
final readonly class TrendingItem
{
    public function __construct(
        public Ref $furni,
        public Hotel $hotel,
        public float $velocity,
        public float $baselineVelocity,
        /** `velocity / baselineVelocity` (2 decimals). */
        public float $acceleration,
        public ?int $currentPrice,
        public DateTimeImmutable $computedAt,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            furni: Ref::fromReader($r->object('furni')),
            hotel: $r->enum('hotel', Hotel::class),
            velocity: $r->float('velocity'),
            baselineVelocity: $r->float('baseline_velocity'),
            acceleration: $r->float('acceleration'),
            currentPrice: $r->nullableInt('current_price'),
            computedAt: $r->timestamp('computed_at'),
        );
    }
}
