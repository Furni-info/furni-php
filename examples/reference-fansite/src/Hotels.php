<?php

declare(strict_types=1);

namespace FurniClub;

use Furni\Hotel;

/** Visitor-facing names for the SDK's hotels. */
final class Hotels
{
    private const DOMAINS = [
        'nl' => 'Habbo.nl', 'com' => 'Habbo.com', 'de' => 'Habbo.de', 'es' => 'Habbo.es', 'fr' => 'Habbo.fr',
        'fi' => 'Habbo.fi', 'it' => 'Habbo.it', 'br' => 'Habbo.com.br', 'tr' => 'Habbo.com.tr',
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map(static fn(Hotel $h): string => $h->value, Hotel::known());
    }

    /** The hotel a visitor asked for, or null when the value is not a hotel. */
    public static function parse(mixed $value): ?Hotel
    {
        if (! is_string($value)) {
            return null;
        }
        $hotel = Hotel::tryFrom(strtolower(trim($value)));

        return $hotel === Hotel::Unrecognized ? null : $hotel;
    }

    public static function label(Hotel $hotel): string
    {
        return self::DOMAINS[$hotel->value] ?? strtoupper($hotel->value);
    }

    public static function short(Hotel $hotel): string
    {
        return strtoupper($hotel->value);
    }
}
