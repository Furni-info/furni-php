<?php

declare(strict_types=1);

namespace Furni\Query\Insights;

use Furni\Data\Insights\MarketStats;
use Furni\Query\Query;
use Furni\Query\Terminal;

/**
 * `$client->hotel(…)->market()->stats()`: the hotel's headline numbers. Cost 1. `meta()->availability`
 * is `complete: false` (`history-acquisition-unverified`) while a closed day behind the sums lacks a
 * verified acquisition record (the sums are then lower bounds); `stale` is `stats-not-refreshed`.
 * `meta()->credits` lists the credit texts of the archived days the sums read, available to show
 * with them (not required).
 */
final class StatsQuery extends Query
{
    public function get(): MarketStats
    {
        return self::object($this->execute(Terminal::Get), MarketStats::fromReader(...));
    }
}
