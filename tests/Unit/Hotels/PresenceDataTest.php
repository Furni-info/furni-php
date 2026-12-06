<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Hotels;

use Furni\Data\Hotels\PresencePoint;
use Furni\Data\Hotels\PresenceSnapshot;
use Furni\Hydration\Reader;
use Furni\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

/**
 * The models, hydrated from the schema 01 examples (tests/Fixtures).
 */
final class PresenceDataTest extends TestCase
{
    public function test_a_dense_series_marks_empty_and_open_buckets(): void
    {
        $points = [];
        foreach (Fixtures::data('hotels.nl.presence.history@bucket=3600') as $row) {
            self::assertIsArray($row);
            $points[] = PresencePoint::fromReader(Reader::of($row));
        }
        [$evening, $gap, $open] = $points;

        self::assertSame(['2026-09-16T18:00:00+00:00', 3600, 812, 861, 690, 842, 30], [$evening->bucketStart->format(DATE_ATOM), $evening->bucketSeconds, $evening->openFloor, $evening->allRooms, $evening->confirmed, $evening->estimated, $evening->samples]);
        self::assertFalse($evening->isOpen());
        self::assertTrue($gap->isEmpty(), 'served, with samples 0: a bucket is never omitted');
        self::assertSame([null, null, null, null], [$gap->openFloor, $gap->allRooms, $gap->confirmed, $gap->estimated]);
        self::assertTrue($open->isOpen(), 'the last bucket has not ended');
    }

    public function test_the_live_snapshot(): void
    {
        $snapshot = PresenceSnapshot::fromReader(Reader::of(Fixtures::data('hotels.nl.presence')));

        self::assertSame([612, 790, 1402], [$snapshot->online->confirmed, $snapshot->online->estimated, $snapshot->rooms->openFloor]);
        self::assertSame('presence-estimate', $snapshot->method->name);
    }
}
