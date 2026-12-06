<?php

declare(strict_types=1);

namespace Furni\Feeds;

use Furni\Exceptions\ConfigurationException;
use LogicException;
use SensitiveParameter;
use WeakMap;

/**
 * An app's feed token (`ft_` + 26 Crockford base32 characters): the credential of
 * `GET /v1/feeds/{token}/head` and nothing else. Read-only and for public data, but it is the
 * app's usage record, so it is kept like the API key: in a private vault, never in a property,
 * scrubbed from every diagnostic.
 *
 * @internal
 */
final class FeedToken
{
    public const PATTERN = '/^ft_[0-9A-HJKMNP-TV-Z]{26}$/';

    /** @var WeakMap<self, string>|null */
    private static ?WeakMap $vault = null;

    private function __construct() {}

    public static function from(#[SensitiveParameter] string $token): self
    {
        $token = trim($token);
        if (preg_match(self::PATTERN, $token) !== 1) {
            throw new ConfigurationException('A feed token is "ft_" followed by 26 Crockford base32 characters (0-9, A-Z without I, L, O, U); check how it was loaded.');
        }
        $feedToken = new self();
        self::vault()[$feedToken] = $token;

        return $feedToken;
    }

    public function reveal(): string
    {
        return self::vault()[$this] ?? throw new LogicException('The feed token is not in the vault.');
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['token' => '[redacted]'];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('A feed token cannot be serialized.');
    }

    public function __clone()
    {
        throw new LogicException('A feed token cannot be cloned.');
    }

    /** @return WeakMap<self, string> */
    private static function vault(): WeakMap
    {
        return self::$vault ??= new WeakMap();
    }
}
