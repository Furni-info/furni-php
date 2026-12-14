<?php

declare(strict_types=1);

namespace Furni\Results\Search;

use Furni\Data\Badges\BadgeSearchHit;
use Furni\Data\Furni\FurniSearchHit;
use Furni\Data\Groups\GroupSearchHit;
use Furni\Data\Rooms\RoomSearchHit;
use Furni\Data\Search\SearchSection;
use Furni\Data\Users\UserSearchHit;
use Furni\Enums\SearchKind;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * The best few matches of each kind for one hotel (`$nl->search('ana')->get()`), grouped by kind.
 * There is no ranking across kinds: do not merge the sections or compare a user's score with a room's.
 *
 * A section is null in two cases: the kind was not requested (`types()`), or it was requested and
 * could not be served (it failed or ran out of its time budget). {@see unavailable()} tells them apart,
 * and `meta()->availability->group('users')` says why. A section that answered with nothing is a
 * section with no items, never null.
 *
 * @since 1.0.0-beta.2
 */
final readonly class HotelSearch extends Result
{
    /**
     * @param SearchSection<UserSearchHit>|null  $users
     * @param SearchSection<GroupSearchHit>|null $groups
     * @param SearchSection<RoomSearchHit>|null  $rooms
     * @param SearchSection<FurniSearchHit>|null $furni
     * @param SearchSection<BadgeSearchHit>|null $badges
     * @param list<SearchKind>                   $requested the kinds the answer carries, in the server's order
     */
    private function __construct(
        public ?SearchSection $users,
        public ?SearchSection $groups,
        public ?SearchSection $rooms,
        public ?SearchSection $furni,
        public ?SearchSection $badges,
        public array $requested,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        $requested = [];
        foreach (SearchKind::cases() as $kind) {
            if (array_key_exists($kind->value, $r->data())) {
                $requested[] = $kind;
            }
        }

        return new self(
            users: self::sectionOf($r, 'users', static fn(Reader $h): UserSearchHit => UserSearchHit::fromReader($h)),
            groups: self::sectionOf($r, 'groups', static fn(Reader $h): GroupSearchHit => GroupSearchHit::fromReader($h)),
            rooms: self::sectionOf($r, 'rooms', static fn(Reader $h): RoomSearchHit => RoomSearchHit::fromReader($h)),
            furni: self::sectionOf($r, 'furni', static fn(Reader $h): FurniSearchHit => FurniSearchHit::fromReader($h)),
            badges: self::sectionOf($r, 'badges', static fn(Reader $h): BadgeSearchHit => BadgeSearchHit::fromReader($h)),
            requested: $requested,
            context: $context,
        );
    }

    /**
     * One kind's section, or null when it was not requested or could not be served.
     *
     * @return SearchSection<UserSearchHit|GroupSearchHit|RoomSearchHit|FurniSearchHit|BadgeSearchHit>|null
     */
    public function section(SearchKind $kind): ?SearchSection
    {
        return match ($kind) {
            SearchKind::Users => $this->users,
            SearchKind::Groups => $this->groups,
            SearchKind::Rooms => $this->rooms,
            SearchKind::Furni => $this->furni,
            SearchKind::Badges => $this->badges,
        };
    }

    /**
     * The requested kinds that could not be served (failed, or out of time). The call still succeeded:
     * the other sections are good. Retry the call, or the kind's own search, for these.
     *
     * @return list<SearchKind>
     */
    public function unavailable(): array
    {
        return array_values(array_filter($this->requested, fn(SearchKind $kind): bool => $this->section($kind) === null));
    }

    /**
     * @template T of object
     *
     * @param callable(Reader): T $hit
     *
     * @return SearchSection<T>|null
     */
    private static function sectionOf(Reader $r, string $key, callable $hit): ?SearchSection
    {
        $section = $r->nullableObject($key);

        return $section === null ? null : new SearchSection($section->listOf('items', $hit), $section->bool('has_more'), $section->string('search_url'));
    }
}
