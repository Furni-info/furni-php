<?php

declare(strict_types=1);

namespace Furni\Results\Furni;

use Furni\Enums\FurniType;
use Furni\Enums\RefKind;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * A hotel's numeric furni id resolved to its classname (`/furni/resolve`).
 *
 * ```php
 * $cn = $client->hotel(Hotel::NL)->furni()->resolve(18277)->classname;   // "seaside_c26_chest"
 * $client->hotel(Hotel::NL)->furni()->item($resolved)->get();             // navigate on (no re-resolve)
 * ```
 */
final readonly class ResolvedFurni extends Result
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        /** `Furni` or `Clothing` (a wearable referenced as a furni). */
        public RefKind $kind,
        /** Wire `id`: the classname. */
        public string $classname,
        /** Localized to the hotel; null when it has no name there. */
        public ?string $name,
        public Hotel $hotel,
        /** `Floor` or `Wall`: which half of the hotel's numbering `furniId` is in (floor and wall items are numbered separately). */
        public FurniType $type,
        /** Wire `furni_id`: the hotel's numeric id that was resolved. */
        public int $furniId,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self($r->enum('kind', RefKind::class), $r->string('id'), $r->nullableString('name'), $r->enum('hotel', Hotel::class), $r->enum('type', FurniType::class), $r->int('furni_id'), $r->data(), $context);
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
