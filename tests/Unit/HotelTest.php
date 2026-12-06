<?php

declare(strict_types=1);

namespace Furni\Tests\Unit;

use Furni\Hotel;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HotelTest extends TestCase
{
    public function test_known_hotels_are_the_nine_in_api_order(): void
    {
        self::assertSame(
            ['nl', 'com', 'de', 'es', 'fr', 'fi', 'it', 'br', 'tr'],
            array_map(static fn(Hotel $h): string => $h->value, Hotel::known()),
        );
    }

    public function test_input_accepts_codes_and_cases(): void
    {
        self::assertSame(Hotel::NL, Hotel::fromInput('nl'));
        self::assertSame(Hotel::NL, Hotel::fromInput(' NL '));
        self::assertSame(Hotel::COM, Hotel::fromInput(Hotel::COM));
    }

    public function test_all_is_not_a_hotel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("'all' is not a hotel. Omit ->hotel() for canonical API semantics.");
        Hotel::fromInput('all');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidCodes(): iterable
    {
        yield 'unknown' => ['uk'];
        yield 'empty' => [''];
        yield 'aggregate' => ['*'];
    }

    #[DataProvider('invalidCodes')]
    public function test_invalid_codes_list_the_valid_ones(string $code): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("'nl', 'com', 'de', 'es', 'fr', 'fi', 'it', 'br', 'tr'");
        Hotel::fromInput($code);
    }

    public function test_unrecognized_is_never_valid_input(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Hotel::fromInput(Hotel::Unrecognized);
    }

    public function test_wire_values_from_a_newer_api_do_not_break_hydration(): void
    {
        self::assertSame(Hotel::DE, Hotel::fromWire('de'));
        self::assertSame(Hotel::Unrecognized, Hotel::fromWire('jp'));
        self::assertFalse(Hotel::fromWire('jp')->isRecognized());
        self::assertTrue(Hotel::DE->isRecognized());
    }
}
