<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Enums\FurniType;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * A catalogue entry as lists and searches return it (schema 06 FurniSummary).
 *
 * `name` is localized to the context's hotel when one was given, else the catalogue's
 * authoritative language; `nameHotel` says which locale was actually served (a fallback shows up
 * there, it is never hidden). `line` and `releaseYear` are null when unknown; `releaseYear` is a
 * derived estimate.
 */
final readonly class FurniSummary
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $classname,
        public ?string $name,
        /** Wire `name_hotel`: the hotel whose localization `name` uses. */
        public ?Hotel $nameHotel,
        public FurniType $type,
        public string $category,
        /** The furniline, or null. */
        public ?string $line,
        public SummaryCapabilities $capabilities,
        /** Wire `release_year`: an estimate of the year of the item's current art (a re-exported classic reads its re-export year), not its launch year; null means older than the estimate reaches (2014) or unknown. */
        public ?int $releaseYear,
        private array $raw,
        /** The catalogue list's `observations` group (`/furni` only); null on every other list and embed. @since 1.0.0-beta.4 */
        public ?FurniListObservations $observations = null,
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
            raw: $r->data(),
            observations: ($observations = $r->nullableObject('observations')) === null ? null : FurniListObservations::fromReader($observations),
        );
    }

    /** @return array<array-key, mixed> the entry exactly as served (search and upcoming fields included) */
    public function raw(): array
    {
        return $this->raw;
    }
}
