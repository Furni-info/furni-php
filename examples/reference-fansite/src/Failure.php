<?php

declare(strict_types=1);

namespace FurniClub;

use Furni\Exceptions\BadRequestException;
use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\ForbiddenException;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\MissingApiKeyException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\QuotaExceededException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Exceptions\UnauthorizedException;
use Furni\Results\Relation;
use Throwable;

/**
 * What went wrong, in words a visitor can act on. It is never a raw diagnostic dump.
 *
 * The kinds are kept apart on purpose. A failed lookup is not "nothing exists":
 * - `missing`: the thing does not exist (404);
 * - `unavailable`: Furni.info could not answer right now (outage, timeout, maintenance);
 * - `busy`: this site has used its request budget for now (rate limit, quota);
 * - `no-data`: Furni.info answered, but has no data to serve for this at the moment;
 * - `setup`: this site's server-side configuration is wrong (key, perimeter headers);
 * - `bad-request`: the link carries a parameter Furni.info refused;
 * - `internal`: a bug in this site.
 */
final class Failure
{
    private function __construct(
        public readonly string $kind,
        public readonly int $status,
        public readonly string $title,
        public readonly string $message,
        public readonly ?int $retryAfter = null,
    ) {}

    public static function of(Throwable $e): self
    {
        // retryAfter() comes from a trait (there is no interface to test for), so name the classes.
        $retryAfter = $e instanceof RateLimitExceededException || $e instanceof TemporarilyUnavailableException ? $e->retryAfter() : null;

        return self::classify($e::class, $retryAfter);
    }

    /**
     * A relation that `allowPartial()` let fail, in the same words as a failed page or section.
     *
     * @param Relation<object> $relation
     */
    public static function ofRelation(Relation $relation): self
    {
        return self::classify($relation->failure()->exception ?? FurniException::class);
    }

    private static function classify(string $class, ?int $retryAfter = null): self
    {
        $is = static fn(string $parent): bool => is_a($class, $parent, true);

        return match (true) {
            $is(NotConfigured::class),
            $is(ConfigurationException::class),
            $is(MissingApiKeyException::class),
            $is(UnauthorizedException::class),
            $is(ForbiddenException::class) => new self('setup', 503, 'This site isn’t connected to Furni.info', 'Its server-side configuration needs attention. Nothing is wrong with the furni you were looking for.'),
            $is(NotFoundException::class) => new self('missing', 404, 'Not found', 'Furni.info has nothing by that name.'),
            $is(QuotaExceededException::class) => new self('busy', 503, 'We’ve asked Furni.info too much today', 'This site has used its daily allowance. Pages will come back once it resets.'),
            $is(RateLimitExceededException::class) => new self('busy', 503, 'One moment, please', 'This site is asking Furni.info a little too quickly. Try again in a few seconds.', $retryAfter),
            $is(DataUnavailableException::class) => new self('no-data', 503, 'No data to show right now', 'Furni.info answered, but has no data for this at the moment. That doesn’t mean it doesn’t exist.'),
            $is(BadRequestException::class) => new self('bad-request', 400, 'That link doesn’t work', 'It asks for a filter or page Furni.info doesn’t accept.'),
            $is(FurniException::class) => new self('unavailable', 503, 'Furni.info can’t be reached right now', 'This is a problem getting the data, not a sign that it doesn’t exist. Please try again shortly.', $retryAfter),
            default => new self('internal', 500, 'Something broke on our side', 'This page hit a problem in this site’s own code. It has been logged.'),
        };
    }

    /** Writes the technical detail to the server log (never to the page). SDK messages contain no credentials. */
    public static function log(string $logFile, Throwable $e, string $path): void
    {
        $dir = dirname($logFile);
        if (! is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }
        $line = sprintf("[%s] %s %s: %s (%s:%d)\n", gmdate('c'), $path, $e::class, str_replace("\n", ' ', $e->getMessage()), basename($e->getFile()), $e->getLine());
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    }
}
