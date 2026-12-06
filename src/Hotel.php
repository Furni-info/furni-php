<?php

declare(strict_types=1);

namespace Furni;

use Furni\Enums\WireEnum;
use InvalidArgumentException;

/**
 * A Habbo hotel, as Furni.info identifies it (a fixed, lower-case set).
 *
 * `Hotel::Unrecognized` only ever appears in *responses*, when a newer API reports a hotel this SDK
 * version does not know yet; the original code stays available through the model's `raw()`. It is
 * never accepted as input. Iterate real hotels with {@see Hotel::known()}, not `cases()`.
 */
enum Hotel: string
{
    use WireEnum;

    case NL = 'nl';
    case COM = 'com';
    case DE = 'de';
    case ES = 'es';
    case FR = 'fr';
    case FI = 'fi';
    case IT = 'it';
    case BR = 'br';
    case TR = 'tr';

    case Unrecognized = '';

    /**
     * The nine hotels, in the API's fixed order.
     *
     * @return list<self>
     */
    public static function known(): array
    {
        return array_values(array_filter(self::cases(), static fn(self $h): bool => $h !== self::Unrecognized));
    }

    /**
     * Accepts a hotel for use as input: an enum case or a code such as 'nl' (case-insensitive).
     *
     * @throws InvalidArgumentException for anything that is not one of the nine hotels
     */
    public static function fromInput(self|string $hotel): self
    {
        if ($hotel instanceof self) {
            if ($hotel === self::Unrecognized) {
                throw new InvalidArgumentException('Hotel::Unrecognized cannot be used as input; it only describes codes a newer API reported.');
            }

            return $hotel;
        }

        $code = strtolower(trim($hotel));
        if ($code === 'all') {
            throw new InvalidArgumentException("'all' is not a hotel. Omit ->hotel() for canonical API semantics.");
        }

        $case = $code === '' ? null : self::tryFrom($code);
        if ($case === null) {
            $known = implode(', ', array_map(static fn(self $h): string => "'{$h->value}'", self::known()));

            throw new InvalidArgumentException(sprintf("'%s' is not a Furni.info hotel. Use one of: %s.", $hotel, $known));
        }

        return $case;
    }
}
