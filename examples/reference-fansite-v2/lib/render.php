<?php

declare(strict_types=1);

/*
 * Pictures. Furni, avatars and (later) badges are images the visitor's browser loads from Furni.info's
 * render routes, keyless: the SDK builds the canonical URL (`render()`), and no key, header or Habbo
 * name ever goes into one. Two sources (config `images`):
 *   - 'render':   the SDK's render() builders, at the API (or, in sample mode, this site's sample route);
 *   - 'off':      no pictures.
 */

use Furni\Client;
use Furni\Data\Badges\BadgeImage;
use Furni\Enums\BadgeImageFormat;
use Furni\Enums\BadgeImageState;
use Furni\Exceptions\FurniApiException;
use Furni\Exceptions\FurniException;
use Furni\Render\BadgeArtFormat;
use Furni\Render\Render;

/**
 * A furni's picture URL for a source and base, or null when pictures are off. The still is always a
 * webp on the render routes (an animation is a separate, explicit apng or gif).
 */
function furni_image_url(string $source, string $renderBase, string $classname, int $scale = 1): ?string
{
    return match ($source) {
        'render' => Render::at($renderBase)->furni($classname)->scale($scale)->url(),
        default => null,
    };
}

/** A furni's picture, or null when pictures are off. */
function furni_image(string $classname, int $scale = 1): ?string
{
    $config = site_config();

    return furni_image_url($config['image_source'], $config['render_base'], $classname, $scale);
}

/**
 * The same picture at 1x and 2x for a sharp screen, as an `srcset`; null when the source has no sizes
 * (pictures off).
 */
function furni_srcset(string $classname): ?string
{
    $config = site_config();
    if ($config['image_source'] !== 'render') {
        return null;
    }
    $one = furni_image_url('render', $config['render_base'], $classname, 1);
    $two = furni_image_url('render', $config['render_base'], $classname, 2);

    return $one === null || $two === null ? null : $one.' 1x, '.$two.' 2x';
}

/**
 * A Habbo's headshot from the card's own figure, so the URL has no name in it and a private profile's
 * reduced card gets one too. Null when pictures are off or the source can't draw avatars.
 */
function avatar_image_url(string $source, string $renderBase, string $figure, int $scale = 1): ?string
{
    if ($source !== 'render' || $figure === '') {
        return null;
    }

    return Render::at($renderBase)->avatar($figure)->headOnly()->scale($scale)->url();
}

/** What the footer says the pictures are, for the source in use. */
function pictures_note(): string
{
    return match (site_config()['image_source']) {
        'render' => is_fixture_mode()
            ? 'Pictures: labelled placeholders, drawn by this site in sample mode.'
            : 'Pictures: Furni.info’s renders.',
        default => 'Pictures are switched off.',
    };
}

/**
 * A badge's art, only when Furni.info says it holds it (`image.state` available; null while no art mirror
 * is held). It is a gif or a png, the one format the badge says, and has no sizes or still/animation
 * choice: the badge route has one option, the format. Never from the badge's code alone.
 */
function badge_art_url(string $source, string $renderBase, string $code, ?BadgeImage $image): ?string
{
    if ($source !== 'render' || $image === null || $image->state !== BadgeImageState::Available) {
        return null;
    }
    $format = match ($image->format) {
        BadgeImageFormat::Png => BadgeArtFormat::Png,
        BadgeImageFormat::Gif => BadgeArtFormat::Gif,
        default => null,
    };

    return Render::at($renderBase)->badge($code)->format($format)->url();
}

/** A badge's art in a small frame, or nothing when there is none. */
function badge_art_html(string $code, ?string $name, ?BadgeImage $image): string
{
    $config = site_config();
    $url = badge_art_url($config['image_source'], $config['render_base'], $code, $image);

    return $url === null ? '' : art($url, $name ?? $code, 'badge', $name ?? $code);
}

/**
 * What to say about badge pictures on a list, from the answer's own `image` group: Furni.info holds art
 * for some badges, or no mirror at all yet (the SDK's `BadgeArtNotMirrored`). A badge without a picture
 * is said to have none here, never that it has no art anywhere.
 */
function badge_art_note(Furni\Meta\Availability $availability): string
{
    return $availability->group('image')?->reasonCode === Furni\Enums\AvailabilityReason::BadgeArtNotMirrored
        ? 'Badge pictures aren’t shown yet: Furni.info holds no copy of the game’s badge art so far.'
        : 'Pictures are shown where Furni.info holds the badge’s art; a badge without one is shown without.';
}

/**
 * One request through the image proxy: the path and query as the browser sent them (after the proxy's own
 * name), fetched through the SDK, keyless, from the API's own host and only for an image route. The SDK
 * refuses anything else before a request is made (a host, `..`, an encoded slash, a JSON route), so this is
 * never an open proxy. Returns what to send back: a status, the few headers worth passing on, the bytes.
 *
 * @return array{status: int, headers: array<string, string>, body: string}
 */
function render_proxy_answer(Client $client, string $pathAndQuery, ?string $ifNoneMatch = null): array
{
    $pathAndQuery = render_proxy_allowed_query($pathAndQuery);
    $pixel = static fn(int $status, string $slug): array => ['status' => $status, 'headers' => ['Content-Type' => 'image/svg+xml', 'X-Error' => $slug, 'Cache-Control' => 'no-store'], 'body' => '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>'];
    try {
        $image = $client->render()->fetchPath($pathAndQuery, useKey: false, ifNoneMatch: $ifNoneMatch);
    } catch (InvalidArgumentException) {
        return $pixel(400, 'invalid-path');
    } catch (FurniApiException $e) {
        return $pixel($e->status(), $e->slug() ?? 'error');
    } catch (FurniException) {
        return $pixel(502, 'upstream-error');
    }
    $headers = ['X-Content-Type-Options' => 'nosniff'];
    foreach ([['ETag', $image->etag], ['Cache-Control', $image->cacheControl]] as [$name, $value]) {
        if ($value !== null) {
            $headers[$name] = $value;
        }
    }
    if ($image->notModified) {
        return ['status' => 304, 'headers' => $headers, 'body' => ''];
    }

    return ['status' => 200, 'headers' => $headers + ['Content-Type' => $image->contentType ?? 'application/octet-stream'], 'body' => $image->bytes];
}

/** The options a render address may carry: the ones the SDK's builders write, and nothing else. */
const RENDER_PROXY_PARAMS = ['action', 'canvas', 'color', 'crop', 'dir', 'direction', 'effect', 'feet', 'floor', 'floorstate', 'format', 'frame', 'gender', 'gesture', 'gifalpha', 'head_direction', 'headonly', 'hotel', 'mannequin', 'overflow', 'pad', 'part', 'rev', 'shadow', 'size', 'skin', 'spec', 'state', 'ticks', 'wall', 'wallh', 'walls', 'wallstate', 'wallw', 'wallz', 'wear'];

/**
 * The address with only the allow-listed options kept, each value clamped (a room spec is longer than
 * the rest). The path is checked by the SDK; an option nobody here asks for never reaches the API.
 */
function render_proxy_allowed_query(string $pathAndQuery): string
{
    $parts = explode('?', $pathAndQuery, 2);
    $kept = [];
    foreach (explode('&', $parts[1] ?? '') as $pair) {
        [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
        $limit = $name === 'spec' ? 1900 : 120;
        if (in_array($name, RENDER_PROXY_PARAMS, true) && strlen($value) <= $limit && ! in_array($name, array_map(static fn(string $k): string => explode('=', $k, 2)[0], $kept), true)) {
            $kept[] = $name.'='.$value;
        }
    }

    return $parts[0].($kept === [] ? '' : '?'.implode('&', $kept));
}
