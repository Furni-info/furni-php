<?php

declare(strict_types=1);

namespace Furni\Diagnostics;

use Furni\Cache\CacheStatus;
use Furni\Events\RepeatedRequestDetected;
use Furni\Execution\ExecutionStep;
use Furni\Http\Request;
use Furni\Support\Clock;
use Furni\Support\Redactor;

/**
 * Counts dispatched, uncacheable logical requests per key in a sliding window and reports the
 * ones that cross the threshold (see {@see RepeatedRequests} for the rules). Bounded: at most
 * `threshold + 1` timestamps per key, `maxKeys` keys (least recently seen evicted first).
 *
 * @internal
 */
final class RepeatDetector
{
    /** @var array<string, array{hits: list<float>, quietUntil: float}> in least-recently-seen order */
    private array $keys = [];

    private readonly string $sdkRoot;

    public function __construct(
        private readonly RepeatedRequests $settings,
        private readonly Clock $clock,
        private readonly ?Redactor $redactor = null,
    ) {
        $this->sdkRoot = dirname(__DIR__).DIRECTORY_SEPARATOR;
    }

    /** A warning when this request crosses the threshold, otherwise null. */
    public function observe(Request $request, ExecutionStep $step, string $call, string $url): ?RepeatedRequestDetected
    {
        if ($request->method !== 'GET' || $step->dispatched() === 0 || $step->cache !== CacheStatus::NotCacheable) {
            return null;
        }
        $key = $request->method.' '.$request->url;
        $now = $this->clock->monotonic();
        $entry = $this->keys[$key] ?? ['hits' => [], 'quietUntil' => 0.0];
        unset($this->keys[$key]); // re-inserted last: most recently seen

        $since = $now - $this->settings->windowSeconds;
        $hits = array_values(array_filter($entry['hits'], static fn(float $t): bool => $t > $since));
        $hits[] = $now;
        $hits = array_slice($hits, -($this->settings->threshold + 1));
        $entry['hits'] = $hits;

        $warning = null;
        if (count($hits) > $this->settings->threshold && $now >= $entry['quietUntil']) {
            $entry['quietUntil'] = $now + $this->settings->quietSeconds;
            $site = $this->callSite();
            $warning = new RepeatedRequestDetected($call, $request->operation, $request->method, $url, count($hits), $this->settings->threshold, $this->settings->windowSeconds, $this->redactor === null ? $site : $this->redactor->scrubNullable($site));
        }

        $this->keys[$key] = $entry;
        while (count($this->keys) > $this->settings->maxKeys && ($oldest = array_key_first($this->keys)) !== null) {
            unset($this->keys[$oldest]);
        }

        return $warning;
    }

    /** How many keys are tracked (for tests of the memory bound). */
    public function trackedKeys(): int
    {
        return count($this->keys);
    }

    /** The first `file:line` outside the SDK's own source, without arguments. */
    private function callSite(): ?string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 64) as $frame) {
            $file = $frame['file'] ?? null;
            if ($file !== null && ! str_starts_with($file, $this->sdkRoot)) {
                return $file.':'.($frame['line'] ?? 0);
            }
        }

        return null;
    }
}
