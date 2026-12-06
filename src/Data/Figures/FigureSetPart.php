<?php

declare(strict_types=1);

namespace Furni\Data\Figures;

use Furni\Hydration\Reader;

/** One drawn layer of a figure set. */
final readonly class FigureSetPart
{
    public function __construct(
        public string $part,
        /** The layer's own asset id, not the set's. */
        public int $id,
        /** Which of the set's colours the layer takes (0: none). */
        public int $colorIndex,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('part'), $r->int('id'), $r->int('color_index'));
    }
}
