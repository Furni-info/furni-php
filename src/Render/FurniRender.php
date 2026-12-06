<?php

declare(strict_types=1);

namespace Furni\Render;

use InvalidArgumentException;

/** `GET /v1/render/furni/{classname}`: one furni, a still or an animation, or the flat catalogue icon. */
final class FurniRender extends RenderUrl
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
        return 'furni/'.rawurlencode($this->classname);
    }

    /** The flat catalogue art (`size=icon`), not a downscaled render. */
    public function icon(): static
    {
        return $this->with('size', 'icon');
    }

    /** A pixel size (server default `64`). */
    public function size(int $pixels): static
    {
        return $this->with('size', $pixels);
    }

    /** `0`–`7`; an item lacking it snaps to the nearest declared direction (`X-Render-Direction`). */
    public function direction(int $direction): static
    {
        return $this->with('dir', $direction);
    }

    /** A state id, or `idle`/`active` (aliases `off`/`default`, `on`/`toggled`); anything else is `400 invalid-state`. */
    public function state(int|string|StateToken $state): static
    {
        return $this->with('state', self::stateToken($state instanceof StateToken ? $state->value : $state));
    }

    /** Freeze one timeline tick of the chosen state; out of range is `400 frame-out-of-range`. */
    public function frame(int $frame): static
    {
        if ($frame < 0) {
            throw new InvalidArgumentException('A frame is 0 or more (the server answers invalid-frame).');
        }

        return $this->with('frame', $frame);
    }

    public function shadow(bool $shadow): static
    {
        return $this->with('shadow', $shadow);
    }

    /** A fixed square canvas in px (static formats). */
    public function canvas(int $pixels): static
    {
        return $this->with('canvas', $pixels);
    }

    /** An archived revision's art (`GET /v1/furni/{classname}/revisions` lists them). */
    public function revision(int $revision): static
    {
        return $this->with('rev', $revision);
    }

    public function gifAlpha(GifAlpha $alpha): static
    {
        return $this->with('gifalpha', $alpha->value);
    }

    /** @internal */
    public static function stateToken(int|string $state): string
    {
        $state = (string) $state;
        if (preg_match('/^(?:\d+|idle|off|default|active|on|toggled)$/', $state) !== 1) {
            throw new InvalidArgumentException('A furni state is a number or one of idle, off, default, active, on, toggled (the server answers invalid-state).');
        }

        return $state;
    }
}
