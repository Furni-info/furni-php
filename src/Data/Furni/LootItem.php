<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/** One item in a loot pack. */
final readonly class LootItem
{
    public function __construct(
        public Ref $furni,
        public int $amount,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(Ref::fromReader($r->object('furni')), $r->int('amount'));
    }
}
