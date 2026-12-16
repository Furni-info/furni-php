<?php

declare(strict_types=1);

namespace Furni\Meta;

use DateTimeImmutable;
use Furni\Enums\AsOfKind;
use Furni\Enums\CadenceClass;
use Furni\Hydration\Reader;

/**
 * How fresh the served data is.
 *
 * `asOf` is when Furni.info actually **observed** the data. It is not the request time, not when
 * the response was generated, and not when this SDK cached it. Stale data can legitimately be
 * served; availability then says `stale`. `nextExpectedAt` is `asOf` plus `cadenceSeconds` unless the
 * resource documents its own estimate (hourly market history: when the feed's next closed hour lands).
 */
final readonly class Freshness
{
    /**
     * @param array<string, GroupFreshness> $groups
     * @param array<array-key, mixed>       $raw
     */
    private function __construct(
        public DateTimeImmutable $asOf,
        public AsOfKind $asOfKind,
        public CadenceClass $cadenceClass,
        public ?int $cadenceSeconds,
        public ?DateTimeImmutable $nextExpectedAt,
        public int $ageSeconds,
        public array $groups,
        private array $raw,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self(
            asOf: $r->timestamp('as_of'),
            asOfKind: $r->enum('as_of_kind', AsOfKind::class),
            cadenceClass: $r->enum('cadence_class', CadenceClass::class),
            cadenceSeconds: $r->nullableInt('cadence_s'),
            nextExpectedAt: $r->nullableTimestamp('next_expected_at'),
            ageSeconds: $r->int('age_s'),
            groups: $r->mapOf('groups', static fn(mixed $v, string $path): GroupFreshness => GroupFreshness::fromReader(Group::reader($v, $path))),
            raw: $r->data(),
        );
    }

    public function group(string $name): ?GroupFreshness
    {
        return $this->groups[$name] ?? null;
    }

    /** @return array<array-key, mixed> the freshness block exactly as received */
    public function raw(): array
    {
        return $this->raw;
    }
}
