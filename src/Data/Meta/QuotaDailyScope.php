<?php

declare(strict_types=1);

namespace Furni\Data\Meta;

use Furni\Hydration\Reader;

/**
 * One daily counter, in cost units: what the scope has used today and what is left. Both are null
 * while Furni.info's quota store is degraded.
 *
 * @since 1.0.0-beta.2
 */
final readonly class QuotaDailyScope
{
    public function __construct(public ?int $used, public ?int $remaining) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableInt('used'), $r->nullableInt('remaining'));
    }
}
