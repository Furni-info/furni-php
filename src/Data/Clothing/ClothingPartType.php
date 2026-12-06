<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Hydration\Reader;

/**
 * One figure part type (`/clothing/parts`): its code, display name and wardrobe section.
 * `basePart` marks body parts that exist without any item (a head, a body): they are not clothing
 * and have no classname.
 */
final readonly class ClothingPartType
{
    public function __construct(
        /** The part code (`hr`, `ch`, `ha`, …). */
        public string $part,
        public string $name,
        public string $section,
        /** Wire `base_part`. */
        public bool $basePart,
        public bool $colorable,
        /** Wire `palette_id`: the palette the part type's sets use by default (see `->figures()->palettes()`); null when the figure data gives the type none. */
        public ?int $paletteId,
        /** Wire `mandatory.M`: a male figure must carry a set of this type. */
        public bool $mandatoryMale,
        /** Wire `mandatory.F`: a female figure must carry a set of this type. */
        public bool $mandatoryFemale,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $mandatory = $r->object('mandatory');

        return new self($r->string('part'), $r->string('name'), $r->string('section'), $r->bool('base_part'), $r->bool('colorable'), $r->nullableInt('palette_id'), $mandatory->bool('M'), $mandatory->bool('F'));
    }
}
