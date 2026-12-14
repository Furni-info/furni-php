<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\SimilarItem;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;
use InvalidArgumentException;

/**
 * `furni.similar`: `$nl->furni()->item('throne')->similar()->take(5)->list()`. Items that resemble this
 * one by line, category, price band and what is listed alongside it, best first, each with the
 * `reasons` it earned. A bounded list (1–25, default 10), not a page.
 *
 * On a hotel context the ranking is price-aware, each item carries its `price` there and names are
 * localized. Without a hotel `price` is null. One request, cost 2. An item with nothing similar is an
 * empty list (`emptiness()` is `KnownEmpty`, `no-similar-items`); an unknown classname is a `NotFoundException`.
 *
 * @since 1.0.0-beta.2
 */
final class SimilarQuery extends Query
{
    /** At most `n` items (1–25; sent as `limit`). Without it the server's default (10) applies. */
    public function take(int $n): static
    {
        $max = Operations::get('furni.similar')->param('limit')->max ?? 25;
        if ($n < 1 || $n > $max) {
            throw new InvalidArgumentException(sprintf('similar() returns 1 to %d items; take(%d) is outside that.', $max, $n));
        }

        return $this->withSpec($this->spec->withTake($n));
    }

    /**
     * The similar items, best first (one request).
     *
     * @return ResultList<SimilarItem>
     */
    public function list(): ResultList
    {
        [$items, $context] = self::items($this->execute(Terminal::List, $this->spec->take), static fn(Reader $r): SimilarItem => SimilarItem::fromReader($r));

        return new ResultList($items, $context);
    }

    /** The most similar item, or null when nothing is similar: one request with `limit=1`. */
    public function first(): ?SimilarItem
    {
        return $this->take(1)->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
