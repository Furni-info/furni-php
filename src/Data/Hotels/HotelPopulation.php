<?php

declare(strict_types=1);

namespace Furni\Data\Hotels;

use DateTimeImmutable;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Population;

/**
 * The `population` group of a hotel summary (schema 01 HotelPopulation): how many users the
 * collection tracks. The online counts are the separate `activity` group ({@see HotelActivity}).
 */
final readonly class HotelPopulation
{
    public function __construct(
        public int $trackedUsers,
        public int $publicProfiles,
        public ?int $newUsers24h,
        public DateTimeImmutable $asOf,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->int('tracked_users'), $r->int('public_profiles'), $r->nullableInt('new_users_24h'), $r->timestamp('as_of'));
    }
}
