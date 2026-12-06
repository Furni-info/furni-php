<?php

declare(strict_types=1);

namespace Furni\Data\Figures;

use Furni\Enums\Gender;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * One set of the figure data (`/figures/sets`): what a figure string's `hr-828-45` segment names
 * (`type` `hr`, `setId` 828). `(type, setId)` is the row's identity. The flags are the figure
 * data's own.
 */
final readonly class FigureSet
{
    /**
     * @param list<string>        $hiddenLayers part types the set hides when worn
     * @param list<FigureSetPart> $parts        the drawn layers, in the figure data's order
     * @param list<Ref>           $catalogue    the clothing items that grant the set (no names: join with `->clothing()`); empty for a default set or one no item grants
     */
    public function __construct(
        /** The part type (`hr`, `ch`, …, including `pt` and `mc`). */
        public string $type,
        public int $setId,
        public Gender $gender,
        /** A {@see FigurePalette::$id}: where the set's colours come from. */
        public int $paletteId,
        /** Offered in the editor. */
        public bool $selectable,
        public bool $preselectable,
        public bool $sellable,
        /** Needs Habbo Club. */
        public bool $club,
        public bool $colorable,
        /** How many colours the set takes. */
        public int $colorSlots,
        public array $hiddenLayers,
        public array $parts,
        public array $catalogue,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            type: $r->string('type'),
            setId: $r->int('set_id'),
            gender: $r->enum('gender', Gender::class),
            paletteId: $r->int('palette_id'),
            selectable: $r->bool('selectable'),
            preselectable: $r->bool('preselectable'),
            sellable: $r->bool('sellable'),
            club: $r->bool('club'),
            colorable: $r->bool('colorable'),
            colorSlots: $r->int('color_slots'),
            hiddenLayers: $r->stringList('hidden_layers'),
            parts: $r->listOf('parts', FigureSetPart::fromReader(...)),
            catalogue: $r->listOf('catalogue', Ref::fromReader(...)),
        );
    }
}
