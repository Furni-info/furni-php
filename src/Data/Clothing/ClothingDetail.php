<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Data\Furni\Capabilities;
use Furni\Enums\Gender;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * A wearable item in full (`/clothing/{cn}`, schema 07 ClothingDetail). It is the value of `FurniData::Clothing`.
 *
 * `parts` are the figure parts it wears (one per part type and gender); `palette` the colours it
 * can take; `promoColors` the colours it is presented in (derived, with confidence);
 * `hiddenLayers` the part types it hides when worn.
 */
final readonly class ClothingDetail extends Result
{
    /**
     * @param list<ClothingPart>      $parts
     * @param list<PromoColor>        $promoColors
     * @param list<string>            $hiddenLayers
     * @param list<string>            $sections
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $classname,
        public ?string $name,
        /** Wire `name_hotel`. */
        public ?Hotel $nameHotel,
        /** The full set; `isClothing` is always true. */
        public Capabilities $capabilities,
        public Gender $gender,
        public array $parts,
        public ClothingPalette $palette,
        /** Wire `promo_colors`. */
        public array $promoColors,
        /** Wire `hidden_layers`. */
        public array $hiddenLayers,
        /** Wardrobe sections the item occupies. */
        public array $sections,
        public ClothingCatalog $catalog,
        public ClothingObservations $observations,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            classname: $r->string('classname'),
            name: $r->nullableString('name'),
            nameHotel: $r->nullableEnum('name_hotel', Hotel::class),
            capabilities: Capabilities::fromReader($r->object('capabilities')),
            gender: $r->enum('gender', Gender::class),
            parts: $r->listOf('parts', ClothingPart::fromReader(...)),
            palette: ClothingPalette::fromReader($r->object('palette')),
            promoColors: $r->listOf('promo_colors', PromoColor::fromReader(...)),
            hiddenLayers: $r->stringList('hidden_layers'),
            sections: $r->stringList('sections'),
            catalog: ClothingCatalog::fromReader($r->object('catalog')),
            observations: ClothingObservations::fromReader($r->object('observations')),
            raw: $r->data(),
            context: $context,
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
