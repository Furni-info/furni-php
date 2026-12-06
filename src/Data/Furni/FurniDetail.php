<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Enums\FurniType;
use Furni\Hotel;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use Furni\Meta\GroupAvailability;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * The full item resource (`/furni/{cn}`, schema 06 FurniDetail): what it is, its declared facts,
 * and which subresources hold data. The root of a `FurniItem`, and the `FurniData::Details`
 * relation of entries and matches; either way `meta()` is the detail response's own.
 *
 * Localization is not membership: on a hotel context `name` and `description` are localized, and
 * the item is returned whether or not that hotel carries it (`hotels` lists those that do).
 * `nameHotel` names the locale actually served. A held localization whose description is null
 * stays null: no description is borrowed from another language.
 *
 * `facts` is null when no fact at all is held (`factsAvailability()` says why, e.g.
 * `not_collected` / `assets-not-extracted`); inside it, `directions` null means unknown and `[]`
 * means none declared.
 */
final readonly class FurniDetail extends Result
{
    /**
     * @param list<Hotel>             $hotels
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $classname,
        public ?string $name,
        /** Wire `name_hotel`. */
        public ?Hotel $nameHotel,
        public ?string $description,
        public FurniType $type,
        public string $category,
        public ?string $line,
        /** The current asset revision. */
        public int $revision,
        public Capabilities $capabilities,
        public CatalogInfo $catalog,
        public ?FurniFacts $facts,
        public FurniObservations $observations,
        /** The hotels whose catalogue carries the classname. */
        public array $hotels,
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
            description: $r->nullableString('description'),
            type: $r->enum('type', FurniType::class),
            category: $r->string('category'),
            line: $r->nullableString('line'),
            revision: $r->int('revision'),
            capabilities: Capabilities::fromReader($r->object('capabilities')),
            catalog: CatalogInfo::fromReader($r->object('catalog')),
            facts: $r->has('facts') ? FurniFacts::fromReader($r->object('facts')) : null,
            observations: FurniObservations::fromReader($r->object('observations')),
            hotels: array_map(static fn(mixed $h): Hotel => is_string($h) ? Hotel::fromWire($h) : throw HydrationException::type($r->at('hotels').'[]', 'a hotel code', $h), $r->list('hotels')),
            raw: $r->data(),
            context: $context,
        );
    }

    /** Whether the hotel's catalogue carries this item (no I/O). */
    public function isCarriedBy(Hotel $hotel): bool
    {
        return in_array($hotel, $this->hotels, true);
    }

    /** The stated availability of the `facts` group (e.g. `not_collected`), or null when none was stated. */
    public function factsAvailability(): ?GroupAvailability
    {
        return $this->meta()->availability->group('facts');
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
