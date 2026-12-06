<?php

declare(strict_types=1);

namespace Furni\Data\Decor;

use Furni\Hydration\Reader;

/**
 * One grayscale pattern texture and the colours it comes in. `tex` is the name
 * `Render::roomTexture()` takes; a swatch is the texture times a colour's `hex`. Numbered variants of
 * one family (`groovy1`, `groovy2`) are distinct motifs.
 */
final readonly class DecorVariant
{
    /**
     * @param list<DecorColor> $colors
     */
    public function __construct(
        public string $tex,
        public int $texWidth,
        public int $texHeight,
        public array $colors,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('tex'), $r->int('tex_w'), $r->int('tex_h'), $r->listOf('colors', DecorColor::fromReader(...)));
    }
}
