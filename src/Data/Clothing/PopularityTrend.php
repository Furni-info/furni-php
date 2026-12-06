<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Hydration\Reader;

/** How the owner and wearer counts moved over the last `windowDays`. */
final readonly class PopularityTrend
{
    public function __construct(
        public int $windowDays,
        public int $ownerDelta,
        public int $wearerDelta,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('window_days'), $r->int('owner_delta'), $r->int('wearer_delta'));
    }
}
