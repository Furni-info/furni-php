<?php

declare(strict_types=1);

namespace Furni\Operations;

use InvalidArgumentException;

/**
 * The registry of Furni.info API operations: every GET the SDK implements, with its path, hotel
 * handling and parameters. Derived from the published OpenAPI contract; hotel semantics follow the
 * contract.
 *
 * @internal
 */
final class Operations
{
    private const FURNI_TYPES = ['floor', 'wall', 'clothing', 'effect', 'badge', 'pet', 'other'];

    private const RARITY_TIERS = ['unique', 'legendary', 'mythical', 'epic', 'rare', 'uncommon', 'common'];

    private const DATASETS = [
        'catalog', 'revisions', 'bundles', 'recipes', 'crackables', 'clothing', 'clothing_stats', 'badges',
        'badge_stats', 'achievements', 'prices', 'price_history', 'market_events', 'offers', 'ltd_serials',
        'shop', 'shop_history', 'users', 'presence', 'presence_history', 'sessions', 'outfit_history',
        'motto_history', 'name_history', 'level_history', 'wardrobe', 'user_badges', 'user_achievements',
        'friends', 'friendship_events', 'groups', 'group_membership_events', 'rooms', 'room_name_history',
        'room_ratings', 'room_ownership_events', 'user_events', 'activity', 'movers', 'deals', 'trending', 'volume', 'erasures', 'leaderboards',
        'figuredata', 'effects',
    ];

    /**
     * The contract's declared cost per request (`x-furni-cost`) where it is not 1. Indicative: the
     * server's `X-RateLimit-Cost` is the authority, and once seen it replaces these (CostLedger).
     */
    private const COSTS = [
        'meta.health' => 0, 'meta.quota' => 0, 'meta.changelog' => 0, 'meta.coverage' => 0, 'figures.decode' => 0, 'figures.encode' => 0, 'render.room.decor' => 0,
        'furni.index' => 2, 'clothing.index' => 2, 'bundles.index' => 2, 'recipes.index' => 2, 'crackables.index' => 2,
        'market.prices' => 3, 'market.offers' => 3, 'market.ltd' => 2, 'presence.history' => 2, 'users.timeline' => 2, 'users.search' => 2, 'groups.search' => 2, 'rooms.search' => 2, 'badges.index' => 2, 'clothing.popular' => 2, 'insights.leaderboards' => 2, 'market.events' => 2, 'rooms.composed.create' => 3, 'insights.movers' => 2, 'hotels.search' => 3, 'furni.similar' => 2, 'insights.deals' => 2, 'insights.trending' => 2, 'insights.volume' => 2,
    ];

    /** The activity ticker's types, shared by its pages and its tail. */
    private const ACTIVITY_TYPES = ['user.outfit_changed', 'user.motto_changed', 'user.renamed', 'user.level_up', 'user.badge_first_seen', 'user.friend_added', 'user.friend_removed',
        'user.group_joined', 'user.group_left', 'user.group_admin_gained', 'user.group_admin_lost', 'user.room_acquired', 'user.room_lost', 'room.renamed', 'user.came_online', 'user.went_offline'];

    /** The market log's types, shared by the hotel and the item log. */
    private const MARKET_EVENT_TYPES = ['market.listed', 'market.delisted', 'market.price_dropped', 'market.price_rose', 'market.appeared', 'market.disappeared', 'market.offer_listed', 'market.offer_vanished'];

    /**
     * The closed event-type set of each multi-type stream (its contract `oneOf`; EventStreamsTest
     * checks them). `types()` refuses any other type before a request.
     */
    public const STREAM_TYPES = [
        'users.friends.events' => ['user.friend_added', 'user.friend_removed'],
        'users.groups.events' => ['user.group_joined', 'user.group_left', 'user.group_admin_gained', 'user.group_admin_lost'],
        'users.rooms.events' => ['user.room_acquired', 'user.room_lost'],
        'groups.members.events' => ['group.member_joined', 'group.member_left', 'group.admin_gained', 'group.admin_lost'],
        'rooms.owners' => ['room.owner_acquired', 'room.owner_lost'],
        'users.timeline' => ['user.renamed', 'user.motto_changed', 'user.level_up', 'user.outfit_changed', 'user.badge_first_seen', 'user.friend_added', 'user.friend_removed',
            'user.group_joined', 'user.group_left', 'user.group_admin_gained', 'user.group_admin_lost', 'user.room_acquired', 'user.room_lost'],
        'market.events' => self::MARKET_EVENT_TYPES,
        'furni.market.events' => self::MARKET_EVENT_TYPES,
        'activity.feed' => self::ACTIVITY_TYPES,
    ];

    /** The contract's declared extra cost of an embed (`x-furni-embeds[].cost`) where it is not 0. */
    private const EMBED_COSTS = ['hotels.index' => ['presence' => 1], 'hotels.show' => ['presence' => 1], 'clothing.index' => ['part_sets' => 1]];

    /** @var array<string, Operation>|null */
    private static ?array $all = null;

    private function __construct() {}

    public static function get(string $id): Operation
    {
        return self::all()[$id] ?? throw new InvalidArgumentException(sprintf('Unknown Furni.info operation "%s".', $id));
    }

    /**
     * The operation whose path template matches a concrete request path, if any.
     */
    public static function matchPath(string $path): ?Operation
    {
        $path = '/'.ltrim((string) parse_url($path, PHP_URL_PATH), '/');
        // Static segments (e.g. /furni/search) are registered before templates (/furni/{cn}), as the server routes them.
        foreach (self::all() as $operation) {
            if (preg_match($operation->pathPattern(), $path) === 1) {
                return $operation;
            }
        }

        return null;
    }

    /**
     * What the contract declares one request costs: the operation's `x-furni-cost` plus each
     * requested embed's. The estimate for an operation the client has not seen answered yet.
     *
     * @param list<string> $embeds
     */
    public static function declaredCost(string $operation, array $embeds = []): int
    {
        $cost = self::COSTS[$operation] ?? 1;
        foreach ($embeds as $embed) {
            $cost += self::EMBED_COSTS[$operation][$embed] ?? 0;
        }

        return $cost;
    }

    /** @return array<string, Operation> keyed by operation id; static paths before templated ones */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $operations = [...self::f0(), ...self::f1(), ...self::f2(), ...self::f3(), ...self::f4(), ...self::f5(), ...self::f6(), ...self::f7(), ...self::f8(), ...self::f9()];
        usort($operations, static fn(Operation $a, Operation $b): int => [substr_count($a->path, '{'), $a->id] <=> [substr_count($b->path, '{'), $b->id]);

        $indexed = [];
        foreach ($operations as $operation) {
            $indexed[$operation->id] = $operation;
        }

        return self::$all = $indexed;
    }

    /** @return list<Operation> */
    private static function f0(): array
    {
        return [
            new Operation('meta.health', 'F0', '/meta/health', keyed: false, hotel: HotelParam::None),
            new Operation('meta.quota', 'F0', '/meta/quota', keyed: true, hotel: HotelParam::None, noStore: true),
            new Operation('meta.changelog', 'F0', '/meta/changelog', keyed: false, hotel: HotelParam::None, params: [
                Param::date('since'),
                Param::enum('kind', ['added', 'changed', 'deprecated', 'removed']),
                Param::string('path'),
                Param::limit(200, 50), Param::cursor(), Param::sort(['-date']),
            ], list: true, paginated: true),
            new Operation('meta.coverage', 'F0', '/meta/coverage', keyed: false, hotel: HotelParam::LedgerFilter, params: [
                Param::hotel(),
                Param::enum('dataset', self::DATASETS),
                Param::enum('state', ['collected', 'not_collected', 'paused']),
            ], list: true),
            new Operation('hotels.index', 'F0', '/hotels', keyed: true, hotel: HotelParam::None, params: [
                Param::include(['presence', 'population', 'activity', 'market']),
            ], list: true),
        ];
    }

    /** @return list<Operation> */
    private static function f1(): array
    {
        $cn = '{cn}';

        return [
            // Furni (14)
            new Operation('furni.index', 'F1', '/furni', keyed: true, hotel: HotelParam::LocalizeAndFilter, params: [
                Param::hotel(), Param::string('category'), Param::string('line'), Param::enum('type', self::FURNI_TYPES),
                Param::bool('tradeable'), Param::bool('rare'), Param::bool('ltd'), Param::bool('nft'),
                Param::bool('clothing'), Param::bool('wall'), Param::bool('released'),
                Param::int('release_year'), Param::string('q'), Param::timestamp('changed_since'),
                Param::limit(500, 50), Param::cursor(),
                Param::sort(['classname', '-classname', 'name', '-name', 'release', '-release', 'revision', '-revision', 'first_seen', '-first_seen']),
            ], list: true, paginated: true),
            new Operation('furni.search', 'F1', '/furni/search', keyed: true, hotel: HotelParam::Localize, params: [
                Param::string('q', required: true), Param::hotel(), Param::enum('type', self::FURNI_TYPES), Param::limit(25, 15),
            ], list: true),
            new Operation('furni.resolve', 'F1', '/furni/resolve', keyed: true, hotel: HotelParam::Required, params: [
                Param::hotel(required: true), Param::int('id', required: true), Param::enum('type', ['floor', 'wall']),
            ]),
            new Operation('furni.upcoming', 'F1', '/furni/upcoming', keyed: true, hotel: HotelParam::Localize, params: [
                Param::hotel(), Param::enum('type', self::FURNI_TYPES), Param::timestamp('since'),
                Param::limit(200, 50), Param::cursor(), Param::sort(['-discovered_at']),
            ], list: true, paginated: true),
            new Operation('furni.lines', 'F1', '/furni/lines', keyed: true, hotel: HotelParam::FilterCounts, params: [
                Param::hotel(), Param::limit(500, 100), Param::cursor(), Param::sort(['line']),
            ], list: true, paginated: true),
            new Operation('furni.line', 'F1', '/furni/lines/{line}', keyed: true, hotel: HotelParam::Localize, params: [
                Param::hotel(), Param::limit(200, 50), Param::cursor(),
                Param::sort(['release', '-release', 'classname', '-classname', 'name', '-name']),
            ], paginated: true, pagedField: 'items'),
            new Operation('furni.categories', 'F1', '/furni/categories', keyed: true, hotel: HotelParam::FilterCounts, params: [
                Param::hotel(),
            ], list: true),
            new Operation('furni.show', 'F1', "/furni/{$cn}", keyed: true, hotel: HotelParam::Localize, params: [Param::hotel()]),
            new Operation('furni.names', 'F1', "/furni/{$cn}/names", keyed: true, hotel: HotelParam::None),
            new Operation('furni.revisions', 'F1', "/furni/{$cn}/revisions", keyed: true, hotel: HotelParam::None, params: [
                Param::limit(200, 50), Param::cursor(), Param::sort(['-revision']),
            ], paginated: true, pagedField: 'revisions'),
            new Operation('furni.revision', 'F1', "/furni/{$cn}/revisions/{rev}", keyed: true, hotel: HotelParam::None),
            new Operation('furni.recipes', 'F1', "/furni/{$cn}/recipes", keyed: true, hotel: HotelParam::Valuation, params: [Param::hotel()]),
            new Operation('furni.loot', 'F1', "/furni/{$cn}/loot", keyed: true, hotel: HotelParam::Localize, params: [Param::hotel()]),
            new Operation('furni.similar', 'F1', "/furni/{$cn}/similar", keyed: true, hotel: HotelParam::Valuation, params: [Param::hotel(), Param::limit(25, 10)], list: true),
            new Operation('furni.bundles', 'F1', "/furni/{$cn}/bundles", keyed: true, hotel: HotelParam::Localize, params: [
                Param::hotel(), Param::limit(200, 50), Param::cursor(), Param::sort(['-first_release_seen_at']),
            ], paginated: true, pagedField: 'bundles'),

            // Clothing (3)
            new Operation('clothing.index', 'F1', '/clothing', keyed: true, hotel: HotelParam::LocalizeAndFilter, params: [
                Param::hotel(), Param::string('part'), Param::enum('gender', ['M', 'F', 'U']),
                Param::bool('colorable'), Param::bool('tradeable'), Param::bool('ltd'), Param::bool('nft'), Param::bool('rare'),
                Param::string('line'), Param::int('release_year'), Param::timestamp('changed_since'),
                Param::limit(500, 50), Param::cursor(),
                Param::sort(['classname', '-classname', 'name', '-name', 'release', '-release']), Param::include(['part_sets']),
            ], list: true, paginated: true),
            new Operation('clothing.parts', 'F1', '/clothing/parts', keyed: true, hotel: HotelParam::None, list: true),
            new Operation('clothing.show', 'F1', "/clothing/{$cn}", keyed: true, hotel: HotelParam::Localize, params: [Param::hotel()]),

            // Bundles (2)
            new Operation('bundles.index', 'F1', '/bundles', keyed: true, hotel: HotelParam::Localize, params: [
                Param::hotel(), Param::string('contains'), Param::bool('exclusive'), Param::bool('in_shop'),
                Param::timestamp('changed_since'), Param::limit(200, 50), Param::cursor(),
                Param::sort(['-first_release', 'first_release', 'name', '-name', 'code', '-code', 'price', '-price']),
            ], list: true, paginated: true),
            new Operation('bundles.show', 'F1', '/bundles/{code}', keyed: true, hotel: HotelParam::Valuation, params: [Param::hotel()]),

            // Recipes (4)
            new Operation('recipes.index', 'F1', '/recipes', keyed: true, hotel: HotelParam::Valuation, params: [
                Param::hotel(), Param::string('table'), Param::string('ingredient'), Param::string('output'),
                Param::timestamp('changed_since'), Param::limit(500, 50), Param::cursor(), Param::sort(['output', 'table']),
            ], list: true, paginated: true),
            new Operation('recipes.tables', 'F1', '/recipes/tables', keyed: true, hotel: HotelParam::Localize, params: [
                Param::hotel(), Param::limit(200, 50), Param::cursor(), Param::sort(['table']),
            ], list: true, paginated: true),
            new Operation('recipes.table', 'F1', "/recipes/tables/{$cn}", keyed: true, hotel: HotelParam::Valuation, params: [
                Param::hotel(), Param::limit(200, 50), Param::cursor(), Param::sort(['output']),
            ], paginated: true, pagedField: 'recipes'),
            new Operation('recipes.show', 'F1', '/recipes/{output}', keyed: true, hotel: HotelParam::Valuation, params: [Param::hotel()]),

            // Crackables (2)
            new Operation('crackables.index', 'F1', '/crackables', keyed: true, hotel: HotelParam::Localize, params: [
                Param::hotel(), Param::string('drops'), Param::enum('source', ['furni', 'archive']),
                Param::limit(200, 50), Param::cursor(),
                // `-observed_drops` was removed from the contract and is rejected locally.
                Param::sort(['classname', '-classname', 'unique_drops', '-unique_drops']),
            ], list: true, paginated: true),
            new Operation('crackables.show', 'F1', "/crackables/{$cn}", keyed: true, hotel: HotelParam::Valuation, params: [Param::hotel()]),

            // Figures (2, keyless)
            new Operation('figures.encode', 'F1', '/figures/encode', keyed: false, hotel: HotelParam::Localize, params: [
                Param::string('items', required: true), Param::enum('gender', ['M', 'F']), Param::bool('base'), Param::hotel(),
            ]),
            new Operation('figures.decode', 'F1', '/figures/{figure}', keyed: false, hotel: HotelParam::Localize, params: [Param::hotel()]),
            // The figure data: every set and palette, hotel-independent.
            new Operation('figures.sets', 'F1', '/figures/sets', keyed: true, hotel: HotelParam::None, params: [
                Param::string('type'), Param::enum('gender', ['M', 'F', 'U']), Param::limit(1000, 500), Param::cursor(),
            ], list: true, paginated: true),
            new Operation('figures.palettes', 'F1', '/figures/palettes', keyed: true, hotel: HotelParam::None, list: true),

            // Effects: the effect and dance catalogue, localized when a hotel is given.
            new Operation('effects.list', 'F1', '/effects', keyed: true, hotel: HotelParam::Localize, params: [
                Param::enum('type', ['fx', 'dance']), Param::bool('has_art'), Param::hotel(),
            ], list: true),

            // Room decor: the catalogue of floor, wall and landscape patterns the room renderer draws. Keyless, global.
            new Operation('render.room.decor', 'F1', '/render/room/decor', keyed: false, hotel: HotelParam::None, params: [Param::string('cb')]),

            // Hand items: the ids the avatar render's `crr=N` / `drk=N` accept, with the modes that have art.
            new Operation('hand_items.list', 'F1', '/hand-items', keyed: true, hotel: HotelParam::Localize, params: [
                Param::bool('has_art'), Param::enum('mode', ['crr', 'drk']), Param::hotel(),
            ], list: true),
        ];
    }

    /**
     * Live Market: the hotel-native endpoints take the hotel as
     * their path segment, so they carry no `hotel` parameter.
     *
     * @return list<Operation>
     */
    private static function f2(): array
    {
        $cn = '{cn}';

        return [
            new Operation('market.prices', 'F2', '/hotels/{hotel}/market/prices', keyed: true, hotel: HotelParam::None, params: [
                Param::timestamp('changed_since'), Param::enum('state', ['priced', 'no_offers', 'unknown', 'expired']),
                Param::string('category'), Param::string('line'), Param::enum('type', self::FURNI_TYPES),
                Param::bool('tradeable'), Param::bool('ltd'), Param::int('min_price'), Param::int('max_price'),
                Param::limit(1000, 200), Param::cursor(),
                Param::sort(['classname', 'current_price', '-current_price', 'as_of', '-as_of', 'verified_at', '-verified_at']),
            ], list: true, paginated: true),
            new Operation('market.offers', 'F2', '/hotels/{hotel}/market/offers', keyed: true, hotel: HotelParam::None, params: [
                Param::string('classname'), Param::bool('ltd'), Param::int('serial'), Param::int('min_price'), Param::int('max_price'),
                Param::timestamp('listed_since'), Param::limit(1000, 200), Param::cursor(),
                // `time_left_s` is not observed in V1 and is not sortable (400 invalid-parameter).
                Param::sort(['price', '-price', 'first_seen_at', '-first_seen_at']),
            ], list: true, paginated: true),
            new Operation('market.ltd', 'F2', '/hotels/{hotel}/market/ltd', keyed: true, hotel: HotelParam::None, params: [
                Param::string('classname'), Param::bool('open_only'), Param::limit(200, 50), Param::cursor(),
                Param::sort(['-last_seen_at', 'classname', '-distinct_serials_seen', '-open_serials', 'cheapest_open']),
            ], list: true, paginated: true),
            new Operation('furni.market', 'F2', "/furni/{$cn}/market", keyed: true, hotel: HotelParam::Filter, params: [Param::hotel()]),
            new Operation('furni.market.offers', 'F2', "/furni/{$cn}/market/offers", keyed: true, hotel: HotelParam::Required, params: [
                Param::hotel(required: true), Param::limit(500, 100), Param::cursor(),
                // `serial` only when the item's entries are listings; on groups the server answers 400.
                Param::sort(['price', '-price', 'first_seen_at', '-first_seen_at', 'serial']),
            ], paginated: true, pagedField: 'offers'),
            new Operation('furni.market.serials', 'F2', "/furni/{$cn}/market/serials", keyed: true, hotel: HotelParam::Required, params: [
                Param::hotel(required: true), Param::int('serial'), Param::bool('open'), Param::limit(1000, 100), Param::cursor(),
                Param::sort(['serial', '-first_seen_at', '-last_seen_at', 'price']),
            ], paginated: true, pagedField: 'sightings'),
        ];
    }

    /**
     * Users core: every operation has the hotel in its path, so none takes a `hotel` parameter.
     *
     * @return list<Operation>
     */
    private static function f3(): array
    {
        $user = '/hotels/{hotel}/users/{id}';
        $group = '/hotels/{hotel}/groups/{id}';
        $room = '/hotels/{hotel}/rooms/{id}';
        $none = HotelParam::None;

        return [
            new Operation('users.resolve', 'F3', '/hotels/{hotel}/users/resolve', keyed: true, hotel: $none, params: [Param::string('name', required: true)]),
            new Operation('users.show', 'F3', $user, keyed: true, hotel: $none),
            new Operation('users.presence', 'F3', "{$user}/presence", keyed: true, hotel: $none),
            new Operation('users.outfit', 'F3', "{$user}/outfit", keyed: true, hotel: $none),
            new Operation('users.wardrobe', 'F3', "{$user}/wardrobe", keyed: true, hotel: $none, params: [
                Param::string('part'), Param::bool('worn_now'), Param::limit(500, 100), Param::cursor(),
                Param::sort(['-first_seen_at', 'first_seen_at']),
            ], list: true, paginated: true),
            new Operation('users.badges', 'F3', "{$user}/badges", keyed: true, hotel: $none, params: [
                Param::bool('achievement'), Param::enum('rarity', self::RARITY_TIERS), Param::limit(500, 100), Param::cursor(),
                Param::sort(['-first_seen_at', 'first_seen_at', 'rarity', 'code']),
            ], list: true, paginated: true),
            new Operation('users.achievements', 'F3', "{$user}/achievements", keyed: true, hotel: $none, params: [
                Param::string('category'), Param::limit(300, 100), Param::cursor(),
                Param::sort(['-score', 'score', 'level', '-level', 'name']),
            ], paginated: true, pagedField: 'achievements'),
            new Operation('users.friends', 'F3', "{$user}/friends", keyed: true, hotel: $none, params: [
                Param::bool('online'), Param::limit(500, 100), Param::cursor(), Param::sort(['name', '-since', 'since']),
            ], list: true, paginated: true),
            new Operation('users.groups', 'F3', "{$user}/groups", keyed: true, hotel: $none, params: [
                Param::bool('admin'), Param::limit(200, 50), Param::cursor(), Param::sort(['-since', 'since', 'name', '-member_count']),
            ], list: true, paginated: true),
            new Operation('users.rooms', 'F3', "{$user}/rooms", keyed: true, hotel: $none, params: [
                Param::limit(200, 50), Param::cursor(), Param::sort(['-rating', 'rating', 'created_at', '-created_at', 'name']),
            ], list: true, paginated: true),
            new Operation('groups.resolve', 'F3', '/hotels/{hotel}/groups/resolve', keyed: true, hotel: $none, params: [Param::string('badge', required: true)]),
            new Operation('groups.show', 'F3', $group, keyed: true, hotel: $none),
            new Operation('groups.members', 'F3', "{$group}/members", keyed: true, hotel: $none, params: [
                Param::bool('admin'), Param::bool('online'), Param::limit(1000, 100), Param::cursor(),
                // `name` and `-member_account_created_at` only up to a member bound (policy): above it, 400 `param: sort`.
                Param::sort(['-since', 'since', 'name', '-member_account_created_at']),
            ], list: true, paginated: true),
            new Operation('rooms.resolve', 'F3', '/hotels/{hotel}/rooms/resolve', keyed: true, hotel: $none, params: [Param::int('numeric_id', required: true)]),
            new Operation('rooms.show', 'F3', $room, keyed: true, hotel: $none),
            new Operation('rooms.ratings', 'F3', "{$room}/ratings", keyed: true, hotel: $none, params: [
                Param::date('from'), Param::date('to'), Param::limit(520, 104), Param::cursor(),
            ], list: true, paginated: true),
            new Operation('achievements.list', 'F3', '/hotels/{hotel}/achievements', keyed: true, hotel: $none, params: [
                Param::string('category'), Param::string('state'), Param::limit(500, 200), Param::cursor(),
                Param::sort(['name', 'category', 'created_at', '-created_at']),
            ], list: true, paginated: true),
            new Operation('achievements.show', 'F3', '/hotels/{hotel}/achievements/{id}', keyed: true, hotel: $none),
        ];
    }

    /**
     * Streams: the per-user, group and room event streams, sessions, and the activity feed. Every
     * stream pages on (detected_at, id) descending and holds back its newest 120 s.
     *
     * @return list<Operation>
     */
    private static function f4(): array
    {
        $user = '/hotels/{hotel}/users/{id}';
        $none = HotelParam::None;
        $page = static fn(): array => [Param::limit(200, 50), Param::cursor()];
        // One-type streams take since, cursor, limit only; multi-type ones add types.
        $history = static fn(string $id, string $path): Operation => new Operation($id, 'F4', $path, keyed: true, hotel: $none, params: [Param::timestamp('since'), ...$page()], list: true, paginated: true);
        $stream = static fn(string $id, string $path): Operation => new Operation($id, 'F4', $path, keyed: true, hotel: $none, params: [Param::string('types'), Param::timestamp('since'), ...$page()], list: true, paginated: true);

        return [
            $stream('users.friends.events', "{$user}/friends/events"),
            $stream('users.groups.events', "{$user}/groups/events"),
            $stream('users.rooms.events', "{$user}/rooms/events"),
            $stream('groups.members.events', '/hotels/{hotel}/groups/{id}/members/events'),
            $history('users.names', "{$user}/names"),
            $history('users.mottos', "{$user}/mottos"),
            $history('users.levels', "{$user}/levels"),
            $history('users.outfits', "{$user}/outfits"),
            new Operation('users.sessions', 'F4', "{$user}/sessions", keyed: true, hotel: $none, params: [Param::timestamp('from'), Param::timestamp('to'), ...$page()], list: true, paginated: true),
            $stream('users.timeline', "{$user}/timeline"),
            $history('rooms.names', '/hotels/{hotel}/rooms/{id}/names'),
            $stream('rooms.owners', '/hotels/{hotel}/rooms/{id}/owners'),
            // A filtered view, not an append-only log: pages can gain rows inside a served range (05).
            new Operation('activity.feed', 'F4', '/hotels/{hotel}/activity', keyed: true, hotel: $none, params: [
                Param::string('types'), Param::timestamp('since'), Param::timestamp('until'), ...$page(), Param::sort(['-detected_at', 'detected_at']),
            ], list: true, paginated: true),
        ];
    }

    /**
     * Badges, clothing stats and leaderboards: the badge code list everywhere; the hotel facet, the
     * owner and wearer samples, wear statistics and the boards on a hotel.
     *
     * @return list<Operation>
     */
    private static function f7(): array
    {
        $tiers = ['unique', 'legendary', 'mythical', 'epic', 'rare', 'uncommon', 'common'];

        return [
            new Operation('badges.index', 'F7', '/badges', keyed: true, hotel: HotelParam::Localize, params: [
                Param::hotel(), Param::string('q'), Param::bool('achievement'), Param::enum('rarity', $tiers), Param::timestamp('changed_since'),
                Param::limit(500, 50), Param::cursor(), Param::sort(['code', 'name', 'official_owners', '-official_owners', 'earners_30d', '-earners_30d', 'first_seen', '-first_seen']),
            ], list: true, paginated: true),
            new Operation('badges.show', 'F7', '/badges/{code}', keyed: true, hotel: HotelParam::Localize, params: [Param::hotel()]),
            new Operation('badges.owners', 'F7', '/badges/{code}/owners', keyed: true, hotel: HotelParam::Required, params: [
                Param::hotel(required: true), Param::limit(50, 20), Param::sort(['first_seen', '-first_seen', 'random']),
            ], list: true),
            new Operation('clothing.popularity', 'F7', '/clothing/{cn}/popularity', keyed: true, hotel: HotelParam::Required, params: [Param::hotel(required: true)]),
            new Operation('clothing.colors', 'F7', '/clothing/{cn}/colors', keyed: true, hotel: HotelParam::Required, params: [Param::hotel(required: true), Param::limit(100, 20)]),
            new Operation('clothing.wearers', 'F7', '/clothing/{cn}/wearers', keyed: true, hotel: HotelParam::Required, params: [
                Param::hotel(required: true), Param::limit(50, 20), Param::sort(['-observed_at', 'random']),
            ], list: true),
            new Operation('clothing.popular', 'F7', '/clothing/popular', keyed: true, hotel: HotelParam::Required, params: [
                Param::hotel(required: true), Param::string('part'), Param::enum('metric', ['wearers', 'owners']), Param::limit(100, 25), Param::cursor(),
            ], list: true, paginated: true),
            new Operation('insights.leaderboards', 'F7', '/hotels/{hotel}/insights/leaderboards/{board}', keyed: true, hotel: HotelParam::None, params: [
                Param::string('part'), Param::limit(200, 50), Param::cursor(),
            ], paginated: true, pagedField: 'entries'),
        ];
    }

    /**
     * Watermark-fed: the market log (hotel and item), its server-sent tail, the activity tail
     *, and the movers.
     *
     * @return list<Operation>
     */
    private static function f8(): array
    {
        $log = [Param::string('types'), Param::timestamp('since'), Param::timestamp('until'), Param::limit(200, 50), Param::cursor()];

        return [
            new Operation('market.events', 'F8', '/hotels/{hotel}/market/events', keyed: true, hotel: HotelParam::None, params: [$log[0], Param::string('classname'), ...array_slice($log, 1), Param::sort(['-detected_at', 'detected_at'])], list: true, paginated: true),
            // Hourly and daily are served; daily answers not_collected (daily-not-collected) while the hotel has no daily point yet.
            new Operation('furni.market.history', 'F8', '/furni/{cn}/market/history', keyed: true, hotel: HotelParam::Required, params: [
                Param::hotel(required: true), Param::enum('period', ['7d', '14d', '30d', '90d', '1y', 'all']), Param::enum('resolution', ['daily', 'hourly']),
                Param::date('from'), Param::date('to'), Param::limit(2000, 400), Param::cursor(),
            ], paginated: true, pagedField: 'points'),
            new Operation('furni.market.events', 'F8', '/furni/{cn}/market/events', keyed: true, hotel: HotelParam::Required, params: [Param::hotel(required: true), ...$log], list: true, paginated: true),
            new Operation('market.stats', 'F2', '/hotels/{hotel}/market/stats', keyed: true, hotel: HotelParam::None),
            new Operation('insights.deals', 'F2', '/hotels/{hotel}/insights/deals', keyed: true, hotel: HotelParam::None, params: [
                Param::number('min_discount'), Param::enum('min_confidence', ['low', 'medium', 'high']), Param::string('category'), Param::int('min_price'), Param::int('max_price'),
                Param::sort(['-discount', 'current_price', '-sold_count_30d']), Param::limit(200, 50), Param::cursor(),
            ], list: true, paginated: true),
            new Operation('insights.trending', 'F2', '/hotels/{hotel}/insights/trending', keyed: true, hotel: HotelParam::None, params: [
                Param::number('min_velocity'), Param::string('category'), Param::limit(200, 50), Param::cursor(),
            ], list: true, paginated: true),
            new Operation('insights.volume', 'F2', '/hotels/{hotel}/insights/volume', keyed: true, hotel: HotelParam::None, params: [
                Param::enum('window', ['24h', '7d', '30d']), Param::enum('by', ['credits', 'sales']), Param::string('category'), Param::limit(200, 50), Param::cursor(),
            ], list: true, paginated: true),
            new Operation('furni.visual', 'F1', '/furni/{cn}/visual', keyed: true, hotel: HotelParam::None, params: [Param::int('rev')]),
            new Operation('insights.movers', 'F8', '/hotels/{hotel}/insights/movers', keyed: true, hotel: HotelParam::None, params: [
                Param::enum('window', ['24h', '7d', '30d']), Param::enum('direction', ['up', 'down']), Param::int('min_sold'), Param::int('min_price'), Param::limit(200, 50), Param::cursor(),
            ], list: true, paginated: true),
        ];
    }

    /**
     * Shop: NL only (other hotels answer `not_covered`); six-hourly observations.
     *
     * @return list<Operation>
     */
    private static function f9(): array
    {
        $none = HotelParam::None;
        $shop = '/hotels/{hotel}/shop';

        return [
            new Operation('shop.pages', 'F9', "{$shop}/pages", keyed: true, hotel: $none, params: [Param::bool('flat')]),
            new Operation('shop.page', 'F9', "{$shop}/pages/{id}", keyed: true, hotel: $none),
            new Operation('shop.offers', 'F9', "{$shop}/offers", keyed: true, hotel: $none, params: [
                Param::string('classname'), Param::enum('currency', ['credits', 'diamonds', 'duckets', 'other']), Param::int('club'), Param::bool('limited'), Param::int('page_id'),
                Param::limit(500, 100), Param::cursor(), Param::sort(['page', 'credits', '-credits', 'name']),
            ], list: true, paginated: true),
            new Operation('shop.limited', 'F9', "{$shop}/limited", keyed: true, hotel: $none, params: [
                Param::limit(500, 100), Param::cursor(), Param::sort(['-sold_share', 'remaining', '-first_seen_at', 'credits']),
            ], list: true, paginated: true),
            new Operation('shop.history', 'F9', "{$shop}/history", keyed: true, hotel: $none, params: [
                Param::string('classname', required: true), Param::bool('open'), Param::limit(200, 50), Param::cursor(), Param::sort(['-first_seen_at', 'first_seen_at']),
            ], list: true, paginated: true),
        ];
    }

    /**
     * Search: bounded, ranked lists (no cursor). The `q` lengths are the server's to check.
     *
     * @return list<Operation>
     */
    private static function f6(): array
    {
        $none = HotelParam::None;

        return [
            new Operation('users.search', 'F6', '/hotels/{hotel}/users/search', keyed: true, hotel: $none, params: [
                Param::string('q', required: true), Param::bool('former_names'), Param::limit(25, 10),
            ], list: true),
            // `types` is a comma list like an embed list (de-duplicated, sorted); `limit` is per section.
            new Operation('hotels.search', 'F6', '/hotels/{hotel}/search', keyed: true, hotel: $none, params: [
                Param::string('q', required: true), new Param('types', ParamType::Include, false, ['users', 'groups', 'rooms', 'furni', 'badges']), Param::limit(10, 5),
            ]),
            new Operation('badges.search', 'F6', '/badges/search', keyed: true, hotel: HotelParam::Localize, params: [
                Param::string('q', required: true), Param::hotel(), Param::limit(25, 15),
            ], list: true),
            new Operation('groups.search', 'F6', '/hotels/{hotel}/groups/search', keyed: true, hotel: $none, params: [
                Param::string('q', required: true), Param::enum('type', ['normal', 'exclusive', 'closed']), Param::limit(25, 10),
            ], list: true),
            new Operation('rooms.search', 'F6', '/hotels/{hotel}/rooms/search', keyed: true, hotel: $none, params: [
                Param::string('q', required: true), Param::string('category'), Param::limit(25, 10),
            ], list: true),
        ];
    }

    /**
     * Presence: one hotel's card, its live presence, and the presence series.
     *
     * @return list<Operation>
     */
    private static function f5(): array
    {
        $none = HotelParam::None;

        return [
            // `include` is always sent: the card's default groups when with() names none.
            new Operation('hotels.show', 'F5', '/hotels/{hotel}', keyed: true, hotel: $none, params: [
                Param::include(['presence', 'population', 'activity', 'market']),
            ]),
            new Operation('hotels.presence', 'F5', '/hotels/{hotel}/presence', keyed: true, hotel: $none),
            new Operation('presence.history', 'F5', '/hotels/{hotel}/presence/history', keyed: true, hotel: $none, params: [
                // The range rules (bucket per range, at most 400 days) are the server's; `from` and
                // `to` default to its own clock, never the client's.
                Param::timestamp('from'), Param::timestamp('to'), Param::enum('bucket', ['60', '300', '3600', '86400']),
                Param::limit(1000, 500), Param::cursor(),
            ], list: true, paginated: true),
        ];
    }
}
