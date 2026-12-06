<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\RecipeContext;
use Furni\Query\Query;
use Furni\Query\Terminal;

/**
 * `->furni()->item('throne')->recipes()`: the item's crafting context. On a hotel context every
 * recipe carries a valuation on that hotel and names are localized.
 */
final class RecipeContextQuery extends Query
{
    /** @throws \Furni\Exceptions\NotFoundException when the item does not exist */
    public function get(): RecipeContext
    {
        return self::object($this->execute(Terminal::Get), RecipeContext::fromReader(...));
    }
}
