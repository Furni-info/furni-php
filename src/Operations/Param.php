<?php

declare(strict_types=1);

namespace Furni\Operations;

/**
 * One documented query parameter of an operation.
 *
 * @internal
 */
final readonly class Param
{
    /**
     * @param list<string> $allowed the documented values, for Enum, Sort and Include parameters
     */
    public function __construct(
        public string $name,
        public ParamType $type,
        public bool $required = false,
        public array $allowed = [],
        public ?int $max = null,
        public ?int $default = null,
    ) {}

    public static function hotel(bool $required = false): self
    {
        return new self('hotel', ParamType::Hotel, $required);
    }

    public static function string(string $name, bool $required = false): self
    {
        return new self($name, ParamType::String, $required);
    }

    public static function int(string $name, bool $required = false): self
    {
        return new self($name, ParamType::Int, $required);
    }

    public static function number(string $name): self
    {
        return new self($name, ParamType::Number);
    }

    public static function bool(string $name): self
    {
        return new self($name, ParamType::Bool);
    }

    /** @param list<string> $allowed */
    public static function enum(string $name, array $allowed, bool $required = false): self
    {
        return new self($name, ParamType::Enum, $required, $allowed);
    }

    /** @param list<string> $allowed */
    public static function sort(array $allowed): self
    {
        return new self('sort', ParamType::Sort, false, $allowed);
    }

    public static function timestamp(string $name): self
    {
        return new self($name, ParamType::Timestamp);
    }

    public static function date(string $name): self
    {
        return new self($name, ParamType::Date);
    }

    public static function limit(int $max, int $default): self
    {
        return new self('limit', ParamType::Limit, false, [], $max, $default);
    }

    public static function cursor(): self
    {
        return new self('cursor', ParamType::Cursor);
    }

    /** @param list<string> $allowed */
    public static function include(array $allowed): self
    {
        return new self('include', ParamType::Include, false, $allowed);
    }
}
