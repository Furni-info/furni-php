<?php

declare(strict_types=1);

namespace Furni\Events;

use Furni\Cache\CacheStatus;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the events to a PSR-3 logger (`Furni::client(logger: $logger)`):
 *
 * | Event | Level |
 * |---|---|
 * | {@see RequestFinished} | `debug`; `warning` for a 429 or a 5xx that was returned |
 * | {@see RetryScheduled} | `warning` |
 * | {@see RequestFailed} | `warning` |
 * | {@see RepeatedRequestDetected} | `warning` |
 * | {@see AttemptFinished} | not logged (the finished request line summarizes its attempts) |
 *
 * Messages carry the operation and the path without its query string; the context is the event's
 * allowlisted fields ({@see Event::toArray()}). No header, body or key is ever logged. A logger
 * that throws is ignored.
 *
 * @internal
 */
final class LogEvents
{
    public function __construct(private readonly LoggerInterface $logger) {}

    public function __invoke(Event $event): void
    {
        $line = self::line($event);
        if ($line === null) {
            return;
        }
        [$level, $message] = $line;
        try {
            $this->logger->log($level, $message, $event->toArray());
        } catch (Throwable) {
            // A broken logger must not break the SDK call it describes.
        }
    }

    /** @return array{string, string}|null */
    private static function line(Event $event): ?array
    {
        $what = ($event->operation ?? 'raw').' '.$event->method.' '.(parse_url($event->url, PHP_URL_PATH) ?: $event->url);

        return match (true) {
            $event instanceof RequestFinished => [
                $event->status === 429 || $event->status >= 500 ? 'warning' : 'debug',
                sprintf('Furni %s: %d, %s', $what, $event->status, self::how($event)),
            ],
            $event instanceof RetryScheduled => [
                'warning',
                sprintf('Furni %s: attempt %d %s; retrying in %.2f s (%s)', $what, $event->attempt, $event->status === null ? 'failed without a response' : "got {$event->status}", $event->waitSeconds, $event->reason),
            ],
            $event instanceof RequestFailed => [
                'warning',
                sprintf('Furni %s failed: %s after %d attempt(s): %s', $what, $event->error, $event->dispatched, $event->message),
            ],
            $event instanceof RepeatedRequestDetected => [
                'warning',
                sprintf(
                    'Furni %s was sent %d times within %.1f s (more than %d) and cannot be cached%s. Each one is a real request: remember the result, or deduplicate the inputs.',
                    $what,
                    $event->count,
                    $event->windowSeconds,
                    $event->threshold,
                    $event->callSite === null ? '' : ", from {$event->callSite}",
                ),
            ],
            default => null,
        };
    }

    private static function how(RequestFinished $e): string
    {
        if ($e->cache === CacheStatus::Hit) {
            return 'served from the cache, no request';
        }
        if ($e->coalesced) {
            return 'shared an identical request in flight ('.($e->sharedRequestId ?? 'unknown id').'), no request of its own';
        }

        return sprintf(
            '%s, %d attempt(s), cost %s, %.0f ms, request %s',
            $e->cache === CacheStatus::Revalidated ? 'revalidated (304)' : 'cache '.$e->cache->value,
            $e->dispatched,
            $e->cost === null ? 'unknown' : (string) $e->cost,
            $e->durationMs,
            $e->requestId ?? 'unknown',
        );
    }
}
