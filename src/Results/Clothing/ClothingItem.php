<?php

declare(strict_types=1);

namespace Furni\Results\Clothing;

use Furni\ClothingData;
use Furni\Data\Clothing\ClothingDetail;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * A wearable found by exact lookup (`get()`/`find()` by classname): its full `detail`.
 * `ClothingData::Details` is always loaded here (the root is the detail) and never costs a request.
 */
final readonly class ClothingItem extends ClothingResult
{
    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public ClothingDetail $detail,
        ResultContext $context,
        array $relations = [],
    ) {
        if (array_filter($relations, static fn(Relation $r): bool => $r->key === ClothingData::Details) === []) {
            $relations[] = Relation::loaded(ClothingData::Details, "clothing \"{$detail->classname}\"", $detail, $detail->meta(), $detail->response());
        }
        parent::__construct($detail->classname, $detail->name, $detail->nameHotel, $detail->gender, $context, array_values($relations));
    }
}
