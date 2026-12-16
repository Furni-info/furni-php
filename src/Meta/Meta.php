<?php

declare(strict_types=1);

namespace Furni\Meta;

use DateTimeImmutable;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * The `meta` block of a Furni.info response: everything the server says *about*
 * the data. Blocks this SDK version does not model are kept in {@see raw()}.
 */
final readonly class Meta
{
    /**
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public DateTimeImmutable $generatedAt,
        public ?Hotel $hotel,
        public Freshness $freshness,
        public Provenance $provenance,
        public Availability $availability,
        public ?Coverage $coverage,
        public ?Population $population,
        public ?PageInfo $page,
        public ?Method $method,
        /**
         * Credit texts of every archived day a figure derived from daily history read (`/market/stats`, `/insights/*`;); `[]` when none or not derived from history. Available to show with the figure; not required.
         *
         * @var list<string>
         */
        public array $credits,
        private array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $meta
     */
    public static function fromArray(array $meta): self
    {
        return self::fromReader(Reader::of($meta, 'meta'));
    }

    public static function fromReader(Reader $r): self
    {
        $coverage = $r->nullableObject('coverage');
        $population = $r->nullableObject('population');
        $page = $r->nullableObject('page');
        $method = $r->nullableObject('method');

        return new self(
            generatedAt: $r->timestamp('generated_at'),
            hotel: $r->nullableEnum('hotel', Hotel::class),
            freshness: Freshness::fromReader($r->object('freshness')),
            provenance: Provenance::fromReader($r->object('provenance')),
            availability: Availability::fromReader($r->object('availability')),
            coverage: $coverage === null ? null : Coverage::fromReader($coverage),
            population: $population === null ? null : Population::fromReader($population),
            page: $page === null ? null : PageInfo::fromReader($page),
            method: $method === null ? null : Method::fromReader($method),
            credits: $r->has('credits') ? $r->stringList('credits') : [],
            raw: $r->data(),
        );
    }

    /**
     * The meta block exactly as received, or one member of it.
     */
    public function raw(?string $key = null): mixed
    {
        return $key === null ? $this->raw : ($this->raw[$key] ?? null);
    }
}
