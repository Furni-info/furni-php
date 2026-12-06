<?php

declare(strict_types=1);

namespace Furni\Data\Meta;

use DateTimeImmutable;
use Furni\Enums\ChangelogKind;
use Furni\Hydration\Reader;

/**
 * One entry of the machine-readable contract changelog (schema 08 `ChangelogEntry`): an addition,
 * change, deprecation (with its sunset) or removal in the Furni.info API.
 */
final readonly class ChangelogEntry
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        /** The day of the change (midnight UTC). */
        public DateTimeImmutable $date,
        /** The contract version tag, e.g. "v1-draft.4". */
        public string $version,
        public ChangelogKind $kind,
        /** The endpoint path or `meta.*` block concerned, e.g. "/hotels/{hotel}/presence". */
        public string $path,
        public string $summary,
        /** For deprecations: when the deprecated contract is removed. */
        public ?DateTimeImmutable $sunsetAt,
        private array $raw,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self(
            date: $r->date('date'),
            version: $r->string('version'),
            kind: $r->enum('kind', ChangelogKind::class),
            path: $r->string('path'),
            summary: $r->string('summary'),
            sunsetAt: $r->nullableTimestamp('sunset_at'),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> the entry exactly as received */
    public function raw(): array
    {
        return $this->raw;
    }
}
