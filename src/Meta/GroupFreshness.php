<?php

declare(strict_types=1);

namespace Furni\Meta;

use DateTimeImmutable;
use Furni\Enums\AsOfKind;
use Furni\Enums\CadenceClass;
use Furni\Hydration\Reader;

/** The reduced freshness of one field group. */
final readonly class GroupFreshness
{
    private function __construct(
        public DateTimeImmutable $asOf,
        public AsOfKind $asOfKind,
        public CadenceClass $cadenceClass,
        public ?int $cadenceSeconds,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self(
            asOf: $r->timestamp('as_of'),
            asOfKind: $r->enum('as_of_kind', AsOfKind::class),
            cadenceClass: $r->enum('cadence_class', CadenceClass::class),
            cadenceSeconds: $r->nullableInt('cadence_s'),
        );
    }
}
