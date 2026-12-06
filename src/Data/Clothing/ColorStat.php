<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Hydration\Reader;

/** One colourway of an item that is actually worn, among its wearers' last observed figures. */
final readonly class ColorStat
{
    /**
     * @param list<int>    $colorIds
     * @param list<string> $colors   hex, without #
     */
    public function __construct(
        public string $part,
        public array $colorIds,
        public array $colors,
        public int $wearerCount,
        /** Of this item's wearers. */
        public float $share,
        public int $rank,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('part'), $r->intList('color_ids'), $r->stringList('colors'), $r->int('wearer_count'), $r->float('share'), $r->int('rank'));
    }
}
