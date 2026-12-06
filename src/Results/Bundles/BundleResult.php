<?php

declare(strict_types=1);

namespace Furni\Results\Bundles;

use Furni\BundleData;
use Furni\Data\Bundles\BundleDetail;
use Furni\Results\Aggregate;
use Furni\Results\HasRelations;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * Any room bundle result: the exact lookup (`Bundle`) or an entry of the bundle list
 * (`BundleEntry`). The card fields are read from the result's own root; the one relation,
 * `detail` (`BundleData::Details`), reads the same on both and never makes a request.
 *
 * @property-read BundleDetail $detail `BundleData::Details` (the root on a `Bundle`)
 */
abstract readonly class BundleResult extends Aggregate
{
    use HasRelations;

    /**
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        /** The canonical id. */
        public string $code,
        /** Localized to the context's hotel. */
        public string $name,
        ResultContext $context,
        array $relations,
    ) {
        parent::__construct($context);
        $this->relations = self::indexRelations($relations);
    }

    /** @return array<string, \UnitEnum> */
    protected static function relationKeys(): array
    {
        return ['detail' => BundleData::Details];
    }

    protected function relationEntity(): string
    {
        return "bundle \"{$this->code}\"";
    }
}
