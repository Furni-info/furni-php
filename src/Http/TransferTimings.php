<?php

declare(strict_types=1);

namespace Furni\Http;

/**
 * Where one transfer's time went, in milliseconds from its start, cumulative as curl reports them:
 * name resolution, TCP connect, the TLS handshake, the first response byte, the whole transfer.
 * Every field is null when unknown (never 0 for "unknown"): without `ext-curl`, for a phase the
 * transfer did not reach, and for requests that made no transfer of their own (cache hits,
 * coalesced requests).
 *
 * ```php
 * foreach ($result->execution()->steps as $step) {
 *     foreach ($step->attempts as $attempt) {
 *         $t = $attempt->timings;   // ?TransferTimings
 *         echo "connect {$t?->connectMs} ms, TLS {$t?->tlsMs} ms, first byte {$t?->firstByteMs} ms\n";
 *     }
 * }
 * ```
 *
 * A reused connection reports connect and TLS near 0: that is the time they took, not unknown.
 */
final readonly class TransferTimings
{
    public function __construct(
        public ?float $dnsMs,
        public ?float $connectMs,
        public ?float $tlsMs,
        public ?float $firstByteMs,
        public ?float $totalMs,
    ) {}

    /**
     * From curl's handler stats (`namelookup_time`, `connect_time`, `appconnect_time`,
     * `starttransfer_time`, `total_time`, in seconds); null when none of them is there.
     *
     * @internal
     *
     * @param array<array-key, mixed> $stats
     */
    public static function fromHandlerStats(array $stats): ?self
    {
        $ms = static function (string $key) use ($stats): ?float {
            $value = $stats[$key] ?? null;

            return is_int($value) || is_float($value) ? round($value * 1000, 3) : null;
        };
        $timings = new self($ms('namelookup_time'), $ms('connect_time'), $ms('appconnect_time'), $ms('starttransfer_time'), $ms('total_time'));
        // Over plain HTTP curl reports appconnect_time 0: there was no TLS handshake, so it is unknown here.
        $url = $stats['url'] ?? null;
        $timings = $timings->tlsMs === 0.0 && is_string($url) && ! str_starts_with($url, 'https:') ? new self($timings->dnsMs, $timings->connectMs, null, $timings->firstByteMs, $timings->totalMs) : $timings;

        return $timings->dnsMs === null && $timings->connectMs === null && $timings->firstByteMs === null && $timings->totalMs === null ? null : $timings;
    }

    /** @return array{dnsMs: ?float, connectMs: ?float, tlsMs: ?float, firstByteMs: ?float, totalMs: ?float} */
    public function toArray(): array
    {
        return ['dnsMs' => $this->dnsMs, 'connectMs' => $this->connectMs, 'tlsMs' => $this->tlsMs, 'firstByteMs' => $this->firstByteMs, 'totalMs' => $this->totalMs];
    }
}
