<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use Furni\Enums\HandMode;

/**
 * 404 no-hand-item-art: the hand item is listed but has no art for the requested `mode` and
 * `direction` (art that is only a 1×1 placeholder frame counts as absent). Ask again with one of
 * {@see availableDirections()} (in the mode you asked for) or one of {@see availableModes()}.
 *
 * The lists come from the problem body (`available_directions`, `available_modes`) and, when an image
 * route answered with a pixel instead, from the `X-Available-Directions` and `X-Available-Modes`
 * headers. Both are empty lists when the server named none, which is also what it sends when the item
 * has no art at all in that mode.
 *
 * @since 1.0.0-beta.4
 */
final class NoHandItemArtException extends NotFoundException
{
    /**
     * The directions that have art in the requested mode, ascending.
     *
     * @return list<int>
     */
    public function availableDirections(): array
    {
        $listed = $this->problem()?->extensions['available_directions'] ?? null;
        $values = is_array($listed) ? $listed : self::tokens($this->response()->header('X-Available-Directions'));
        $directions = array_values(array_unique(array_map('intval', array_filter($values, static fn(mixed $d): bool => is_int($d) || (is_string($d) && ctype_digit($d))))));
        sort($directions);

        return $directions;
    }

    /**
     * The modes the item has art in at any direction (carry before drink).
     *
     * @return list<HandMode>
     */
    public function availableModes(): array
    {
        $listed = $this->problem()?->extensions['available_modes'] ?? null;
        $values = is_array($listed) ? $listed : self::tokens($this->response()->header('X-Available-Modes'));

        return array_values(array_map(static fn(string $m): HandMode => HandMode::fromWire($m), array_filter($values, 'is_string')));
    }

    /** @return list<string> */
    private static function tokens(?string $header): array
    {
        return $header === null ? [] : array_values(array_filter(array_map('trim', explode(',', $header)), static fn(string $t): bool => $t !== ''));
    }
}
