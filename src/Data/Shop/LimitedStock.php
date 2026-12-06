<?php

declare(strict_types=1);

namespace Furni\Data\Shop;

use Furni\Hydration\Reader;

/** A limited offer's counters; `remaining` is as of the observation (`freshness.as_of`, up to six hours old). */
final readonly class LimitedStock
{
    public function __construct(
        public int $total,
        public int $remaining,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('total'), $r->int('remaining'));
    }
}
