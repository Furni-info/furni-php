<?php

declare(strict_types=1);

namespace Furni\Data\Figures;

use Furni\Hydration\Reader;

/** One colour of a palette: `id` is what a figure string carries. */
final readonly class FigureColor
{
    public function __construct(
        public int $id,
        /** RRGGBB, upper case, no `#`. */
        public string $hex,
        /** The display order within the palette. */
        public int $index,
        /** Needs Habbo Club. */
        public bool $club,
        public bool $selectable,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('id'), $r->string('hex'), $r->int('index'), $r->bool('club'), $r->bool('selectable'));
    }
}
