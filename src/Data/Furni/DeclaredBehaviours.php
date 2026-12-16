<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/**
 * Which behaviours the item's furnidata declares at all (`facts.behaviours.declared`).
 *
 * `true` when furnidata declares the behaviour, `false` when it does not. The matching
 * {@see Behaviours} value of an undeclared behaviour is served `false` and means **not declared**,
 * never "the item cannot do this". Show "unknown" for it, not "no".
 *
 * @since 1.0.0-beta.4
 */
final readonly class DeclaredBehaviours
{
    public function __construct(
        public bool $sit,
        public bool $lay,
        public bool $stand,
        public bool $stack,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->bool('sit'), $r->bool('lay'), $r->bool('stand'), $r->bool('stack'));
    }
}
