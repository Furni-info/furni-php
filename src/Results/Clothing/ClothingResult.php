<?php

declare(strict_types=1);

namespace Furni\Results\Clothing;

use Furni\ClothingData;
use Furni\Data\Clothing\ClothingDetail;
use Furni\Enums\Gender;
use Furni\Hotel;
use Furni\Results\Aggregate;
use Furni\Results\HasRelations;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * Any wearable result: the exact lookup (`ClothingItem`) or an entry of the clothing list
 * (`ClothingEntry`). The card fields are read from the result's own root; the one relation,
 * `detail` (`ClothingData::Details`), reads the same on both and never makes a request.
 *
 * @property-read ClothingDetail $detail `ClothingData::Details` (the root on a `ClothingItem`)
 */
abstract readonly class ClothingResult extends Aggregate
{
    use HasRelations;

    /**
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public string $classname,
        /** Localized to the context's hotel. */
        public ?string $name,
        /** Wire `name_hotel`: the locale `name` actually uses. */
        public ?Hotel $nameHotel,
        /** The gender the item is declared for; `U` is unisex. */
        public Gender $gender,
        ResultContext $context,
        array $relations,
    ) {
        parent::__construct($context);
        $this->relations = self::indexRelations($relations);
    }

    /** @return array<string, \UnitEnum> */
    protected static function relationKeys(): array
    {
        return ['detail' => ClothingData::Details];
    }

    protected function relationEntity(): string
    {
        return "clothing \"{$this->classname}\"";
    }
}
