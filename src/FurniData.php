<?php

declare(strict_types=1);

namespace Furni;

/**
 * What can be attached to a furni result with `->with(...)`:
 *
 * ```php
 * $item = $client->hotel(Hotel::NL)->furni()->with(FurniData::Names, FurniData::Revisions)->find('throne');
 * $item->revisions->revisionCount;           // no I/O: loaded by the terminal
 * ```
 *
 * The root is fetched first; relation requests are made only after it succeeded, concurrently,
 * deduplicated, from the cache when fresh. There is no "everything" case on purpose. New cases
 * arrive in minor releases; avoid exhaustive `match` over this enum.
 */
enum FurniData: string
{
    /** The full item (`detail`, `/furni/{cn}`). Free on `get()`/`find()`: the root already is it. Localized. */
    case Details = 'details';

    /** Name, description and numeric id on every hotel (`names`). Hotel-independent: one request for all hotels. */
    case Names = 'names';

    /** The complete revision history (`revisions`), every page. Hotel-independent. */
    case Revisions = 'revisions';

    /** Crafting context (`recipes`); a hotel context adds valuations. */
    case Recipes = 'recipes';

    /** Every bundle containing the item (`bundles`), every page. Localized. */
    case Bundles = 'bundles';

    /** Crackable context (`loot`): the loot table of a container, and containers dropping it. Localized. */
    case Loot = 'loot';

    /**
     * The wearable detail (`clothing`, `/clothing/{cn}`). Not applicable, and never requested,
     * unless the item's own `is_clothing` capability is true. Localized.
     */
    case Clothing = 'clothing';

    /**
     * The item's price head on the context's hotel (`market`, `/furni/{cn}/market?hotel=`): read it
     * with `$item->market->head()`, null when never priced there. One request per item; hotel
     * contexts only (each hotel is its own economy), refused before any request otherwise.
     */
    case Market = 'market';
}
