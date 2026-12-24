<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Enums\Gender as WireGender;
use Furni\Render\Gender as RenderGender;
use Furni\Tests\Support\MethodReference;
use PHPUnit\Framework\TestCase;
use ReflectionEnum;

/** The generated enum list must not depend on the order the files were found in (a CI runner's filesystem order differs). */
final class EnumSectionOrderTest extends TestCase
{
    /** @return list<ReflectionEnum<\UnitEnum>> */
    private static function enums(): array
    {
        return [new ReflectionEnum(WireGender::class), new ReflectionEnum(RenderGender::class), new ReflectionEnum(\Furni\Hotel::class)];
    }

    public function test_the_section_is_the_same_whatever_the_discovery_order(): void
    {
        $expected = MethodReference::enumSection(self::enums());

        foreach ([[2, 1, 0], [1, 0, 2], [0, 2, 1], [1, 2, 0]] as $order) {
            $enums = self::enums();
            $shuffled = array_map(static fn(int $i): ReflectionEnum => $enums[$i], $order);
            self::assertSame($expected, MethodReference::enumSection($shuffled), implode(',', $order));
        }
    }

    public function test_two_enums_with_one_short_name_are_both_listed_with_their_namespace(): void
    {
        $section = MethodReference::enumSection(self::enums());

        self::assertStringContainsString("- `Gender` (`Furni\\Enums`): `Male = 'M'`, `Female = 'F'`, `Unisex = 'U'`\n", $section);
        self::assertStringContainsString("- `Gender` (`Furni\\Render`): `Male = 'M'`, `Female = 'F'`\n", $section);
        self::assertStringNotContainsString('- `Hotel` (', $section, 'a unique short name stays bare');
    }
}
