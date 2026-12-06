<?php

declare(strict_types=1);

namespace Furni\Query\Clothing;

use Furni\Data\Clothing\ColorStats;
use Furni\Operations\Operations;
use Furni\Query\Query;
use InvalidArgumentException;

/** `->clothing()->item($cn)->colors()`: the worn colourways, a bounded list (one request, cost 1). */
final class ColorsQuery extends Query
{
    /** At most `n` colourways (1–100; sent as `limit`). Without it the server's default (20) applies. */
    public function take(int $n): static
    {
        $max = Operations::get('clothing.colors')->param('limit')->max ?? 100;
        if ($n < 1 || $n > $max) {
            throw new InvalidArgumentException(sprintf('An item has 1 to %d colourways per answer; take(%d) is outside that.', $max, $n));
        }

        return $this->filtered(['limit' => $n]);
    }

    /**
     * The colourways.
     *
     * @throws \Furni\Exceptions\NotFoundException        when the item is unknown
     * @throws \Furni\Exceptions\DataUnavailableException when no block is served: `availability()` is
     *                                                     `KnownEmpty`, `not-colorable` (the item has one
     *                                                     colour) or `never-observed-worn`
     */
    public function get(): ColorStats
    {
        return ($this->executeOne(ColorStats::fromReader(...)) ?? throw new \LogicException('get() never returns null.'))[0];
    }
}
