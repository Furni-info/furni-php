<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Render;

use Furni\Render\Room\AreaHide;
use Furni\Render\Room\FloorItem;
use Furni\Render\Room\RoomSpec;
use Furni\Render\Room\WallItem;
use PHPUnit\Framework\TestCase;

final class RoomSpecTest extends TestCase
{
    public function test_rows_are_joined_by_carriage_returns_and_only_set_fields_are_sent(): void
    {
        $spec = RoomSpec::plan(['xxxxx', 'x000x', 'xxxxx'])->withItem(new FloorItem('throne', 2, 1, dir: 2));
        self::assertSame(
            ['version' => 1, 'plan' => "xxxxx\rx000x\rxxxxx", 'items' => [['classname' => 'throne', 'x' => 2, 'y' => 1, 'dir' => 2]]],
            $spec->toArray(),
        );
        self::assertStringContainsString('"plan":"xxxxx\\rx000x\\rxxxxx"', $spec->toJson());
    }

    public function test_the_builder_is_immutable_and_wall_height_null_is_explicit(): void
    {
        $base = RoomSpec::plan('xx');
        $full = $base->withDoor(1, 2)->withWallHeight(null)->withScale32()->withWalls(true, 1.5)->withFloorThickness(2)->withDecor('111', '201', '0.0')
            ->withWallItem(new WallItem('diamond_painting19', ':w=4,18 l=28,254 l'))->withAreaHide(new AreaHide(0, 0, 2, 2));
        self::assertSame(['version' => 1, 'plan' => 'xx'], $base->toArray());
        $a = $full->toArray();
        self::assertArrayHasKey('wallHeight', $a);
        self::assertNull($a['wallHeight']);
        self::assertSame(['x' => 1, 'y' => 2], $a['door']);
        self::assertSame(['hidden' => true, 'thickness' => 1.5], $a['walls']);
        self::assertSame(['floor' => '111', 'wallpaper' => '201', 'landscape' => '0.0'], $a['decor']);
        self::assertSame([['classname' => 'diamond_painting19', 'placement' => ':w=4,18 l=28,254 l']], $a['wallItems']);
        self::assertSame([['on' => true, 'rootX' => 0, 'rootY' => 0, 'width' => 2, 'length' => 2, 'invert' => false]], $a['areaHides']);
    }

    public function test_a_document_round_trips_with_fields_this_version_does_not_know(): void
    {
        $doc = [
            'version' => 1, 'plan' => "xxx\rx0x", 'door' => ['x' => 1, 'y' => 1], 'wallHeight' => 3.6, 'scale32' => false,
            'items' => [['classname' => 'a', 'x' => 1, 'y' => 1, 'z' => 0.5, 'dir' => 4, 'state' => '1', 'ghost' => true, 'hidden' => false, 'animate' => false]],
            'wallItems' => [['classname' => 'b', 'placement' => ':w=1,1 l=1,1 l', 'state' => '2', 'stuffData' => ['k' => 'v']]],
            'avatars' => [['future' => true]],
        ];
        self::assertSame($doc, RoomSpec::fromArray($doc)->toArray());
    }
}
