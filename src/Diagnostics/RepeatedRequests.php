<?php

declare(strict_types=1);

namespace Furni\Diagnostics;

use Furni\Exceptions\ConfigurationException;

/**
 * The opt-in repeated-request warning. Off by default; turn it on while developing:
 *
 * ```php
 * $client = Furni::client($key, logger: $logger, repeatedRequests: new RepeatedRequests());
 * ```
 *
 * **What counts.** A logical request that the SDK actually sent to the server **and** whose
 * response may not be cached (`private, no-store` answers such as `/meta/quota`, problem answers
 * such as a 404 from `find()`). Counted per request key (method and URL, query included). Cache
 * hits, joins of an identical request in flight, and retries do not count: a retried request is
 * one logical request, however many attempts it took. Cacheable data never triggers the warning,
 * because the cache already absorbs repeats; nor do requests sent with `Cache::bypass()`.
 *
 * **When it fires.** When a key is sent more than `threshold` times within `windowSeconds`
 * (monotonic clock): a {@see \Furni\Events\RepeatedRequestDetected} event, which the logger writes
 * at `warning`, naming the first call site outside the SDK. Then that key stays quiet for
 * `quietSeconds`.
 *
 * **What it never does.** Suppress, delay, cache or deduplicate anything. It only watches.
 *
 * **Cost.** Disabled, nothing is tracked. Enabled, each counted request stores one timestamp; at
 * most `threshold + 1` timestamps per key and `maxKeys` keys are kept (least recently seen keys
 * are forgotten first), so memory is bounded in long-running workers. The stack is read only
 * when a warning fires, without function arguments.
 */
final readonly class RepeatedRequests
{
    public function __construct(
        /** Warn when a key is sent more than this many times in the window (default: more than 10). */
        public int $threshold = 10,
        /** The window, in seconds (default 1). */
        public float $windowSeconds = 1.0,
        /** After warning about a key, stay quiet about it for this long (seconds). */
        public float $quietSeconds = 60.0,
        /** How many distinct keys are tracked at once. */
        public int $maxKeys = 128,
    ) {
        if ($threshold < 1 || $windowSeconds <= 0 || $quietSeconds < 0 || $maxKeys < 1) {
            throw new ConfigurationException('RepeatedRequests needs a threshold ≥ 1, a positive window, a non-negative quiet period and maxKeys ≥ 1.');
        }
    }
}
