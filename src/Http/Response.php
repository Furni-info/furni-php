<?php

declare(strict_types=1);

namespace Furni\Http;

use DateTimeImmutable;
use Furni\Cache\CacheInfo;
use Furni\Execution\Attempt;

/**
 * An HTTP response as a transport produced it. Immutable. Most code uses {@see ResponseInfo},
 * the public view of a response, instead.
 */
final class Response
{
    public function __construct(
        public readonly int $status,
        public readonly Headers $headers = new Headers(),
        public readonly string $body = '',
        public readonly ?Request $request = null,
        public readonly ?float $durationMs = null,
        public readonly ?DateTimeImmutable $receivedAt = null,
        /** @var list<Attempt> every attempt of the logical request, this one last (empty: not recorded) */
        public readonly array $attemptLog = [],
        /** What the SDK's cache did (set by the pipeline's cache stage). */
        public readonly ?CacheInfo $cache = null,
        /** When the attempt that produced this response was sent (the SDK's clock). */
        public readonly ?DateTimeImmutable $sentAt = null,
        /** Shared from another caller's identical in-flight request (in-flight coalescing). */
        public readonly bool $coalesced = false,
        /** Where the transfer's time went, when the transport measured it. */
        public readonly ?TransferTimings $timings = null,
    ) {}

    public function withRequest(?Request $request): self
    {
        return new self($this->status, $this->headers, $this->body, $request, $this->durationMs, $this->receivedAt, $this->attemptLog, $this->cache, $this->sentAt, $this->coalesced, $this->timings);
    }

    public function withReceivedAt(DateTimeImmutable $receivedAt): self
    {
        return new self($this->status, $this->headers, $this->body, $this->request, $this->durationMs, $receivedAt, $this->attemptLog, $this->cache, $this->sentAt, $this->coalesced, $this->timings);
    }

    /** The attempt's request and response times (RFC 9111 section 4.2.3 `request_time`, `response_time`). */
    public function withTiming(DateTimeImmutable $sentAt, DateTimeImmutable $receivedAt): self
    {
        return new self($this->status, $this->headers, $this->body, $this->request, $this->durationMs, $receivedAt, $this->attemptLog, $this->cache, $sentAt, $this->coalesced, $this->timings);
    }

    /** @param list<Attempt> $log */
    public function withAttemptLog(array $log): self
    {
        return new self($this->status, $this->headers, $this->body, $this->request, $this->durationMs, $this->receivedAt, $log, $this->cache, $this->sentAt, $this->coalesced, $this->timings);
    }

    /** The same response, as received by a caller that joined the in-flight request. */
    public function withCoalesced(): self
    {
        return new self($this->status, $this->headers, $this->body, $this->request, $this->durationMs, $this->receivedAt, $this->attemptLog, $this->cache, $this->sentAt, true, $this->timings);
    }

    public function withCache(CacheInfo $cache): self
    {
        return new self($this->status, $this->headers, $this->body, $this->request, $this->durationMs, $this->receivedAt, $this->attemptLog, $cache, $this->sentAt, $this->coalesced, $this->timings);
    }

    /** The media type without parameters, lower-cased (e.g. "application/json"), or null. */
    public function mediaType(): ?string
    {
        $type = $this->headers->get('Content-Type');
        if ($type === null) {
            return null;
        }
        $mediaType = strtolower(trim(explode(';', $type, 2)[0]));

        return $mediaType === '' ? null : $mediaType;
    }
}
