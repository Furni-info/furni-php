<?php

declare(strict_types=1);

namespace Furni\Query\Clothing;

use Furni\Data\Clothing\ClothingPartType;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;

/**
 * `->clothing()->parts()`: the figure part types. Bounded (no pagination) and hotel-independent:
 * no hotel is sent, even from a hotel context. `basePart` marks body parts that are not clothing.
 */
final class ClothingPartsQuery extends Query
{
    /**
     * Every part type (one request).
     *
     * @return ResultList<ClothingPartType>
     */
    public function list(): ResultList
    {
        [$items, $context] = self::items($this->execute(Terminal::List), static fn($r): ClothingPartType => ClothingPartType::fromReader($r));

        return new ResultList($items, $context);
    }

    /** The first part type, from the same single request (the endpoint takes no limit). */
    public function first(): ?ClothingPartType
    {
        return $this->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
