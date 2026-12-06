<?php

declare(strict_types=1);

namespace Furni\Http;

use Furni\Exceptions\TransportException;

/**
 * Sends HTTP requests. The SDK ships {@see GuzzleTransport} (the default) and
 * {@see \Furni\Testing\MockTransport}; implement this to plug in another HTTP stack.
 *
 * A transport returns every HTTP response it receives, whatever the status. It never follows
 * redirects, and it throws {@see TransportException} only when no response was received at all.
 */
interface Transport
{
    /**
     * @throws TransportException when no HTTP response was received
     */
    public function send(Request $request): Response;

    /**
     * Sends independent requests with at most `$maxInFlight` outstanding at a time.
     *
     * @param list<Request> $requests
     *
     * @return list<Response|TransportException> one entry per request, in input order
     */
    public function sendConcurrently(array $requests, int $maxInFlight): array;
}
