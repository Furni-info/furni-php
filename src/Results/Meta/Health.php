<?php

declare(strict_types=1);

namespace Furni\Results\Meta;

use DateTimeImmutable;
use Furni\Enums\DatasetHealth;
use Furni\Enums\HealthStatus;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * Public liveness (`/meta/health`, keyless). `Degraded` means at least one headline dataset is
 * stale or unavailable; the coverage ledger says on which hotels.
 *
 * A contract object that only ever appears top-level is modelled directly as a result.
 */
final readonly class Health extends Result
{
    /**
     * @param array<string, DatasetHealth> $datasets headline datasets (prices, offers, users, presence)
     * @param array<array-key, mixed>      $raw
     */
    private function __construct(
        public HealthStatus $api,
        public array $datasets,
        public DateTimeImmutable $checkedAt,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            api: $r->enum('api', HealthStatus::class),
            datasets: $r->mapOf('datasets', static fn(mixed $v, string $path): DatasetHealth => is_string($v)
                ? DatasetHealth::fromWire($v)
                : throw HydrationException::type($path, 'a dataset health', $v)),
            checkedAt: $r->timestamp('checked_at'),
            raw: $r->data(),
            context: $context,
        );
    }

    public function isOk(): bool
    {
        return $this->api === HealthStatus::Ok;
    }

    public function dataset(string $name): ?DatasetHealth
    {
        return $this->datasets[$name] ?? null;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
