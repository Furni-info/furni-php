<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Render;

use Furni\Enums\HandMode;
use Furni\Exceptions\BadRequestException;
use Furni\Exceptions\ExceptionMapper;
use Furni\Exceptions\NoHandItemArtException;
use Furni\Exceptions\NoSuchHandItemException;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Http\Headers;
use Furni\Http\Response;
use Furni\Render\Render;
use Furni\Render\RenderFormat;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Testing\RenderFixtures;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * `GET /v1/render/hand-item/{id}[@Nx].{png|webp}`: the URL, what the answer says about the art, and
 * the two 404s that carry the directions and modes that do exist (the examples are the contract's own).
 */
final class HandItemRenderTest extends TestCase
{
    private const PNG = "\x89PNG\r\n\x1a\nbytes";

    /** @param array<string, string> $headers */
    private static function image(array $headers = [], int $status = 200): Response
    {
        return new Response($status, new Headers($headers + ['Content-Type' => 'image/png', 'ETag' => 'W/"c-abc"']), self::PNG);
    }

    public function test_the_url_is_canonical_keyless_and_browser_safe(): void
    {
        $r = Render::at();

        self::assertSame('https://api.furni.info/v1/render/hand-item/1.webp', $r->handItem(1)->url());
        self::assertSame('https://api.furni.info/v1/render/hand-item/1.png', $r->handItem(1)->format(RenderFormat::Png)->url());
        self::assertSame(
            'https://api.furni.info/v1/render/hand-item/1@3x.webp?direction=4&mode=drk',
            $r->handItem(1)->scale(3)->mode(HandMode::Drink)->direction(4)->url(),
            'options sorted, extension explicit, @1x omitted',
        );
        self::assertSame('https://api.furni.info/v1/render/hand-item/76.webp?mode=crr', $r->handItem(76)->mode(HandMode::Carry)->url());
        self::assertNull($r->handItem(1)->body());
    }

    public function test_input_the_server_would_refuse_is_refused_at_build_time(): void
    {
        $r = Render::at();
        foreach ([
            'a negative id' => static fn() => $r->handItem(-1),
            'direction 8' => static fn() => $r->handItem(1)->direction(8),
            'direction -1' => static fn() => $r->handItem(1)->direction(-1),
            'apng' => static fn() => $r->handItem(1)->format(RenderFormat::Apng),
            'gif' => static fn() => $r->handItem(1)->format(RenderFormat::Gif),
            'an unrecognized mode' => static fn() => $r->handItem(1)->mode(HandMode::Unrecognized),
        ] as $why => $build) {
            try {
                $build();
                self::fail($why.' should be refused');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_hand_item_route_goes_through_the_image_proxy_guard(): void
    {
        $t = new MockTransport();
        $t->push(self::image(['X-Render-Kind' => 'hand-item', 'X-Render-Mode' => 'crr']));
        $client = Furni::client(transport: $t);

        $image = $client->render()->fetchPath('/render/hand-item/1@3x.webp?mode=drk&direction=4');

        self::assertSame('https://api.furni.info/v1/render/hand-item/1@3x.webp?mode=drk&direction=4', $t->sent()[0]->url);
        self::assertSame(HandMode::Carry, $image->mode());
    }

    public function test_the_answer_exposes_the_mode_and_what_else_exists(): void
    {
        $t = new MockTransport();
        $t->push(self::image([
            'X-Render-Kind' => 'hand-item', 'X-Render-Format' => 'webp', 'X-Render-Scale' => '3', 'X-Render-Direction' => '4',
            'X-Render-Mode' => 'drk', 'X-Available-Directions' => '0,2,4,6', 'X-Available-Modes' => 'crr,drk',
        ]));
        $client = Furni::client(transport: $t);

        $image = $client->render()->fetch($client->render()->handItem(1)->scale(3)->mode(HandMode::Drink)->direction(4));

        self::assertSame([HandMode::Drink, 4, 3, [0, 2, 4, 6], [HandMode::Carry, HandMode::Drink]], [$image->mode(), $image->direction(), $image->scale(), $image->availableDirections(), $image->availableModes()]);
        self::assertNull($image->canvasOrigin(), 'a hand item is not placed against a room');
        self::assertFalse($t->sent()[0]->headers->has('Authorization'), 'renders are keyless');
    }

    public function test_a_hand_item_answer_without_the_headers_says_nothing(): void
    {
        $t = new MockTransport();
        $t->push(self::image());
        $client = Furni::client(transport: $t);

        $image = $client->render()->fetch($client->render()->handItem(1));

        self::assertSame([null, [], []], [$image->mode(), $image->availableDirections(), $image->availableModes()]);
    }

    public function test_no_hand_item_art_carries_the_lists_from_the_problem_body(): void
    {
        $e = ExceptionMapper::fromResponse(MockResponse::problem(404, 'no-hand-item-art', 'No drink art.', ['available_directions' => [4, 2, 0], 'available_modes' => ['crr']]));

        self::assertInstanceOf(NoHandItemArtException::class, $e);
        self::assertSame(404, $e->status(), 'still a NotFoundException for code that catches it');
        self::assertSame(NotFoundException::class, get_parent_class($e));
        self::assertSame([0, 2, 4], $e->availableDirections(), 'ascending');
        self::assertSame([HandMode::Carry], $e->availableModes());
    }

    public function test_no_hand_item_art_with_nothing_in_the_mode_says_so_with_empty_lists(): void
    {
        // The contract's own example: GET /v1/render/hand-item/76.png?mode=drk -> available_directions: [], available_modes: ["crr"].
        $e = ExceptionMapper::fromResponse(MockResponse::problem(404, 'no-hand-item-art', '', ['available_directions' => [], 'available_modes' => ['crr']]));

        self::assertInstanceOf(NoHandItemArtException::class, $e);
        self::assertSame([], $e->availableDirections());
        self::assertSame([HandMode::Carry], $e->availableModes());
    }

    public function test_the_lists_survive_an_error_pixel_through_the_headers(): void
    {
        $t = new MockTransport();
        $t->push(self::image(['X-Error' => 'no-hand-item-art', 'X-Available-Directions' => '2, 0', 'X-Available-Modes' => 'crr,drk'], 404));
        $client = Furni::client(transport: $t);

        try {
            $client->render()->fetch($client->render()->handItem(1)->direction(7));
            self::fail('404');
        } catch (NoHandItemArtException $e) {
            self::assertSame([0, 2], $e->availableDirections());
            self::assertSame([HandMode::Carry, HandMode::Drink], $e->availableModes());
            self::assertSame('no-hand-item-art', $e->slug());
        }
    }

    public function test_an_unknown_hand_item_is_its_own_type(): void
    {
        $t = new MockTransport();
        $t->push(self::image(['X-Error' => 'no-such-hand-item'], 404));
        $client = Furni::client(transport: $t);

        try {
            $client->render()->fetch($client->render()->handItem(999999));
            self::fail('404');
        } catch (NoSuchHandItemException $e) {
            self::assertSame([404, 'no-such-hand-item'], [$e->status(), $e->slug()]);
            self::assertSame(NotFoundException::class, get_parent_class($e));
        }
    }

    public function test_ten_digits_or_more_is_the_fixtures_invalid_hand_item_id(): void
    {
        $client = Furni::client(transport: new MockTransport(RenderFixtures::answer(...)));
        foreach ([1000000000, 1234567890, 12345678901] as $id) {
            try {
                $client->render()->fetch($client->render()->handItem($id));
                self::fail("{$id}: 400");
            } catch (BadRequestException $e) {
                self::assertSame('invalid-hand-item-id', $e->slug(), (string) $id);
            }
        }
    }

    public function test_nine_digits_is_still_an_unknown_hand_item_not_a_bad_id(): void
    {
        $client = Furni::client(transport: new MockTransport(RenderFixtures::answer(...)));
        foreach ([10000, 999999, 999999999] as $id) {
            try {
                $client->render()->fetch($client->render()->handItem($id));
                self::fail("{$id}: 404");
            } catch (NoSuchHandItemException $e) {
                self::assertSame('no-such-hand-item', $e->slug(), (string) $id);
            }
        }
    }

    public function test_the_two_400s_are_bad_requests_with_their_slugs(): void
    {
        $t = new MockTransport();
        $t->push(self::image(['X-Error' => 'invalid-hand-item-id'], 400), self::image(['X-Error' => 'unsupported-format'], 400));
        $client = Furni::client(transport: $t);

        foreach (['invalid-hand-item-id', 'unsupported-format'] as $slug) {
            try {
                $client->render()->fetchPath('/render/hand-item/x.png');
                self::fail($slug);
            } catch (BadRequestException $e) {
                self::assertSame($slug, $e->slug());
            }
        }
    }

    public function test_the_render_fixtures_serve_hand_items_and_their_errors(): void
    {
        $client = Furni::client(transport: new MockTransport(RenderFixtures::answer(...)));
        $r = $client->render();

        $ok = $r->fetch($r->handItem(1)->mode(HandMode::Drink)->direction(4)->scale(2));
        self::assertSame([HandMode::Drink, 4, 2, [0, 2, 4, 6], [HandMode::Carry, HandMode::Drink]], [$ok->mode(), $ok->direction(), $ok->scale(), $ok->availableDirections(), $ok->availableModes()]);

        try {
            $r->fetch($r->handItem(76)->mode(HandMode::Drink));
            self::fail('no drink art');
        } catch (NoHandItemArtException $e) {
            self::assertSame([[], [HandMode::Carry]], [$e->availableDirections(), $e->availableModes()], 'the contract example for 76 in drink mode');
        }
        try {
            $r->fetch($r->handItem(999999));
            self::fail('unknown');
        } catch (NoSuchHandItemException $e) {
            self::assertSame(404, $e->status());
        }

        $furni = $r->fetch($r->furni('rare_dragonlamp')->scale(2));
        self::assertSame([80, -12], $furni->canvasOrigin());
    }
}
