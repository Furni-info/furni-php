<?php

declare(strict_types=1);

namespace Furni\Query\Badges;

use Furni\BadgeOwnerSort;
use Furni\Data\Badges\BadgeOwner;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;
use InvalidArgumentException;

/**
 * A badge's owner sample on one hotel: public profiles whose badge sets Furni.info collected, a
 * sample of a sample (`meta()->population`: `sampled`, `size` returned, `of` all public observed
 * owners). One bounded request, cost 1. Nobody observed is `KnownEmpty` (`no-observed-owners`); a
 * badge the hotel lacks serves no sample at all (`not_covered`, `badge-not-on-hotel`), which
 * `list()` throws as `DataUnavailableException`: never "nobody has it".
 */
final class BadgeOwnersQuery extends Query
{
    /** Orders the sample: `BadgeOwnerSort::…`, or the wire form. `Random` repeats until the freshness window moves. */
    public function sortBy(BadgeOwnerSort|string $sort): static
    {
        $wire = $sort instanceof BadgeOwnerSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('badges.owners'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** At most `n` owners (1–50; sent as `limit`). Without it the server's default (20) applies. */
    public function take(int $n): static
    {
        $max = Operations::get('badges.owners')->param('limit')->max ?? 50;
        if ($n < 1 || $n > $max) {
            throw new InvalidArgumentException(sprintf('An owner sample holds 1 to %d players; take(%d) is outside that.', $max, $n));
        }

        return $this->withSpec($this->spec->withTake($n));
    }

    /**
     * The sample, in the requested order (one request).
     *
     * @return ResultList<BadgeOwner>
     *
     * @throws \Furni\Exceptions\DataUnavailableException when the hotel lacks the badge (`badge-not-on-hotel`)
     */
    public function list(): ResultList
    {
        [$owners, $context] = self::items($this->execute(Terminal::List, $this->spec->take), static fn(Reader $r): BadgeOwner => BadgeOwner::fromReader($r));

        return new ResultList($owners, $context);
    }

    /** The first owner, or null: one request with `limit=1`. */
    public function first(): ?BadgeOwner
    {
        return $this->take(1)->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
