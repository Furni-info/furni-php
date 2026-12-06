<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/**
 * A transition animation: played either *into* `to` from any state (`from` null) or *out of*
 * `from` to any state (`to` null). Null means "any state", never unknown, and the missing end is
 * not inferred. Both ends are set only if the manifest declares both.
 */
final readonly class VisualTransition
{
    public function __construct(public ?int $from, public ?int $to, public int $state) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableInt('from'), $r->nullableInt('to'), $r->int('state'));
    }
}
