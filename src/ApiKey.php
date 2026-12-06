<?php

declare(strict_types=1);

namespace Furni;

use Furni\Exceptions\ConfigurationException;
use LogicException;
use SensitiveParameter;
use WeakMap;

/**
 * A Furni.info API key: an opaque secret, never validated beyond being non-empty.
 *
 * The value is not stored in any property. It lives in a private static vault keyed by this
 * object, so no object graph that reaches the key (a client, a stack-trace argument, an
 * exception) can reveal it through var_dump(), print_r(), var_export(), serialize() or a debugger's
 * object view. Only {@see reveal()} can read it.
 *
 * @internal
 */
final class ApiKey
{
    /** @var WeakMap<self, string>|null */
    private static ?WeakMap $vault = null;

    private function __construct(public readonly ?KeyExposure $exposure) {}

    public static function from(#[SensitiveParameter] string $key): self
    {
        $key = trim($key);
        if ($key === '') {
            throw new ConfigurationException('The API key must not be empty. Omit it to use only keyless operations.');
        }
        if (preg_match('/[\s\x00-\x1F\x7F]/', $key) === 1) {
            throw new ConfigurationException('The API key contains whitespace or control characters; check how it was loaded.');
        }

        if (str_starts_with($key, 'ft_')) {
            throw new ConfigurationException('That is a feed token (`ft_…`), not an API key. Pass it as `feedToken:`; an API key starts with `sk_` or `pk_`.');
        }

        $apiKey = new self(KeyExposure::fromKey($key));
        self::vault()[$apiKey] = $key;

        return $apiKey;
    }

    public function reveal(): string
    {
        return self::vault()[$this] ?? throw new LogicException('This API key has no value.');
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['key' => '[redacted]'];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('API keys cannot be serialized.');
    }

    public function __clone()
    {
        throw new LogicException('API keys cannot be cloned.');
    }

    /** @return WeakMap<self, string> */
    private static function vault(): WeakMap
    {
        return self::$vault ??= new WeakMap();
    }
}
