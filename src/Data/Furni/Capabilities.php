<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/**
 * The full capability set of an item, authoritative about the entity. Each flag
 * says whether a subresource holds data; the SDK still asks the server for a requested relation
 * even when a flag is false (a `known_empty` answer carries its own meta).
 */
final readonly class Capabilities
{
    public function __construct(
        public bool $tradeable,
        public bool $rare,
        public bool $ltd,
        /** The item is part of Habbo's NFT range (classname starts `nft_`, or Habbo's data marks it). It does not say the item is traded or priced anywhere. */
        public bool $nft,
        /** Wire `wall_item`. */
        public bool $wallItem,
        /** `/loot` has a loot table. */
        public bool $crackable,
        /** Wire `dropped_from_crackable`: `/loot` lists containers. */
        public bool $droppedFromCrackable,
        /** `/recipes` has an output recipe. */
        public bool $craftable,
        /** Wire `crafting_table`: `/recipes` has table recipes. */
        public bool $craftingTable,
        /** Wire `crafting_ingredient`: `/recipes` has ingredient uses. */
        public bool $craftingIngredient,
        /** Wire `in_bundles`: `/bundles` is non-empty. */
        public bool $inBundles,
        /** Wire `has_revisions`: `/revisions` has more than the baseline. */
        public bool $hasRevisions,
        /** Wire `has_visual`. */
        public bool $hasVisual,
        /** Wire `is_clothing`: `/clothing/{cn}` exists. */
        public bool $isClothing,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            $r->bool('tradeable'),
            $r->bool('rare'),
            $r->bool('ltd'),
            $r->bool('nft'),
            $r->bool('wall_item'),
            $r->bool('crackable'),
            $r->bool('dropped_from_crackable'),
            $r->bool('craftable'),
            $r->bool('crafting_table'),
            $r->bool('crafting_ingredient'),
            $r->bool('in_bundles'),
            $r->bool('has_revisions'),
            $r->bool('has_visual'),
            $r->bool('is_clothing'),
        );
    }
}
