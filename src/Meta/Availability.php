<?php

declare(strict_types=1);

namespace Furni\Meta;

use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Hydration\Reader;

/**
 * Can this data be served right now, and if not, why?
 *
 * Orthogonal to existence (a missing entity is a 404, never an availability state) and to
 * coverage. `known_empty` means "we looked and there is nothing", which is different from having
 * no data. Some endpoints return a populated wrapper object even under `known_empty`, so never
 * infer emptiness from the state alone.
 *
 * - `reason` is the slug exactly as received; `reasonCode` is the same slug typed (null when the
 *   server gave none, `Unrecognized` when this SDK version does not know it).
 * - `complete: false` means the data is present and usable but is not the whole set; its reason is
 *   `completenessReason`. That is `reasonCode`, except when a data-bearing `stale` carries its own
 *   reason: then `detail` holds the completeness slug.
 */
final readonly class Availability
{
    /**
     * @param array<string, GroupAvailability> $groups
     * @param array<array-key, mixed>          $raw
     */
    private function __construct(
        public AvailabilityState $state,
        public ?string $reason,
        public ?string $detail,
        public bool $complete,
        public array $groups,
        private array $raw,
        public ?AvailabilityReason $reasonCode = null,
        /** Why the served set is incomplete; null when `complete` is true. */
        public ?AvailabilityReason $completenessReason = null,
    ) {}

    public static function fromReader(Reader $r): self
    {
        $state = $r->enum('state', AvailabilityState::class);
        $reason = $r->nullableString('reason');
        $detail = $r->nullableString('detail');
        $complete = $r->boolOr('complete', true);
        $code = $reason === null ? null : AvailabilityReason::fromWire($reason);
        $incomplete = match (true) {
            $complete => null,
            $state === AvailabilityState::Stale && $reason !== null => $detail === null ? AvailabilityReason::Unrecognized : AvailabilityReason::fromWire($detail),
            default => $code ?? AvailabilityReason::Unrecognized,
        };

        return new self(
            state: $state,
            reason: $reason,
            detail: $detail,
            complete: $complete,
            groups: $r->mapOf('groups', static fn(mixed $v, string $path): GroupAvailability => GroupAvailability::fromReader(Group::reader($v, $path))),
            raw: $r->data(),
            reasonCode: $code,
            completenessReason: $incomplete,
        );
    }

    public function isAvailable(): bool
    {
        return $this->state === AvailabilityState::Available;
    }

    /** Data is present but older than the dataset's published critical threshold. */
    public function isStale(): bool
    {
        return $this->state === AvailabilityState::Stale;
    }

    public function isKnownEmpty(): bool
    {
        return $this->state === AvailabilityState::KnownEmpty;
    }

    public function group(string $name): ?GroupAvailability
    {
        return $this->groups[$name] ?? null;
    }

    /** @return array<array-key, mixed> the availability block exactly as received */
    public function raw(): array
    {
        return $this->raw;
    }
}
