<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use Furni\Execution\FanOutPhase;
use LogicException;

/**
 * A terminal would make more relation requests than its fan-out limit allows.
 * It is a local safety decision against accidental N+1 work, not a quota guarantee, and it is
 * never turned into unavailable data by `allowPartial()`.
 *
 * - `Initial`: thrown before any request, from the query alone.
 * - `Continuation`: thrown during execution, before scheduling discovered continuation pages;
 *   some requests have then already been made (that is stated in the message).
 *
 * `fanOut` is null when the initial fan-out is unbounded (an unbounded stream with relations).
 */
final class FanOutLimitException extends LogicException implements FurniException
{
    public function __construct(
        string $message,
        public readonly FanOutPhase $phase,
        public readonly ?int $fanOut,
        public readonly int $limit,
    ) {
        parent::__construct($message);
    }

    public static function initial(?int $fanOut, int $limit, string $detail): self
    {
        return new self(sprintf(
            '%s, above the fan-out limit of %d. Reduce the page size or take(), request fewer relations, or raise the limit explicitly with ->fanOutLimit(%s) (or ->withoutFanOutLimit() for a background job).',
            $fanOut === null ? "This query's relation work is unbounded ({$detail})" : "This query could fan out to {$fanOut} relation requests ({$detail})",
            $limit,
            $fanOut === null ? 'n' : (string) $fanOut,
        ), FanOutPhase::Initial, $fanOut, $limit);
    }

    public static function continuation(int $fanOut, int $limit, int $alreadySent, string $detail): self
    {
        return new self(sprintf(
            'Completing the requested relations needs %d relation requests (%s), above the fan-out limit of %d. '
            .'%d request(s) had already been made; the relation was not truncated and nothing partial was returned. '
            .'Raise the limit with ->fanOutLimit(%d) or request fewer relations.',
            $fanOut,
            $detail,
            $limit,
            $alreadySent,
            $fanOut,
        ), FanOutPhase::Continuation, $fanOut, $limit);
    }
}
