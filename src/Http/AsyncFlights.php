<?php

declare(strict_types=1);

namespace Furni\Http;

use Furni\Exceptions\TransportException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\CurlMultiHandler;

/**
 * The asynchronous state of one {@see GuzzleTransport}: its multi handle, the client on it, and
 * completed requests awaiting {@see GuzzleTransport::poll()}.
 *
 * @internal
 */
final class AsyncFlights
{
    public int $next = 0;

    public int $outstanding = 0;

    /** @var array<int, Response|TransportException> */
    public array $results = [];

    /** Something other than a transfer failure, thrown while completing a request: rethrown by the next poll. */
    public ?\Throwable $fatal = null;

    public function __construct(
        public readonly CurlMultiHandler $multi,
        public readonly GuzzleClient $client,
    ) {}
}
