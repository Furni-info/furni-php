<?php

declare(strict_types=1);

namespace Furni\Query\Search;

use Furni\Operations\Operations;
use InvalidArgumentException;

/**
 * What every search shares: one bounded, ranked list (1–25 hits, no cursor), in the server's
 * order. Never re-sort it: the ranking weighs more than the score.
 *
 * @internal
 */
trait BoundedSearch
{
    /** At most `n` hits (1–25; sent as `limit`). Without it the server's default (10) applies. */
    public function take(int $n): static
    {
        $max = Operations::get($this->spec->operation)->param('limit')->max ?? 25;
        if ($n < 1 || $n > $max) {
            throw new InvalidArgumentException(sprintf('A search returns 1 to %d hits; take(%d) is outside that.', $max, $n));
        }

        return $this->withSpec($this->spec->withTake($n));
    }
}
