<?php

declare(strict_types=1);

namespace Furni\Events;

use JsonSerializable;

/**
 * A diagnostic event: what one SDK request did. Listen with `$client->events()->listen(...)`.
 *
 * Every event is plain, allowlisted data, safe to dump, serialize or log: no headers, no bodies,
 * no request or transport objects, and no secret (URLs never carry the API key, and free text is
 * scrubbed of every configured secret).
 *
 * - `call` correlates the events of one **logical** request (`c17`): its physical attempts, a
 *   retry decision and its outcome all share it. It is the SDK's own counter, per client, and is
 *   never sent to the server.
 * - `operation` is the Furni.info operation (`furni.show`), or null for a raw call to a path the
 *   SDK does not know.
 * - `url` is the request URL as sent, without credentials.
 *
 * Unknown values are null, never 0: a response without `X-RateLimit-Cost` has an unknown cost.
 */
abstract readonly class Event implements JsonSerializable
{
    public function __construct(
        public string $call,
        public ?string $operation,
        public string $method,
        public string $url,
    ) {}

    /**
     * The event as allowlisted scalars (the log context).
     *
     * @return array<string, string|int|float|bool|null>
     */
    public function toArray(): array
    {
        return ['event' => static::name(), 'call' => $this->call, 'operation' => $this->operation, 'method' => $this->method, 'url' => $this->url];
    }

    /** @return array<string, string|int|float|bool|null> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** A stable name, e.g. `request.finished`. */
    abstract public static function name(): string;
}
