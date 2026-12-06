<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Data\Groups\GroupSummary;
use Furni\Hydration\Reader;

/**
 * One group a user belongs to (`/users/{id}/groups`). `memberAccountCreatedAt` is the user's
 * account creation date as member lists show it, never a join date; `since` is the first sighting.
 */
final readonly class GroupMembership
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public GroupSummary $group,
        public bool $isAdmin,
        public ?DateTimeImmutable $memberAccountCreatedAt,
        public DateTimeImmutable $since,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(GroupSummary::fromReader($r->object('group')), $r->bool('is_admin'), $r->nullableTimestamp('member_account_created_at'), $r->timestamp('since'), $r->data());
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
