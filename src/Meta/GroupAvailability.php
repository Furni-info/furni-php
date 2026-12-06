<?php

declare(strict_types=1);

namespace Furni\Meta;

use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Hydration\Reader;

/**
 * Availability of one field group. A group that is `not_collected` is `null`
 * in `data`, never an object of nulls. On a list, `complete` false means the group is there for
 * some items only: `reason` explains every item whose group is `null`.
 */
final readonly class GroupAvailability
{
    private function __construct(
        public AvailabilityState $state,
        public ?string $reason,
        public ?string $detail,
        public bool $complete = true,
        public ?AvailabilityReason $reasonCode = null,
    ) {}

    public static function fromReader(Reader $r): self
    {
        $reason = $r->nullableString('reason');

        return new self(
            state: $r->enum('state', AvailabilityState::class),
            reason: $reason,
            detail: $r->nullableString('detail'),
            complete: $r->boolOr('complete', true),
            reasonCode: $reason === null ? null : AvailabilityReason::fromWire($reason),
        );
    }
}
