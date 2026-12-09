<?php

declare(strict_types=1);

namespace Furni\Http;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A deprecation notice a response carried (RFC 9745 `Deprecation`, RFC 8594 `Sunset`, and the
 * `Link` with `rel="deprecation"`): the route or behaviour this response used is deprecated, and
 * keeps working until `sunsetAt`. Read it with `$result->deprecation()` or
 * `$result->response()->deprecation()`; null there means the response carried none.
 */
final readonly class Deprecation
{
    public function __construct(
        /** When the behaviour was deprecated; null when the header gave no date (for example `true`). */
        public ?DateTimeImmutable $deprecatedAt,
        /** The earliest time the old behaviour may stop working, when the response said. */
        public ?DateTimeImmutable $sunsetAt,
        /** The page explaining the change and its replacement (`Link: <…>; rel="deprecation"`). */
        public ?string $link,
    ) {}

    /** The notice a response's headers carry, or null when it has no `Deprecation` or `Sunset` header. */
    public static function fromHeaders(Headers $headers): ?self
    {
        $deprecation = $headers->get('Deprecation');
        $sunset = $headers->get('Sunset');
        if ($deprecation === null && $sunset === null) {
            return null;
        }

        return new self(
            deprecatedAt: $deprecation !== null && preg_match('/^\s*@(\d{1,12})\s*$/', $deprecation, $m) === 1
                ? (new DateTimeImmutable('@'.$m[1]))->setTimezone(new DateTimeZone('UTC'))
                : null,
            sunsetAt: $sunset === null ? null : self::httpDate($sunset),
            link: self::deprecationLink($headers),
        );
    }

    private static function httpDate(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('D, d M Y H:i:s \G\M\T', trim($value), new DateTimeZone('UTC'));

        return $date === false ? null : $date;
    }

    private static function deprecationLink(Headers $headers): ?string
    {
        foreach ($headers->values('Link') as $line) {
            if (preg_match_all('/<([^>]*)>([^<]*)/', $line, $links, PREG_SET_ORDER) < 1) {
                continue;
            }
            foreach ($links as $link) {
                if (preg_match('/;\s*rel\s*=\s*"?([^";,]*)"?/i', $link[2], $rel) === 1
                    && in_array('deprecation', explode(' ', strtolower(trim($rel[1]))), true)) {
                    return $link[1];
                }
            }
        }

        return null;
    }
}
