<?php

declare(strict_types=1);

namespace Furni\Render;

use Furni\Cache\CacheMode;
use Furni\Config;
use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\ExceptionMapper;
use Furni\Exceptions\Problem;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Hotel;
use Furni\Http\Headers;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Http\ResponseInfo;
use Furni\Render\Room\RoomSpec;
use Furni\Runtime;

/**
 * Render URLs (`/v1/render/*`). `$client->render()`, or `Render::at()` with no client at
 * all: building a URL needs no HTTP and no API key.
 *
 * ```php
 * $render = $client->render();
 * echo $render->furni('throne')->scale(2)->format(RenderFormat::Png)->direction(2)->url();
 * echo $render->avatar($figure)->headOnly()->url();
 * echo $render->part('hr', 'clothing_harajukuhair_M')->url();
 * ```
 */
final class Render
{
    /** @internal use `$client->render()` or {@see at()} */
    public function __construct(private readonly string $baseUrl = Config::DEFAULT_BASE_URL, private readonly ?Runtime $runtime = null) {}

    /** URL builders against any API root (including its version prefix), without a client. */
    public static function at(string $baseUrl = Config::DEFAULT_BASE_URL): self
    {
        return new self(rtrim($baseUrl, '/'));
    }

    public function furni(string $classname): FurniRender
    {
        return new FurniRender($this->baseUrl, $classname);
    }

    /**
     * One hand item's own art (what an avatar carries or drinks), without an avatar: a picker's thumbnail.
     * Ids and the modes each has come from `$client->handItems()`. Keyless and browser-safe like every render.
     *
     * @since 1.0.0-beta.4
     */
    public function handItem(int $id): HandItemRender
    {
        return new HandItemRender($this->baseUrl, $id);
    }

    /** One item presented in an auto-built room. */
    public function showcase(string $classname): ShowcaseRender
    {
        return new ShowcaseRender($this->baseUrl, $classname);
    }

    public function avatar(string $figure): AvatarRender
    {
        return new AvatarRender($this->baseUrl, $figure);
    }

    /** A live Habbo's current avatar; the hotel is required. */
    public function user(string $username, Hotel $hotel): UserRender
    {
        return new UserRender($this->baseUrl, $username, $hotel);
    }

    public function clothing(string $classname): ClothingRender
    {
        return new ClothingRender($this->baseUrl, $classname);
    }

    public function outfit(WearPiece ...$pieces): OutfitRender
    {
        return new OutfitRender($this->baseUrl, ...$pieces);
    }

    /** A wardrobe part icon: `part('hr', 'clothing_harajukuhair_M')` or `part('hd', 'default_180_F')`. */
    public function part(string $type, string $partId): PartRender
    {
        return new PartRender($this->baseUrl, $type, $partId);
    }

    /** A badge's art (`/badges/{code}/image`): keyless; only `format` (gif or png) is an option, no scale. */
    public function badge(string $code): BadgeArt
    {
        return new BadgeArt($this->baseUrl, $code);
    }

    /** A room pattern's grayscale texture, by a name the decor catalogue lists: keyless, a plain `image/png`. */
    public function roomTexture(string $name): RoomTexture
    {
        return new RoomTexture($this->baseUrl, $name);
    }

    /** An ad-hoc room with the spec in the URL (small scenes). */
    public function room(RoomSpec $spec): RoomRender
    {
        return new RoomRender($this->baseUrl, $spec);
    }

    /** An ad-hoc room with the spec in a POST body (nothing stored). Send it with a fetch. */
    public function postedRoom(RoomSpec $spec): PostedRoomRender
    {
        return new PostedRoomRender($this->baseUrl, $spec);
    }

    /** A stored room (capture or composed) by id. */
    public function storedRoom(string $id): StoredRoomRender
    {
        return new StoredRoomRender($this->baseUrl, $id);
    }

    /**
     * Fetches a render or a badge's art: the bytes plus the self-describing `X-Render-*` headers ({@see RenderImage}).
     * Only needed to read those headers or the bytes; to show an image, put {@see RenderUrl::url()} in an `<img>`.
     *
     * Keyless by default: no key is needed, and a render's response is public. `$useKey` offers your
     * key to lift the per-address first-render ceiling (it still goes only to the API's origin).
     * `$ifNoneMatch` revalidates a copy you hold: an unchanged render answers `$image->notModified`
     * with no bytes. The SDK's own response cache is bypassed (bytes can be large; HTTP caching is
     * the browser's and the CDN's job).
     *
     * A failure throws the usual typed exception built from the `X-Error` slug and, when the server
     * sent one, the problem body. `429 rate-limit-exceeded` is only for URLs needing a *new* render.
     *
     * @throws \Furni\Exceptions\FurniApiException on a non-2xx answer
     */
    public function fetch(ImageUrl $render, bool $useKey = false, ?string $ifNoneMatch = null): RenderImage
    {
        $runtime = $this->runtime ?? throw new ConfigurationException('Fetching a render needs a client: use $client->render()->fetch(). Render::at() only builds URLs.');
        $body = $render->body();
        $headers = new Headers(['Accept' => 'application/problem+json, image/webp, image/png, image/apng, image/gif;q=0.9']);
        if ($body !== null) {
            $headers = $headers->with('Content-Type', 'application/json');
        }
        if ($ifNoneMatch !== null) {
            $headers = $headers->with('If-None-Match', $ifNoneMatch);
        }
        $response = $runtime->send(new Request($body === null ? 'GET' : 'POST', $render->url(), $headers, operation: 'render.fetch', requiresKey: $useKey, cacheMode: CacheMode::Bypass, body: $body));

        if ($response->status === 304) {
            return new RenderImage('', null, $response->headers->get('ETag') ?? $ifNoneMatch, $response->headers->get('Cache-Control'), true, $response->headers);
        }
        if ($response->status >= 400) {
            throw ExceptionMapper::fromResponse(self::asProblem($response, $render->url()), $runtime->redactor);
        }
        $type = strtolower(trim(explode(';', $response->headers->get('Content-Type') ?? '')[0]));
        if ($response->status < 200 || $response->status >= 300 || ! str_starts_with($type, 'image/')) {
            throw new UnexpectedResponseException(sprintf('Expected an image from the render route but received %s (HTTP %d).', $type === '' ? 'no content type' : $type, $response->status), new ResponseInfo($response));
        }

        return new RenderImage($response->body, $type, $response->headers->get('ETag'), $response->headers->get('Cache-Control'), false, $response->headers);
    }

    /**
     * Fetches an image route given as a path and query string, for an image proxy that receives the
     * request as text. Guarded: only `/render/{kind}/…` and `/badges/{code}/image` GETs relative to
     * the API root; a scheme, host, `..`, empty or encoded-slash segment, control character or
     * fragment is an `InvalidArgumentException`, and the request goes only to the API's own origin.
     * The query is forwarded as given (the server validates it); POST renders are not reachable
     * (use {@see postedRoom()}). Otherwise exactly {@see fetch()}.
     *
     * @throws \InvalidArgumentException for a path that is not an image route
     */
    public function fetchPath(string $pathAndQuery, bool $useKey = false, ?string $ifNoneMatch = null): RenderImage
    {
        return $this->fetch(new PathImageUrl($this->baseUrl, $pathAndQuery), $useKey, $ifNoneMatch);
    }

    /**
     * An error answer as problem+json (a badge's missing art is named as such): image routes may answer an error as a 1×1 pixel (`Accept:
     * image/*`), always with `X-Error: <slug>`, so the slug and status are rebuilt into a problem.
     */
    private static function asProblem(Response $response, string $url): Response
    {
        if (str_starts_with(strtolower($response->headers->get('Content-Type') ?? ''), 'application/problem+json')) {
            return $response;
        }
        $slug = $response->headers->get('X-Error');
        $detail = $slug === null
            ? sprintf('The image route answered HTTP %d with no X-Error header.', $response->status)
            : sprintf('The image route answered HTTP %d (X-Error: %s). Image requests get a 1×1 pixel on an error so an <img> never breaks; the X-Error header carries the reason.', $response->status, $slug);
        if ($slug === 'not-found' && preg_match('#/badges/([^/?]+)/image(?:\?|$)#', $url, $m) === 1) {
            // A badge with no published art: its detail says image.state is `missing`.
            $detail = sprintf('Badge %s has no published art (its image.state is missing), or no such badge exists (HTTP 404, X-Error: not-found).', rawurldecode($m[1]));
        }
        $problem = ['status' => $response->status, 'title' => $slug ?? 'Error', 'detail' => $detail];
        if ($slug !== null && preg_match('/^[a-z0-9-]+$/', $slug) === 1) {
            $problem['type'] = Problem::TYPE_PREFIX.$slug;
        }
        $headers = $response->headers->with('Content-Type', 'application/problem+json');

        return new Response($response->status, $headers, (string) json_encode($problem, JSON_UNESCAPED_SLASHES), $response->request, $response->durationMs, $response->receivedAt, $response->attemptLog, $response->cache, $response->sentAt);
    }
}
