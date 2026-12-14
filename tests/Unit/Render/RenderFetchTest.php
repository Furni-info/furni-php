<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Render;

use Furni\Exceptions\CapturePendingException;
use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\SceneTooLargeException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Headers;
use Furni\Http\Response;
use Furni\Render\BadgeArtFormat;
use Furni\Render\Render;
use Furni\Render\RenderFormat;
use Furni\Render\Room\FloorItem;
use Furni\Render\Room\RoomSpec;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** `$client->render()->fetch()`: the bytes, the self-describing headers, revalidation and typed errors. */
final class RenderFetchTest extends TestCase
{
    private const PNG = "\x89PNG\r\n\x1a\nbytes";

    /** @param array<string, string> $headers */
    private static function image(array $headers = [], int $status = 200, string $type = 'image/png'): Response
    {
        return new Response($status, new Headers($headers + ['Content-Type' => $type, 'ETag' => '"abc"', 'Cache-Control' => 'public, max-age=86400, stale-while-revalidate=604800']), self::PNG);
    }

    public function test_it_returns_bytes_and_the_typed_headers_without_a_key(): void
    {
        $t = new MockTransport();
        $t->push(self::image([
            'X-Render-Classname' => 'rare_dragonlamp', 'X-Render-Format' => 'png', 'X-Render-Scale' => '2', 'X-Render-Direction' => '2',
            'X-Render-Directions' => '0,2,4,6', 'X-Render-States' => '0,1', 'X-Render-Semantic-States' => 'idle=0,active=1', 'X-Render-State-Resolved' => '1',
            'X-Render-Behavior' => 'toggle', 'X-Render-Animated' => 'false', 'X-Render-Has-Animation' => 'true', 'X-Render-Frames' => '12',
            'X-Render-Part' => 'ch', 'X-Available-Parts' => 'ha,ch,lg', 'X-Data-Hotel' => 'nl', 'X-Render-Warnings' => 'nope_a,nope_b',
        ]));
        $client = Furni::client(transport: $t);

        $image = $client->render()->fetch($client->render()->furni('rare_dragonlamp')->scale(2)->format(RenderFormat::Png)->state('active'));

        self::assertSame([self::PNG, 'image/png', '"abc"', false], [$image->bytes, $image->contentType, $image->etag, $image->notModified]);
        self::assertSame([2, 2, [0, 2, 4, 6], [0, 1], ['idle' => 0, 'active' => 1], 1, 'toggle'], [$image->scale(), $image->direction(), $image->directions(), $image->states(), $image->semanticStates(), $image->stateResolved(), $image->behavior()]);
        self::assertSame([false, true, 12, 'ch', ['ha', 'ch', 'lg'], 'nl', ['nope_a', 'nope_b'], 'png'], [$image->isAnimated(), $image->hasAnimation(), $image->frames(), $image->part(), $image->availableParts(), $image->hotel(), $image->warnings(), $image->format()]);
        self::assertSame('public, max-age=86400, stale-while-revalidate=604800', $image->cacheControl);
        self::assertNull($image->periodTicks());
        self::assertNull($image->isTruncated());

        $sent = $t->sent()[0];
        self::assertSame(['GET', 'https://api.furni.info/v1/render/furni/rare_dragonlamp@2x.png?state=active', 'render.fetch'], [$sent->method, $sent->url, $sent->operation]);
        self::assertFalse($sent->headers->has('Authorization'), 'renders are keyless');
        self::assertStringContainsString('application/problem+json', (string) $sent->headers->get('Accept'));
    }

    public function test_a_client_without_a_key_can_fetch_and_a_key_is_opt_in(): void
    {
        $t = new MockTransport();
        $t->push(self::image(), self::image());
        $keyed = Furni::client('test-key', transport: $t);
        $keyed->render()->fetch($keyed->render()->furni('throne'));
        $keyed->render()->fetch($keyed->render()->furni('throne'), useKey: true);
        self::assertFalse($t->sent()[0]->headers->has('Authorization'));
        self::assertTrue($t->sent()[1]->headers->has('Authorization'));
        self::assertSame(2, $t->sentCount(), 'bytes are not served from the SDK cache');
    }

    public function test_revalidation_answers_not_modified_with_no_bytes(): void
    {
        $t = new MockTransport();
        $t->push(new Response(304, new Headers(['ETag' => '"abc"'])));
        $client = Furni::client(transport: $t);
        $image = $client->render()->fetch($client->render()->furni('throne'), ifNoneMatch: '"abc"');
        self::assertSame(['', true, '"abc"'], [$image->bytes, $image->notModified, $image->etag]);
        self::assertSame('"abc"', $t->sent()[0]->headers->get('If-None-Match'));
    }

    public function test_a_badge_with_no_art_is_named_in_the_not_found_message(): void
    {
        $t = new MockTransport();
        $t->push(self::image(['X-Error' => 'not-found'], 404));
        $client = Furni::client(transport: $t);

        try {
            $client->render()->fetch($client->render()->badge('X2603'));
            self::fail('404');
        } catch (NotFoundException $e) {
            self::assertStringContainsString('Badge X2603 has no published art', $e->getMessage());
            self::assertSame('not-found', $e->slug());
        }
    }

    public function test_an_error_pixel_becomes_the_typed_exception_from_x_error(): void
    {
        $t = new MockTransport();
        $t->push(self::image(['X-Error' => 'unknown-furni'], 404), self::image(['X-Error' => 'scene-too-large'], 422), self::image(['X-Error' => 'capture-pending', 'Retry-After' => '12'], 423));
        $client = Furni::client(transport: $t);
        $b = $client->render();

        try {
            $b->fetch($b->furni('nope'));
            self::fail('404');
        } catch (NotFoundException $e) {
            self::assertSame('unknown-furni', $e->slug());
        }
        try {
            $b->fetch($b->storedRoom('X'));
            self::fail('422');
        } catch (SceneTooLargeException $e) {
            self::assertSame(422, $e->status());
        }
        try {
            $b->fetch($b->storedRoom('Y'));
            self::fail('423');
        } catch (CapturePendingException $e) {
            self::assertSame([423, 12], [$e->status(), $e->retryAfter()]);
        }
    }

    public function test_a_problem_document_keeps_its_detail_and_icon_parts(): void
    {
        $t = new MockTransport();
        $t->push(MockResponse::problem(400, 'multipart-icon', 'Choose one of ha, ch, lg.', [], ['X-Available-Parts' => 'ha,ch,lg', 'X-Error' => 'multipart-icon']));
        $client = Furni::client(transport: $t);
        try {
            $client->render()->fetch($client->render()->clothing('clothing_ltd23_firedemonoutfit')->icon());
            self::fail('400');
        } catch (\Furni\Exceptions\BadRequestException $e) {
            self::assertSame('multipart-icon', $e->slug());
            self::assertStringContainsString('Choose one of ha, ch, lg.', $e->getMessage());
            self::assertSame('ha,ch,lg', $e->response()->headers()->get('X-Available-Parts'));
        }
    }

    public function test_a_badge_art_url_and_fetch(): void
    {
        $render = Render::at();
        self::assertSame('https://api.furni.info/v1/badges/ACH_Login1/image', $render->badge('ACH_Login1')->url());
        self::assertSame('https://api.furni.info/v1/badges/b%2F0502/image?format=png', (string) $render->badge('b/0502')->format(BadgeArtFormat::Png), 'one option, the code encoded');
        self::assertSame('https://api.furni.info/v1/badges/X/image', $render->badge('X')->format(BadgeArtFormat::Gif)->format(null)->url());

        $t = new MockTransport();
        $t->push(self::image(['Cache-Control' => 'public, max-age=86400'], 200, 'image/gif'));
        $client = Furni::client(transport: $t);
        $art = $client->render()->fetch($client->render()->badge('ACH_Login1'));
        self::assertSame(['image/gif', false], [$art->contentType, $art->notModified]);
        self::assertFalse($t->sent()[0]->headers->has('Authorization'), 'keyless');
        self::assertSame('GET', $t->sent()[0]->method);
    }

    public function test_an_unknown_badge_and_an_unmirrored_art_are_typed(): void
    {
        $t = new MockTransport();
        $t->push(MockResponse::problem(404, 'not-found', 'No such badge art.'));
        $t->push(MockResponse::problem(503, 'unavailable', 'No art mirror.', [], ['Retry-After' => '86400']));
        $client = Furni::client(transport: $t, profile: \Furni\Profile::interactive()->with(unavailableRetries: 0));

        try {
            $client->render()->fetch($client->render()->badge('NOPE'));
            self::fail('404');
        } catch (NotFoundException) {
        }
        $this->expectException(\Furni\Exceptions\TemporarilyUnavailableException::class);
        $client->render()->fetch($client->render()->badge('ACH_Login1'));
    }

    public function test_an_empty_badge_code_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Render::at()->badge('');
    }

    public function test_fetch_path_forwards_only_image_routes_to_the_api_origin(): void
    {
        $t = new MockTransport();
        $t->push(self::image());
        $t->push(self::image());
        $client = Furni::client('test-key', transport: $t);

        $client->render()->fetchPath('/render/furni/rare_dragonlamp@2x.png?state=active&dir=2');
        $client->render()->fetchPath('/badges/ACH_Login1/image?format=gif', useKey: true);

        self::assertSame(['https://api.furni.info/v1/render/furni/rare_dragonlamp@2x.png?state=active&dir=2', 'https://api.furni.info/v1/badges/ACH_Login1/image?format=gif'], array_map(static fn($r): string => $r->url, $t->sent()));
        self::assertFalse($t->sent()[0]->headers->has('Authorization'), 'keyless unless asked');
    }

    /** @return iterable<string, array{string}> */
    public static function badPaths(): iterable
    {
        foreach ([
            'a host' => 'https://evil.example/render/furni/x.png', 'protocol-relative' => '//evil.example/render/furni/x.png',
            'no leading slash' => 'render/furni/x.png', 'dot-dot' => '/render/furni/../../meta/quota', 'encoded dot-dot' => '/render/furni/%2e%2e/x',
            'encoded slash' => '/render/furni/a%2Fb.png', 'encoded backslash' => '/render/furni/a%5Cb.png', 'empty segment' => '/render//x.png',
            'another route' => '/meta/quota', 'visual' => '/furni/throne/visual', 'a prefix' => '/v1/render/furni/x.png', 'unknown kind' => '/render/secret/x.png',
            'a fragment' => '/render/furni/x.png#frag', 'a newline in the query' => '/render/furni/x.png?a=b
c', 'an encoded newline' => '/render/furni/x.png?a=%0a', 'a space' => '/render/furni/x.png?a=b c',
            'empty query' => '/render/furni/x.png?', 'userinfo path' => '@evil.example/render/furni/x.png',
        ] as $name => $path) {
            yield $name => [$path];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badPaths')]
    public function test_fetch_path_refuses_anything_that_is_not_an_image_route(string $path): void
    {
        $t = new MockTransport();
        $client = Furni::client('test-key', transport: $t);
        try {
            $client->render()->fetchPath($path);
            self::fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $t->sent(), 'nothing was sent');
        }
    }

    public function test_a_posted_room_sends_its_spec_and_exposes_pixel_math(): void
    {
        $t = new MockTransport();
        $t->push(self::image(['X-Render-Tile-Origin' => '96,32', 'X-Render-Room-Size' => '5x5', 'X-Render-Scale' => '2']));
        $client = Furni::client(transport: $t);
        $spec = RoomSpec::plan(['xxxxx', 'x000x', 'xxxxx'])->withItem(new FloorItem('throne', 2, 2, dir: 2));

        $image = $client->render()->fetch($client->render()->postedRoom($spec)->scale(2));

        $sent = $t->sent()[0];
        self::assertSame(['POST', 'https://api.furni.info/v1/render/room@2x.webp', 'application/json', $spec->toJson()], [$sent->method, $sent->url, $sent->headers->get('Content-Type'), $sent->body]);
        self::assertSame([5, 5], $image->roomSize());
        self::assertSame([96, 32], $image->tileOrigin());
        // origin + ((x−y)·32, (x+y)·16 − z·32)·scale, here at scale 2
        self::assertSame([96, 96], $image->pixelOf(2, 2, 1));
        self::assertSame([224, 160], $image->pixelOf(3, 1));
        self::assertNull(Furni::client(transport: (new MockTransport())->push(self::image()))->render()->fetch(Render::at()->furni('t'))->pixelOf(1, 1), 'not a room render');
    }

    public function test_building_urls_needs_no_client_but_fetching_does(): void
    {
        $this->expectException(ConfigurationException::class);
        $r = Render::at();
        $r->fetch($r->furni('throne'));
    }

    public function test_a_success_that_is_not_an_image_is_unexpected(): void
    {
        $t = new MockTransport();
        $t->push(MockResponse::envelope([]));
        $client = Furni::client(transport: $t);
        $this->expectException(UnexpectedResponseException::class);
        $client->render()->fetch($client->render()->user('x', Hotel::NL));
    }
}
