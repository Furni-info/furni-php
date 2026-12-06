<?php

declare(strict_types=1);

namespace Furni\Data\Badges;

use DateTimeImmutable;
use Furni\Data\Users\UserRef;
use Furni\Hydration\Reader;
use Furni\Meta\Timing;

/**
 * One public player in a badge's owner sample, with our first sighting of the badge on them. With
 * `timing->earliest` null the badge was already there at their first collection: nothing can be
 * said about when it was earned.
 */
final readonly class BadgeOwner
{
    public function __construct(
        public UserRef $user,
        public DateTimeImmutable $firstSeenAt,
        public Timing $timing,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(UserRef::fromReader($r->object('user')), $r->timestamp('first_seen_at'), Timing::fromReader($r->object('timing')));
    }
}
