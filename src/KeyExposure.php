<?php

declare(strict_types=1);

namespace Furni;

/**
 * Whether an API key may be shipped to a browser. Read from the key's visible
 * prefix, never from the server: `sk_` is a secret key (servers only), `pk_` a publishable one
 * (read-only, low budgets, bound to an Origin allow-list). A bare key issued before prefixes
 * existed has no visible exposure here; `$client->meta()->quota()` states it.
 */
enum KeyExposure: string
{
    case Secret = 'secret';
    case Publishable = 'publishable';

    public static function fromKey(string $key): ?self
    {
        return match (true) {
            str_starts_with($key, 'sk_') => self::Secret,
            str_starts_with($key, 'pk_') => self::Publishable,
            default => null,
        };
    }
}
