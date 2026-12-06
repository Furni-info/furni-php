<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Testing;

use Furni\Exceptions\CapturePendingException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Furni;
use Furni\Render\RenderFormat;
use Furni\Render\Room\RoomSpec;
use Furni\Testing\MockTransport;
use Furni\Testing\RenderFixtures;
use PHPUnit\Framework\TestCase;

/** `RenderFixtures`: valid tiny images with the self-describing headers, and the error cases, through `fetch()`. */
final class RenderFixturesTest extends TestCase
{
    private static function client(): \Furni\Client
    {
        return Furni::client(transport: new MockTransport(RenderFixtures::answer(...)));
    }

    public function test_the_bytes_are_valid_images(): void
    {
        foreach (['png' => IMAGETYPE_PNG, 'webp' => IMAGETYPE_WEBP, 'gif' => IMAGETYPE_GIF] as $format => $type) {
            $info = getimagesizefromstring(RenderFixtures::bytes($format));
            self::assertIsArray($info, $format);
            self::assertSame([1, 1, $type], [$info[0], $info[1], $info[2]], $format);
        }
        $apng = RenderFixtures::bytes('apng');
        self::assertStringStartsWith("\x89PNG\r\n\x1a\n", $apng);
        self::assertStringContainsString('acTL', $apng, 'an APNG: animation control before the data');
        self::assertStringContainsString('fdAT', $apng, 'and a second frame');
    }

    public function test_a_furni_carries_states_and_animation_headers(): void
    {
        $client = self::client();

        $still = $client->render()->fetch($client->render()->furni('rare_dragonlamp')->format(RenderFormat::Png));
        self::assertSame(['image/png', [0, 1], ['idle' => 0, 'active' => 1], [0, 2, 4, 6], false, 1], [$still->contentType, $still->states(), $still->semanticStates(), $still->directions(), $still->isAnimated(), $still->frames()]);

        $moving = $client->render()->fetch($client->render()->furni('rare_dragonlamp')->format(RenderFormat::Apng)->scale(2));
        self::assertSame(['image/apng', true, 2, 2, 8], [$moving->contentType, $moving->isAnimated(), $moving->frames(), $moving->scale(), $moving->periodTicks()]);
    }

    public function test_a_room_carries_a_tile_origin_for_pixel_math(): void
    {
        $client = self::client();
        $room = $client->render()->fetch($client->render()->postedRoom(RoomSpec::plan('xxxx/xxxx/xxxx')));

        self::assertSame([[96, 24], [4, 3]], [$room->tileOrigin(), $room->roomSize()]);
        self::assertSame([96 + 32, 24 + 16], $room->pixelOf(1, 0));
    }

    public function test_the_error_cases_are_typed(): void
    {
        $client = self::client();
        foreach ([
            [fn() => $client->render()->furni('nosuchfurni'), NotFoundException::class],
            [fn() => $client->render()->furni('ratelimited'), RateLimitExceededException::class],
            [fn() => $client->render()->storedRoom('RENDERPENDING00000000000000'), CapturePendingException::class],
        ] as [$url, $expected]) {
            try {
                $client->render()->fetch($url());
                self::fail($expected);
            } catch (\Throwable $e) {
                self::assertInstanceOf($expected, $e);
            }
        }
    }

    public function test_the_error_pixel_and_a_304(): void
    {
        $pixel = RenderFixtures::unknownFurni();
        self::assertSame(['unknown-furni', 404], [$pixel->headers->get('X-Error'), $pixel->status]);

        $client = self::client();
        $url = $client->render()->furni('rare_dragonlamp');
        $first = $client->render()->fetch($url);
        $again = $client->render()->fetch($url, ifNoneMatch: (string) $first->etag);
        self::assertSame([true, ''], [$again->notModified, $again->bytes]);
        self::assertSame(RenderFixtures::ETAG, $again->etag);
    }

    public function test_a_badge_is_png_unless_gif_is_asked(): void
    {
        $client = self::client();
        self::assertSame('image/png', $client->render()->fetch($client->render()->badge('ACH_Login1'))->contentType);
        self::assertSame('image/gif', $client->render()->fetch($client->render()->badge('ACH_Login1')->format(\Furni\Render\BadgeArtFormat::Gif))->contentType);
    }
}
