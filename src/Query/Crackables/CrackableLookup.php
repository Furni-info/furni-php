<?php

declare(strict_types=1);

namespace Furni\Query\Crackables;

use Furni\Data\Crackables\CrackableDetail;
use Furni\Execution\FanOut;
use Furni\Execution\Relations\CatalogueRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Crackables\Crackable;
use Furni\Support\Deadline;

/**
 * One exact lookup (`crackables.show`), root first, then its relations. Built by `get()`, `find()`
 * and the multi-gets; callers never hold one.
 *
 * @internal
 */
final class CrackableLookup extends Query
{
    /** The result, or null when the root was not found and `$missingIsNull` (find). */
    public function lookup(bool $missingIsNull, ?FanOut $fanOut = null, ?Deadline $deadline = null): ?Crackable
    {
        $found = $this->executeOne(CrackableDetail::fromReader(...), $missingIsNull, $fanOut, $deadline);

        return $found === null ? null : new Crackable($found[0], $found[2], $found[1]);
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return CatalogueRelations::crackables();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::Get;
    }

    protected function rootMax(): int
    {
        return 1;
    }
}
