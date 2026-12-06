<?php

declare(strict_types=1);

namespace Furni\Render\Options;

/**
 * Options of the room routes.
 *
 * @internal
 */
trait RoomOptions
{
    /** apng: a cap on the loop length in ticks (server clamps `1`–`240`, default `120`). */
    public function ticks(int $ticks): static
    {
        return $this->with('ticks', $ticks);
    }

    /** `false` keeps the raw canvas instead of the tight crop. */
    public function crop(bool $crop): static
    {
        return $this->with('crop', $crop);
    }
}
