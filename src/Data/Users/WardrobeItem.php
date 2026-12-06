<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * Something a user was seen wearing (`/users/{id}/wardrobe`): a ledger of first sightings, so
 * items since sold or deleted stay listed, and there is no last-seen date. `firstSeenAt` is when
 * it was first seen worn, never when it was acquired.
 *
 * One row is one part, set and first colour. `furniCandidates` are every catalogue item holding the
 * set; `furni` is the item only when exactly one holds it, and null when none does (a base
 * body part, an item not catalogued yet) or several do (a shared set): `setId` identifies the row
 * then.
 */
final readonly class WardrobeItem
{
    /**
     * @param list<Ref>               $furniCandidates
     * @param list<string>|null       $colors at most one: the part's first colour as first seen; empty when uncoloured; null when the palette cannot resolve it
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?Ref $furni,
        public array $furniCandidates,
        public string $part,
        public int $setId,
        public ?array $colors,
        public DateTimeImmutable $firstSeenAt,
        /** In the current confirmed figure. */
        public bool $wornNow,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            furni: $r->has('furni') ? Ref::fromReader($r->object('furni')) : null,
            furniCandidates: $r->listOf('furni_candidates', Ref::fromReader(...)),
            part: $r->string('part'),
            setId: $r->int('set_id'),
            colors: $r->nullableStringList('colors'),
            firstSeenAt: $r->timestamp('first_seen_at'),
            wornNow: $r->bool('worn_now'),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
