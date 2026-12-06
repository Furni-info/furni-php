<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query;

use Furni\Query\Figures\FigureItems;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The `items` serializer of `/figures/encode` (`classname[:colorId[-colorId]],…`). */
final class FigureItemsTest extends TestCase
{
    /** @return iterable<string, array{array<mixed>, string}> */
    public static function valid(): iterable
    {
        yield 'a plain classname' => [['shirt_basic'], 'shirt_basic'];
        yield 'one colour' => [['clothing_harajukuhair' => [45]], 'clothing_harajukuhair:45'];
        yield 'one colour as an int' => [['hat_pom' => 92], 'hat_pom:92'];
        yield 'several colours' => [['hat_pom' => [61, 1408, 1]], 'hat_pom:61-1408-1'];
        yield 'an empty colour list is no colours' => [['shirt_basic' => []], 'shirt_basic'];
        yield 'colour id zero' => [['hat' => [0]], 'hat:0'];
        yield 'mixed forms keep their order' => [['a', 'b' => [1], 'c', 'd' => 2], 'a,b:1,c,d:2'];
        yield 'the whole classname alphabet' => [['Rare_fan*6.v-2'], 'Rare_fan*6.v-2'];
        yield 'duplicates are kept' => [['a', 'a' => [1]], 'a,a:1'];
    }

    /** @param array<mixed> $items */
    #[DataProvider('valid')]
    public function test_serializes(array $items, string $expected): void
    {
        self::assertSame($expected, FigureItems::serialize($items));
    }

    /** @return iterable<string, array{array<mixed>, string}> */
    public static function invalid(): iterable
    {
        yield 'nothing' => [[], 'at least one item'];
        yield 'a comma' => [['a,b'], '"a,b" is not a classname'];
        yield 'a colon' => [['a:1'], '"a:1" is not a classname'];
        yield 'whitespace' => [[' a'], 'is not a classname'];
        yield 'an empty key' => [['' => [1]], '"" is not a classname'];
        yield 'a negative colour' => [['a' => [-1]], 'non-negative integers; -1 given'];
        yield 'a numeric-string colour' => [['a' => ['45']], 'non-negative integers; string given'];
        yield 'a float colour' => [['a' => [4.5]], 'non-negative integers; float given'];
        yield 'a colour map' => [['a' => ['x' => 1]], 'a colour id or a list of colour ids'];
        yield 'a colour string' => [['a' => '45'], 'a colour id or a list of colour ids'];
        yield 'a list entry that is not a classname' => [[[45]], 'Item #0 must be a classname'];
        yield 'a null entry' => [['a', null], 'Item #1 must be a classname'];
        yield 'over 1000 characters' => [[str_repeat('a', 1001)], '1001 characters'];
    }

    /** @param array<mixed> $items */
    #[DataProvider('invalid')]
    public function test_rejects(array $items, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        FigureItems::serialize($items);
    }

    public function test_the_limit_is_inclusive(): void
    {
        self::assertSame(1000, strlen(FigureItems::serialize([str_repeat('a', 1000)])));
    }
}
