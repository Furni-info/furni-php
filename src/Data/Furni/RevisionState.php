<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Enums\FurniType;
use Furni\Hydration\Reader;

/** The catalogue values as of one revision; text values are null when not held for it. */
final readonly class RevisionState
{
    public function __construct(
        public ?string $name,
        public ?string $description,
        public ?string $category,
        public ?string $line,
        public FurniType $type,
        /** Wire `is_rare`. */
        public bool $isRare,
        /** Wire `is_tradeable`. */
        public bool $isTradeable,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            $r->nullableString('name'),
            $r->nullableString('description'),
            $r->nullableString('category'),
            $r->nullableString('line'),
            $r->enum('type', FurniType::class),
            $r->bool('is_rare'),
            $r->bool('is_tradeable'),
        );
    }
}
