<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\Category;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;

/**
 * `->furni()->categories()`: the catalogue categories with their item counts. Bounded (about 36
 * rows, no pagination), so `list()` is one request. On a hotel context the counts cover only the
 * items that hotel carries.
 */
final class CategoriesQuery extends Query
{
    /**
     * Every category (one request).
     *
     * @return ResultList<Category>
     */
    public function list(): ResultList
    {
        [$items, $context] = self::items($this->execute(Terminal::List), static fn($r): Category => Category::fromReader($r));

        return new ResultList($items, $context);
    }

    /** The first category, from the same single request (the endpoint takes no limit). */
    public function first(): ?Category
    {
        return $this->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
