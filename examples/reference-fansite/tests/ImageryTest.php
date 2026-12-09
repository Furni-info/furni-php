<?php

declare(strict_types=1);

namespace FurniClub\Tests;

use FurniClub\Config;
use FurniClub\FeaturedRoom;
use FurniClub\Imagery;
use PHPUnit\Framework\TestCase;

/** The picture URLs are the SDK's render URLs (v1 routes, webp stills), never an experimental host. */
final class ImageryTest extends TestCase
{
    public function test_pictures_are_sdk_render_urls(): void
    {
        $images = new Imagery('https://api.furni.info/v1');

        self::assertSame('https://api.furni.info/v1/render/furni/throne.webp', $images->furni('throne'));
        self::assertSame('https://api.furni.info/v1/render/furni/throne@2x.webp', $images->furni('throne', 2));
        self::assertStringStartsWith('https://api.furni.info/v1/render/furni/throne/room', (string) $images->showcase('throne'));
        $room = (string) $images->room(FeaturedRoom::PICNIC_SPEC);
        self::assertStringStartsWith('https://api.furni.info/v1/render/room', $room);
        self::assertStringNotContainsString('/v0', $room);
        self::assertNull($images->room('not-a-spec'), 'a spec the SDK cannot read is no picture');
        self::assertSame('https://api.furni.info', $images->origin());
    }

    public function test_off_is_no_pictures_and_the_retired_name_means_render(): void
    {
        self::assertNull((new Imagery(null))->furni('throne'));
        self::assertFalse((new Imagery(null))->enabled());

        self::assertNotNull(Config::fromArray(dirname(__DIR__), [])->imageBase, 'the default is on');
        self::assertNotNull(Config::fromArray(dirname(__DIR__), ['images' => 'furni-v0'])->imageBase);
        self::assertNull(Config::fromArray(dirname(__DIR__), ['images' => 'off'])->imageBase);
    }
}
