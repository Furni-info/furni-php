<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/**
 * One friend on a user's list (`/users/{id}/friends`). `since` is the first sighting of the edge
 * from either side, **not** when the friendship was made.
 */
final readonly class FriendEntry
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public UserRef $user,
        public DateTimeImmutable $since,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(UserRef::fromReader($r->object('user')), $r->timestamp('since'), $r->data());
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
