<?php

declare(strict_types=1);

namespace Furni\Operations;

use BackedEnum;
use DateTimeInterface;
use DateTimeZone;
use Furni\Hotel;
use InvalidArgumentException;

/**
 * Turns typed parameter values into their one canonical wire form.
 *
 * Canonical matters: a cursor is bound to the *textual* form of the filters that produced it
 * (`rare=1` and `rare=true` are different queries to the server), so the SDK must always write
 * the same value the same way:
 * - booleans are `true` / `false`;
 * - timestamps are converted to UTC and written with a `Z` (the API rejects offsets);
 * - dates are `YYYY-MM-DD` of the given date, with no timezone conversion.
 *
 * Only documented vocabularies are validated here (enums, sorts, embeds, hotels). Everything else
 * is the server's decision, and its error is the one callers see.
 *
 * @internal
 */
final class ParamSerializer
{
    /** RFC 3339 UTC at whole seconds, the API's one timestamp form: anything else is a 400. */
    private const TIMESTAMP = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/';

    /**
     * @param array<string, mixed> $values parameter name => typed value; null means "not set"
     *
     * @return array<string, string> the parameters that are set, serialized
     */
    public static function serialize(Operation $operation, array $values, bool $checkRequired = true): array
    {
        $out = [];
        foreach ($values as $name => $value) {
            $param = $operation->param($name) ?? throw new InvalidArgumentException(sprintf(
                'The operation "%s" has no parameter "%s". Documented parameters: %s.',
                $operation->id,
                $name,
                $operation->params === [] ? 'none' : implode(', ', array_keys($operation->params)),
            ));
            if ($value === null) {
                continue;
            }
            $out[$name] = self::value($operation, $param, $value);
        }

        foreach ($checkRequired ? $operation->params : [] as $param) {
            if ($param->required && ! isset($out[$param->name])) {
                throw new InvalidArgumentException(sprintf('The operation "%s" requires the parameter "%s".', $operation->id, $param->name));
            }
        }

        return $out;
    }

    private static function value(Operation $operation, Param $param, mixed $value): string
    {
        $fail = static fn(string $expected): InvalidArgumentException => new InvalidArgumentException(sprintf(
            'Parameter "%s" of "%s" must be %s, %s given.',
            $param->name,
            $operation->id,
            $expected,
            get_debug_type($value),
        ));

        switch ($param->type) {
            case ParamType::Bool:
                return is_bool($value) ? ($value ? 'true' : 'false') : throw $fail('a bool');

            case ParamType::Number:
                return (is_int($value) || is_float($value)) && is_finite((float) $value) ? rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.') : throw $fail('a finite number');

            case ParamType::Int:
            case ParamType::Limit:
                return is_int($value) ? (string) $value : throw $fail('an int');

            case ParamType::String:
                return is_string($value) ? $value : throw $fail('a string');

            case ParamType::Cursor:
                // Opaque: passed back exactly as the server issued it.
                return is_string($value) ? $value : throw $fail('a cursor string');

            case ParamType::Hotel:
                return $value instanceof Hotel || is_string($value) ? Hotel::fromInput($value)->value : throw $fail('a Hotel or hotel code');

            case ParamType::Enum:
            case ParamType::Sort:
                $string = $value instanceof BackedEnum ? (string) $value->value : (is_string($value) ? $value : throw $fail('a string or enum'));
                if (! in_array($string, $param->allowed, true)) {
                    throw new InvalidArgumentException(sprintf(
                        '"%s" is not a documented %s for %s. Use one of: %s.',
                        $string,
                        $param->type === ParamType::Sort ? 'sort' : "value of \"{$param->name}\"",
                        $operation->id,
                        implode(', ', $param->allowed),
                    ));
                }

                return $string;

            case ParamType::Include:
                $items = is_array($value) ? $value : [$value];
                $names = [];
                foreach ($items as $item) {
                    $name = $item instanceof BackedEnum ? (string) $item->value : (is_string($item) ? $item : throw $fail('a list of embed names'));
                    if (! in_array($name, $param->allowed, true)) {
                        throw new InvalidArgumentException(sprintf('"%s" cannot be embedded in %s. Use one of: %s.', $name, $operation->id, implode(', ', $param->allowed)));
                    }
                    $names[$name] = true;
                }
                $names = array_keys($names);
                sort($names, SORT_STRING);

                return $names === [] ? throw $fail('a non-empty list') : implode(',', $names);

            case ParamType::Timestamp:
                if ($value instanceof DateTimeInterface) {
                    return self::timestamp($value);
                }
                if (is_string($value) && preg_match(self::TIMESTAMP, $value) === 1) {
                    return $value;
                }

                throw $fail('a DateTimeInterface or an RFC 3339 UTC timestamp at whole seconds ending in Z (e.g. 2026-09-17T10:00:00Z)');

            case ParamType::Date:
                if ($value instanceof DateTimeInterface) {
                    return $value->format('Y-m-d');
                }
                if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                    return $value;
                }

                throw $fail('a DateTimeInterface or a YYYY-MM-DD date');
        }
    }

    private static function timestamp(DateTimeInterface $value): string
    {
        // The API takes whole seconds only: a fraction is dropped, which widens a lower bound
        // by under a second (safe: deltas dedupe) and narrows an exclusive upper bound as much.
        return \DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
