<?php

declare(strict_types=1);

namespace Furni\Data\Figures;

use Furni\Data\Market\PriceHead;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * One worn part of a figure (OBJECTS OutfitPart), in the order the server listed it.
 *
 * - `partName` is the part type's display name, or null when the figure data does not hold the
 *   part type.
 * - `colors` are hex colours (no `#`) the server resolved from the palette: `[]` when the segment
 *   carries no colour, null when the palette cannot resolve them. A colour id the palette
 *   does not know has no hex, so the list can be shorter than the colour ids in the figure string.
 * - `furniCandidates` are every catalogue item holding the figure set: one in the common
 *   case, several on a set shared by variants, none for base body parts and uncatalogued sets.
 * - `furni` is the item only when exactly one candidate holds the set; null otherwise. On a
 *   shared set, use `furniCandidates`, never guess one.
 * - `capabilities` describe that item (null with no item); `price` is the item's price head on
 *   the requested hotel, with its `state` (a part whose head is `Unknown` or `Expired` keeps that
 *   state; switch on it rather than on `currentPrice`). On a shared set the valuation method
 *   prices the standalone tradeable candidate, so `price` can be set while `furni` is null:
 *   the price is the method's choice, not a claim of which item is worn. It is null when no
 *   candidate is priced there, or no hotel was given.
 */
final readonly class OutfitPart
{
    /**
     * @param list<string>|null       $colors
     * @param list<Ref>               $furniCandidates
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        /** Figure part type: `hr`, `hd`, `ch`, `lg`, … */
        public string $part,
        /** Display name of the part type, e.g. "Hair"; null when the figure data does not hold it. */
        public ?string $partName,
        public int $setId,
        public ?array $colors,
        public ?Ref $furni,
        public array $furniCandidates,
        public ?PartCapabilities $capabilities,
        public ?PriceHead $price,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            part: $r->string('part'),
            partName: $r->nullableString('part_name'),
            setId: $r->int('set_id'),
            colors: $r->nullableStringList('colors'),
            furni: $r->has('furni') ? Ref::fromReader($r->object('furni')) : null,
            furniCandidates: $r->listOf('furni_candidates', Ref::fromReader(...)),
            capabilities: $r->has('capabilities') ? PartCapabilities::fromReader($r->object('capabilities')) : null,
            price: $r->has('price') ? PriceHead::fromReader($r->object('price')) : null,
            raw: $r->data(),
        );
    }

    /** The catalogue classname wearing this part, or null: none, or several candidates (see {@see $furniCandidates}). */
    public function classname(): ?string
    {
        return $this->furni?->id;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
