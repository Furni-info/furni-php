<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/**
 * What an avatar or another item can do with this one, as its declarations say.
 *
 * A behaviour furnidata does not declare is served `false`: check {@see $declared} before you read a
 * `false` as "cannot".
 */
final readonly class Behaviours
{
    public function __construct(
        public bool $sit,
        public bool $lay,
        public bool $stand,
        public bool $stack,
        /** Per behaviour, whether furnidata declares it; `false` makes the value above "not declared", not "cannot". @since 1.0.0-beta.4 */
        public DeclaredBehaviours $declared,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->bool('sit'), $r->bool('lay'), $r->bool('stand'), $r->bool('stack'), DeclaredBehaviours::fromReader($r->object('declared')));
    }
}
