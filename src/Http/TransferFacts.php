<?php

declare(strict_types=1);

namespace Furni\Http;

use GuzzleHttp\TransferStats;

/**
 * What Guzzle's `on_stats` reported about one transfer: its duration and, for a failure, the
 * handler's error code and timing. `on_stats` is the supported way to read these on both Guzzle
 * 7 and 8 (Guzzle 8 removed the exceptions' handler context).
 *
 * @internal
 */
final class TransferFacts
{
    public ?float $durationMs = null;

    public ?int $errno = null;

    public ?float $totalTime = null;

    public ?TransferTimings $timings = null;

    public function record(TransferStats $stats): void
    {
        $time = $stats->getTransferTime();
        $this->durationMs = $time === null ? null : round($time * 1000, 3);
        $error = $stats->getHandlerErrorData();
        $this->errno = is_int($error) && $error > 0 ? $error : null;
        $this->timings = TransferTimings::fromHandlerStats($stats->getHandlerStats());
        $total = $stats->getHandlerStats()['total_time'] ?? $time;
        $this->totalTime = is_int($total) || is_float($total) ? (float) $total : null;
    }
}
