<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Enums\FurniType;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/** One of the items an ambiguous `resolve()` found: the item's reference and which half of the hotel's numbering it is in. */
final readonly class ResolveCandidate
{
    public function __construct(
        public Ref $ref,
        public FurniType $type,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(Ref::fromReader($r), $r->enum('type', FurniType::class));
    }
}
