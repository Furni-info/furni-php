<?php

declare(strict_types=1);

namespace Furni\Data\Decor;

use Furni\Hydration\Reader;

/** A landscape sky: `id` is the `{sky}` half of a `{sky}.{scene}` landscape id; `hex` is the background colour the room content states for it. `label` is generated (`Sky {id}`). */
final readonly class LandscapeSky
{
    public function __construct(
        public string $id,
        public string $label,
        public string $tex,
        public string $hex,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('id'), $r->string('label'), $r->string('tex'), $r->string('hex'));
    }
}
