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

    public function __construct(private readonly Config $config) {}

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
            ],
            ['Bearer '.self::REDACTED, '$1$2'.self::REDACTED, '$1'.self::REDACTED.'@', self::REDACTED],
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
        $secrets = $this->config->apiKey === null ? [] : [$this->config->apiKey->reveal()];
        if ($this->config->feedToken !== null) {
            $secrets[] = $this->config->feedToken->reveal();
        }
        foreach ($this->config->headers->reveal() as $value) {
            $secrets[] = $value;
        }
        // As they would appear inside a URL, too.
        foreach ($secrets as $secret) {
            $secrets[] = rawurlencode($secret);
            $secrets[] = urlencode($secret);
        }
        $secrets = array_unique($secrets);
        $secrets = array_values(array_filter($secrets, static fn(string $s): bool => strlen($s) >= self::MIN_SECRET_LENGTH));
        // Longest first, so a secret containing another is replaced whole.
        usort($secrets, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

        return $secrets;
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['secrets' => self::REDACTED];
    }
}
