<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * Forward-compatible hydration for response-side enums.
 *
 * Every enum that describes server data has an `Unrecognized` case (value ''), used when the API
 * sends a value this SDK version does not know yet. Within `/v1` new values are additive, so an
 * older SDK must keep working; the original string is always available through the model's
 * `raw()`. The fallback is named `Unrecognized` rather than `Unknown` because some vocabularies
 * legitimately contain the wire value `unknown`.
 *
 * @internal
 */
trait WireEnum
{
    public static function fromWire(string $value): self
    {
        return self::tryFrom($value) ?? self::from('');
    }

    /**
     * The real cases, without `Unrecognized`: loop over this, not `cases()`, to build a picker or a table
     * (`cases()` ends with a blank `Unrecognized` entry).
     *
     * @since 1.0.0-beta.3
     *
     * @return list<self>
     */
    public static function known(): array
    {
        return array_values(array_filter(self::cases(), static fn(self $case): bool => $case->value !== ''));
    }

    public function isRecognized(): bool
    {
        return $this->value !== '';
    }
}
