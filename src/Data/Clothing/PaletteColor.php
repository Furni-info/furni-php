<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Hydration\Reader;

/** A palette colour: its id and hex value (no `#`). */
final readonly class PaletteColor
{
    public function __construct(
        public int $id,
        public string $hex,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('id'), $r->string('hex'));
    }
}
