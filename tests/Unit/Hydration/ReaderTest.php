<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Hydration;

use Furni\Enums\AvailabilityState;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use PHPUnit\Framework\TestCase;

final class ReaderTest extends TestCase
{
    public function test_absent_and_null_are_equivalent_for_nullable_fields(): void
    {
        $r = Reader::of(['present_null' => null]);

        self::assertNull($r->nullableString('present_null'));
        self::assertNull($r->nullableString('absent'));
        self::assertNull($r->nullableInt('absent'));
        self::assertNull($r->nullableTimestamp('absent'));
        self::assertNull($r->nullableList('absent'));
        self::assertFalse($r->has('present_null'));
    }

    public function test_empty_list_and_null_stay_distinct(): void
    {
        $r = Reader::of(['empty' => [], 'unknown' => null]);

        self::assertSame([], $r->nullableList('empty'));
        self::assertNull($r->nullableList('unknown'));
    }

    public function test_required_fields_fail_with_their_full_path(): void
    {
        $r = Reader::of(['freshness' => []], 'meta');

        $this->expectException(HydrationException::class);
        $this->expectExceptionMessage('"meta.freshness.as_of"');
        $r->object('freshness')->string('as_of');
    }

    public function test_wrong_types_fail(): void
    {
        $this->expectException(HydrationException::class);
        $this->expectExceptionMessage('should be an integer, got string');
        Reader::of(['count' => '5'])->int('count');
    }

    public function test_numbers_read_as_floats(): void
    {
        $r = Reader::of(['a' => 1, 'b' => 0.93]);

        self::assertSame(1.0, $r->float('a'));
        self::assertSame(0.93, $r->nullableFloat('b'));
    }

    public function test_timestamps_are_parsed_to_utc(): void
    {
        $r = Reader::of(['z' => '2026-09-17T10:15:02Z', 'frac' => '2026-09-17T10:15:02.123456Z', 'offset' => '2026-09-17T12:15:02+02:00']);

        self::assertSame('2026-09-17T10:15:02+00:00', $r->timestamp('z')->format(DATE_ATOM));
        self::assertSame('123456', $r->timestamp('frac')->format('u'));
        self::assertSame('2026-09-17T10:15:02+00:00', $r->timestamp('offset')->format(DATE_ATOM));
        self::assertSame('UTC', $r->timestamp('offset')->getTimezone()->getName());
    }

    public function test_malformed_timestamps_fail(): void
    {
        $this->expectException(HydrationException::class);
        Reader::of(['t' => '17-09-2026'])->timestamp('t');
    }

    public function test_dates(): void
    {
        $r = Reader::of(['since' => '2026-05-01', 'bad' => '2026-02-30']);

        self::assertSame('2026-05-01T00:00:00+00:00', $r->nullableDate('since')?->format(DATE_ATOM));
        $this->expectException(HydrationException::class);
        $r->nullableDate('bad');
    }

    public function test_enums_fall_back_to_unrecognized(): void
    {
        $r = Reader::of(['known' => 'known_empty', 'future' => 'recalculating']);

        self::assertSame(AvailabilityState::KnownEmpty, $r->enum('known', AvailabilityState::class));
        self::assertSame(AvailabilityState::Unrecognized, $r->enum('future', AvailabilityState::class));
    }

    public function test_objects_and_lists(): void
    {
        $r = Reader::of(['obj' => ['a' => 1], 'empty_obj' => [], 'list' => [['x' => 1], ['x' => 2]]]);

        self::assertSame(1, $r->object('obj')->int('a'));
        self::assertSame([], $r->object('empty_obj')->data());
        self::assertSame([1, 2], $r->listOf('list', static fn(Reader $i): int => $i->int('x')));

        $this->expectException(HydrationException::class);
        $r->object('list');
    }

    public function test_maps(): void
    {
        $r = Reader::of(['groups' => ['a' => 'x', 'b' => 'y']]);

        self::assertSame(['a' => 'X', 'b' => 'Y'], $r->mapOf('groups', static fn(mixed $v): string => strtoupper(is_string($v) ? $v : '')));
        self::assertSame([], $r->mapOf('absent', static fn(mixed $v): mixed => $v));
    }

    public function test_bool_defaults(): void
    {
        self::assertTrue(Reader::of([])->boolOr('complete', true));
        self::assertFalse(Reader::of(['complete' => false])->boolOr('complete', true));
    }

    public function test_an_integer_list_refuses_anything_else(): void
    {
        self::assertSame([45, 61], Reader::of(['ids' => [45, 61]])->intList('ids'));

        $this->expectException(HydrationException::class);
        $this->expectExceptionMessage('ids[]');
        Reader::of(['ids' => [45, '61']])->intList('ids');
    }

}
