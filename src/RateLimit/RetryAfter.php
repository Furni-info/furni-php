<?php

declare(strict_types=1);

namespace Furni\RateLimit;

use DateTimeImmutable;
use DateTimeZone;
use Furni\Http\Headers;

/**
 * `Retry-After` in seconds (RFC 9110 section 10.2.3): delta-seconds or an HTTP-date. The header wins; a
 * Furni.info problem's `retry_after_s` mirror is the fallback.
 *
 * @internal
 */
final class RetryAfter
{
    /** RFC 9110 IMF-fixdate. (PHP's DATE_RFC7231 constant is deprecated as of PHP 8.5.) */
    public const HTTP_DATE = 'D, d M Y H:i:s \G\M\T';

    public static function seconds(Headers $headers, ?int $problemSeconds, DateTimeImmutable $now): ?int
    {
        $header = $headers->get('Retry-After');
        if ($header !== null) {
            $header = trim($header);
            if (preg_match('/^\d{1,10}$/', $header) === 1) {
                return (int) $header;
            }
            $date = DateTimeImmutable::createFromFormat(self::HTTP_DATE, $header, new DateTimeZone('UTC'));
            if ($date !== false) {
                return max(0, $date->getTimestamp() - $now->getTimestamp());
            }
        }

        return $problemSeconds !== null && $problemSeconds >= 0 ? $problemSeconds : null;
    }
}
