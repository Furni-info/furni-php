<?php

declare(strict_types=1);

namespace Furni\Tests\Types;

use Furni\Client;
use Furni\Data\Meta\ChangelogEntry;

use function PHPStan\Testing\assertType;

/**
 * Static type assertions, checked by PHPStan (never executed): generic types survive pages,
 * streams and bounded lists, so IDEs and analysers know every item's type.
 */
function paginationTypes(Client $client): void
{
    $changelog = $client->meta()->changelog();

    assertType('Furni\Query\Meta\ChangelogQuery', $changelog->filter(kind: 'added'));
    assertType('Furni\Query\Meta\BoundedChangelogQuery', $changelog->take(5));
    assertType('Furni\Query\Meta\BoundedChangelogQuery', $changelog->take(5)->filter(path: '/furni'));
    assertType('Furni\Results\Page<Furni\Data\Meta\ChangelogEntry>', $changelog->page(limit: 10));
    assertType('Furni\Query\Stream<Furni\Data\Meta\ChangelogEntry>', $changelog->stream());
    assertType('Furni\Query\Stream<Furni\Data\Meta\ChangelogEntry>', $changelog->take(5)->stream());
    assertType('Furni\Results\ResultList<Furni\Data\Meta\ChangelogEntry>', $changelog->take(5)->list());
    assertType('Furni\Data\Meta\ChangelogEntry|null', $changelog->first());
    assertType('Furni\Data\Meta\ChangelogEntry|null', $changelog->page()->first());
    assertType('string|null', $changelog->page()->nextCursor);

    foreach ($changelog->stream() as $i => $entry) {
        assertType('int', $i);
        assertType(ChangelogEntry::class, $entry);
    }
    foreach ($changelog->take(3)->list() as $entry) {
        assertType(ChangelogEntry::class, $entry);
    }
}
