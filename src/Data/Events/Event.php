<?php

declare(strict_types=1);

namespace Furni\Data\Events;

use Furni\Enums\EventType;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Meta\Timing;

/**
 * One event of a stream: what happened to `subject`, with `object` as the
 * counterpart when there is one (the group joined, the friend added, the room lost), the state
 * `before` and `after`, and when it was detected.
 *
 * ```php
 * echo match ($event->type) {
 *     EventType::UserRenamed => "renamed from {$event->before?->name} to {$event->after?->name}",
 *     EventType::UserGroupJoined => "joined {$event->object?->name}",
 *     default => $event->type->value ?: 'something else happened',
 * };
 * ```
 *
 * - **When:** it happened between `timing->earliest` (null: no earlier bound is known) and
 *   `timing->latest`; `timing->detectedAt` is when Furni.info noticed it. Never word an event
 *   as happening "at" `detectedAt`.
 * - **Removals** (`isRemoval()`) never assert a cause. Say "left", "no longer listed", never
 *   "kicked" or "deleted".
 * - `id` is opaque: sortable within its stream, and nothing more.
 */
final readonly class Event
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $id,
        public EventType $type,
        public Hotel $hotel,
        public Ref $subject,
        public ?Ref $object,
        public ?EventState $before,
        public ?EventState $after,
        public Timing $timing,
        public EventProvenance $provenance,
        private array $raw,
        /** 1 as first observed; higher after a correction. Keep the highest per `id`: dedupe by `(id, revision)`. */
        public int $revision = 1,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $before = $r->nullableObject('before');
        $after = $r->nullableObject('after');

        return new self(
            id: $r->string('id'),
            type: $r->enum('type', EventType::class),
            hotel: $r->enum('hotel', Hotel::class),
            subject: Ref::fromReader($r->object('subject')),
            object: $r->has('object') ? Ref::fromReader($r->object('object')) : null,
            before: $before === null ? null : EventState::fromReader($before),
            after: $after === null ? null : EventState::fromReader($after),
            timing: Timing::fromReader($r->object('timing')),
            provenance: EventProvenance::fromReader($r->object('provenance')),
            raw: $r->data(),
            revision: $r->nullableInt('revision') ?? 1,
        );
    }

    /** A removal (`*_removed`, `*_left`, `*_lost`): it never asserts why. */
    public function isRemoval(): bool
    {
        return $this->type->isRemoval();
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
