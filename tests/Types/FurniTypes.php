<?php

declare(strict_types=1);

namespace Furni\Tests\Types;

use Furni\Client;
use Furni\FurniData;
use Furni\FurniSort;
use Furni\Hotel;
use Furni\Results\Furni\FurniResult;

use function PHPStan\Testing\assertType;

/**
 * Static type assertions, checked by PHPStan (never executed): the furni grammar keeps its types
 * through modifiers, terminals, collections and relations, so autocomplete is exact.
 */
function furniTypes(Client $client): void
{
    $nl = $client->hotel(Hotel::NL)->furni();

    assertType('Furni\Query\Furni\FurniQuery', $nl->filter(rare: true)->sortBy(FurniSort::ReleaseDesc)->with(FurniData::Revisions));
    assertType('Furni\Query\Furni\BoundedFurniQuery', $nl->take(10));
    assertType('Furni\Results\Page<Furni\Results\Furni\FurniEntry>', $nl->page(limit: 24));
    assertType('Furni\Query\Stream<Furni\Results\Furni\FurniEntry>', $nl->stream());
    assertType('Furni\Results\ResultList<Furni\Results\Furni\FurniEntry>', $nl->take(10)->list());
    assertType('Furni\Results\Furni\FurniEntry|null', $nl->first());

    $search = $nl->search('angel');
    assertType('Furni\Query\Furni\FurniSearch', $search->take(5)->with(FurniData::Details));
    assertType('Furni\Results\ResultList<Furni\Results\Furni\FurniMatch>', $search->list());
    assertType('Furni\Results\Furni\FurniMatch|null', $search->first());

    assertType('Furni\Results\Furni\FurniItem', $nl->get('throne'));
    assertType('Furni\Results\Furni\FurniItem|null', $nl->find('throne'));
    assertType('Furni\Results\ResultMap<Furni\Results\Furni\FurniItem>', $nl->findMany(['throne']));
    assertType('Furni\Results\Furni\FurniItem|null', $nl->findMany(['throne'])->get('throne'));
    assertType('Furni\Results\Furni\ResolvedFurni', $nl->resolve(18277));

    $item = $nl->with(FurniData::Names, FurniData::Revisions)->get('throne');
    assertType('Furni\Data\Furni\FurniDetail', $item->detail);
    assertType('Furni\Data\Furni\FurniNames', $item->names);
    assertType('Furni\Data\Furni\RevisionHistory', $item->revisions);
    assertType('Furni\Data\Furni\BundleMemberships', $item->bundles);
    assertType('Furni\Data\Clothing\ClothingDetail', $item->clothing);
    assertType('Furni\Results\Market\FurniMarket', $item->market);
    $delta = $client->hotel(Hotel::NL)->furni()->watch()->poll();
    assertType('Furni\Results\Furni\FurniDelta', $delta);
    assertType('list<Furni\Results\Furni\FurniEntry>', $delta->entries);
    assertType('Furni\Results\Market\Watermark', $delta->watermark);
    assertType('Furni\Data\Market\PriceHead|null', $item->market->head());
    assertType('list<int>|null', $item->detail->facts?->directions);
    assertType('string|null', $item->detail->description);

    foreach ($nl->search('angel')->list() as $match) {
        assertType('float', $match->score);
        assertType('Furni\Data\Furni\RevisionHistory', $match->revisions);
    }

    $scope = $nl->item('throne');
    assertType('Furni\Data\Furni\RevisionHistory', $scope->revisions()->get());
    assertType('Furni\Results\Page<Furni\Data\Furni\Revision>', $scope->revisions()->page(limit: 20));
    assertType('Furni\Query\Stream<Furni\Data\Furni\BundleMembership>', $scope->bundles()->stream());
    assertType('Furni\Data\Furni\RevisionDetail|null', $scope->revision(61856)->find());
    assertType('Furni\Results\ResultList<Furni\Data\Furni\Category>', $nl->categories()->list());
    assertType('Furni\Results\Page<Furni\Data\Furni\Line>', $nl->lines()->page());

    /** @param FurniResult $furni */
    $card = static fn(FurniResult $furni): string => $furni->classname.$furni->name;
    assertType('string', $card($item));
}
