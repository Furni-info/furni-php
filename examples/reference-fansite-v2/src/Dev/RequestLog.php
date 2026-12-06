<?php

declare(strict_types=1);

namespace FurniClubV2\Dev;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Development-only: what each page view costs, without a cap. Given to the SDK as its PSR-3 logger
 * (`Furni::client(logger:)`), it writes one JSON line per SDK event to a file under var/measure:
 * the page, the operation, the status, the cache status, dispatches, retries, cost and duration.
 * Unlike DispatchBudget it doesn't wrap the transport, so concurrent calls stay concurrent.
 *
 * Only allowlisted fields are kept: never the URL or its query (they can hold a Habbo's name),
 * the message, a header or a body. The page is the script's path, without its query string.
 */
final class RequestLog extends AbstractLogger
{
    /** The event fields kept, from the SDK's allowlisted log context. */
    private const FIELDS = ['event', 'operation', 'method', 'status', 'cache', 'dispatched', 'retries', 'cost', 'durationMs', 'attempt', 'reason'];

    /** One id per page view, so its lines can be added up. */
    private readonly string $view;

    public function __construct(
        private readonly string $logFile,
        private readonly string $page,
    ) {
        $this->view = bin2hex(random_bytes(4));
    }

    /**
     * Untyped $message, as psr/log 1.x declares it: a typed one is a fatal declaration error there,
     * and the SDK supports psr/log ^1.0.2 || ^2.0 || ^3.0. The message itself is never written.
     *
     * @param mixed                   $level
     * @param string|Stringable       $message
     * @param array<array-key, mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        $line = ['at' => gmdate('c'), 'view' => $this->view, 'page' => $this->page, 'level' => is_string($level) ? $level : null];
        foreach (self::FIELDS as $field) {
            $value = $context[$field] ?? null;
            if (is_scalar($value)) {
                $line[$field] = $value;
            }
        }
        $dir = dirname($this->logFile);
        if (! is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }
        @file_put_contents($this->logFile, json_encode($line, JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND | LOCK_EX);
    }
}
