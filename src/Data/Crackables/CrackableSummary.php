<?php

declare(strict_types=1);

namespace Furni\Data\Crackables;

use Furni\Enums\LootSource;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * A crackable container as the list returns it (schema 08 CrackableSummary).
 *
 * `observedDrops` is the number of observed openings: **always null in V1** (no openings are
 * observed), never 0. `source` says whether the pool was learned on NL (`Furni`) or comes from a
 * third-party archive (`ArchiveHabbodex`).
 */
final readonly class CrackableSummary
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        /** The container. */
        public Ref $furni,
        /** Wire `crack_count`: cracks needed to open. */
        public int $crackCount,
        /** Wire `unique_drops`: distinct items across all packs. */
        public int $uniqueDrops,
        /** Wire `pack_count`. */
        public int $packCount,
        public LootSource $source,
        /** Wire `observed_drops`. */
        public ?int $observedDrops,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(Ref::fromReader($r->object('furni')), $r->int('crack_count'), $r->int('unique_drops'), $r->int('pack_count'), $r->enum('source', LootSource::class), $r->nullableInt('observed_drops'), $r->data());
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
