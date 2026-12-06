<?php

declare(strict_types=1);

namespace Furni\Results\Bundles;

use Furni\BundleData;
use Furni\Data\Bundles\BundleDetail;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * A room bundle found by exact lookup (`get()`/`find()` by code): its full `detail`.
 * `BundleData::Details` is always loaded here (the root is the detail) and never costs a request.
 */
final readonly class Bundle extends BundleResult
{
    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public BundleDetail $detail,
        ResultContext $context,
        array $relations = [],
    ) {
        if (array_filter($relations, static fn(Relation $r): bool => $r->key === BundleData::Details) === []) {
            $relations[] = Relation::loaded(BundleData::Details, "bundle \"{$detail->code}\"", $detail, $detail->meta(), $detail->response());
        }
        parent::__construct($detail->code, $detail->name, $context, array_values($relations));
    }
}
