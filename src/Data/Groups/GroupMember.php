<?php

declare(strict_types=1);

namespace Furni\Data\Groups;

use DateTimeImmutable;
use Furni\Data\Users\UserRef;
use Furni\Hydration\Reader;

/**
 * One member of a group (`/groups/{id}/members`). Private members appear with their basic card.
 *
 * `memberAccountCreatedAt` is the member's **account** creation date as Habbo lists it, never a
 * join date (Habbo publishes none). `since` is Furni.info's first sighting of the membership.
 */
final readonly class GroupMember
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public UserRef $user,
        public bool $isAdmin,
        public ?DateTimeImmutable $memberAccountCreatedAt,
        public DateTimeImmutable $since,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(UserRef::fromReader($r->object('user')), $r->bool('is_admin'), $r->nullableTimestamp('member_account_created_at'), $r->timestamp('since'), $r->data());
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
