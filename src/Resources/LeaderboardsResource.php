<?php

declare(strict_types=1);

namespace Furni\Resources;

use Furni\Board;
use Furni\Context\QueryContext;
use Furni\Hotel;
use Furni\Query\Insights\LeaderboardQuery;
use Furni\Query\QuerySpec;

/** `$client->hotel(…)->leaderboards()`: the hotel's named rankings. Getting it makes no request. */
final class LeaderboardsResource
{
    public function __construct(
        private readonly QueryContext $context,
        public readonly Hotel $hotel,
    ) {}

    /**
     * One board. A board the server does not know is a `NotFoundException` (a string reaches boards
     * newer than this SDK); `MostWornClothing` per part type is {@see mostWornClothing()}.
     */
    public function get(Board|string $board): LeaderboardQuery
    {
        return new LeaderboardQuery($this->context, new QuerySpec('insights.leaderboards', ['hotel' => $this->hotel->value, 'board' => $board instanceof Board ? $board->value : $board]));
    }

    /** The most-worn clothing board, optionally for one figure part type (the only board with a part filter). */
    public function mostWornClothing(?string $part = null): LeaderboardQuery
    {
        return new LeaderboardQuery($this->context, (new QuerySpec('insights.leaderboards', ['hotel' => $this->hotel->value, 'board' => Board::MostWornClothing->value]))->withFilters(['part' => $part]));
    }
}
