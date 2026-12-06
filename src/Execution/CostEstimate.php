<?php

declare(strict_types=1);

namespace Furni\Execution;

/**
 * An honest estimate of what executing a plan could cost, in the server's weighted cost units.
 * `min` assumes every cacheable request is a fresh local hit; `max` assumes none is. Until the
 * local cache lands both are the same.
 */
final readonly class CostEstimate
{
    /**
     * @param array<string, int> $perOperation expected cost per operation id
     */
    public function __construct(
        public int $min,
        public int $max,
        public CostBasis $basis,
        public array $perOperation,
    ) {}
}
