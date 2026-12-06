<?php

declare(strict_types=1);

namespace Furni\Results\Crackables;

use Furni\CrackableData;
use Furni\Data\Crackables\CrackableDetail;
use Furni\Meta\Ref;
use Furni\Results\Aggregate;
use Furni\Results\HasRelations;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * Any crackable container result: the exact lookup (`Crackable`) or an entry of the crackable list
 * (`CrackableEntry`). The card fields are read from the result's own root; the one relation,
 * `detail` (`CrackableData::Details`), reads the same on both and never makes a request.
 *
 * @property-read CrackableDetail $detail `CrackableData::Details` (the root on a `Crackable`)
 */
abstract readonly class CrackableResult extends Aggregate
{
    use HasRelations;

    /**
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        /** The container. */
        public Ref $furni,
        /** The container's classname (`furni->id`). */
        public string $classname,
        ResultContext $context,
        array $relations,
    ) {
        parent::__construct($context);
        $this->relations = self::indexRelations($relations);
    }

    /** @return array<string, \UnitEnum> */
    protected static function relationKeys(): array
    {
        return ['detail' => CrackableData::Details];
    }

    protected function relationEntity(): string
    {
        return "crackable \"{$this->classname}\"";
    }
}
