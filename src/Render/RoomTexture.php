<?php

declare(strict_types=1);

namespace Furni\Render;

use InvalidArgumentException;

/**
 * A room pattern texture (09-render `GET /v1/render/room/textures/{name}.png`): the flat
 * grayscale bitmap behind a floor pattern, a wallpaper pattern or a landscape layer, for clients
 * that tint it themselves with the catalogue's `hex`. Keyless, cost 0, `image/png` unmodified. Not
 * a render route: there is no scale and no format.
 *
 * `name` is exactly a `tex` of the decor catalogue (`$client->roomDecor()->get()`), a landscape
 * scene's `layers` entry or a `sprites` entry; the server serves only names the catalogue lists
 * (anything else is `404 not-found`).
 *
 * ```php
 * echo $client->render()->roomTexture($decor->floor[0]->variants[0]->tex)->url();
 * ```
 */
final readonly class RoomTexture implements ImageUrl
{
    /** @internal use {@see Render::roomTexture()} */
    public function __construct(private string $baseUrl, private string $name)
    {
        if (preg_match('/^[a-z0-9_]{1,96}$/', $name) !== 1) {
            throw new InvalidArgumentException('A room texture name is 1-96 lowercase letters, digits and underscores, exactly as the decor catalogue lists it.');
        }
    }

    public function url(): string
    {
        return $this->baseUrl.'/render/room/textures/'.$this->name.'.png';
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
