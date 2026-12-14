<?php

declare(strict_types=1);

namespace Furni\Query\Search;

use Furni\Enums\SearchKind;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Query\Query;
use Furni\Results\ResultContext;
use Furni\Results\Search\HotelSearch;
use InvalidArgumentException;

/**
 * `hotels.search`: one call for a search box, `$nl->search('ana')->get()`. The best few matches of each
 * kind (users, groups, rooms, furni, badges) for one hotel, grouped by kind. It replaces up to five
 * requests with one, never costs more than the dearest kind's own search plus one (1 to 3), and is the
 * way to fill a search box; the per-kind searches stay the way to see more.
 *
 * ```php
 * $result = $nl->search('ana')->types(SearchKind::Users, SearchKind::Rooms)->take(3)->get();
 * foreach ($result->users?->items ?? [] as $hit) { … }
 * $result->unavailable();   // kinds that failed or ran out of time; the call itself still succeeded
 * ```
 *
 * `q` is 2–80 characters. A kind whose own search takes less (users 30, groups and rooms 60) answers
 * with an empty section for a longer text. There is no ranking across kinds. A failed kind never fails
 * the call (see {@see HotelSearch::unavailable()}); only every kind failing does, as a
 * `TemporarilyUnavailableException`.
 *
 * @since 1.0.0-beta.2
 */
final class HotelSearchQuery extends Query
{
    /**
     * Only these kinds (the default is all five). Calls replace each other; duplicates are ignored and
     * the order does not matter.
     */
    public function types(SearchKind ...$kinds): static
    {
        if ($kinds === []) {
            throw new InvalidArgumentException('types() needs at least one SearchKind; leave it out for all five.');
        }

        return $this->withSpec($this->spec->withFilters(['types' => $kinds]));
    }

    /** At most `n` hits per kind (1–10; sent as `limit`). Without it the server's default (5) applies. */
    public function take(int $n): static
    {
        $max = Operations::get('hotels.search')->param('limit')->max ?? 10;
        if ($n < 1 || $n > $max) {
            throw new InvalidArgumentException(sprintf('A hotel search returns 1 to %d hits per kind; take(%d) is outside that.', $max, $n));
        }

        return $this->withSpec($this->spec->withFilters(['limit' => $n]));
    }

    /**
     * The answer: one request.
     *
     * @throws \Furni\Exceptions\InvalidParameterException when `q` is shorter than two or longer than 80 characters
     * @throws \Furni\Exceptions\TemporarilyUnavailableException when every requested kind failed
     */
    public function get(): HotelSearch
    {
        return ($this->executeOne(static fn(Reader $r, ResultContext $context): HotelSearch => HotelSearch::fromReader($r, $context)) ?? throw new \LogicException('get() never returns null.'))[0];
    }
}
