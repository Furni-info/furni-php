<?php

declare(strict_types=1);

namespace Furni\Render;

use Furni\Render\Options\PoseOptions;
use InvalidArgumentException;

/** `GET /v1/render/avatar/{figure}`: an avatar from a figure string, with the official imager's vocabulary and more. */
final class AvatarRender extends RenderUrl
{
    use PoseOptions;

    /** @internal */
    public function __construct(string $baseUrl, private readonly string $figure)
    {
        if (preg_match('/^[A-Za-z0-9.\-]+$/', $figure) !== 1) {
            throw new InvalidArgumentException('A figure string is letters, digits, dots and dashes (the server answers invalid-figure).');
        }
        parent::__construct($baseUrl);
    }

    protected function path(): string
    {
        return 'avatar/'.$this->figure;
    }

    /** The headshot crop (54×62 at 1×, a drop-in for the official imager); `overflow` grows it to include large hats and hair. */
    public function headOnly(bool $overflow = false): static
    {
        return $this->with('headonly', true)->with('overflow', $overflow ? 'show' : null);
    }

    /** Try-on: wear these items on the avatar. A `random` colour makes the render `no-store`. */
    public function wear(WearPiece ...$pieces): static
    {
        $random = array_filter($pieces, static fn(WearPiece $p): bool => $p->isRandom()) !== [];

        return $this->with('wear', $pieces === [] ? null : implode(',', array_map('strval', $pieces)))->markNoStore($random);
    }

    /** One worn section as its 64×64 wardrobe icon (`size=icon&part=`): a name (`hair`, `chest`) or key (`hr`, `ch`). */
    public function icon(string $part): static
    {
        if ($part === '' || preg_match('/^[A-Za-z]+$/', $part) !== 1) {
            throw new InvalidArgumentException('An icon part is a section name or key (the server answers invalid-part).');
        }

        return $this->with('size', 'icon')->with('part', $part);
    }
}
