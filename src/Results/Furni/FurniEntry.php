<?php

declare(strict_types=1);

namespace Furni\Results\Furni;

use DateTimeImmutable;
use Furni\Data\Furni\FurniSummary;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * One item found by enumeration: a catalogue page or stream, `take(n)->list()`, `first()`, the
 * upcoming list, or a line's items. The root is its `summary`; relations come from `with()`.
 *
 * `discoveredAt` and `colorCount` are the extra fields of **upcoming** entries (when the entry was
 * first observed, and its stack-marker colour variants); on entries from any other list they are
 * null because that list does not carry them.
 *
 * An entry shares its page's `meta()`, `response()` and `execution()` (a `take(n)->list()` entry,
 * the list's).
 */
final readonly class FurniEntry extends FurniResult
{
    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public FurniSummary $summary,
        ResultContext $context,
        array $relations = [],
        /** Upcoming entries only (wire `discovered_at`): when the catalogue entry was first observed. */
        public ?DateTimeImmutable $discoveredAt = null,
        /** Upcoming entries only (wire `color_count`): stack-marker colour variants (`classname*N`). */
        public ?int $colorCount = null,
    ) {
        parent::__construct($summary->classname, $summary->name, $summary->nameHotel, $summary->type, $summary->category, $summary->line, $context, $relations);
    }

    protected function isClothing(): bool
    {
        return $this->summary->capabilities->isClothing;
    }
}
