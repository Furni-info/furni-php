<?php

declare(strict_types=1);

namespace Furni\Http;

use Furni\Exceptions\TransportException;

/**
 * A transport that can start requests and report each completion **as it happens**. With one, the
 * SDK's scheduler resumes every waiting task the moment its own response arrives, and starts
 * queued work as soon as a connection slot frees, instead of waiting for a whole batch.
 *
 * Optional and additive: a plain {@see Transport} still works (the scheduler then falls back to
 * sending one batch at a time via `sendConcurrently()`, where a task resumes when its batch
 * completes). The default {@see GuzzleTransport} implements this interface.
 */
interface AsyncTransport extends Transport
{
    /** Whether this instance can start and poll requests (e.g. false when built on a test handler). */
    public function supportsAsync(): bool;

    /**
     * Starts sending a request without waiting for it.
     *
     * @return int a ticket identifying it in {@see poll()}
     */
    public function start(Request $request): int;

    /**
     * Waits at most `$timeout` seconds for at least one started request to complete, and returns
     * every completion available (possibly none, when the timeout passed first).
     *
     * @return array<int, Response|TransportException> ticket => response or failure
     */
    public function poll(float $timeout): array;
}
