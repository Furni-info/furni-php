<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query;

use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Render\Render;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** `$client->roomDecor()` and `Render::roomTexture()`: the room decor catalogue and its textures. */
final class RoomDecorQueryTest extends TestCase
{
    private MockTransport $transport;

    private function client(): \Furni\Client
    {
        $this->transport = MockTransport::fixtures(__DIR__.'/../../Fixtures');

        return Furni::client('test-key', transport: $this->transport);
    }

    public function test_the_catalogue_is_one_keyless_request(): void
    {
        $decor = $this->client()->roomDecor()->get();

        self::assertSame(1, $this->transport->sentCount());
        self::assertSame('render.room.decor', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/render/room/decor', (string) $this->transport->lastRequest()->url);
        self::assertSame(['Basic', 'Groovy'], array_map(static fn($c): string => $c->label, $decor->floor));
        $basic = $decor->floor[0]->variants[0];
        self::assertSame(['floor_texture_64_0_floor_basic', 64, 64, '101', '#996600'], [$basic->tex, $basic->texWidth, $basic->texHeight, $basic->colors[0]->id, $basic->colors[0]->hex]);
        self::assertNull($basic->colors[2]->hex, 'a colour the content states no hex for');
        self::assertCount(2, $decor->floor[1]->variants, 'numbered variants of one family stay separate');
        self::assertSame('Lively', $decor->wall[0]->label);
    }

    public function test_the_landscapes_are_skies_scenes_and_sprites(): void
    {
        $landscape = $this->client()->roomDecor()->get()->landscape;

        self::assertSame(['1', 'Sky 1', 'landscape_64_background_1', '#B85D58'], [$landscape->skies[0]->id, $landscape->skies[0]->label, $landscape->skies[0]->tex, $landscape->skies[0]->hex]);
        $scene = $landscape->scenes[0];
        self::assertSame(['1', ['landscape_64_1_foreground_1', 'landscape_64_1_foreground_2'], 64, true, '3'], [$scene->id, $scene->layers, $scene->texWidth, $scene->hasItems, $scene->defaultSky]);
        self::assertSame(['landscape_64_anim_item_1', 'landscape_64_anim_item_2'], $landscape->sprites);
    }

    public function test_a_texture_url_is_a_plain_png_route_and_a_bad_name_fails_locally(): void
    {
        $render = Render::at('https://api.example/v1');
        self::assertSame('https://api.example/v1/render/room/textures/floor_texture_64_0_floor_basic.png', $render->roomTexture('floor_texture_64_0_floor_basic')->url());

        foreach (['', 'Floor', '../x', 'a.png', 'a b', str_repeat('a', 97)] as $bad) {
            try {
                $render->roomTexture($bad);
                self::fail("accepted '{$bad}'");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_texture_is_fetched_as_bytes_and_an_unlisted_name_is_not_found(): void
    {
        $png = "\x89PNG\r\n\x1a\n";
        $client = Furni::client('test-key', transport: new MockTransport(static fn($r) => str_ends_with((string) $r->url, '/listed.png')
            ? new \Furni\Http\Response(200, new \Furni\Http\Headers(['Content-Type' => 'image/png', 'ETag' => '"t1"']), $png, $r)
            : MockResponse::problem(404, 'not-found', 'No such texture.')));

        $image = $client->render()->fetch($client->render()->roomTexture('listed'));
        self::assertSame([$png, 'image/png'], [$image->bytes, $image->contentType]);

        $this->expectException(NotFoundException::class);
        $client->render()->fetch($client->render()->roomTexture('unlisted'));
    }
}
