<?php

declare(strict_types=1);

namespace Furni\Data\Decor;

use Furni\Hydration\Reader;

/** A family of related floor or wallpaper patterns. `label` is generated from the texture's asset name (Habbo publishes no names for these), so it is ours, not Habbo's. */
final readonly class DecorCategory
{
    /**
     * @param list<DecorVariant> $variants
     */
    public function __construct(
        public string $label,
        public array $variants,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('label'), $r->listOf('variants', DecorVariant::fromReader(...)));
    }
}
