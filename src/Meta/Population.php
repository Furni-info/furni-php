<?php

declare(strict_types=1);

namespace Furni\Meta;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/**
 * The subset a derived statistic or ranking was computed over. Anything that
 * shows a rank, percentile or count should be able to show this scope.
 */
final readonly class Population
{
    private function __construct(
        public string $scope,
        public int $size,
        public ?int $of,
        public ?float $share,
        public ?DateTimeImmutable $asOf,
        public ?string $note,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self(
            scope: $r->string('scope'),
            size: $r->int('size'),
            of: $r->nullableInt('of'),
            share: $r->nullableFloat('share'),
            asOf: $r->nullableTimestamp('as_of'),
            note: $r->nullableString('note'),
        );
    }
}
