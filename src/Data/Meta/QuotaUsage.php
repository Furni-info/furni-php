<?php

declare(strict_types=1);

namespace Furni\Data\Meta;

use Furni\Hydration\Reader;

/** Today's usage (UTC day): requests made and cost charged. */
final readonly class QuotaUsage
{
    public function __construct(public int $requests, public int $cost) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->int('requests'), $r->int('cost'));
    }
}
