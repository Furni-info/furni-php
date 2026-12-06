<?php

declare(strict_types=1);

namespace Furni\Render;

use Furni\Http\QueryString;
use InvalidArgumentException;

/**
 * A render URL under construction (09-render). Immutable: every setter returns a copy, and
 * {@see url()} produces the canonical form: `{base}/render/{kind}/{id}[@Nx].{ext}?options`, the
 * extension always explicit (default `webp`), `@1x` omitted, options sorted by name, nothing
 * emitted for a default you did not set. No request is made and no API key is involved: renders
 * are keyless. Use the URL in an `<img src>`, or fetch it with {@see Render::fetch()}.
 *
 * The SDK throws (`InvalidArgumentException`) at build time only for input the server REJECTS
 * (a malformed part id, a missing `hotel`, a bad state token…). Where the server CLAMPS a numeric
 * (scale above 4, showcase `pad`, …) the value is passed through unchanged: the server is
 * authoritative and its limits may change.
 */
abstract class RenderUrl implements ImageUrl
{
    /** @var array<string, string> */
    private array $query = [];

    private ?int $scale = null;

    private RenderFormat $format = RenderFormat::Webp;

    private ?string $cacheBuster = null;

    private bool $noStore = false;

    /**
     * @internal use {@see Render}
     *
     * @param array<string, string> $query options fixed by the route (a user render's `hotel`)
     */
    protected function __construct(private readonly string $baseUrl, array $query = [])
    {
        $this->query = $query;
    }

    /** The route's path after `/render/` and before `@Nx`, already percent-encoded. */
    abstract protected function path(): string;

    /** `@1x`–`@4x`, nearest-neighbour. Above 4 the server clamps to 4 and echoes the effective value in `X-Render-Scale`. */
    public function scale(int $scale): static
    {
        if ($scale < 1) {
            throw new InvalidArgumentException('A render scale is 1 or more (the server clamps above 4).');
        }
        $copy = clone $this;
        $copy->scale = $scale === 1 ? null : $scale;

        return $copy;
    }

    public function format(RenderFormat $format): static
    {
        $copy = clone $this;
        $copy->format = $format;

        return $copy;
    }

    /**
     * An opt-in throwaway `cb=` to bypass a stale edge copy while editing. The server ignores it
     * entirely (it only changes the URL a cache keys on): drop it from the URL you publish.
     */
    public function cacheBuster(int|string $value): static
    {
        $copy = clone $this;
        $copy->cacheBuster = (string) $value;

        return $copy;
    }

    /** True when the server will answer `no-store`: a `random` colour makes every request a fresh render. */
    public function isNoStore(): bool
    {
        return $this->noStore;
    }

    public function url(): string
    {
        $query = $this->query + ($this->cacheBuster === null ? [] : ['cb' => $this->cacheBuster]);
        $qs = QueryString::build($query);

        return $this->baseUrl.'/render/'.$this->path().($this->scale === null ? '' : '@'.$this->scale.'x').'.'.$this->format->value.($qs === '' ? '' : '?'.$qs);
    }

    /** The request body (POST routes only; null for every URL-only render). */
    public function body(): ?string
    {
        return null;
    }

    public function __toString(): string
    {
        return $this->url();
    }

    /** @internal a copy with one option set (null removes it) */
    protected function with(string $name, string|int|float|bool|null $value): static
    {
        $copy = clone $this;
        if ($value === null) {
            unset($copy->query[$name]);
        } else {
            $copy->query[$name] = match (true) {
                is_bool($value) => $value ? '1' : '0',
                is_float($value) => rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.'),
                default => (string) $value,
            };
        }

        return $copy;
    }

    /** @internal */
    protected function markNoStore(bool $noStore): static
    {
        $copy = clone $this;
        $copy->noStore = $noStore;

        return $copy;
    }
}
