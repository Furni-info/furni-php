<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Exceptions\FanOutLimitException;

/**
 * The running fan-out of one terminal operation: relation requests and relation
 * continuation pages, never the root or the root's own pages. It counts requests, never costs.
 *
 * Work is added **before** it is scheduled, so crossing the limit throws before the crossing
 * request is sent.
 *
 * @internal
 */
final class FanOut
{
    private int $running = 0;

    private int $continuationPages = 0;

    /**
     * @param int|null $limit   null: no limit (`withoutFanOutLimit()`)
     * @param int|null $initial the static initial fan-out (null: unbounded)
     */
    public function __construct(
        public readonly ?int $limit,
        public readonly ?int $initial,
    ) {}

    /** Relation requests covered by the initial estimate (per-entity requests, first pages). */
    public function schedule(int $requests, string $detail): void
    {
        $this->add($requests, $detail, false);
    }

    /** Continuation pages discovered during execution (phase B). */
    public function continuation(int $pages, string $detail): void
    {
        $this->add($pages, $detail, true);
    }

    public function running(): int
    {
        return $this->running;
    }

    public function continuationPages(): int
    {
        return $this->continuationPages;
    }

    private function add(int $n, string $detail, bool $continuation): void
    {
        if ($n <= 0) {
            return;
        }
        if ($this->limit !== null && $this->running + $n > $this->limit) {
            throw FanOutLimitException::continuation($this->running + $n, $this->limit, $this->running, $detail);
        }
        $this->running += $n;
        if ($continuation) {
            $this->continuationPages += $n;
        }
    }
}
