<?php

declare(strict_types=1);

namespace Furni\Query\Events;

use DateTimeInterface;
use Furni\Data\Users\Session;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `->users()->item($id)->sessions()`: a user's online sessions, newest first. Both ends are accurate
 * to one poll cycle. A user never in the presence set answers `not_collected`
 * (`presence-not-tracked`). Cost 1 per request.
 *
 * @extends PaginatedQuery<Session>
 */
final class SessionsQuery extends PaginatedQuery
{
    /** Sessions in this window (UTC, whole seconds); either bound may be null. */
    public function between(DateTimeInterface|string|null $from, DateTimeInterface|string|null $to = null): static
    {
        return $this->filtered(['from' => $from, 'to' => $to]);
    }

    /** At most `n` sessions: offers `list()`. */
    public function take(int $n): BoundedSessionsQuery
    {
        return new BoundedSessionsQuery($this->context, $this->bounded($n));
    }

    /**
     * @param int|null $limit 1–200; omitted: the server's default (50)
     *
     * @return Page<Session>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /** @return Stream<Session> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?Session
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): Session
    {
        return Session::fromReader($r);
    }
}
