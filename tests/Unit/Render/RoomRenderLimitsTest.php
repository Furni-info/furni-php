<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Render;

use Furni\Exceptions\InvalidSpecException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Exceptions\TooManyItemsException;
use Furni\Exceptions\TooManyWallItemsException;
use Furni\Furni;
use Furni\Http\Headers;
use Furni\Http\Response;
use Furni\Render\Room\RoomSpec;
use Furni\Testing\MockTransport;
use Furni\Testing\RenderFixtures;
use PHPUnit\Framework\TestCase;

/** Ad-hoc room renders answer the RoomSpec limits as error pixels; a second room miss from one address is a 429. */
final class RoomRenderLimitsTest extends TestCase
{
    /** @param array<string,string> $headers */
    private static function pixel(int $status, array $headers): Response
    {
        return new Response($status, new Headers($headers + ['Content-Type' => 'image/gif']), (string) base64_decode(RenderFixtures::GIF, true));
    }

    public function test_the_limit_slugs_on_an_ad_hoc_room_render_are_the_typed_exceptions(): void
    {
        $t = new MockTransport();
        $t->push(
            self::pixel(422, ['X-Error' => 'too-many-items']),
            self::pixel(422, ['X-Error' => 'too-many-wall-items']),
            self::pixel(422, ['X-Error' => 'invalid-spec']),
        );
        $client = Furni::client(transport: $t);
        $url = $client->render()->room(RoomSpec::plan('x0'));

        foreach ([TooManyItemsException::class, TooManyWallItemsException::class, InvalidSpecException::class] as $class) {
            try {
                $client->render()->fetch($url);
                self::fail($class);
            } catch (\Throwable $e) {
                self::assertInstanceOf($class, $e);
                self::assertSame(422, $e->status());
            }
        }
    }

    public function test_a_second_room_miss_is_a_rate_limit_with_a_retry_after(): void
    {
        $t = new MockTransport();
        $t->push(self::pixel(429, ['X-Error' => 'rate-limit-exceeded', 'Retry-After' => '5']));
        $client = Furni::client(transport: $t);

        try {
            $client->render()->fetch($client->render()->room(RoomSpec::plan('x0')));
            self::fail('429');
        } catch (RateLimitExceededException $e) {
            self::assertSame([429, 5], [$e->status(), $e->retryAfter()]);
        }
    }
}
