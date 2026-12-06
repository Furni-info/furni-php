<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Market\FurniMarket;

/**
 * `->furni()->item('throne')->market()`'s price heads: one per hotel on which the item has ever
 * had one. From the client, every hotel; from a hotel context, that hotel only (`?hotel=`, a
 * filter: the answer then holds at most one head).
 *
 * @internal built by {@see FurniMarketScope::get()}
 */
final class FurniMarketQuery extends Query
{
    /** @throws \Furni\Exceptions\NotFoundException when the item does not exist */
    public function get(): FurniMarket
    {
        return self::object($this->execute(Terminal::Get), FurniMarket::fromReader(...));
    }
}
