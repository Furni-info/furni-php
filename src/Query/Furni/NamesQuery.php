<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\FurniNames;
use Furni\Query\Query;
use Furni\Query\Terminal;

/**
 * `->furni()->item('throne')->names()`: the item's name, description and numeric id on every
 * hotel. Hotel-independent: one request answers for all hotels, and no hotel is sent even from a
 * hotel context.
 */
final class NamesQuery extends Query
{
    /** @throws \Furni\Exceptions\NotFoundException when the item does not exist */
    public function get(): FurniNames
    {
        return self::object($this->execute(Terminal::Get), FurniNames::fromReader(...));
    }
}
