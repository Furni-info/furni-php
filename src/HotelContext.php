<?php

declare(strict_types=1);

namespace Furni;

use Furni\Cache\CacheMode;
use Furni\Context\QueryContext;
use Furni\Query\Achievements\AchievementsQuery;
use Furni\Query\Badges\HotelBadgesQuery;
use Furni\Query\Bundles\BundlesQuery;
use Furni\Query\Clothing\HotelClothingQuery;
use Furni\Query\Crackables\CrackablesQuery;
use Furni\Query\Effects\EffectsQuery;
use Furni\Query\Events\ActivityQuery;
use Furni\Query\Furni\FurniQuery;
use Furni\Query\HandItems\HandItemsQuery;
use Furni\Query\Meta\CoverageQuery;
use Furni\Query\Presence\PresenceScope;
use Furni\Query\QuerySpec;
use Furni\Query\Recipes\RecipesQuery;
use Furni\Query\Search\HotelSearchQuery;
use Furni\RateLimit\RateLimitState;
use Furni\Resources\FiguresResource;
use Furni\Resources\GroupsResource;
use Furni\Resources\LeaderboardsResource;
use Furni\Resources\MarketResource;
use Furni\Resources\RoomsResource;
use Furni\Resources\ShopResource;
use Furni\Resources\UsersResource;

/**
 * A hotel context: `$client->hotel(Hotel::NL)`.
 *
 * Everything built from it inherits the hotel. It is applied exactly where an operation's contract
 * declares a `hotel` parameter, with that parameter's contract meaning (localize, filter, add a
 * valuation…), and ignored for hotel-independent operations. There is no per-call hotel argument
 * anywhere in the SDK: to address another hotel, open another context.
 *
 * Every family is available here (furni, clothing, bundles, recipes, crackables, figures), and
 * so are the hotel-native families, which exist only here: the market, users, groups, rooms and
 * achievements.
 */
final class HotelContext
{
    public readonly Hotel $hotel;

    /** The client's shared rate-limit picture. */
    public readonly RateLimitState $rateLimits;

    /** @internal */
    public function __construct(private readonly QueryContext $context)
    {
        $hotel = $context->spec->hotel;
        if ($hotel === null) {
            throw new \LogicException('A HotelContext needs a hotel.');
        }
        $this->hotel = $hotel;
        $this->rateLimits = $context->runtime->rateLimits;
    }

    /**
     * The furni catalogue as this hotel serves it: localized names; lists are limited to the
     * items this hotel carries, exact lookups are not: `page()`, `stream()`, `search()`, `get()`,
     * `find()`, `item()`… Getting it makes no request.
     */
    public function furni(): FurniQuery
    {
        return new FurniQuery($this->context, new QuerySpec('furni.index'));
    }

    /**
     * One call for a search box: the best few users, groups, rooms, furni and badges matching `$q` on this
     * hotel, grouped by kind (`types()`, `take()`, `get()`). 2–80 characters. Getting it makes no
     * request until `get()`.
     *
     * @since 1.0.0-beta.2
     */
    public function search(string $q): HotelSearchQuery
    {
        return new HotelSearchQuery($this->context, (new QuerySpec('hotels.search', ['hotel' => $this->hotel->value]))->withFilters(['q' => $q]));
    }

    /**
     * The wearables as this hotel serves them: localized; the list holds only items this hotel
     * carries: `page()`, `stream()`, `get()`, `parts()`… Getting it makes no request.
     */
    /**
     * The hotel's badges with their counts and rarity there, `get($code)`, and `item($code)->owners()`.
     * Getting it makes no request.
     */
    public function badges(): HotelBadgesQuery
    {
        return new HotelBadgesQuery($this->context, new QuerySpec('badges.index'));
    }

    public function clothing(): HotelClothingQuery
    {
        return new HotelClothingQuery($this->context, new QuerySpec('clothing.index'));
    }

    /**
     * The room bundles with names localized to this hotel and valuations on it (observations stay
     * NL's): `page()`, `stream()`, `get()`… Getting it makes no request.
     */
    public function bundles(): BundlesQuery
    {
        return new BundlesQuery($this->context, new QuerySpec('bundles.index'));
    }

    /**
     * The crafting graph with names localized to this hotel and valuations on it: `page()`,
     * `get($output)`, `tables()`, `table($cn)`… Getting it makes no request.
     */
    public function recipes(): RecipesQuery
    {
        return new RecipesQuery($this->context, new QuerySpec('recipes.index'));
    }

    /**
     * The crackable containers with names localized to this hotel and valuations on it: `page()`,
     * `get()`… Getting it makes no request.
     */
    public function crackables(): CrackablesQuery
    {
        return new CrackablesQuery($this->context, new QuerySpec('crackables.index'));
    }

    /**
     * The effect and dance catalogue with names localized to this hotel: `filter()`, `list()`.
     * Getting it makes no request.
     */
    public function effects(): EffectsQuery
    {
        return new EffectsQuery($this->context, new QuerySpec('effects.list'));
    }

    /**
     * The hand-item reference, names localized to this hotel: `filter()`, `list()`. Getting it makes no request.
     */
    public function handItems(): HandItemsQuery
    {
        return new HandItemsQuery($this->context, new QuerySpec('hand_items.list'));
    }

    /**
     * The figure utilities, with item names localized to this hotel: `decode($figure)` and
     * `encode($items)` need no API key; `sets()` and `palettes()` (hotel-independent) do. No
     * request until a terminal is called.
     */
    public function figures(): FiguresResource
    {
        return new FiguresResource($this->context);
    }

    /**
     * This hotel's marketplace: price heads, the open offer book and the LTD registry
     * (`prices()`, `offers()`, `ltd()`). Getting it makes no request.
     */
    public function market(): MarketResource
    {
        return new MarketResource($this->context, $this->hotel);
    }

    /**
     * The in-game catalogue as last observed (`pages()`, `page($id)`, `offers()`, `limited()`,
     * `history($classname)`). Only NL is observed. Getting it makes no request.
     */
    /** The hotel's leaderboards: `get(Board::…)`, `mostWornClothing(part:)`. Getting it makes no request. */
    public function leaderboards(): LeaderboardsResource
    {
        return new LeaderboardsResource($this->context, $this->hotel);
    }

    public function shop(): ShopResource
    {
        return new ShopResource($this->context, $this->hotel);
    }

    /**
     * This hotel's users: `resolve($name)`, `item($habboId)` for the profile and its subresources.
     * Getting it makes no request.
     */
    public function users(): UsersResource
    {
        return new UsersResource($this->context, $this->hotel);
    }

    /** This hotel's known groups: `resolve($badge)`, `get($groupId)`, `item($groupId)->members()`. */
    public function groups(): GroupsResource
    {
        return new GroupsResource($this->context, $this->hotel);
    }

    /** This hotel's rooms: `resolve(numericId: …)`, `get($roomId)`, `item($roomId)->ratings()`. */
    public function rooms(): RoomsResource
    {
        return new RoomsResource($this->context, $this->hotel);
    }

    /** This hotel's achievement catalogue: `page()`, `stream()`, `get($achievementId)`. */
    public function achievements(): AchievementsQuery
    {
        return new AchievementsQuery($this->context, new QuerySpec('achievements.list', ['hotel' => $this->hotel->value]));
    }

    /** This hotel's activity ticker over public profiles: `types()`, `between()`, `page()`. No `watch()`: it is a filtered view. */
    public function activity(): ActivityQuery
    {
        return new ActivityQuery($this->context, new QuerySpec('activity.feed', ['hotel' => $this->hotel->value]));
    }

    /** This hotel's online count: `get()` now, `history()` over time. Getting it makes no request. */
    public function presence(): PresenceScope
    {
        return new PresenceScope($this->context, $this->hotel);
    }

    /** This hotel's rows of the coverage ledger. */
    public function coverage(): CoverageQuery
    {
        return new CoverageQuery($this->context, new QuerySpec('meta.coverage'));
    }

    /** The same hotel, using the cache differently (see {@see Client::withCache()}). */
    public function withCache(CacheMode $mode): self
    {
        return new self($this->context->with($this->context->spec->withCache($mode)));
    }

    /** The same hotel, waiting according to another profile. */
    public function withProfile(Profile $profile): self
    {
        return new self($this->context->with($this->context->spec->withProfile($profile)));
    }
}
