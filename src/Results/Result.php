<?php

declare(strict_types=1);

namespace Furni\Results;

use Furni\Execution\ExecutionReport;
use Furni\Http\Deprecation;
use Furni\Http\ResponseInfo;
use Furni\Meta\Meta;

/**
 * Anything a terminal returns. Pure data: immutable, serializable, no client reference, never any
 * I/O.
 *
 * - `meta()` is what the server said about the data (freshness, availability, coverage…).
 * - `response()` is the HTTP response it came from.
 * - `execution()` is what the terminal did to produce it.
 *
 * Entries inside a list share their list's context, since one response described them all.
 */
abstract readonly class Result
{
    public function __construct(private ResultContext $context) {}

    public function meta(): Meta
    {
        return $this->context->meta;
    }

    public function response(): ResponseInfo
    {
        return $this->context->response;
    }

    /** The deprecation notice the response carried, or null (see {@see Deprecation}). */
    public function deprecation(): ?Deprecation
    {
        return $this->context->response->deprecation();
    }

    public function execution(): ExecutionReport
    {
        return $this->context->execution;
    }

    /**
     * Whether the answer came from a live lookup at Habbo rather than held data
     * (`meta.provenance.source: habbo_live`; resolvers of names and room ids Furni.info did not
     * hold). Such a request cost more (`execution()->cost`) and spent one unit of the `upstream`
     * budget (`$client->rateLimits`); it reflects Habbo at that instant.
     */
    public function answeredLive(): bool
    {
        return $this->context->meta->provenance->source === 'habbo_live';
    }

    /** The shared envelope facts, for results derived from this one (e.g. with relations attached). */
    protected function context(): ResultContext
    {
        return $this->context;
    }
}
