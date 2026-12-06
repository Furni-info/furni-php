<?php

declare(strict_types=1);

namespace Furni\Feeds;

use Furni\Hotel;
use Furni\Meta\Timing;

/**
 * A lifecycle record (, `event.retracted`): the event `id` never happened. Remove it when
 * `revision` is higher than the one you hold. A privacy change is never announced this way.
 */
final readonly class EventRetracted
{
    public function __construct(
        public string $id,
        public int $revision,
        public Hotel $hotel,
        public Timing $timing,
    ) {}
}
