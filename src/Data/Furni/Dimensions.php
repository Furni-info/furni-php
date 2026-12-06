<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/** An item's footprint: `x` and `y` in tiles, `z` its height, which may be fractional. */
final readonly class Dimensions
{
    public function __construct(
        public int $x,
        public int $y,
        public float $z,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('x'), $r->int('y'), $r->float('z'));
    }
}
