<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Furni\ResolvedFurni;

/**
 * `/furni/resolve`: a hotel's numeric id to a classname. Built by `furni()->resolve($id)`.
 *
 * @internal
 */
final class ResolveQuery extends Query
{
    public function get(): ResolvedFurni
    {
        return self::object($this->execute(Terminal::Get), ResolvedFurni::fromReader(...));
    }
}
