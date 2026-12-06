<?php

declare(strict_types=1);

namespace Furni;

/** The documented sorts of `shop.offers`. Ties break on `offer_id`. */
enum ShopOfferSort: string
{
    /** by the offer's lowest page id (the default): catalogue order within one publication. */
    case Page = 'page';

    /** cheapest in credits first. */
    case Credits = 'credits';

    /** dearest in credits first. */
    case CreditsDesc = '-credits';

    /** by offer name. */
    case Name = 'name';
}
