<?php

declare(strict_types=1);

namespace Furni\Http;

use LogicException;
use SensitiveParameter;
use WeakMap;

/**
 * The extra headers configured with `headers:`, treated as credentials: the SDK cannot know what
 * a private perimeter in front of the API expects, so it assumes every value is secret.
 *
 * Like {@see \Furni\ApiKey}, the values live in a private static vault keyed by this object, so no
 * object graph that reaches them (a client, a stack-trace argument, an exception) can reveal them
 * through var_dump(), print_r(), var_export() or serialize(). Only the names are visible.
 *
 * @internal
 */
final class ExtraHeaders
{
    /** @var WeakMap<self, array<string, string>>|null */
    private static ?WeakMap $vault = null;

    /** @param list<string> $names */
    private function __construct(public readonly array $names) {}

    /** @param array<string, string> $headers already validated */
    public static function from(#[SensitiveParameter] array $headers): self
    {
        $extra = new self(array_keys($headers));
        self::vault()[$extra] = $headers;

        return $extra;
    }

    /** @return array<string, string> */
    public function reveal(): array
    {
        return self::vault()[$this] ?? [];
    }

    public function isEmpty(): bool
    {
        return $this->names === [];
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['names' => $this->names];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Configured headers cannot be serialized.');
    }

    public function __clone()
    {
        throw new LogicException('Configured headers cannot be cloned.');
    }

    /** @return WeakMap<self, array<string, string>> */
    private static function vault(): WeakMap
    {
        return self::$vault ??= new WeakMap();
    }
}
