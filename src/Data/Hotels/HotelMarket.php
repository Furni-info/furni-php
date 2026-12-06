<?php

declare(strict_types=1);

namespace Furni\Data\Hotels;

use DateTimeImmutable;
use Furni\Hotel;
use Furni\Hydration\Reader;

/** The `market` group of a hotel summary (schema 01 HotelMarket). Not embedded in the hotel list. */
final readonly class HotelMarket
{
    public function __construct(
        public ?int $trades24h,
        public ?int $creditVolume24h,
        public int $pricedItems,
        public ?int $openOffers,
        public DateTimeImmutable $asOf,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableInt('trades_24h'), $r->nullableInt('credit_volume_24h'), $r->int('priced_items'), $r->nullableInt('open_offers'), $r->timestamp('as_of'));
    }
}
