<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Data\Furni\SummaryCapabilities;
use Furni\Enums\FurniType;
use Furni\Enums\Gender;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * A wearable as the clothing list returns it (schema 07: FurniSummary plus `parts` and `gender`).
 *
 * `gender` is the gender the item is declared for; `U` (unisex) is a valid value here, unlike for
 * figure encoding. `parts` are the figure part types the item grants. Only catalogue items with a
 * figure part are clothing: base body parts are never listed.
 */
final readonly class ClothingSummary
{
    /**
     * @param list<string>            $parts
     * @param list<ClothingPart>|null $partSets every `(part, set_id)` the item grants, ordered by part then set id; null unless the list was asked `withPartSets()`
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $classname,
        public ?string $name,
        /** Wire `name_hotel`: the locale `name` actually uses. */
        public ?Hotel $nameHotel,
        public FurniType $type,
        public string $category,
        public ?string $line,
        public SummaryCapabilities $capabilities,
        /** Wire `release_year`: an estimate of the year of the item's current art (a re-exported classic reads its re-export year), not its launch year; null means older than the estimate reaches (2014) or unknown. */
        public ?int $releaseYear,
        public array $parts,
        public Gender $gender,
        public ?array $partSets,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            classname: $r->string('classname'),
            name: $r->nullableString('name'),
            nameHotel: $r->nullableEnum('name_hotel', Hotel::class),
            type: $r->enum('type', FurniType::class),
            category: $r->string('category'),
            line: $r->nullableString('line'),
            capabilities: SummaryCapabilities::fromReader($r->object('capabilities')),
            releaseYear: $r->nullableInt('release_year'),
            parts: $r->stringList('parts'),
            gender: $r->enum('gender', Gender::class),
            partSets: $r->has('part_sets') ? $r->listOf('part_sets', ClothingPart::fromReader(...)) : null,
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
