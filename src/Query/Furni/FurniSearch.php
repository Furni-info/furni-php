<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\FurniSummary;
use Furni\Enums\FurniType;
use Furni\Execution\Relations\FurniRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\FurniData;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Query\Enrichable;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Furni\FurniMatch;
use Furni\Results\ResultList;
use InvalidArgumentException;

/**
 * A ranked search (`->furni()->search('troon')`): fuzzy name-to-classname discovery across every
 * localization. It is **bounded** — the server returns up to 15 matches by default, at most 25 —
 * so it offers `list()`, `first()` and `take(n)`, and no `page()` or `stream()`: it is a ranked
 * sample, not a way to walk the catalogue.
 *
 * ```php
 * $matches = $nl->furni()->search('troon')->list();                         // up to 15
 * $best    = $nl->furni()->search('troon')->first();                        // one request, limit=1
 * $floors  = $nl->furni()->search('troon')->filter(type: FurniType::Floor)->take(5)->list();
 * ```
 *
 * On a hotel context names are localized and ranking prefers that hotel's names; the matches are
 * not limited to items the hotel carries. The server requires at least two characters; its
 * `InvalidParameterException` (`param()` = `q`) is what a shorter query gets.
 */
final class FurniSearch extends Query
{
    use Enrichable;

    /** Only the search's own filter: the furni type. */
    public function filter(FurniType|string|null $type = null): static
    {
        return $this->filtered(['type' => $type]);
    }

    /** At most `n` matches (1–25; sent as `limit`). Without it the server's default (15) applies. */
    public function take(int $n): static
    {
        $max = Operations::get('furni.search')->param('limit')->max ?? 25;
        if ($n < 1 || $n > $max) {
            throw new InvalidArgumentException(sprintf('A search returns 1 to %d matches; take(%d) is outside that. Use ->furni()->filter(nameContains: …)->stream() to walk every match.', $max, $n));
        }

        return $this->withSpec($this->spec->withTake($n));
    }

    /** Attach data to every match; calls accumulate. */
    public function with(FurniData ...$data): static
    {
        return $this->withRelationKeys(array_values($data));
    }

    /**
     * The matches, best first (one request, then relations concurrently).
     *
     * @return ResultList<FurniMatch>
     */
    public function list(): ResultList
    {
        // The hit fields are checked while hydrating, so a malformed hit is an UnexpectedResponseException.
        [$summaries, $relations, $context] = $this->executeEnriched(Terminal::List, $this->spec->take, static function (Reader $r): FurniSummary {
            $r->float('score');
            $r->string('matched_name');

            return FurniSummary::fromReader($r);
        });
        $matches = [];
        foreach ($summaries as $i => $summary) {
            $hit = Reader::of($summary->raw(), 'data['.$i.']');
            $matches[] = new FurniMatch($summary, $hit->float('score'), $hit->string('matched_name'), $hit->nullableEnum('matched_hotel', Hotel::class), $context, $relations[$i]);
        }

        return new ResultList($matches, $context);
    }

    /** The best match, or null when nothing matched: exactly one request with `limit=1`. */
    public function first(): ?FurniMatch
    {
        return $this->take(1)->list()->first();
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return FurniRelations::registry();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }

    protected function defaultLimit(): ?int
    {
        return $this->spec->take;
    }

    /** The server returns at most `take`, or its default of 15. */
    protected function rootMax(): int
    {
        return $this->spec->take ?? Operations::get('furni.search')->param('limit')->default ?? 15;
    }
}
