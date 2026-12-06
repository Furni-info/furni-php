<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\LtdLine;
use Furni\Hydration\Reader;
use Furni\LtdSort;
use Furni\Meta\Ref;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Furni\FurniQuery;
use Furni\Results\Furni\FurniResult;

/**
 * The modifiers and rows of market.ltd, shared by its unbounded and bounded queries.
 *
 * @internal
 */
trait LtdModifiers
{
    /**
     * Narrows the registry; calls merge, null means "not set".
     *
     * @param string|Ref|FurniResult|null $classname one line
     * @param bool|null                   $openOnly  lines with at least one serial open now
     */
    public function filter(string|Ref|FurniResult|null $classname = null, ?bool $openOnly = null): static
    {
        return $this->filtered(['classname' => $classname === null ? null : FurniQuery::classnameOf($classname), 'open_only' => $openOnly]);
    }

    /** Orders the registry: `LtdSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(LtdSort|string $sort): static
    {
        $wire = $sort instanceof LtdSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('market.ltd'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    protected function row(Reader $r): LtdLine
    {
        return LtdLine::fromReader($r);
    }
}
