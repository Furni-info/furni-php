<?php

declare(strict_types=1);

namespace Furni\Feeds;

use Furni\Hotel;
use Furni\Meta\Timing;

/**
 * A lifecycle record (, `event.corrected`): the event `id` is replaced by `event`, its complete
 * corrected representation at `revision`. Apply it only when `revision` is higher than the one you
 * hold.
 *
 * @template-covariant T of object
 */
final readonly class EventCorrected
{
    /**
     * @param T $event
     */
    public function __construct(
        public string $id,
        public int $revision,
        public Hotel $hotel,
        public object $event,
        public Timing $timing,
    ) {}
}
