<?php

declare(strict_types=1);

namespace Furni\Data\Insights;

use Furni\Enums\MoverWindow;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/** An item's published sales and credit volume over a window, and its share of the hotel's credit volume (4 decimals). */
final readonly class VolumeLeader
{
    public function __construct(
        public Ref $furni,
        public Hotel $hotel,
        public MoverWindow $window,
        public int $soldCount,
        public int $creditVolume,
        public float $shareOfHotelVolume,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            furni: Ref::fromReader($r->object('furni')),
            hotel: $r->enum('hotel', Hotel::class),
            window: $r->enum('window', MoverWindow::class),
            soldCount: $r->int('sold_count'),
            creditVolume: $r->int('credit_volume'),
            shareOfHotelVolume: $r->float('share_of_hotel_volume'),
        );
    }
}
