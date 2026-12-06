<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Data\Furni\FurniSummary;
use Furni\Hydration\Reader;

/** One row of a hotel's most-worn (or most-owned) list. */
final readonly class PopularEntry
{
    public function __construct(
        public int $rank,
        public FurniSummary $furni,
        public Popularity $popularity,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('rank'), FurniSummary::fromReader($r->object('furni')), Popularity::fromReader($r->object('popularity')));
    }
}
