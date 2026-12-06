<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/** A bundle's price at its last observation. */
final readonly class BundlePrice
{
    public function __construct(
        public int $credits,
        public int $diamonds,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('credits'), $r->int('diamonds'));
    }
}
