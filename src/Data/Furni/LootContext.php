<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * An item's crackable context (`/furni/{cn}/loot`): its loot table when it is a container, and the
 * containers that can drop it. A meaningful object even when both are empty (`known_empty`,
 * `no-loot-relations`). Loot pools are learned on NL (see `meta()->coverage`).
 */
final readonly class LootContext extends Result
{
    /**
     * @param list<DropSource>        $dropsFrom
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public Ref $furni,
        /** Wire `is_crackable`: this item is a container. */
        public bool $isCrackable,
        /** Wire `loot_table`: null when the item is not a container. */
        public ?LootTable $lootTable,
        /** Wire `drops_from`: containers that can drop this item. */
        public array $dropsFrom,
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
            $r->bool('is_crackable'),
            $r->has('loot_table') ? LootTable::fromReader($r->object('loot_table')) : null,
            $r->listOf('drops_from', DropSource::fromReader(...)),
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
