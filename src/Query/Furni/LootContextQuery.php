<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\LootContext;
use Furni\Query\Query;
use Furni\Query\Terminal;

/** `->furni()->item('seaside_c26_chest')->loot()`: the item's crackable context; names localized on a hotel context. */
final class LootContextQuery extends Query
{
    /** @throws \Furni\Exceptions\NotFoundException when the item does not exist */
    public function get(): LootContext
    {
        return self::object($this->execute(Terminal::Get), LootContext::fromReader(...));
    }
}
