<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Enums\PromoColorMethod;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;

/** The colours a wearable's part is presented in (derived), per colour slot, with the derivation's confidence (0–1). */
final readonly class PromoColor
{
    /**
     * @param list<string> $colors   hex per slot
     * @param list<int>    $colorIds palette ids per slot
     */
    public function __construct(
        public string $part,
        public array $colors,
        /** Wire `color_ids`. */
        public array $colorIds,
        public float $confidence,
        public PromoColorMethod $method,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            $r->string('part'),
            $r->stringList('colors'),
            array_map(static fn(mixed $id): int => is_int($id) ? $id : throw HydrationException::type($r->at('color_ids').'[]', 'an integer', $id), $r->list('color_ids')),
            $r->float('confidence'),
            $r->enum('method', PromoColorMethod::class),
        );
    }
}
