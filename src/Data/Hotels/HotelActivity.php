<?php

declare(strict_types=1);

namespace Furni\Data\Hotels;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/**
 * The `activity` group of a hotel summary (schema 01 HotelActivity): tracked users seen online in
 * the last 24 hours and 7 days, counted by the presence collection on its own clock. A count is
 * null while the poller does not publish it; null is never zero.
 */
final readonly class HotelActivity
{
    public function __construct(
        public ?int $active24h,
        public ?int $active7d,
        public DateTimeImmutable $asOf,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableInt('active_24h'), $r->nullableInt('active_7d'), $r->timestamp('as_of'));
    }
}
