<?php

declare(strict_types=1);

namespace Furni\Render\Composed;

/** The answer to `create()`: the room, and whether this call stored it (`201`) or it already existed (`200`, an idempotent re-POST that updated `custom_id`/`meta`). */
final readonly class ComposedRoomSaved
{
    public function __construct(public ComposedRoom $room, public bool $created) {}
}
