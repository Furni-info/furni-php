<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use Furni\Execution\Attempt;
use Furni\Http\Request;
use RuntimeException;
use Throwable;

/**
 * The request never produced an HTTP response: DNS, connect, TLS, timeout or connection reset.
 * Safe to retry for idempotent operations (every operation is an idempotent GET).
 *
 * **Secret safety.** The underlying HTTP-client exception is never chained: it carries the request
 * exactly as sent, credentials included. Instead, the safe facts are kept in {@see diagnostics()},
 * and the retained {@see request()} never has an Authorization header.
 */
final class TransportException extends RuntimeException implements FurniException
{
    private readonly Request $request;

    /**
     * @param array<string, string|int|float> $diagnostics safe facts about the failure (type, errno, …)
     */
    public function __construct(
        string $message,
        Request $request,
        private readonly array $diagnostics = [],
        ?Throwable $previous = null,
        /** @var list<Attempt> */
        private readonly array $attemptLog = [],
    ) {
        parent::__construct($message, 0, $previous);
        $this->request = $request->withoutHeader('Authorization')->forRecord();
    }

    /**
     * Builds a transport failure from an HTTP-client exception without retaining it.
     *
     * @param array<string, string|int|float> $diagnostics
     */
    public static function failed(Request $request, string $reason, array $diagnostics = []): self
    {
        return self::argless(sprintf('Could not reach Furni.info (%s %s): %s', $request->method, $request->url, $reason), $request, $diagnostics);
    }

    /**
     * A transport failure is built where credentials are at hand (the request as sent, the HTTP
     * client's own exception), and PHP records every frame's arguments in an exception's trace
     * unless `zend.exception_ignore_args` is on. So it is created with argument capture off for that
     * instant: its trace keeps every frame, without the values that held the key. (A later copy's
     * trace can include the frame that handed this one over, which is then harmless.)
     *
     * @param array<string, string|int|float> $diagnostics
     * @param list<Attempt>                   $attemptLog
     */
    private static function argless(string $message, Request $request, array $diagnostics, array $attemptLog = []): self
    {
        $previous = ini_set('zend.exception_ignore_args', '1');
        try {
            return new self($message, $request, $diagnostics, null, $attemptLog);
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }

    /**
     * The same failure, attached to another (sanitized) request. The copy is created at the call
     * site, so its stack trace never reaches into the frames that held the credentials.
     */
    public function withRequest(Request $request): self
    {
        return self::argless($this->getMessage(), $request, $this->diagnostics, $this->attemptLog);
    }

    /** @param list<Attempt> $log */
    public function withAttemptLog(array $log): self
    {
        return self::argless($this->getMessage(), $this->request, $this->diagnostics, $log);
    }

    /**
     * Every attempt of the logical request, this failure last.
     *
     * @return list<Attempt>
     */
    public function attemptLog(): array
    {
        return $this->attemptLog;
    }

    /** The request that failed, without its Authorization header. */
    public function request(): Request
    {
        return $this->request;
    }

    /**
     * Safe facts about the failure: `type` (the HTTP client's exception class) and, when the
     * client reported them, `errno` and `error` (e.g. cURL's) and `total_time`.
     *
     * @return array<string, string|int|float>
     */
    public function diagnostics(): array
    {
        return $this->diagnostics;
    }
}
