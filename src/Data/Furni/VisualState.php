<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/** One selectable state of an item (transitions excluded): its id, whether it animates, and the frame timing. */
final readonly class VisualState
{
    /** @param list<int> $delaysMs per-frame delay in milliseconds */
    public function __construct(public int $id, public bool $animated, public int $frames, public int $loopTicks, public array $delaysMs) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('id'), $r->bool('animated'), $r->int('frames'), $r->int('loop_ticks'), $r->intList('delays_ms'));
    }
}
