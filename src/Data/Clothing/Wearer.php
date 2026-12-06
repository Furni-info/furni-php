<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use DateTimeImmutable;
use Furni\Data\Users\UserRef;
use Furni\Hydration\Reader;

/** One public player in an item's wearer sample: the colourway worn, as of their last sighting. */
final readonly class Wearer
{
    /**
     * @param list<string> $colors hex, without #
     */
    public function __construct(
        public UserRef $user,
        public array $colors,
        public DateTimeImmutable $observedAt,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(UserRef::fromReader($r->object('user')), $r->stringList('colors'), $r->timestamp('observed_at'));
    }
}
