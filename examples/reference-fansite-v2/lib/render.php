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
use Furni\Data\Furni\VisualMeta;
use Furni\Enums\BadgeImageFormat;
use Furni\Enums\BadgeImageState;
use Furni\Exceptions\FurniApiException;
use Furni\Exceptions\FurniException;
use Furni\Render\BadgeArtFormat;
use Furni\Render\Render;
use Furni\Render\RenderFormat;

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
 * The detail page's stage: one furni shown large, animated where Furni.info says it animates, with the
 * directions and states it declares. Every address is built here by the SDK from the item's own render
 * metadata (`/furni/{cn}/visual`), so the page's script only picks one; nothing is guessed.
 *
 * - a state that animates is an APNG (`format(Apng)`); a state that doesn't, and the paused view of one,
 *   is the still (webp). The animation is a separate, explicit format: a webp is always a still.
 * - the directions are the declared ones, in turn order; an item that declares none (or whose metadata
 *   isn't held) gets no rotation, never a guessed set.
 * - states are named idle and active where the semantic ids say so, otherwise "State N".
 *
 * @return array{directions: list<int>, states: list<array{id: int, label: string, animated: bool}>, urls: array<string, array{still: string, animated: ?string}>, first: string, animates: bool}|null null when pictures are off or there is no render metadata
 */
function furni_stage(string $classname, ?VisualMeta $visual): ?array
{
    $config = site_config();
    if ($config['image_source'] !== 'render' || $visual === null || $visual->states === []) {
        return null;
    }
    $directions = $visual->directions !== null && $visual->directions !== [] ? $visual->directions : [null];
    $many = count($visual->states) > 1;
    $states = [];
    foreach ($visual->states as $state) {
        $label = match (true) {
            ($visual->semanticStates['idle'] ?? null) === $state->id && ($visual->semanticStates['active'] ?? null) !== $state->id => 'Idle',
            ($visual->semanticStates['active'] ?? null) === $state->id && ($visual->semanticStates['idle'] ?? null) !== $state->id => 'Active',
            default => 'State '.$state->id,
        };
        $states[] = ['id' => $state->id, 'label' => $label, 'animated' => $state->animated];
    }
    $urls = [];
    foreach ($directions as $direction) {
        foreach ($states as $state) {
            $build = static function (?RenderFormat $format) use ($config, $classname, $direction, $state, $many) {
                $url = Render::at($config['render_base'])->furni($classname)->scale(2);
                if ($direction !== null) {
                    $url = $url->direction($direction);
                }
                if ($many) {
                    $url = $url->state($state['id']);
                }

                return ($format === null ? $url : $url->format($format))->url();
            };
            $urls[($direction ?? 'x').':'.$state['id']] = ['still' => $build(null), 'animated' => $state['animated'] ? $build(RenderFormat::Apng) : null];
        }
    }
    $first = array_key_first($urls);

    return [
        'directions' => array_values(array_filter($directions, static fn(?int $d): bool => $d !== null)),
        'states' => $states,
        'urls' => $urls,
        'first' => (string) $first,
        'animates' => array_filter($states, static fn(array $st): bool => $st['animated']) !== [],
    ];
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

/** How long a proxied picture is kept on disk, and the most the cache may hold. */
const RENDER_PROXY_CACHE_TTL = 86400;
const RENDER_PROXY_CACHE_BYTES = 200 * 1024 * 1024;

/**
 * render_proxy_answer() with a disk cache in front: a picture seen in the last day is answered from
 * var/, with its ETag, and an If-None-Match that matches is a 304: a reload sends nothing to the API.
 * Only a 200 is kept; the key is the allow-listed address, so what is stored is what could be asked.
 *
 * @return array{status: int, headers: array<string, string>, body: string}
 */
function render_proxy_cached(Client $client, string $pathAndQuery, ?string $ifNoneMatch, string $dir, int $ttl = RENDER_PROXY_CACHE_TTL, int $maxBytes = RENDER_PROXY_CACHE_BYTES): array
{
    $address = render_proxy_allowed_query($pathAndQuery);
    $stem = $dir.'/'.hash('sha256', $address);
    $meta = is_file($stem.'.json') ? json_decode((string) file_get_contents($stem.'.json'), true) : null;
    if (is_array($meta) && is_int($meta['at'] ?? null) && time() - $meta['at'] < $ttl && is_file($stem.'.bin') && is_array($meta['headers'] ?? null)) {
        /** @var array<string, string> $headers */
        $headers = array_filter($meta['headers'], static fn(mixed $v): bool => is_string($v));
        $etag = $headers['ETag'] ?? null;
        if ($etag !== null && $ifNoneMatch === $etag) {
            return ['status' => 304, 'headers' => array_diff_key($headers, ['Content-Type' => 1]), 'body' => ''];
        }

        return ['status' => 200, 'headers' => $headers, 'body' => (string) file_get_contents($stem.'.bin')];
    }
    $answer = render_proxy_answer($client, $address, null);
    if ($answer['status'] === 200 && $answer['body'] !== '') {
        if (! is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }
        file_put_contents($stem.'.bin', $answer['body']);
        file_put_contents($stem.'.json', json_encode(['at' => time(), 'headers' => $answer['headers']]));
        render_proxy_cache_trim($dir, $maxBytes);
    }
    if ($answer['status'] === 200 && $ifNoneMatch !== null && ($answer['headers']['ETag'] ?? null) === $ifNoneMatch) {
        return ['status' => 304, 'headers' => array_diff_key($answer['headers'], ['Content-Type' => 1]), 'body' => ''];
    }

    return $answer;
}

/** Keeps the cache under its size: the oldest pictures go first. */
function render_proxy_cache_trim(string $dir, int $maxBytes): void
{
    $files = glob($dir.'/*.bin') ?: [];
    $total = 0;
    $byAge = [];
    foreach ($files as $file) {
        $size = (int) filesize($file);
        $total += $size;
        $byAge[$file] = (int) filemtime($file);
    }
    if ($total <= $maxBytes) {
        return;
    }
    asort($byAge);
    foreach (array_keys($byAge) as $file) {
        $total -= (int) filesize($file);
        @unlink($file);
        @unlink(substr($file, 0, -4).'.json');
        if ($total <= $maxBytes) {
            return;
        }
    }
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

/**
 * The stage's markup: the picture, and controls that exist only with the script: turn left and right, a state
 * choice, play and pause. The picture starts as the still (small, instant); the script loads the animation
 * behind it and swaps it in once it has arrived, unless the visitor asked for less motion. An animation
 * that fails to load leaves the still. Without the script the page shows the still.
 *
 * @param array{directions: list<int>, states: list<array{id: int, label: string, animated: bool}>, urls: array<string, array{still: string, animated: ?string}>, first: string, animates: bool} $stage
 */
function furni_stage_html(array $stage, string $alt): void
{
    $first = $stage['urls'][$stage['first']];
    $json = json_encode(['urls' => $stage['urls'], 'directions' => $stage['directions'], 'states' => $stage['states'], 'first' => $stage['first']], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>
<div class="stage stage--item stage--live" data-stage="<?= e((string) $json) ?>">
  <span class="art art--hero" data-glyph="<?= e(mb_strtoupper(mb_substr($alt, 0, 1))) ?>">
    <img id="stage-img" src="<?= e($first['still']) ?>" alt="<?= e($alt) ?>" decoding="async" data-fallback>
  </span>
  <div class="stage__controls" hidden>
    <?php if (count($stage['directions']) > 1): ?>
      <button type="button" class="button button--ghost" data-turn="-1" aria-controls="stage-img">↺ Turn left</button>
      <button type="button" class="button button--ghost" data-turn="1" aria-controls="stage-img">Turn right ↻</button>
    <?php endif ?>
    <?php if (count($stage['states']) > 1): ?>
      <label class="stage__state"><span>State</span>
        <select data-state aria-controls="stage-img">
          <?php foreach ($stage['states'] as $state): ?>
            <option value="<?= e($state['id']) ?>"><?= e($state['label']) ?><?= $state['animated'] ? ' (animated)' : '' ?></option>
          <?php endforeach ?>
        </select>
      </label>
    <?php endif ?>
    <?php if ($stage['animates']): ?>
      <button type="button" class="button button--ghost" data-play aria-pressed="true" aria-controls="stage-img">Pause</button>
    <?php endif ?>
  </div>
  <p class="stage__status" role="status" aria-live="polite" data-status></p>
</div>
<?php
}
