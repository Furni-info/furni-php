<?php

declare(strict_types=1);

namespace FurniClubV2\Dev;

use Furni\Exceptions\TransportException;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Http\Transport;

/**
 * Development-only: a hard cap on real API dispatches for a measurement plan, counted across page
 * requests in a log file under var/measure. A request beyond the cap is refused before it is sent.
 * The log holds method, path, query, status and duration only: never headers or bodies.
 *
 * Wrapping the transport this way turns off the SDK's asynchronous path, so concurrent calls run
 * one after another while it is active. That is fine for measuring a single search at a time.
 */
final class DispatchBudget implements Transport
{
    public function __construct(
        private readonly Transport $inner,
        private readonly int $cap,
        private readonly string $logFile,
    ) {}

    public function send(Request $request): Response
    {
        $this->reserve($request);
        $started = hrtime(true);
        try {
            $response = $this->inner->send($request);
        } catch (TransportException $e) {
            $this->record($request, 'no-response', $started);

            throw $e;
        }
        $this->record($request, (string) $response->status, $started);

        return $response;
    }

    public function sendConcurrently(array $requests, int $maxInFlight): array
    {
        $results = [];
        foreach ($requests as $request) {
            try {
                $results[] = $this->send($request);
            } catch (TransportException $e) {
                $results[] = $e;
            }
        }

        return $results;
    }

    /** How many dispatches the log records so far. */
    public static function used(string $logFile): int
    {
        return is_file($logFile) ? count(file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : 0;
    }

    private function reserve(Request $request): void
    {
        $dir = dirname($this->logFile);
        if (! is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }
        $lock = fopen($this->logFile.'.lock', 'c');
        if ($lock === false) {
            throw new TransportException('Measurement budget: cannot open the lock file; not sent.', $request);
        }
        flock($lock, LOCK_EX);
        try {
            if (self::used($this->logFile) >= $this->cap) {
                throw new TransportException("Measurement budget of {$this->cap} dispatches used up; not sent.", $request);
            }
            file_put_contents($this->logFile, gmdate('c')." reserved\n", FILE_APPEND);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function record(Request $request, string $status, int $started): void
    {
        $line = sprintf("%s %s %s → %s in %.0f ms\n", gmdate('c'), $request->method, (string) preg_replace('~^https?://[^/]+~', '', $request->url), $status, (hrtime(true) - $started) / 1e6);
        file_put_contents($this->logFile.'.details', $line, FILE_APPEND | LOCK_EX);
    }
}
