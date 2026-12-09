<?php

declare(strict_types=1);

namespace Furni\Support;

use Furni\Config;

/**
 * Scrubs secrets from text that reaches diagnostics (events, log lines): the configured API key,
 * the feed token and every configured extra-header value, verbatim, plus anything shaped like a credential
 * (`Bearer …`, `Authorization:` / `Cookie:` values, URL user-info).
 *
 * Diagnostic surfaces are allowlisted structured fields to begin with; this is the second line,
 * for every string they take from outside the SDK: URLs, transport error messages, identifiers
 * the server supplied (`X-Request-Id`), call-site paths. Only diagnostics are scrubbed: responses,
 * cache entries and `response()` keep exactly what was received. The secrets are read from the
 * {@see Config} when needed and never copied here.
 *
 * @internal
 */
final class Redactor
{
    public const REDACTED = '[redacted]';

    /** Configured values shorter than this are too likely to occur by accident to scrub on sight. */
    private const MIN_SECRET_LENGTH = 4;

    public function __construct(private readonly ?Config $config = null) {}

    /**
     * A redactor with no configuration: it knows only what credentials look like (a `Bearer` token,
     * an `Authorization` line, `ft_…`, `sk_…`/`pk_…` keys), not the values this client was given.
     */
    public static function shapeOnly(): self
    {
        return new self();
    }

    /**
     * {@see scrub()} on every string of a decoded JSON value (keys are kept).
     */
    public function scrubDeep(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->scrub($value);
        }
        if (is_array($value)) {
            return array_map(fn(mixed $item): mixed => $this->scrubDeep($item), $value);
        }

        return $value;
    }

    public function scrub(string $text): string
    {
        foreach ($this->secrets() as $secret) {
            $text = str_replace($secret, self::REDACTED, $text);
        }

        return (string) preg_replace(
            [
                '/\bBearer\s+[^\s"\',;]+/i',
                '/\b(authorization|proxy-authorization|cookie|set-cookie)(\s*[:=]\s*)[^\r\n]+/i',
                '#(\w+://)[^/\s@]+@#',
                '/\bft_[0-9A-HJKMNP-TV-Z]{26}\b/',   // any feed token, configured or not
                // An API key as Furni.info issues it: `sk_` or `pk_` and a PASETO v4 token, `v4.local.<base64url>`, with an optional footer.
                '/\b(?:sk|pk)_v4\.(?:local|public)\.[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)?/',
                // The token without its prefix, as a proxy or a log line may keep it.
                '/\bv4\.(?:local|public)\.[A-Za-z0-9_-]{20,}(?:\.[A-Za-z0-9_-]+)?/',
                '/\b(?:sk|pk)_[A-Za-z0-9_]{8,}/',    // any other `sk_…`/`pk_…` shape
            ],
            ['Bearer '.self::REDACTED, '$1$2'.self::REDACTED, '$1'.self::REDACTED.'@', self::REDACTED, self::REDACTED, self::REDACTED, self::REDACTED],
            $text,
        );
    }

    /** {@see scrub()} for optional values: null stays null. */
    public function scrubNullable(?string $text): ?string
    {
        return $text === null ? null : $this->scrub($text);
    }

    /** @return list<string> */
    private function secrets(): array
    {
        if ($this->config === null) {
            return [];
        }
        $secrets = $this->config->apiKey === null ? [] : [$this->config->apiKey->reveal()];
        if ($this->config->feedToken !== null) {
            $secrets[] = $this->config->feedToken->reveal();
        }
        foreach ($this->config->headers->reveal() as $value) {
            $secrets[] = $value;
        }
        // As they would appear inside a URL or a Basic/base64 field, too.
        foreach ($secrets as $secret) {
            $secrets[] = rawurlencode($secret);
            $secrets[] = urlencode($secret);
            $secrets[] = base64_encode($secret);
        }
        $secrets = array_unique($secrets);
        $secrets = array_values(array_filter($secrets, static fn(string $s): bool => strlen($s) >= self::MIN_SECRET_LENGTH));
        // Longest first, so a secret containing another is replaced whole.
        usort($secrets, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

        return $secrets;
    }

    /** A serialized redactor (inside a result or an exception) carries no secrets: it keeps only the shape rules. */
    public function __serialize(): array
    {
        return [];
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(array $data): void
    {
        $this->config = null;
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['secrets' => self::REDACTED];
    }
}
