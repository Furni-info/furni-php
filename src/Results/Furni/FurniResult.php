<?php

declare(strict_types=1);

namespace Furni\Results\Furni;

use Furni\Data\Clothing\ClothingDetail;
use Furni\Data\Furni\BundleMemberships;
use Furni\Data\Furni\FurniDetail;
use Furni\Data\Furni\FurniNames;
use Furni\Data\Furni\LootContext;
use Furni\Data\Furni\RecipeContext;
use Furni\Data\Furni\RevisionHistory;
use Furni\Enums\FurniType;
use Furni\Enums\RefKind;
use Furni\FurniData;
use Furni\Hotel;
use Furni\Meta\Ref;
use Furni\Results\Aggregate;
use Furni\Results\HasRelations;
use Furni\Results\Market\FurniMarket;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * Any furni result — an exact lookup (`FurniItem`), a catalogue entry (`FurniEntry`) or a search
 * match (`FurniMatch`) — so one template renders them all:
 *
 * ```php
 * function furni_card(FurniResult $furni): string
 * {
 *     return sprintf('<a href="/furni/%s">%s</a>', rawurlencode($furni->classname), htmlspecialchars($furni->name));
 * }
 * ```
 *
 * The card fields are read from the result's own root, never merged or reconciled. Relations read
 * the same on every kind and never make a request:
 *
 * - `$furni->revisions` is the loaded value, or throws the state's exception
 *   (`RelationNotLoadedException` names the `with()` to add);
 * - `$furni->revisions ?? null` and `isset($furni->revisions)` never throw;
 * - `$furni->loaded(FurniData::Revisions)` and `$furni->relation(FurniData::Revisions)->state` inspect.
 *
 * @property-read FurniDetail       $detail    `FurniData::Details` (the root on a `FurniItem`)
 * @property-read FurniNames        $names     `FurniData::Names`
 * @property-read RevisionHistory   $revisions `FurniData::Revisions`
 * @property-read RecipeContext     $recipes   `FurniData::Recipes`
 * @property-read BundleMemberships $bundles   `FurniData::Bundles`
 * @property-read LootContext       $loot      `FurniData::Loot`
 * @property-read ClothingDetail    $clothing  `FurniData::Clothing`
 * @property-read FurniMarket       $market    `FurniData::Market` (`->head()`: the context hotel's PriceHead or null)
 */
abstract readonly class FurniResult extends Aggregate
{
    use HasRelations;

    /**
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public string $classname,
        /** Localized to the context's hotel, or the catalogue's authoritative language. */
        public ?string $name,
        /** Wire `name_hotel`: the locale `name` actually uses (a fallback shows here). */
        public ?Hotel $nameHotel,
        public FurniType $type,
        public string $category,
        /** The furniline, or null. */
        public ?string $line,
        ResultContext $context,
        array $relations,
    ) {
        parent::__construct($context);
        $this->relations = self::indexRelations($relations);
    }

    /** A reference for navigation; `->furni()->item($result)` also accepts the result itself. */
    public function ref(): Ref
    {
        return Ref::of($this->isClothing() ? RefKind::Clothing : RefKind::Furni, $this->classname, null, $this->name);
    }

    /** @return array<string, \UnitEnum> */
    protected static function relationKeys(): array
    {
        return [
            'detail' => FurniData::Details,
            'names' => FurniData::Names,
            'revisions' => FurniData::Revisions,
            'recipes' => FurniData::Recipes,
            'bundles' => FurniData::Bundles,
            'loot' => FurniData::Loot,
            'clothing' => FurniData::Clothing,
            'market' => FurniData::Market,
        ];
    }

    protected function relationEntity(): string
    {
        return "furni \"{$this->classname}\"";
    }

    /** The item's own `is_clothing` capability, from its root. */
    abstract protected function isClothing(): bool;
}
