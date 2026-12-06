<?php

declare(strict_types=1);

namespace Furni\Meta;

use Furni\Enums\ProvenanceKind;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;

/**
 * Where values come from: a default kind plus per-field and per-group exceptions.
 * Field paths are dotted (`catalog.release_year`, `revisions.timing`).
 */
final readonly class Provenance
{
    /**
     * @param array<string, ProvenanceKind> $fields
     * @param array<string, ProvenanceKind> $groups
     * @param array<array-key, mixed>       $raw
     */
    private function __construct(
        public ?ProvenanceKind $default,
        public array $fields,
        public array $groups,
        public ?string $source,
        private array $raw,
    ) {}

    public static function fromReader(Reader $r): self
    {
        $kind = static fn(mixed $v, string $path): ProvenanceKind => is_string($v)
            ? ProvenanceKind::fromWire($v)
            : throw HydrationException::type($path, 'a provenance kind', $v);

        return new self(
            default: $r->nullableEnum('default', ProvenanceKind::class),
            fields: $r->mapOf('fields', $kind),
            groups: $r->mapOf('groups', $kind),
            source: $r->nullableString('source'),
            raw: $r->data(),
        );
    }

    /**
     * The provenance of one field path: an exact field override, else its group's, else the default.
     */
    public function of(string $path): ?ProvenanceKind
    {
        if (isset($this->fields[$path])) {
            return $this->fields[$path];
        }
        $group = explode('.', $path, 2)[0];

        return $this->groups[$group] ?? $this->default;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
