<?php

declare(strict_types=1);

namespace Furni\Render\Options;

use Furni\Render\Gesture;
use Furni\Render\GifAlpha;
use InvalidArgumentException;

/**
 * The options every avatar-family route shares (avatar, user, clothing, outfit).
 *
 * @internal
 */
trait PoseOptions
{
    /** Body direction `0`–`7` (server default `2`). */
    public function direction(int $direction): static
    {
        return $this->with('direction', $direction);
    }

    /** Independent head turn `0`–`7`; default follows the body. */
    public function headDirection(int $direction): static
    {
        return $this->with('head_direction', $direction);
    }

    /**
     * Postures and arm actions: `std` `wlk` `sit` `lay` `dance`, left arm `wav` `respect` `sig=N`,
     * right arm `crr=N` `drk=N`; `wlk=2` selects a frame of a cycled action. {@see \Furni\Render\Action}
     * has the tokens and builds the numbered ones.
     */
    public function action(string ...$actions): static
    {
        return $this->with('action', $actions === [] ? null : implode(',', $actions));
    }

    /** `sml` `sad` `agr` `srp` `spk` `eyb` or the pretty aliases (`smile`, `angry`, …). */
    public function gesture(Gesture|string $gesture): static
    {
        return $this->with('gesture', $gesture instanceof Gesture ? $gesture->value : $gesture);
    }

    /** An effect id, dotted id or library name (`dance.1`); any effect animates, so `apng`/`gif` suits it. */
    public function effect(string $effect): static
    {
        return $this->with('effect', $effect);
    }

    /** A still of one animation frame (`0`…). */
    public function frame(int $frame): static
    {
        if ($frame < 0) {
            throw new InvalidArgumentException('A frame is 0 or more (the server answers invalid-frame).');
        }

        return $this->with('frame', $frame);
    }

    /** Baseline offset in px at 1× (`0`–`40`, server default `5`; the server clamps); ignored on headshots. */
    public function feet(int $feet): static
    {
        return $this->with('feet', $feet);
    }

    /** A skin override: a palette id or `RRGGBB`. */
    public function skin(string $skin): static
    {
        return $this->with('skin', $skin);
    }

    /** A fixed square canvas in px, for uniform grids (static formats). */
    public function canvas(int $pixels): static
    {
        return $this->with('canvas', $pixels);
    }

    /** `dither` (default) or `threshold`; gif only, accepted and ignored on other formats. */
    public function gifAlpha(GifAlpha $alpha): static
    {
        return $this->with('gifalpha', $alpha->value);
    }
}
