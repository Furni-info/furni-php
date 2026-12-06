<?php

declare(strict_types=1);

namespace Furni\Data\Crackables;

use Furni\Data\Furni\LootTable;
use Furni\Enums\LootSource;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * One container's full loot table (`/crackables/{cn}`) and, on a hotel context, a valuation.
 *
 * Containers, packs and drops stay distinct: the table lists the packs a container can yield; a
 * pack's `probability` is null unless independently known (never inferred as equal odds), and
 * `observedDrops` is null in V1. The valuation prices pack **contents** — it is not an expected
 * return or a profit estimate, and the SDK computes none.
 */
final readonly class CrackableDetail extends Result
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public Ref $furni,
        /** Wire `crack_count`. */
        public int $crackCount,
        /** Wire `unique_drops`. */
        public int $uniqueDrops,
        /** Wire `pack_count`. */
        public int $packCount,
        public LootSource $source,
        /** Wire `observed_drops`: null in V1, never 0. */
        public ?int $observedDrops,
        /** Wire `loot_table`. */
        public LootTable $lootTable,
        public ?CrackableValuation $valuation,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            Ref::fromReader($r->object('furni')),
            $r->int('crack_count'),
            $r->int('unique_drops'),
            $r->int('pack_count'),
            $r->enum('source', LootSource::class),
            $r->nullableInt('observed_drops'),
            LootTable::fromReader($r->object('loot_table')),
            $r->has('valuation') ? CrackableValuation::fromReader($r->object('valuation')) : null,
            $r->data(),
            $context,
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
