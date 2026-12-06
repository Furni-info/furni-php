<?php

declare(strict_types=1);

namespace Furni\Query\Decor;

use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Decor\RoomDecor;

/**
 * `$client->roomDecor()`: the room decor catalogue. One request, keyless, cost 0, global (no
 * hotel); the answer changes with the room-content generation, so cache it.
 *
 * ```php
 * $decor = $client->roomDecor()->get();
 * foreach ($decor->floor as $category) { echo $category->label, ': ', count($category->variants), "\n"; }
 * ```
 */
final class RoomDecorQuery extends Query
{
    public function get(): RoomDecor
    {
        return self::object($this->execute(Terminal::Action), RoomDecor::fromReader(...));
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::Action;
    }
}
