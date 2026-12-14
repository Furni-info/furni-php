<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Context\QueryContext;
use Furni\Query\Market\FurniMarketScope;
use Furni\Query\QuerySpec;
use Furni\Results\Furni\FurniItem;

/**
 * One item named without fetching it: `->furni()->item('throne')`. Getting the
 * scope, and each sub-resource scope, makes no request; the terminal at the end does.
 *
 * ```php
 * $throne = $client->hotel(Hotel::NL)->furni()->item('throne');
 * $throne->get();                          // FurniItem
 * $throne->revisions()->get();             // RevisionHistory: complete, hotel-independent
 * $throne->revisions()->page(limit: 20);   // one page
 * $throne->bundles()->stream();            // lazily
 * $throne->revision(61856)->find();        // RevisionDetail or null
 * $throne->market()->get();                // FurniMarket: NL's price head, with its state
 * ```
 *
 * A sub-resource needs no root request: if the item does not exist, the sub-resource itself answers
 * 404. A scope built from an SDK result (`->item($match)`) therefore never refetches the item.
 */
final class FurniItemScope
{
    /** @internal */
    public function __construct(
        private readonly QueryContext $context,
        /** The classname this scope names. */
        public readonly string $classname,
        private readonly QuerySpec $options,
    ) {}

    /**
     * The item, with the relations requested on the query this scope came from.
     *
     * @throws \Furni\Exceptions\NotFoundException
     */
    public function get(): FurniItem
    {
        return $this->lookup()->lookup(false) ?? throw new \LogicException('get() never returns null.');
    }

    /** The item, or null when it is not found (404 on the item only). */
    public function find(): ?FurniItem
    {
        return $this->lookup()->lookup(true);
    }

    /**
     * Items that resemble this one, best first, each with its reasons (1–25, default 10; cost 2). On a
     * hotel context the ranking is price-aware and each row carries its price there.
     *
     * @since 1.0.0-beta.2
     */
    public function similar(): SimilarQuery
    {
        return new SimilarQuery($this->context, $this->spec('furni.similar'));
    }

    /** Name, description and numeric id on every hotel (hotel-independent). */
    public function names(): NamesQuery
    {
        return new NamesQuery($this->context, $this->spec('furni.names'));
    }

    /** The revision history (hotel-independent): `get()` for all of it, or `page()` / `stream()`. */
    public function revisions(): RevisionsQuery
    {
        return new RevisionsQuery($this->context, $this->spec('furni.revisions'));
    }

    /** One revision in full, with its diff (hotel-independent). */
    public function revision(int $revision): RevisionQuery
    {
        return new RevisionQuery($this->context, new QuerySpec('furni.revision', ['cn' => $this->classname, 'rev' => $revision]));
    }

    /** Render metadata (directions, states, transitions), hotel-independent; `$revision` describes that revision (default: the current one). */
    public function visual(?int $revision = null): VisualQuery
    {
        return new VisualQuery($this->context, (new QuerySpec('furni.visual', ['cn' => $this->classname]))->withFilters(['rev' => $revision]));
    }

    /** The crafting context; a hotel context adds valuations. */
    public function recipes(): RecipeContextQuery
    {
        return new RecipeContextQuery($this->context, $this->spec('furni.recipes'));
    }

    /** The crackable context. */
    public function loot(): LootContextQuery
    {
        return new LootContextQuery($this->context, $this->spec('furni.loot'));
    }

    /** Bundle memberships: `get()` for all of them, or `page()` / `stream()`. */
    public function bundles(): BundleMembershipsQuery
    {
        return new BundleMembershipsQuery($this->context, $this->spec('furni.bundles'));
    }

    /**
     * The item's market: `get()` for its price heads (every hotel, or the context's), and, on a
     * hotel context, `offers()` and `serials()`.
     */
    public function market(): FurniMarketScope
    {
        return new FurniMarketScope($this->context, $this->classname);
    }

    private function spec(string $operation): QuerySpec
    {
        return new QuerySpec($operation, ['cn' => $this->classname]);
    }

    private function lookup(): FurniLookup
    {
        return new FurniLookup($this->context, new QuerySpec('furni.show', ['cn' => $this->classname], relations: $this->options->relations, fanOutLimit: $this->options->fanOutLimit, partial: $this->options->partial));
    }
}
