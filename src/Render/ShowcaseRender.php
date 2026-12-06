<?php

declare(strict_types=1);

namespace Furni\Render;

use InvalidArgumentException;

/**
 * `GET /v1/render/furni/{classname}/room`: one item presented in an auto-built room. The URL is the
 * whole scene. Numeric options are **clamped** by the server (not rejected), so they pass through
 * unchanged; classname options are validated by the server (`422 unknown-floor`/`unknown-wall`).
 */
final class ShowcaseRender extends RenderUrl
{
    /** @internal */
    public function __construct(string $baseUrl, private readonly string $classname)
    {
        if ($classname === '') {
            throw new InvalidArgumentException('A furni classname is not empty.');
        }
        parent::__construct($baseUrl);
    }

    protected function path(): string
    {
        return 'furni/'.rawurlencode($this->classname).'/room';
    }

    /** Hero direction `0`–`7`; `2`/`6` swap the footprint and the room resizes with it. */
    public function direction(int $direction): static
    {
        return $this->with('dir', $direction);
    }

    /** The hero's state as the wire sends it. */
    public function state(string $state): static
    {
        return $this->with('state', $state);
    }

    /** A ring of tiles around the hero's footprint (server clamps `1`–`5`, default `1`). */
    public function pad(int $tiles): static
    {
        return $this->with('pad', $tiles);
    }

    /** Ground-cover furni tiled across the floor; `state` is its state. */
    public function floor(string $classname, ?string $state = null): static
    {
        return $this->with('floor', $classname)->with('floorstate', $state);
    }

    /**
     * Wall furni auto-fitted along both walls. `width` (px at 1×, server clamps `8`–`512`) overrides
     * the spacing, `height` (px, `-512`–`512`) nudges it (positive sinks), `lift` (tiles, `0`–`10`) raises it.
     */
    public function wall(string $classname, ?string $state = null, ?int $width = null, int|float|null $height = null, int|float|null $lift = null): static
    {
        return $this->with('wall', $classname)->with('wallstate', $state)->with('wallw', $width)->with('wallh', $height)->with('wallz', $lift);
    }

    /** `false` hides the walls entirely (a floor-only diorama; wall dressing is skipped). */
    public function walls(bool $show): static
    {
        return $this->with('walls', $show);
    }

    /** `false` keeps the raw canvas. */
    public function crop(bool $crop): static
    {
        return $this->with('crop', $crop);
    }

    /** apng: a cap on the loop length in ticks (server clamps `1`–`240`, default `120`). */
    public function ticks(int $ticks): static
    {
        return $this->with('ticks', $ticks);
    }
}
