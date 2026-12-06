<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Enums\LootSource;
use Furni\Hydration\Reader;

/** A container's loot table. No table is ever published by the game; see {@see LootPack} for odds. */
final readonly class LootTable
{
    /**
     * @param list<LootPack> $packs
     */
    public function __construct(
        /** Wire `crack_count`: cracks needed to open. */
        public int $crackCount,
        /** Wire `unique_drops`: distinct items across all packs. */
        public int $uniqueDrops,
        public array $packs,
        public LootSource $source,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('crack_count'), $r->int('unique_drops'), $r->listOf('packs', LootPack::fromReader(...)), $r->enum('source', LootSource::class));
    }
}
