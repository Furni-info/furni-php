<?php

declare(strict_types=1);

namespace Furni\Resources;

use Furni\Context\QueryContext;
use Furni\Data\Users\ResolvedUser;
use Furni\Hotel;
use Furni\Query\FetchOne;
use Furni\Query\QuerySpec;
use Furni\Query\Search\UserSearchQuery;
use Furni\Query\Users\UserScope;

/**
 * `$client->hotel(Hotel::NL)->users()`: the hotel's users. Users are per hotel, so this exists on a
 * hotel context only. Getting the resource makes no request.
 *
 * ```php
 * $users = $client->hotel(Hotel::NL)->users();
 * $resolved = $users->resolve('Example-Ana');          // the exact current name; NotFoundException otherwise
 * $users->item($resolved->habboId())->get();       // the profile
 * ```
 */
final class UsersResource
{
    /** @internal */
    public function __construct(
        private readonly QueryContext $context,
        public readonly Hotel $hotel,
    ) {}

    /**
     * A current name (exact, case-insensitive) to its user and card. A name Furni.info does not
     * hold is looked up live at Habbo: it costs more, spends one unit of the `upstream` budget, and
     * the result's `answeredLive()` is true. Search (fuzzy, former names) is another endpoint.
     *
     * @throws \Furni\Exceptions\NotFoundException when no user has that current name on the hotel
     */
    public function resolve(string $name): ResolvedUser
    {
        return (new FetchOne($this->context, $this->spec($name)))->get(ResolvedUser::fromReader(...));
    }

    /** Like `resolve()`, but null when no user has that current name (404). */
    public function find(string $name): ?ResolvedUser
    {
        return (new FetchOne($this->context, $this->spec($name)))->find(ResolvedUser::fromReader(...));
    }

    /** One user by `habbo_id`, for the profile and its subresources. No request. */
    public function item(string $habboId): UserScope
    {
        return new UserScope($this->context, $this->hotel, $habboId);
    }

    /** Fuzzy search on a current or former name, ranked by the server (1–25 hits, cost 2). */
    public function search(string $q): UserSearchQuery
    {
        return new UserSearchQuery($this->context, (new QuerySpec('users.search', ['hotel' => $this->hotel->value]))->withFilters(['q' => $q]));
    }

    private function spec(string $name): QuerySpec
    {
        return (new QuerySpec('users.resolve', ['hotel' => $this->hotel->value]))->withFilters(['name' => $name]);
    }
}
