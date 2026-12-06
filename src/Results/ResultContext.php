<?php

declare(strict_types=1);

namespace Furni\Results;

use Furni\Execution\ExecutionReport;
use Furni\Http\ResponseInfo;
use Furni\Meta\Meta;

/**
 * The envelope facts a result carries: the response's meta, the response itself and what the
 * terminal did. Plain data; contains no client reference and never the API key.
 *
 * @internal
 */
final readonly class ResultContext
{
    public function __construct(
        public Meta $meta,
        public ResponseInfo $response,
        public ExecutionReport $execution,
    ) {}
}
