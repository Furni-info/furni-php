<?php

declare(strict_types=1);

namespace Furni\Query\Clothing;

use Furni\Context\QueryContext;
use Furni\Query\QuerySpec;

/** `$client->hotel(…)->clothing()->item($cn)`: one item's wear statistics on one hotel. Getting it makes no request. */
final class ClothingStatsScope
{
    public function __construct(
        private readonly QueryContext $context,
        public readonly string $classname,
    ) {}

    /** How many own and wear it, its rank in its part type, and its trend (cost 1). */
    public function popularity(): PopularityQuery
    {
        return new PopularityQuery($this->context, new QuerySpec('clothing.popularity', ['cn' => $this->classname]));
    }

    /** Which colourways are actually worn, most worn first (cost 1). */
    public function colors(): ColorsQuery
    {
        return new ColorsQuery($this->context, new QuerySpec('clothing.colors', ['cn' => $this->classname]));
    }

    /** A bounded sample of public players seen wearing it (at most 50; cost 1). */
    public function wearers(): WearersQuery
    {
        return new WearersQuery($this->context, new QuerySpec('clothing.wearers', ['cn' => $this->classname]));
    }
}
