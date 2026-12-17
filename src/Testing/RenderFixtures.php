<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Http\Headers;
use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Canned answers for `$client->render()->fetch()`: tiny but valid 1×1 images in every
 * format, with the self-describing `X-Render-*` headers a real answer carries, plus the error
 * cases (the 1×1 error pixel with `X-Error`, 429, 423) and a 304. Not contract fixtures: the pinned
 * snapshot has no render routes yet, so these are ahead of it.
 *
 * ```php
 * $client = Furni::client(transport: new MockTransport(RenderFixtures::answer(...)));
 * $image = $client->render()->fetch($client->render()->furni('rare_dragonlamp')->format(RenderFormat::Png));
 * ```
 *
 * {@see answer()} routes by URL: the extension picks the format, `rare_dragonlamp` is a stateful
 * furni (states 0 and 1), `nosuchfurni` is `404 unknown-furni`, a room route carries a tile origin
 * and size, a hand item `1` has carry and drink art and `76` carry only (`999999` is unknown, ten digits or more is `400 invalid-hand-item-id`), `RENDERPENDING…` as a stored-room id is `423 capture-pending`, `ratelimited` as a
 * classname is `429 rate-limit-exceeded`, and `If-None-Match` on the fixture's ETag is a `304`.
 */
final class RenderFixtures
{
    public const ETAG = '"render-fixture-1"';
    public const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR4nGNgAAIAAAUAAXpeqz8AAAAASUVORK5CYII=';
    public const APNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAACGFjVEwAAAACAAAAAPONk3AAAAAaZmNUTAAAAAAAAAABAAAAAQAAAAAAAAAAAAEACgAAWn8w0AAAAAtJREFUeJxjYAACAAAFAAF6Xqs/AAAAGmZjVEwAAAABAAAAAQAAAAEAAAAAAAAAAAABAAoAAMEM2gQAAAAPZmRBVAAAAAJ4nGNgAAIAAAUAAfz/ZqAAAAAASUVORK5CYII=';
    public const WEBP = 'UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==';
    public const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    private const CACHE = 'public, max-age=86400, stale-while-revalidate=604800';

    /** The bytes of one format: `png`, `apng`, `webp` or `gif`. */
    public static function bytes(string $format): string
    {
        return (string) base64_decode(match ($format) {
            'png' => self::PNG,
            'apng' => self::APNG,
            'gif' => self::GIF,
            default => self::WEBP,
        }, true);
    }

    /**
     * An image answer: bytes of `$format` with the cache headers and any extra `X-…` headers.
     *
     * @param array<string, string> $headers
     */
    public static function image(string $format = 'webp', array $headers = []): Response
    {
        return new Response(200, new Headers($headers + ['Content-Type' => 'image/'.$format, 'ETag' => self::ETAG, 'Cache-Control' => self::CACHE, 'X-Render-Format' => $format]), self::bytes($format));
    }

    /** A stateful furni (`rare_dragonlamp`: states 0 idle and 1 active, four directions, an animation). */
    public static function furni(string $format = 'png', int $scale = 1, int $direction = 2, int|string $state = 1): Response
    {
        $animated = in_array($format, ['apng', 'gif'], true);

        return self::image($format, [
            'X-Render-Classname' => 'rare_dragonlamp', 'X-Render-Scale' => (string) $scale, 'X-Render-Direction' => (string) $direction,
            'X-Render-Directions' => '0,2,4,6', 'X-Render-States' => '0,1', 'X-Render-Semantic-States' => 'idle=0,active=1',
            'X-Render-State-Resolved' => is_int($state) ? (string) $state : ($state === 'idle' || $state === 'off' || $state === 'default' ? '0' : '1'),
            'X-Render-Behavior' => 'toggle', 'X-Render-Has-Animation' => 'true', 'X-Render-Animated' => $animated ? 'true' : 'false',
            'X-Render-Frames' => $animated ? '2' : '1', 'X-Render-Period-Ticks' => '8', 'X-Render-Loop-Ticks' => '16',
            'X-Render-Canvas-Origin' => sprintf('x=%d,y=%d', 40 * $scale, -6 * $scale),
        ]);
    }

    /**
     * A hand item: id `1` has carry and drink art in directions 0, 2, 4 and 6; id `76` has carry art in 0 and 2
     * only; any other id is `404 no-such-hand-item`. A mode or direction without art is `404 no-hand-item-art`
     * as the error pixel, whose `X-Available-*` headers say what exists.
     */
    public static function handItem(int $id, string $format = 'png', int $scale = 1, string $mode = 'crr', int $direction = 2): Response
    {
        if ($id >= 1000000000) {
            return self::errorPixel(400, 'invalid-hand-item-id'); // ten digits or more is not a hand-item id
        }
        $modes = match ($id) {
            1 => ['crr' => [0, 2, 4, 6], 'drk' => [0, 2, 4, 6]],
            76 => ['crr' => [0, 2]],
            default => null,
        };
        if ($modes === null) {
            return self::errorPixel(404, 'no-such-hand-item');
        }
        $directions = $modes[$mode] ?? [];
        $available = ['X-Available-Directions' => implode(',', $directions), 'X-Available-Modes' => implode(',', array_keys($modes))];
        if (! in_array($direction, $directions, true)) {
            return self::errorPixel(404, 'no-hand-item-art', $available);
        }

        return self::image($format, $available + ['X-Render-Kind' => 'hand-item', 'X-Render-Scale' => (string) $scale, 'X-Render-Direction' => (string) $direction, 'X-Render-Mode' => $mode]);
    }

    /** An avatar: the part sections an icon request can ask for. */
    public static function avatar(string $format = 'png'): Response
    {
        return self::image($format, ['X-Render-Scale' => '1', 'X-Render-Direction' => '2', 'X-Available-Parts' => 'hr,hd,ch,lg,sh', 'X-Render-Animated' => $format === 'apng' ? 'true' : 'false', 'X-Render-Frames' => $format === 'apng' ? '2' : '1']);
    }

    /** A room render: a 4×3 room whose point (0,0,0) is at pixel (96, 24); read it with `pixelOf()`. */
    public static function room(string $format = 'png', int $scale = 1): Response
    {
        return self::image($format, [
            'X-Render-Scale' => (string) $scale, 'X-Render-Room-Size' => '4x3', 'X-Render-Tiles' => '12', 'X-Render-Items' => '2',
            'X-Render-Tile-Origin' => (96 * $scale).','.(24 * $scale), 'X-Render-Animated' => 'false',
        ]);
    }

    /** `304 Not Modified`: the copy the caller holds is current; no body. */
    public static function notModified(): Response
    {
        return new Response(304, new Headers(['ETag' => self::ETAG, 'Cache-Control' => self::CACHE]), '');
    }

    /** The error pixel an `<img>` gets (`Accept: image/*`): a 1×1 transparent image with the failing status and `X-Error`. */
    /** @param array<string, string> $headers */
    public static function errorPixel(int $status, string $slug, array $headers = []): Response
    {
        return new Response($status, new Headers($headers + ['Content-Type' => 'image/png', 'X-Error' => $slug, 'Cache-Control' => 'no-store']), self::bytes('png'));
    }

    /** `404 unknown-furni` as the error pixel. */
    public static function unknownFurni(): Response
    {
        return self::errorPixel(404, 'unknown-furni');
    }

    /** `429 rate-limit-exceeded` (only for a URL needing a new render), with `Retry-After`. */
    public static function rateLimited(int $retryAfter = 30): Response
    {
        return MockResponse::problem(429, 'rate-limit-exceeded', 'The per-address render ceiling is reached.', ['layer' => 'ip'], ['Retry-After' => (string) $retryAfter, 'X-Error' => 'rate-limit-exceeded', 'Cache-Control' => 'no-store']);
    }

    /** `423 capture-pending`: a stored-room capture not yet completed; retry shortly. */
    public static function capturePending(int $retryAfter = 5): Response
    {
        return MockResponse::problem(423, 'capture-pending', 'The capture is not complete yet.', [], ['Retry-After' => (string) $retryAfter, 'X-Error' => 'capture-pending', 'Cache-Control' => 'no-store']);
    }

    /** The router for a `MockTransport` handler: see the class doc. */
    public static function answer(Request $request): Response
    {
        $path = (string) parse_url($request->url, PHP_URL_PATH);
        if (preg_match('#/render/room/(RENDERPENDING[0-9A-Z]*)(?:@\dx)?\.\w+$#', $path) === 1) {
            return self::capturePending();
        }
        if (str_contains($path, '/render/furni/ratelimited')) {
            return self::rateLimited();
        }
        if (str_contains($path, '/render/furni/nosuchfurni')) {
            return str_contains((string) $request->headers->get('Accept'), 'problem+json')
                ? MockResponse::problem(404, 'unknown-furni', 'No furni nosuchfurni.', [], ['X-Error' => 'unknown-furni'])
                : self::unknownFurni();
        }
        if ($request->headers->get('If-None-Match') === self::ETAG) {
            return self::notModified();
        }
        $format = preg_match('#\.(webp|png|apng|gif)$#', $path, $m) === 1 ? $m[1] : 'webp';
        $scale = preg_match('#@(\d)x\.#', $path, $s) === 1 ? (int) $s[1] : 1;

        if (preg_match('#/render/hand-item/(\d+)(?:@\dx)?\.\w+$#', $path, $h) === 1) {
            parse_str((string) parse_url($request->url, PHP_URL_QUERY), $query);

            return self::handItem((int) $h[1], $format, $scale, is_string($query['mode'] ?? null) ? $query['mode'] : 'crr', is_numeric($query['direction'] ?? null) ? (int) $query['direction'] : 2);
        }

        return match (true) {
            str_contains($path, '/render/room') => self::room($format, $scale),
            str_contains($path, '/render/avatar'), str_contains($path, '/render/user'), str_contains($path, '/render/outfit'), str_contains($path, '/render/clothing') => self::avatar($format),
            str_contains($path, '/badges/') => self::image(str_contains((string) parse_url($request->url, PHP_URL_QUERY), 'format=gif') ? 'gif' : 'png'),
            default => self::furni($format, $scale),
        };
    }
}
