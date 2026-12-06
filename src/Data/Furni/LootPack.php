<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/**
 * One pack a container can yield.
 *
 * - `probability` is null unless independently known; it is never inferred from pack counts.
 * - `observedDrops` is null when no opening was observed (always in V1). It is never 0 for
 *   "unknown": a null here is not "never dropped".
 */
final readonly class LootPack
{
    /**
     * @param list<LootItem> $items
     */
    public function __construct(
        public array $items,
        public ?float $probability,
        /** Wire `observed_drops`. */
        public ?int $observedDrops,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->listOf('items', LootItem::fromReader(...)), $r->nullableFloat('probability'), $r->nullableInt('observed_drops'));
    }
}
