<?php

declare(strict_types=1);

namespace Furni\Render;

use Furni\Enums\HandMode;
use InvalidArgumentException;

/**
 * `GET /v1/render/hand-item/{id}`: one hand item's own art as a still image, at its native size (`@1x`)
 * or scaled `@2x`–`@4x`, without an avatar. Formats: `webp` (the default) and `png`; there is no
 * animation. The answer's {@see RenderImage::mode()}, {@see RenderImage::availableDirections()} and
 * {@see RenderImage::availableModes()} say what was drawn and what else exists.
 *
 * The id is the game's hand-item id, as `$client->handItems()` lists it (0–9999). Carry and drink resolve
 * separately to their art, so an item can have either mode alone. An id that is not in the list is
 * `404 no-such-hand-item` here (the avatar render draws default art for it instead); an id too long to be one
 * (ten digits or more) is `400 invalid-hand-item-id`. The direction is **exact**: it never snaps to a nearby one, so asking for one the item has no art for is
 * `404 no-hand-item-art` ({@see \Furni\Exceptions\NoHandItemArtException}), which lists the directions it has.
 *
 * @since 1.0.0-beta.4
 */
final class HandItemRender extends RenderUrl
{
    /** @internal */
    public function __construct(string $baseUrl, private readonly int $id)
    {
        if ($id < 0) {
            throw new InvalidArgumentException('A hand-item id is a non-negative integer (the server answers invalid-hand-item-id).');
        }
        parent::__construct($baseUrl);
    }

    protected function path(): string
    {
        return 'hand-item/'.$this->id;
    }

    /** Carry (`crr`, the server's default) or drink (`drk`) art. */
    public function mode(HandMode $mode): static
    {
        if ($mode === HandMode::Unrecognized) {
            throw new InvalidArgumentException('HandMode::Unrecognized stands for a mode a newer API reports; it is never valid input.');
        }

        return $this->with('mode', $mode->value);
    }

    /** `0`–`7` (the server's default is `2`); exact, not snapped. */
    public function direction(int $direction): static
    {
        if ($direction < 0 || $direction > 7) {
            throw new InvalidArgumentException('A hand-item direction is 0 to 7 (the server answers invalid-parameter).');
        }

        return $this->with('direction', $direction);
    }

    /** Hand-item art is a still: `apng` and `gif` are refused (`400 unsupported-format`). */
    public function format(RenderFormat $format): static
    {
        if ($format === RenderFormat::Apng || $format === RenderFormat::Gif) {
            throw new InvalidArgumentException('Hand-item art is a still: use webp or png (the server answers unsupported-format for apng and gif).');
        }

        return parent::format($format);
    }
}
