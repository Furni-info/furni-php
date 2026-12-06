<?php

declare(strict_types=1);

namespace Furni\Data\Groups;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/**
 * The `counts` group of a group, from its last complete member walk (`asOf`). Private members are
 * counted. `onlineMembers` is always null in V1: no truthful live head count exists.
 */
final readonly class GroupCounts
{
    public function __construct(
        public int $members,
        public int $admins,
        public ?int $onlineMembers,
        public DateTimeImmutable $asOf,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('members'), $r->int('admins'), $r->nullableInt('online_members'), $r->timestamp('as_of'));
    }
}
