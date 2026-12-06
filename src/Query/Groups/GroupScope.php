<?php

declare(strict_types=1);

namespace Furni\Query\Groups;

use Furni\Context\QueryContext;
use Furni\Data\Groups\GroupDetail;
use Furni\Hotel;
use Furni\Query\FetchOne;
use Furni\Query\QuerySpec;

/** One group (`->groups()->item($groupId)`): names it without fetching anything. */
final class GroupScope
{
    /** @internal */
    public function __construct(
        private readonly QueryContext $context,
        public readonly Hotel $hotel,
        /** The `group_id` this scope names. */
        public readonly string $groupId,
    ) {}

    /**
     * The group, with the counts of its last complete walk (null until one exists).
     *
     * @throws \Furni\Exceptions\NotFoundException when the group was never discovered
     */
    public function get(): GroupDetail
    {
        return (new FetchOne($this->context, $this->spec('groups.show')))->get(GroupDetail::fromReader(...));
    }

    /** Like `get()`, but null when the group is not known (404). */
    public function find(): ?GroupDetail
    {
        return (new FetchOne($this->context, $this->spec('groups.show')))->find(GroupDetail::fromReader(...));
    }

    public function members(): MembersQuery
    {
        return new MembersQuery($this->context, $this->spec('groups.members'));
    }

    private function spec(string $operation): QuerySpec
    {
        return new QuerySpec($operation, ['hotel' => $this->hotel->value, 'id' => $this->groupId]);
    }
}
