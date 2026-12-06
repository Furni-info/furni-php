<?php

declare(strict_types=1);

namespace Furni;

/** The documented sorts of `shop.history`. Ties break on `offer_id`. */
enum ShopHistorySort: string
{
    /** the latest appearance first (the default). */
    case FirstSeenDesc = '-first_seen_at';

    /** the earliest appearance first. */
    case FirstSeen = 'first_seen_at';
}
