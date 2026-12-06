<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Hydration\Reader;

/** The palette a wearable's colours come from; colour ids are what figure encoding takes. */
final readonly class ClothingPalette
{
    /**
     * @param list<PaletteColor> $colors
     */
    public function __construct(
        public int $id,
        public bool $colorable,
        public array $colors,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('id'), $r->bool('colorable'), $r->listOf('colors', PaletteColor::fromReader(...)));
    }
}
