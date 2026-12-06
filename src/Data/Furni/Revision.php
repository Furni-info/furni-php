<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Enums\RevisionSource;
use Furni\Hydration\Reader;
use Furni\Meta\Timing;

/**
 * One asset revision of an item (schema 06 Revision), newest first in a history.
 *
 * `timing` has basis `first_sighting` for revisions observed live and `capture` for revisions
 * learned from an archive capture: then the date is the capture, and the true date lies in
 * `[earliest, latest]`. `transition` is null on the baseline, or when no archive digests exist for
 * the pair. `isBaseline` marks the earliest revision held; earlier history may exist.
 */
final readonly class Revision
{
    /**
     * @param list<string>            $changedFields catalogue fields that differ from the previous revision
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public int $revision,
        public Timing $timing,
        public RevisionSource $source,
        /** Wire `changed_fields`. */
        public array $changedFields,
        public RevisionState $state,
        public RevisionAssets $assets,
        public ?RevisionTransition $transition,
        /** Wire `is_baseline`. */
        public bool $isBaseline,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            revision: $r->int('revision'),
            timing: Timing::fromReader($r->object('timing')),
            source: $r->enum('source', RevisionSource::class),
            changedFields: $r->stringList('changed_fields'),
            state: RevisionState::fromReader($r->object('state')),
            assets: RevisionAssets::fromReader($r->object('assets')),
            transition: $r->has('transition') ? RevisionTransition::fromReader($r->object('transition')) : null,
            isBaseline: $r->bool('is_baseline'),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
