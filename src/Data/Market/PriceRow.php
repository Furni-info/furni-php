<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * One row of a hotel's bulk prices (schema 04 `PriceRow`): an item and its price head.
 */
final readonly class PriceRow
{
    /**
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public Ref $furni,
        public PriceHead $head,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(Ref::fromReader($r->object('furni')), PriceHead::fromReader($r), $r->data());
    }

    public function classname(): string
    {
        return $this->furni->id;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
