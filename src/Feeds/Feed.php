<?php

declare(strict_types=1);

namespace Furni\Feeds;

/** A feed: one chain per feed and hotel. */
enum Feed: string
{
    /** The market log (`/market/events`'s events). */
    case MarketEvents = 'market_events';

    /** The activity ticker (`/activity`'s events, public profiles only). */
    case Activity = 'activity';
}
