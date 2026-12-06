<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Enums\LootSource;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/** A container that can drop the item. `probability` is null unless the source publishes it. */
final readonly class DropSource
{
    public function __construct(
        public Ref $container,
        /** Wire `crack_count`. */
        public int $crackCount,
        /** Wire `unique_drops`. */
        public int $uniqueDrops,
        public ?float $probability,
        public LootSource $source,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(Ref::fromReader($r->object('container')), $r->int('crack_count'), $r->int('unique_drops'), $r->nullableFloat('probability'), $r->enum('source', LootSource::class));
    }
}
