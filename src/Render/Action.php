<?php

declare(strict_types=1);

namespace Furni\Render;

/**
 * Avatar `action` tokens (09). Postures are a closed set; the arm actions that take a game id
 * (`sig`, `crr`, `drk`) and a cycle frame (`wlk=N`) are built here from ints. Pass the results to
 * `action(...)`, which joins them in the order given.
 *
 * ```php
 * $render->avatar($figure)->action(Action::SIT, Action::WAVE, Action::carry(44));
 * ```
 */
final class Action
{
    public const STAND = 'std';
    public const WALK = 'wlk';
    public const SIT = 'sit';
    public const LAY = 'lay';
    public const DANCE = 'dance';
    /** Left arm. */
    public const WAVE = 'wav';
    public const RESPECT = 'respect';

    /** Every posture and arm action that takes no number. */
    public const KNOWN = [self::STAND, self::WALK, self::SIT, self::LAY, self::DANCE, self::WAVE, self::RESPECT];

    private function __construct() {}

    /** `wlk=N`: frame N of the walk cycle. */
    public static function walkFrame(int $frame): string
    {
        return self::numbered(self::WALK, $frame);
    }

    /** Left arm `sig=N`. */
    public static function sign(int $id): string
    {
        return self::numbered('sig', $id);
    }

    /** Right arm `crr=N`: carry an item by the game's item id. */
    public static function carry(int $itemId): string
    {
        return self::numbered('crr', $itemId);
    }

    /** Right arm `drk=N`: drink an item by the game's hand-item id (as `$client->handItems()` lists it). */
    public static function drink(int $variant): string
    {
        return self::numbered('drk', $variant);
    }

    private static function numbered(string $name, int $n): string
    {
        if ($n < 0) {
            throw new \InvalidArgumentException("`{$name}=N` takes a game id of 0 or more.");
        }

        return $name.'='.$n;
    }
}
