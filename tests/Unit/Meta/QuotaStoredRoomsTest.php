<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Meta;

use Furni\Data\Meta\QuotaLimits;
use Furni\Hydration\Reader;
use PHPUnit\Framework\TestCase;

/** `limits.stored_rooms` is optional: null when the key has no such limit. */
final class QuotaStoredRoomsTest extends TestCase
{
    private const BASE = ['burst_capacity' => 10, 'burst_refill_per_s' => 2.5, 'daily_requests' => 1000, 'streams' => 0, 'upstream_daily' => 50];

    public function test_stored_rooms_is_read_when_present_and_null_when_absent(): void
    {
        self::assertSame(25, QuotaLimits::fromReader(Reader::of(self::BASE + ['stored_rooms' => 25]))->storedRooms);
        self::assertNull(QuotaLimits::fromReader(Reader::of(self::BASE))->storedRooms);
    }
}
