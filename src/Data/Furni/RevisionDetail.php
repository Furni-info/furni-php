<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Enums\RevisionSource;
use Furni\Hydration\Reader;
use Furni\Meta\Timing;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * One revision in full (`/furni/{cn}/revisions/{rev}`): a {@see Revision} plus the previous
 * revision number (null on the baseline) and the field-level diff against it. Immutable once
 * served (`closed · static` freshness).
 */
final readonly class RevisionDetail extends Result
{
    /**
     * @param list<string>            $changedFields
     * @param list<RevisionDiff>      $diff
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public int $revision,
        /** Wire `previous_revision`. */
        public ?int $previousRevision,
        public Timing $timing,
        public RevisionSource $source,
        /** Wire `changed_fields`. */
        public array $changedFields,
        public RevisionState $state,
        public RevisionAssets $assets,
        public ?RevisionTransition $transition,
        /** Wire `is_baseline`. */
        public bool $isBaseline,
        public array $diff,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            revision: $r->int('revision'),
            previousRevision: $r->nullableInt('previous_revision'),
            timing: Timing::fromReader($r->object('timing')),
            source: $r->enum('source', RevisionSource::class),
            changedFields: $r->stringList('changed_fields'),
            state: RevisionState::fromReader($r->object('state')),
            assets: RevisionAssets::fromReader($r->object('assets')),
            transition: $r->has('transition') ? RevisionTransition::fromReader($r->object('transition')) : null,
            isBaseline: $r->bool('is_baseline'),
            diff: $r->listOf('diff', RevisionDiff::fromReader(...)),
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
