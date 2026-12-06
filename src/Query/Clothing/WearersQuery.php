<?php

declare(strict_types=1);

namespace Furni\Query\Clothing;

use Furni\Data\Clothing\Wearer;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;
use Furni\WearerSort;
use InvalidArgumentException;

/**
 * An item's wearer sample on one hotel: public profiles currently observed wearing it
 * (`meta()->population`: `sampled`, `size` returned, `of` all public wearers). One bounded
 * request, cost 1; never worn is `KnownEmpty` (`never-observed-worn`). Each row's figure is as of
 * that player's last sighting.
 */
final class WearersQuery extends Query
{
    /** Orders the sample: `WearerSort::…`, or the wire form. `Random` repeats until the freshness window moves. */
    public function sortBy(WearerSort|string $sort): static
    {
        $wire = $sort instanceof WearerSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('clothing.wearers'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** At most `n` wearers (1–50; sent as `limit`). Without it the server's default (20) applies. */
    public function take(int $n): static
    {
        $max = Operations::get('clothing.wearers')->param('limit')->max ?? 50;
        if ($n < 1 || $n > $max) {
            throw new InvalidArgumentException(sprintf('A wearer sample holds 1 to %d players; take(%d) is outside that.', $max, $n));
        }

        return $this->withSpec($this->spec->withTake($n));
    }

    /** @return ResultList<Wearer> */
    public function list(): ResultList
    {
        [$wearers, $context] = self::items($this->execute(Terminal::List, $this->spec->take), static fn(Reader $r): Wearer => Wearer::fromReader($r));

        return new ResultList($wearers, $context);
    }

    /** The first wearer, or null: one request with `limit=1`. */
    public function first(): ?Wearer
    {
        return $this->take(1)->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
