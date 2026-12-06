<?php

declare(strict_types=1);

namespace Furni\Results\Crackables;

use Furni\CrackableData;
use Furni\Data\Crackables\CrackableDetail;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * A crackable container found by exact lookup (`get()`/`find()` by classname): its full `detail`.
 * `CrackableData::Details` is always loaded here (the root is the detail) and never costs a request.
 */
final readonly class Crackable extends CrackableResult
{
    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public CrackableDetail $detail,
        ResultContext $context,
        array $relations = [],
    ) {
        if (array_filter($relations, static fn(Relation $r): bool => $r->key === CrackableData::Details) === []) {
            $relations[] = Relation::loaded(CrackableData::Details, "crackable \"{$detail->furni->id}\"", $detail, $detail->meta(), $detail->response());
        }
        parent::__construct($detail->furni, $detail->furni->id, $context, array_values($relations));
    }
}
