<?php

declare(strict_types=1);

namespace Furni;

use Furni\Cache\CacheMode;
use Furni\Cache\CacheStore;
use Furni\Context\ContextSpec;
use Furni\Context\QueryContext;
use Furni\Events\Events;
use Furni\Exceptions\FurniException;
use Furni\Http\Transport;
use Furni\Query\Badges\BadgesQuery;
use Furni\Query\Bundles\BundlesQuery;
use Furni\Query\Clothing\ClothingQuery;
use Furni\Query\Crackables\CrackablesQuery;
use Furni\Query\Decor\RoomDecorQuery;
use Furni\Query\Effects\EffectsQuery;
use Furni\Query\Furni\FurniQuery;
use Furni\Query\HandItems\HandItemsQuery;
use Furni\Query\Hotels\HotelsQuery;
use Furni\Query\Meta\CoverageQuery;
use Furni\Query\QuerySpec;
use Furni\Query\Recipes\RecipesQuery;
use Furni\RateLimit\RateLimitState;
use Furni\Resources\FiguresResource;
use Furni\Resources\MetaResource;
use Furni\Support\Clock;
use Furni\Support\Sleeper;
use Psr\Log\LoggerInterface;

/**
 * A Furni.info client, and the **canonical context**: no hotel, the API's canonical semantics.
 * `$client->furni()` means "no hotel parameter", never "all hotels".
 *
 * ```php
 * $client = Furni::client($key);
 * $nl     = $client->hotel(Hotel::NL);          // a hotel context: inherited by everything built from it
 * $client->meta()->health()->get();
 * ```
 *
 * Create one client and reuse it: it owns the connection pool, the rate-limit picture and the
 * cache, so one long-lived client is both faster and kinder to the API than many. Contexts derived
 * from it (`hotel()`, `withProfile()`, `withCache()`) share all of that.
 */
final class Client
{
    /**
     * The last-known rate-limit picture, updated from every response. Reading it never makes a
     * request; `$client->meta()->quota()->get()` is the authoritative source.
     */
    public readonly RateLimitState $rateLimits;

    private readonly Runtime $runtime;

    private ContextSpec $spec;

    public function __construct(
        Config $config = new Config(),
        ?Transport $transport = null,
        ?Clock $clock = null,
        ?Sleeper $sleeper = null,
        ?CacheStore $cache = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->runtime = new Runtime($config, $transport, $clock, $sleeper, null, $cache, $logger);
        $this->rateLimits = $this->runtime->rateLimits;
        $this->spec = new ContextSpec();
    }

    /**
     * A hotel context. Every query built from it sends this hotel wherever the operation's contract
     * declares a hotel parameter, with exactly that parameter's meaning, and ignores it for
     * hotel-independent operations. `'all'` is not a hotel.
     */
    public function hotel(Hotel|string $hotel): HotelContext
    {
        return new HotelContext(new QueryContext($this->runtime, $this->spec->withHotel(Hotel::fromInput($hotel))));
    }

    /** A context that waits according to another profile, e.g. `Profile::background()` in a worker. */
    public function withProfile(Profile $profile): self
    {
        $clone = clone $this;
        $clone->spec = $this->spec->withProfile($profile);

        return $clone;
    }

    /**
     * A context that uses the cache differently: `Cache::revalidate()` always asks the server (the
     * stored ETag is still sent, so an unchanged representation costs a 304, not a new body);
     * `Cache::bypass()` neither reads nor writes it. Inherited by hotel contexts and `raw()`.
     */
    public function withCache(CacheMode $mode): self
    {
        $clone = clone $this;
        $clone->spec = $this->spec->withCache($mode);

        return $clone;
    }

    /** Platform status: `health()`, `quota()`. */
    public function meta(): MetaResource
    {
        return new MetaResource($this->context());
    }

    /** The nine hotels and which datasets are collected on each. */
    public function hotels(): HotelsQuery
    {
        return new HotelsQuery($this->context(), new QuerySpec('hotels.index'));
    }

    /**
     * The furni catalogue: `page()`, `stream()`, `search()`, `get()`, `find()`, `item()`… Getting it
     * makes no request.
     */
    public function furni(): FurniQuery
    {
        return new FurniQuery($this->context(), new QuerySpec('furni.index'));
    }

    /**
     * The wearables: `page()`, `stream()`, `get()`, `parts()`… Getting it makes no request.
     */
    /**
     * Every badge code with its art and hotels. Counts, rarity and owners are on
     * `$client->hotel(…)->badges()`. Getting it makes no request.
     */
    public function badges(): BadgesQuery
    {
        return new BadgesQuery($this->context(), new QuerySpec('badges.index'));
    }

    public function clothing(): ClothingQuery
    {
        return new ClothingQuery($this->context(), new QuerySpec('clothing.index'));
    }

    /**
     * The room bundles: `page()`, `stream()`, `get()`… Getting it makes no request.
     */
    public function bundles(): BundlesQuery
    {
        return new BundlesQuery($this->context(), new QuerySpec('bundles.index'));
    }

    /**
     * The crafting graph: `page()`, `get($output)`, `tables()`, `table($cn)`… Getting it makes no
     * request.
     */
    public function recipes(): RecipesQuery
    {
        return new RecipesQuery($this->context(), new QuerySpec('recipes.index'));
    }

    /**
     * The crackable containers and their loot: `page()`, `get()`… Getting it makes no request.
     */
    public function crackables(): CrackablesQuery
    {
        return new CrackablesQuery($this->context(), new QuerySpec('crackables.index'));
    }

    /**
     * The effect and dance catalogue: `filter()`, `list()`. Getting it makes no request.
     */
    public function effects(): EffectsQuery
    {
        return new EffectsQuery($this->context(), new QuerySpec('effects.list'));
    }

    /**
     * The room decor catalogue: `get()`. Keyless and global; getting it makes no request.
     */
    public function roomDecor(): RoomDecorQuery
    {
        return new RoomDecorQuery($this->context(), new QuerySpec('render.room.decor'));
    }

    /**
     * The hand-item reference: `filter()`, `list()`. Getting it makes no request.
     */
    public function handItems(): HandItemsQuery
    {
        return new HandItemsQuery($this->context(), new QuerySpec('hand_items.list'));
    }

    /**
     * The figure utilities: `decode($figure)` and `encode($items)` need no API key; `sets()` and
     * `palettes()` (the figure data) do. No request until a terminal is called.
     */
    public function figures(): FiguresResource
    {
        return new FiguresResource($this->context());
    }

    /** The coverage ledger: which datasets are collected on which hotels, since when, how live. */
    public function coverage(): CoverageQuery
    {
        return new CoverageQuery($this->context(), new QuerySpec('meta.coverage'));
    }

    /**
     * Runs independent tasks concurrently and returns their results in the order given. Write each
     * task as ordinary code; requests from all tasks go out together over one connection pool
     * (bounded by the profile's `maxInFlight`), waits never block other tasks, and identical
     * in-flight requests are shared (coalesced).
     *
     * ```php
     * [$health, $hotels] = $client->concurrently(
     *     fn() => $client->meta()->health()->get(),
     *     fn() => $client->hotels()->list(),
     * );
     * ```
     *
     * Fail-fast: when a task throws, no further work of the batch is dispatched, requests already
     * sent settle and are accounted, the other tasks are abandoned (their `finally` blocks run), and
     * the first exception is rethrown. The client remains usable. Nesting is supported: a
     * `concurrently()` inside a task joins the running batch.
     *
     * @template T
     *
     * @param \Closure(): T ...$tasks
     *
     * @return ConcurrentResults<T>
     */
    public function concurrently(\Closure ...$tasks): ConcurrentResults
    {
        $scheduler = $this->runtime->scheduler;
        $before = $scheduler->dispatches();
        $started = $this->runtime->clock->monotonic();
        // Accounting comes from what the tasks recorded (every request, success or failure), never
        // from what the callbacks return.
        [$results, $steps, $counts, $waves] = $scheduler->run(array_values($tasks));

        return new ConcurrentResults(
            $results,
            Execution\ExecutionReport::fromSteps(
                $steps,
                ($this->runtime->clock->monotonic() - $started) * 1000,
                $waves,
                $counts['deduplicated'],
                null,
                $counts['continuationPages'],
                $counts['fanOut'],
                null,
                $counts['skipped'],
            ),
            $scheduler->dispatches() - $before,
        );
    }

    /**
     * Like {@see concurrently()}, but a task that fails with a Furni.info error does not stop the
     * batch: that task's result **is** its exception, and every other task runs to completion. For
     * pages that isolate sections, without a try/catch per task:
     *
     * ```php
     * [$heads, $book, $serials] = $client->concurrentlySettled(
     *     fn() => $nl->furni()->item($cn)->market()->get(),
     *     fn() => $nl->furni()->item($cn)->market()->offers()->get(),
     *     fn() => $nl->furni()->item($cn)->market()->serials()->get(),
     * );
     * if ($book instanceof DataUnavailableException) { … }   // show the section's notice
     * ```
     *
     * Only `FurniException`s are collected (API errors, transport failures, unavailable data,
     * deadlines). Any other exception is a bug in the task: it fails fast and is rethrown exactly as
     * from `concurrently()`.
     *
     * @template T
     *
     * @param \Closure(): T ...$tasks
     *
     * @return ConcurrentResults<T|FurniException>
     */
    public function concurrentlySettled(\Closure ...$tasks): ConcurrentResults
    {
        return $this->concurrently(...array_map(
            static fn(\Closure $task): \Closure => static function () use ($task): mixed {
                try {
                    return $task();
                } catch (FurniException $e) {
                    return $e;
                }
            },
            array_values($tasks),
        ));
    }

    /**
     * The client's diagnostic events: what each request did (served from the cache, sent, retried,
     * failed). Shared by every context derived from this client. Listening is optional and changes
     * nothing the SDK does; see {@see Events}.
     *
     * ```php
     * $client->events()->listen(function (Furni\Events\Event $e): void {
     *     if ($e instanceof Furni\Events\RequestFinished && $e->dispatched > 0) {
     *         error_log("{$e->operation}: {$e->status}, cost {$e->cost}");
     *     }
     * });
     * ```
     */
    public function events(): Events
    {
        return $this->runtime->events;
    }

    /**
     * Erasure notices (10-feeds `GET /v1/erasures`): Habbos whose stored data your app must delete.
     * Opt-in: read them with `page()`/`stream()`, or run `sync()` on a schedule. See {@see Erasures\ErasuresQuery}.
     */
    public function erasures(): Erasures\ErasuresQuery
    {
        return new Erasures\ErasuresQuery($this->runtime);
    }

    /**
     * Render URLs (`/v1/render/*`): furni, showcase, avatar, user, clothing, outfit, part and room
     * images as canonical URLs. No request, no key: see {@see Render\Render}.
     */
    public function render(): Render\Render
    {
        return new Render\Render($this->runtime->config->baseUrl, $this->runtime);
    }

    /**
     * Composed rooms: RoomSpecs your app stores once and renders by a stable id (`/v1/rooms/composed`;
     * create and delete need a secret key). See {@see Render\Composed\ComposedRooms}.
     */
    public function composedRooms(): Render\Composed\ComposedRooms
    {
        return new Render\Composed\ComposedRooms($this->runtime);
    }

    /** Call any path directly through the SDK's pipeline. */
    public function raw(): RawClient
    {
        return new RawClient($this->runtime, $this->spec->profile, $this->spec->cache);
    }

    public function config(): Config
    {
        return $this->runtime->config;
    }

    /** @internal */
    public function runtime(): Runtime
    {
        return $this->runtime;
    }

    private function context(): QueryContext
    {
        return new QueryContext($this->runtime, $this->spec);
    }
}
