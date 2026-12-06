<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\FurniDetail;
use Furni\Execution\FanOut;
use Furni\Execution\Relations\FurniRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Furni\FurniItem;
use Furni\Support\Deadline;

/**
 * One exact lookup (`/furni/{cn}`), root first, then its relations. Built by `get()`, `find()`,
 * the multi-gets and item scopes; callers never hold one.
 *
 * @internal
 */
final class FurniLookup extends Query
{
    /** The item, or null when the root was not found and `$missingIsNull` (find). */
    public function lookup(bool $missingIsNull, ?FanOut $fanOut = null, ?Deadline $deadline = null): ?FurniItem
    {
        $found = $this->executeOne(FurniDetail::fromReader(...), $missingIsNull, $fanOut, $deadline);

        return $found === null ? null : new FurniItem($found[0], $found[2], $found[1]);
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return FurniRelations::registry();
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
