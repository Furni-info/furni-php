<?php

declare(strict_types=1);

namespace Furni\Tests\Support\Synthetic;

use Furni\Data\Meta\ChangelogEntry;
use Furni\Results\HasRelations;
use Furni\Results\Relation;

/**
 * A synthetic enriched result: a changelog entry plus synthetic relations.
 *
 * @property-read SyntheticNotes $notes
 * @property-read SyntheticParts $parts
 * @property-read ChangelogEntry $summary
 * @property-read SyntheticNotes $badge
 */
final readonly class SyntheticEntry
{
    use HasRelations;

    /** @param list<Relation<object>> $relations */
    public function __construct(public ChangelogEntry $entry, array $relations = [])
    {
        $this->relations = self::indexRelations($relations);
    }

    public function number(): int
    {
        return (int) substr($this->entry->path, strlen('/synthetic/'));
    }

    protected static function relationKeys(): array
    {
        return ['notes' => SyntheticData::Notes, 'parts' => SyntheticData::Parts, 'summary' => SyntheticData::Summary, 'badge' => SyntheticData::Badge];
    }

    protected function relationEntity(): string
    {
        return 'entry '.$this->entry->path;
    }
}
