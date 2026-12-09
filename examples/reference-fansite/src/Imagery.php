<?php

declare(strict_types=1);

namespace FurniClub;

use Furni\Render\Render;
use Furni\Render\Room\RoomSpec;
use Throwable;

/**
 * Where furni pictures come from: the SDK's `render()` builders, at the API's own host. The visitor's
 * browser fetches these images directly: they are keyless, not SDK requests, cost no quota, and are not
 * cached by this site. With `images => 'off'` every picture is a placeholder.
 *
 * Every image has a placeholder fallback (`public/assets/site.js`) for when a render fails.
 */
final class Imagery
{
    public function __construct(private readonly ?string $base) {}

    public function enabled(): bool
    {
        return $this->base !== null;
    }

    /** A furni's picture as the catalogue shows it (a still webp); `$scale` 2 asks for crisp double-size pixels. */
    public function furni(string $classname, int $scale = 1): ?string
    {
        return $this->base === null ? null : Render::at($this->base)->furni($classname)->scale($scale)->url();
    }

    /** The furni placed in a small auto-built room: the renderer's "showcase". */
    public function showcase(string $classname): ?string
    {
        return $this->base === null ? null : Render::at($this->base)->showcase($classname)->url();
    }

    /** A room drawn from a spec (base64url JSON), for illustrations; null for a spec the SDK can't read. */
    public function room(string $spec): ?string
    {
        if ($this->base === null) {
            return null;
        }
        try {
            $json = base64_decode(strtr($spec, '-_', '+/'), true);
            $array = $json === false ? null : json_decode($json, true, 16, JSON_THROW_ON_ERROR);

            return is_array($array) ? Render::at($this->base)->room(RoomSpec::fromArray($array))->scale(2)->url() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** The origin to allow in the Content-Security-Policy, or null. */
    public function origin(): ?string
    {
        if ($this->base === null) {
            return null;
        }
        $scheme = parse_url($this->base, PHP_URL_SCHEME);
        $host = parse_url($this->base, PHP_URL_HOST);

        return is_string($scheme) && is_string($host) ? $scheme.'://'.$host : null;
    }
}
