<?php

declare(strict_types=1);

namespace Furni\Tests\Support\Synthetic;

use Furni\Data\Meta\ChangelogEntry;
use Furni\Enums\ChangelogKind;
use Furni\Execution\Envelope;
use Furni\Execution\Relations\CompletePagedRelation;
use Furni\Execution\Relations\PerEntityRequest;
use Furni\Execution\Relations\RelationDefinition;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Hydration\Reader;
use Furni\Operations\HotelParam;
use Furni\Operations\Operation;
use Furni\Operations\Param;

/**
 * The synthetic family's registry and operations (never registered in the SDK's operation list:
 * relation strategies carry their Operation, so nothing global changes).
 */
final class SyntheticRelations
{
    public const PARTS_PER_PAGE = 3;

    private static ?RelationRegistry $registry = null;

    public static function notes(): Operation
    {
        return new Operation('synthetic.notes', 'F0', '/synthetic/{n}/notes', keyed: false, hotel: HotelParam::Localize, params: [Param::hotel()]);
    }

    public static function badge(): Operation
    {
        return new Operation('synthetic.badge', 'F0', '/synthetic/{n}/badge', keyed: false, hotel: HotelParam::None);
    }

    public static function parts(): Operation
    {
        return new Operation('synthetic.parts', 'F0', '/synthetic/{n}/parts', keyed: false, hotel: HotelParam::None, params: [
            Param::limit(self::PARTS_PER_PAGE, self::PARTS_PER_PAGE), Param::cursor(),
        ], list: true, paginated: true);
    }

    /** A keyed variant, to prove local configuration failures are never "unavailable". */
    public static function keyedNotes(): Operation
    {
        return new Operation('synthetic.keyed', 'F0', '/synthetic/{n}/notes', keyed: true, hotel: HotelParam::None);
    }

    public static function registry(bool $keyedNotes = false): RelationRegistry
    {
        if ($keyedNotes) {
            return self::build(true);
        }

        return self::$registry ??= self::build(false);
    }

    private static function build(bool $keyedNotes): RelationRegistry
    {
        $n = static fn(object $e): array => ['n' => self::number($e)];

        return new RelationRegistry([
            new RelationDefinition(SyntheticData::Notes, new PerEntityRequest(
                $keyedNotes ? self::keyedNotes() : self::notes(),
                $n,
                static fn(Envelope $env): SyntheticNotes => SyntheticNotes::fromReader(Reader::of(is_array($env->data) ? $env->data : [], 'data')),
            )),
            new RelationDefinition(SyntheticData::Parts, new CompletePagedRelation(
                self::parts(),
                $n,
                static function (array $pages): SyntheticParts {
                    $parts = [];
                    foreach ($pages as $page) {
                        foreach (is_array($page->data) ? $page->data : [] as $part) {
                            $parts[] = is_string($part) ? $part : '?';
                        }
                    }

                    return new SyntheticParts($parts, count($pages));
                },
            )),
            new RelationDefinition(SyntheticData::Summary, new PerEntityRequest(self::notes(), $n, static fn(Envelope $e): object => $e), satisfiedBy: [
                'meta.changelog' => static fn(object $entry, Envelope $root): object => $entry,
            ]),
            new RelationDefinition(
                SyntheticData::Badge,
                new PerEntityRequest(self::badge(), $n, static fn(Envelope $env): SyntheticNotes => SyntheticNotes::fromReader(Reader::of(is_array($env->data) ? $env->data : [], 'data'))),
                notApplicable: static fn(object $e): ?string => $e instanceof ChangelogEntry && $e->kind !== ChangelogKind::Added ? 'badges exist only for added entries' : null,
            ),
        ], static fn(object $e): string => $e instanceof ChangelogEntry ? 'entry '.$e->path : 'entry');
    }

    private static function number(object $e): int
    {
        return $e instanceof ChangelogEntry ? (int) substr($e->path, strlen('/synthetic/')) : 0;
    }
}
