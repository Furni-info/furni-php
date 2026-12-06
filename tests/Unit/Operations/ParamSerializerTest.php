<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Operations;

use DateTimeImmutable;
use DateTimeZone;
use Furni\Hotel;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ParamSerializerTest extends TestCase
{
    public function test_booleans_are_always_true_or_false(): void
    {
        // A cursor is bound to the textual form: rare=1 and rare=true are different queries.
        self::assertSame(
            ['rare' => 'true', 'wall' => 'false'],
            ParamSerializer::serialize(Operations::get('furni.index'), ['rare' => true, 'wall' => false]),
        );
    }

    public function test_unset_values_are_never_sent(): void
    {
        // An explicit default hashes differently from an absent parameter, so defaults are never sent.
        self::assertSame([], ParamSerializer::serialize(Operations::get('furni.index'), ['rare' => null, 'hotel' => null, 'limit' => null]));
    }

    public function test_timestamps_are_converted_to_utc_with_z_at_whole_seconds(): void
    {
        $amsterdam = new DateTimeImmutable('2026-09-17 12:00:00', new DateTimeZone('Europe/Amsterdam'));
        $micro = new DateTimeImmutable('2026-09-17T10:00:00.250000Z');

        $op = Operations::get('furni.index');
        self::assertSame(['changed_since' => '2026-09-17T10:00:00Z'], ParamSerializer::serialize($op, ['changed_since' => $amsterdam]));
        self::assertSame(['changed_since' => '2026-09-17T10:00:00Z'], ParamSerializer::serialize($op, ['changed_since' => $micro]), 'a fraction is dropped (floored): the API takes whole seconds only');
        self::assertSame(['changed_since' => '2026-09-17T10:00:00Z'], ParamSerializer::serialize($op, ['changed_since' => '2026-09-17T10:00:00Z']));
    }

    public function test_timestamp_strings_with_offsets_are_rejected_locally(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ParamSerializer::serialize(Operations::get('furni.index'), ['changed_since' => '2026-09-17T12:00:00+02:00']);
    }

    public function test_fractional_timestamp_strings_are_rejected_locally(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('whole seconds');
        ParamSerializer::serialize(Operations::get('furni.index'), ['changed_since' => '2026-09-17T10:00:00.250Z']);
    }

    public function test_dates_keep_their_calendar_day(): void
    {
        $late = new DateTimeImmutable('2026-09-17 23:30:00', new DateTimeZone('America/New_York'));
        $op = Operations::get('meta.changelog');

        self::assertSame(['since' => '2026-09-17'], ParamSerializer::serialize($op, ['since' => $late]));
        self::assertSame(['since' => '2026-09-01'], ParamSerializer::serialize($op, ['since' => '2026-09-01']));
    }

    public function test_hotels_accept_enum_or_code(): void
    {
        $op = Operations::get('furni.show');

        self::assertSame(['hotel' => 'nl'], ParamSerializer::serialize($op, ['hotel' => Hotel::NL]));
        self::assertSame(['hotel' => 'com'], ParamSerializer::serialize($op, ['hotel' => 'COM']));
    }

    public function test_documented_sorts_are_validated_locally(): void
    {
        $op = Operations::get('crackables.index');
        self::assertSame(['sort' => '-unique_drops'], ParamSerializer::serialize($op, ['sort' => '-unique_drops']));

        try {
            ParamSerializer::serialize($op, ['sort' => '-observed_drops']);
            self::fail('expected the removed sort to be rejected before any I/O');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('classname, -classname, unique_drops, -unique_drops', $e->getMessage());
        }
    }

    public function test_documented_enums_are_validated_locally(): void
    {
        $op = Operations::get('furni.index');
        self::assertSame(['type' => 'floor'], ParamSerializer::serialize($op, ['type' => 'floor']));

        $this->expectException(InvalidArgumentException::class);
        ParamSerializer::serialize($op, ['type' => 'chair']);
    }

    public function test_embeds_are_deduplicated_and_sorted_like_the_server(): void
    {
        self::assertSame(['include' => 'presence'], ParamSerializer::serialize(Operations::get('hotels.index'), ['include' => ['presence', 'presence']]));
        self::assertSame(['include' => 'activity,market,population,presence'], ParamSerializer::serialize(Operations::get('hotels.index'), ['include' => ['presence', 'market', 'activity', 'population', 'market']]));

        $this->expectException(InvalidArgumentException::class);
        ParamSerializer::serialize(Operations::get('hotels.index'), ['include' => ['lanes']]);
    }

    public function test_cursors_are_passed_through_untouched(): void
    {
        $cursor = 'eyJ2IjoxfQ_-weird';

        self::assertSame(['cursor' => $cursor], ParamSerializer::serialize(Operations::get('furni.index'), ['cursor' => $cursor]));
    }

    public function test_ranges_are_the_servers_decision(): void
    {
        // Only documented vocabularies are checked locally; the server owns ranges and lengths.
        self::assertSame(['limit' => '100000'], ParamSerializer::serialize(Operations::get('furni.index'), ['limit' => 100000]));
        self::assertSame(['q' => 't'], ParamSerializer::serialize(Operations::get('furni.search'), ['q' => 't']));
    }

    public function test_undocumented_parameters_fail_with_the_documented_list(): void
    {
        try {
            ParamSerializer::serialize(Operations::get('furni.names'), ['hotel' => 'nl']);
            self::fail('expected exception');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('has no parameter "hotel"', $e->getMessage());
            self::assertStringContainsString('none', $e->getMessage());
        }
    }

    public function test_required_parameters_must_be_present(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('requires the parameter "hotel"');
        ParamSerializer::serialize(Operations::get('furni.resolve'), ['id' => 18277]);
    }

    /** @return iterable<string, array{string, string, mixed}> */
    public static function wrongTypes(): iterable
    {
        yield 'bool as string' => ['furni.index', 'rare', 'true'];
        yield 'int as string' => ['furni.index', 'release_year', '2001'];
        yield 'limit as float' => ['furni.index', 'limit', 5.0];
        yield 'string as int' => ['furni.search', 'q', 5];
        yield 'timestamp as int' => ['furni.index', 'changed_since', 1700000000];
        yield 'hotel as int' => ['furni.show', 'hotel', 1];
    }

    #[DataProvider('wrongTypes')]
    public function test_wrong_types_fail_locally(string $operation, string $param, mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        ParamSerializer::serialize(Operations::get($operation), [$param => $value]);
    }
}
