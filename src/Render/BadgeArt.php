<?php

declare(strict_types=1);

namespace Furni\Render;

use InvalidArgumentException;

/**
 * A badge's art (07-badges `GET /v1/badges/{code}/image`): keyless, cost 0, the game's own bytes.
 * Not a render route: there is no scale and no webp, and the one option is `format`
 * ({@see BadgeArtFormat}). Without it the server answers the art's own format (gif when it is a
 * gif, png when that is the only art); a `format` the code has no art in is a 404, never a
 * substitution. A known code while the API holds no art mirror is `503 unavailable`.
 *
 * ```php
 * echo $client->render()->badge('ACH_Login1')->url();
 * ```
 */
final readonly class BadgeArt implements ImageUrl
{
    /** @internal use {@see Render::badge()} */
    public function __construct(private string $baseUrl, private string $code, private ?BadgeArtFormat $format = null)
    {
        if ($code === '') {
            throw new InvalidArgumentException('A badge code is required.');
        }
    }

    /** Asks for one format; a code with no art in it is `not-found`. */
    public function format(?BadgeArtFormat $format): self
    {
        return new self($this->baseUrl, $this->code, $format);
    }

    public function url(): string
    {
        return $this->baseUrl.'/badges/'.rawurlencode($this->code).'/image'.($this->format === null ? '' : '?format='.$this->format->value);
    }

    public function body(): ?string
    {
        return null;
    }

    public function __toString(): string
    {
        return $this->url();
    }
}
