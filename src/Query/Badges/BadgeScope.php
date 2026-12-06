<?php

declare(strict_types=1);

namespace Furni\Query\Badges;

use Furni\Context\QueryContext;
use Furni\Query\QuerySpec;

/** `$client->hotel(…)->badges()->item($code)`: one badge on one hotel. Getting it makes no request. */
final class BadgeScope
{
    public function __construct(
        private readonly QueryContext $context,
        public readonly string $code,
    ) {}

    /** A bounded sample of the public players we've seen holding it (at most 50; cost 1). */
    public function owners(): BadgeOwnersQuery
    {
        return new BadgeOwnersQuery($this->context, new QuerySpec('badges.owners', ['code' => $this->code]));
    }
}
