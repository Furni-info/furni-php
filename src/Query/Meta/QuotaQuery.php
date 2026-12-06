<?php

declare(strict_types=1);

namespace Furni\Query\Meta;

use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Meta\Quota;

/**
 * `$client->meta()->quota()`: the authoritative budget picture. Keyed, cost 0, never cached:
 * every `get()` is a request. For a free local reading use `$client->rateLimits`.
 */
final class QuotaQuery extends Query
{
    public function get(): Quota
    {
        return self::object($this->execute(Terminal::Get), Quota::fromReader(...));
    }
}
