<?php

declare(strict_types=1);

namespace Furni\Query;

use Furni\Hydration\Reader;
use Furni\Results\ResultContext;

/**
 * One request for one object, hydrated by the caller: the `get()` / `find()` of resources whose
 * answer is a single object without relations (users, groups, rooms, achievements).
 *
 * @internal
 */
final class FetchOne extends Query
{
    /**
     * @template R of object
     *
     * @param \Closure(Reader, ResultContext): R $hydrate
     *
     * @return R
     */
    public function get(\Closure $hydrate): object
    {
        return ($this->executeOne($hydrate) ?? throw new \LogicException('get() never returns null.'))[0];
    }

    /**
     * Like `get()`, but null when the resource is not found (404). Anything else still throws.
     *
     * @template R of object
     *
     * @param \Closure(Reader, ResultContext): R $hydrate
     *
     * @return R|null
     */
    public function find(\Closure $hydrate): ?object
    {
        return $this->executeOne($hydrate, missingIsNull: true)[0] ?? null;
    }
}
