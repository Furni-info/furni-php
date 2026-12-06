<?php

declare(strict_types=1);

namespace Furni\Data\Figures;

use Furni\Hydration\Reader;

/** A colour palette of the figure data (`/figures/palettes`); palette 1 holds the skin tones. */
final readonly class FigurePalette
{
    /** @param list<FigureColor> $colors in the figure data's order */
    public function __construct(
        public int $id,
        public array $colors,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('id'), $r->listOf('colors', FigureColor::fromReader(...)));
    }
}
