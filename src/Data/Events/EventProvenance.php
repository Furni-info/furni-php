<?php

declare(strict_types=1);

namespace Furni\Data\Events;

use Furni\Enums\ProvenanceKind;
use Furni\Hydration\Reader;

/** Where one event comes from: its provenance kind and source (`observed`, `furni` on every stream). */
final readonly class EventProvenance
{
    public function __construct(
        public ProvenanceKind $kind,
        /** `furni`, or an archive (`archive:v1`, …) for rows from an earlier collection era. */
        public string $source,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->enum('kind', ProvenanceKind::class), $r->string('source'));
    }
}
