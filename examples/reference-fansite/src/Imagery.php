<?php

declare(strict_types=1);

namespace FurniClub;

/**
 * Where furni pictures come from.
 *
 * This example does not use the SDK's render builders. With the Furni.info team's approval, the site can use Furni.info's **experimental,
 * public `/v0` renderer** (no API key; its responses say `X-Api-Unstable: true`). The visitor's
 * browser fetches these images directly: they are not SDK requests, they cost no quota, and they
 * are not cached by this site. With `images => 'off'` every picture is a placeholder.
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

    /** A furni's sprite as the catalogue shows it; `$scale` 2 asks the renderer for crisp double-size pixels. */
    public function furni(string $classname, int $scale = 1): ?string
    {
        return $this->base === null ? null : $this->base.'/furni/'.rawurlencode($classname).($scale > 1 ? '@'.$scale.'x' : '').'.png';
    }

    /** The furni placed in a small auto-built room: the renderer's "showcase". */
    public function showcase(string $classname): ?string
    {
        return $this->base === null ? null : $this->base.'/furni/'.rawurlencode($classname).'/room.png';
    }

    /** A room drawn from a RoomSpec (base64url JSON), for illustrations, at twice the pixel size. */
    public function room(string $spec): ?string
    {
        return $this->base === null ? null : $this->base.'/room@2x.png?'.http_build_query(['spec' => $spec]);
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
