<?php

declare(strict_types=1);

namespace Furni\Resources;

use Furni\Context\QueryContext;
use Furni\Data\Groups\GroupDetail;
use Furni\Data\Groups\ResolvedGroup;
use Furni\Hotel;
use Furni\Query\FetchOne;
use Furni\Query\Groups\GroupScope;
use Furni\Query\QuerySpec;
use Furni\Query\Search\GroupSearchQuery;

/**
 * `$client->hotel(Hotel::NL)->groups()`: the hotel's groups known to Furni.info (a group is known
 * once a tracked member was seen in it). Getting the resource makes no request.
 */
final class GroupsResource
{
    /** @internal */
    public function __construct(
        private readonly QueryContext $context,
        public readonly Hotel $hotel,
    ) {}

    /**
     * A group badge code to its group.
     *
     * @throws \Furni\Exceptions\NotFoundException when no discovered group has that badge
     */
    public function resolve(string $badge): ResolvedGroup
    {
        return (new FetchOne($this->context, $this->resolveSpec($badge)))->get(ResolvedGroup::fromReader(...));
    }

    /** One group by `group_id`, for its members. No request. */
    public function item(string $groupId): GroupScope
    {
        return new GroupScope($this->context, $this->hotel, $groupId);
    }

    /**
     * One group by `group_id`.
     *
     * @throws \Furni\Exceptions\NotFoundException when the group is not known
     */
    public function get(string $groupId): GroupDetail
    {
        return $this->item($groupId)->get();
    }

    /** Like `get()`, but null when the group is not known (404). */
    public function find(string $groupId): ?GroupDetail
    {
        return $this->item($groupId)->find();
    }

    /** Fuzzy search on a group name, ranked by the server (1–25 hits, cost 2). */
    public function search(string $q): GroupSearchQuery
    {
        return new GroupSearchQuery($this->context, (new QuerySpec('groups.search', ['hotel' => $this->hotel->value]))->withFilters(['q' => $q]));
    }

    private function resolveSpec(string $badge): QuerySpec
    {
        return (new QuerySpec('groups.resolve', ['hotel' => $this->hotel->value]))->withFilters(['badge' => $badge]);
    }
}
