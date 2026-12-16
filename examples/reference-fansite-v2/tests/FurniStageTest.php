<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Data\Furni\VisualMeta;
use Furni\Hydration\Reader;
use PHPUnit\Framework\TestCase;

/** lib/render.php's furni_stage(): which addresses a detail page offers, from an item's own render metadata. */
final class FurniStageTest extends TestCase
{
    /** @param array<string, mixed> $over */
    private static function meta(array $over = []): VisualMeta
    {
        return VisualMeta::fromReader(Reader::of($over + [
            'classname' => 'example_item', 'revision' => 1, 'behaviour' => 'toggle', 'directions' => [0, 2, 4], 'has_animation' => true,
            'states' => [['id' => 0, 'animated' => false, 'frames' => 1, 'loop_ticks' => 1, 'delays_ms' => [80]], ['id' => 1, 'animated' => true, 'frames' => 4, 'loop_ticks' => 8, 'delays_ms' => [80, 80, 80, 80]]],
            'semantic_states' => ['idle' => 0, 'active' => 1], 'transitions' => [], 'color_variants' => [], 'sizes' => [64], 'icon' => true, 'tick_ms' => 40,
        ], 'data'));
    }

    public function test_every_declared_direction_and_state_is_offered_and_only_animated_states_get_an_apng(): void
    {
        $stage = furni_stage('example_item', self::meta());
        self::assertNotNull($stage);
        self::assertSame([0, 2, 4], $stage['directions']);
        self::assertSame(['Idle', 'Active'], array_column($stage['states'], 'label'));
        self::assertCount(6, $stage['urls']);
        self::assertNull($stage['urls']['2:0']['animated']);
        self::assertStringContainsString('example_item@2x.apng?dir=2&state=1', (string) $stage['urls']['2:1']['animated']);
        self::assertStringContainsString('example_item@2x.webp?dir=2&state=1', $stage['urls']['2:1']['still']);
        self::assertTrue($stage['animates']);
    }

    public function test_a_single_state_item_sends_no_state_and_undeclared_directions_are_not_invented(): void
    {
        $stage = furni_stage('example_item', self::meta(['directions' => null, 'behaviour' => 'ambient', 'states' => [['id' => 0, 'animated' => true, 'frames' => 4, 'loop_ticks' => 8, 'delays_ms' => [80]]]]));
        self::assertNotNull($stage);
        self::assertSame([], $stage['directions']);
        self::assertSame(['x:0'], array_keys($stage['urls']));
        self::assertStringNotContainsString('state=', (string) $stage['urls']['x:0']['animated']);
        self::assertStringNotContainsString('dir=', $stage['urls']['x:0']['still']);
    }

    public function test_no_metadata_or_no_states_is_no_stage(): void
    {
        self::assertNull(furni_stage('example_item', null));
        self::assertNull(furni_stage('example_item', self::meta(['states' => []])));
    }
}
