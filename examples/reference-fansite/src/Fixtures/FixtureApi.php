<?php

declare(strict_types=1);

namespace FurniClub\Fixtures;

use Furni\Exceptions\TransportException;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use LogicException;

/**
 * Fixture mode: a small in-process stand-in for the Furni.info endpoints this site uses, answering
 * from the sample dataset. It is handed to the SDK as its transport, so every page runs the same
 * SDK code in fixture mode as in live mode. It never touches the network, and live mode never
 * falls back to it.
 *
 * Supported: /furni (filters, sorts, cursors), /furni/search, /furni/upcoming, /furni/categories,
 * /furni/{cn} and its names, recipes and bundles, /bundles, /bundles/{code}, /recipes,
 * /recipes/{output}, /recipes/tables and /recipes/tables/{cn}. Any other request is a programming
 * error and throws, rather than pretending to be an answer.
 *
 * Scenarios for checking the error pages offline: the classname or bundle code `sample_outage`
 * answers 503 (temporarily unavailable), and `sample_down` answers with no response at all.
 *
 * @phpstan-import-type Item from Dataset
 * @phpstan-import-type Bundle from Dataset
 * @phpstan-import-type Recipe from Dataset
 */
final class FixtureApi
{
    public const HOTELS = ['nl', 'com', 'de', 'es', 'fr', 'fi', 'it', 'br', 'tr'];

    private const CACHE = 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=14400';

    public function __construct(private readonly Dataset $data) {}

    public static function transport(string $datasetFile): MockTransport
    {
        return new MockTransport(new self(Dataset::load($datasetFile)));
    }

    public function __invoke(Request $request): Response
    {
        $path = (string) parse_url($request->url, PHP_URL_PATH);
        $path = (string) preg_replace('~^.*/v1~', '', $path);
        $q = MockTransport::queryOf($request);
        $hotel = isset($q['hotel']) && in_array($q['hotel'], self::HOTELS, true) ? $q['hotel'] : null;

        foreach (['sample_outage', 'sample_down'] as $scenario) {
            if (str_contains($path, $scenario)) {
                return $scenario === 'sample_outage'
                    ? MockResponse::problem(503, 'temporarily-unavailable', 'Fixture scenario: Furni.info is resting.')
                    : throw new TransportException('Fixture scenario: no response.', $request, ['type' => 'fixture']);
            }
        }

        return match (true) {
            $path === '/furni' => $this->catalogue($q, $hotel),
            $path === '/furni/search' => $this->search($q, $hotel),
            $path === '/furni/upcoming' => $this->upcoming($q, $hotel),
            $path === '/furni/categories' => $this->categories($hotel),
            (bool) preg_match('~^/furni/([^/]+)$~', $path, $m) => $this->furni(rawurldecode($m[1]), $hotel),
            (bool) preg_match('~^/furni/([^/]+)/names$~', $path, $m) => $this->names(rawurldecode($m[1])),
            (bool) preg_match('~^/furni/([^/]+)/recipes$~', $path, $m) => $this->furniRecipes(rawurldecode($m[1]), $hotel),
            (bool) preg_match('~^/furni/([^/]+)/bundles$~', $path, $m) => $this->furniBundles(rawurldecode($m[1]), $q, $hotel),
            $path === '/bundles' => $this->bundles($q, $hotel),
            (bool) preg_match('~^/bundles/([^/]+)$~', $path, $m) => $this->bundle(rawurldecode($m[1]), $hotel),
            $path === '/recipes' => $this->recipes($q, $hotel),
            $path === '/recipes/tables' => $this->tables($q, $hotel),
            (bool) preg_match('~^/recipes/tables/([^/]+)$~', $path, $m) => $this->table(rawurldecode($m[1]), $q, $hotel),
            (bool) preg_match('~^/recipes/([^/]+)$~', $path, $m) => $this->recipe(rawurldecode($m[1]), $hotel),
            default => throw new LogicException("Fixture mode does not serve {$request->method} {$path}. Add it to FixtureApi, or use live mode."),
        };
    }

    // ---- furni ------------------------------------------------------------------------------

    /** @param array<string, string> $q */
    private function catalogue(array $q, ?string $hotel): Response
    {
        $rows = array_filter($this->data->items, fn(array $i): bool => $this->carried($i, $hotel) && $this->matches($i, $q, $hotel));

        $sort = $q['sort'] ?? 'classname';
        $desc = str_starts_with($sort, '-');
        $key = ltrim($sort, '-');
        $direction = $desc ? -1 : 1;
        usort($rows, function (array $a, array $b) use ($key, $hotel, $direction): int {
            if ($key === 'release' && ($a['year'] === null) !== ($b['year'] === null)) {
                return $a['year'] === null ? 1 : -1;   // unknown years last, in either direction
            }
            $cmp = match ($key) {
                'name' => strcmp(mb_strtolower($this->name($a, $hotel)[0]), mb_strtolower($this->name($b, $hotel)[0])),
                'release' => $a['year'] <=> $b['year'],
                'revision' => $a['rev'] <=> $b['rev'],
                'classname' => strcmp($a['cn'], $b['cn']),
                default => 0,
            };

            return $cmp !== 0 ? $cmp * $direction : strcmp($a['cn'], $b['cn']);
        });

        $page = $this->slice($rows, $q, 50, 500, true);
        if ($page instanceof Response) {
            return $page;
        }

        return $this->ok(array_map(fn(array $i): array => $this->summary($i, $hotel), $page['rows']), $hotel, page: $page['meta']);
    }

    /**
     * The `/furni` filters: each one given must hold.
     *
     * @param Item                  $i
     * @param array<string, string> $q
     */
    private function matches(array $i, array $q, ?string $hotel): bool
    {
        $is = static fn(string $key, bool $value): bool => ! isset($q[$key]) || ($q[$key] === 'true') === $value;

        return (! isset($q['category']) || $i['category'] === $q['category'])
            && (! isset($q['line']) || $i['line'] === $q['line'])
            && (! isset($q['type']) || $i['type'] === $q['type'])
            && (! isset($q['release_year']) || (string) $i['year'] === $q['release_year'])
            && (! isset($q['q']) || str_contains(mb_strtolower($this->name($i, $hotel)[0].' '.$i['cn']), mb_strtolower($q['q'])))
            && $is('rare', $i['rare']) && $is('ltd', $i['ltd']) && $is('nft', false)
            && $is('tradeable', $this->tradeable($i)) && $is('released', ! $i['upcoming']);
    }

    /** @param array<string, string> $q */
    private function search(array $q, ?string $hotel): Response
    {
        $term = mb_strtolower(trim($q['q'] ?? ''));
        if (mb_strlen($term) < 2) {
            return MockResponse::problem(400, 'invalid-parameter', 'q must be at least 2 characters.', ['errors' => [['parameter' => 'q', 'reason' => 'too-short']]]);
        }
        $matches = [];
        foreach ($this->data->items as $item) {
            $best = [0.0, $item['cn']];
            foreach ([...array_values($item['names']), $item['cn']] as $candidate) {
                similar_text($term, mb_strtolower($candidate), $percent);
                $score = str_contains(mb_strtolower($candidate), $term) ? max(0.6, $percent / 100) : $percent / 100;
                if ($score > $best[0]) {
                    $best = [$score, $candidate];
                }
            }
            if ($best[0] >= 0.45) {
                $matches[] = $this->summary($item, $hotel) + ['score' => round($best[0], 2), 'matched_name' => $best[1]];
            }
        }
        usort($matches, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        $limit = min(25, max(1, (int) ($q['limit'] ?? 15)));

        return $this->ok(array_slice($matches, 0, $limit), $hotel);
    }

    /** @param array<string, string> $q */
    private function upcoming(array $q, ?string $hotel): Response
    {
        $rows = array_values(array_filter($this->data->items, fn(array $i): bool => $i['upcoming'] && $this->carried($i, $hotel)));
        usort($rows, static fn(array $a, array $b): int => strcmp($b['seen'], $a['seen']));
        $page = $this->slice($rows, $q, 50, 200, false);
        if ($page instanceof Response) {
            return $page;
        }
        $data = array_map(fn(array $i): array => $this->summary($i, $hotel) + ['discovered_at' => $i['seen'], 'color_count' => 0], $page['rows']);

        return $this->ok($data, $hotel, page: $page['meta'], coverage: $this->coverage('shop', "'never in shop' is judged against the NL catalogue only."));
    }

    private function categories(?string $hotel): Response
    {
        $counts = [];
        foreach ($this->data->items as $item) {
            if ($this->carried($item, $hotel)) {
                $counts[$item['category']] = ($counts[$item['category']] ?? 0) + 1;
            }
        }
        ksort($counts);
        $rows = [];
        foreach ($counts as $category => $count) {
            $rows[] = ['category' => $category, 'item_count' => $count];
        }

        return $this->ok($rows, $hotel);
    }

    private function furni(string $cn, ?string $hotel): Response
    {
        $item = $this->data->items[$cn] ?? null;
        if ($item === null) {
            return MockResponse::problem(404, 'not-found', "No furni with classname $cn.");
        }
        [$name, $nameHotel] = $this->name($item, $hotel);
        $isTable = $this->isTable($cn);
        $data = [
            'classname' => $cn,
            'name' => $name,
            'name_hotel' => $nameHotel,
            'description' => $item['desc'][$nameHotel] ?? null,
            'type' => $item['type'],
            'category' => $item['category'],
            'line' => $item['line'],
            'revision' => $item['rev'],
            'capabilities' => [
                'tradeable' => $this->tradeable($item), 'rare' => $item['rare'], 'ltd' => $item['ltd'], 'nft' => false,
                'wall_item' => $item['type'] === 'wall', 'crackable' => false, 'dropped_from_crackable' => false,
                'craftable' => $this->recipesWhere(static fn(array $r): bool => $r['output'] === $cn) !== [],
                'crafting_table' => $isTable,
                'crafting_ingredient' => $this->recipesWhere(static fn(array $r): bool => in_array($cn, array_column($r['ingredients'], 0), true)) !== [],
                'in_bundles' => $this->bundlesContaining($cn) !== [],
                'has_revisions' => $item['revs'] > 1, 'has_visual' => ! $item['factsUnknown'], 'is_clothing' => false,
            ],
            'catalog' => [
                'list_price' => $item['price'] === null ? null : ['credits' => $item['price'][0] ?? 0, 'diamonds' => $item['price'][1] ?? 0, 'duckets' => $item['price'][2] ?? 0, 'nft' => null],
                'acquisition' => $item['rare'] ? 'rare' : ($item['upcoming'] ? 'unknown' : 'shop'),
                'release_year' => $item['year'],
                'is_rare' => $item['rare'], 'is_tradeable' => $this->tradeable($item), 'is_nft' => false, 'is_ltd' => $item['ltd'],
            ],
            'facts' => $item['factsUnknown'] ? null : [
                'dimensions' => ['x' => (int) ($item['dims'][0] ?? 1), 'y' => (int) ($item['dims'][1] ?? 1), 'z' => $item['dims'][2] ?? 1.0],
                'behaviours' => ['sit' => $item['sit'], 'lay' => false, 'stand' => $item['stand'], 'stack' => false],
                'directions' => $item['type'] === 'wall' ? null : $item['dirs'],
                'special_type' => null,
                'logic_type' => 'furniture_basic',
            ],
            'observations' => ['first_seen_at' => $item['seen'], 'revision_count' => $item['revs'], 'latest_revision_at' => $item['revs'] > 1 ? '2019-04-02T00:00:00Z' : null],
            'hotels' => array_values(array_filter(self::HOTELS, fn(string $h): bool => $this->carried($item, $h))),
        ];
        $availability = $item['factsUnknown']
            ? ['state' => 'available', 'groups' => ['facts' => ['state' => 'not_collected', 'reason' => 'assets-not-extracted']]]
            : ['state' => 'available'];

        return $this->ok($data, $hotel, availability: $availability);
    }

    private function names(string $cn): Response
    {
        $item = $this->data->items[$cn] ?? null;
        if ($item === null) {
            return MockResponse::problem(404, 'not-found', "No furni with classname $cn.");
        }
        $rows = [];
        foreach (self::HOTELS as $i => $h) {
            if (! $this->carried($item, $h)) {
                continue;
            }
            $rows[] = [
                'hotel' => $h,
                'furni_id' => 1000 + crc32($cn.$h) % 50000,
                'name' => $item['names'][$h] ?? null,
                'description' => $item['desc'][$h] ?? null,
                'observed_at' => $this->data->asOf,
            ];
        }

        return $this->ok(['classname' => $cn, 'names' => $rows], null);
    }

    private function furniRecipes(string $cn, ?string $hotel): Response
    {
        if (! isset($this->data->items[$cn])) {
            return MockResponse::problem(404, 'not-found', "No furni with classname $cn.");
        }
        $asOutput = $this->recipesWhere(static fn(array $r): bool => $r['output'] === $cn);
        $asIngredient = $this->recipesWhere(static fn(array $r): bool => in_array($cn, array_column($r['ingredients'], 0), true));
        $table = $this->recipesWhere(static fn(array $r): bool => $r['table'] === $cn);
        $data = [
            'furni' => $this->ref($cn, $hotel),
            'craftable' => $asOutput !== [],
            'is_ingredient' => $asIngredient !== [],
            'is_table' => $this->isTable($cn),
            'as_output' => $this->contextRecipes($asOutput, $hotel),
            'as_ingredient' => $this->contextRecipes($asIngredient, $hotel),
            'table_recipes' => $this->contextRecipes($table, $hotel),
        ];
        $empty = $asOutput === [] && $asIngredient === [] && $table === [];

        return $this->ok($data, $hotel, availability: $empty ? ['state' => 'known_empty', 'reason' => 'no-crafting-relations'] : ['state' => 'available'], coverage: $this->recipeCoverage());
    }

    /** @param array<string, string> $q */
    private function furniBundles(string $cn, array $q, ?string $hotel): Response
    {
        if (! isset($this->data->items[$cn])) {
            return MockResponse::problem(404, 'not-found', "No furni with classname $cn.");
        }
        $rows = [];
        $exclusive = false;
        foreach ($this->bundlesContaining($cn) as $bundle) {
            foreach ($bundle['items'] as [$itemCn, $quantity, $isExclusive]) {
                if ($itemCn === $cn) {
                    $exclusive = $exclusive || $isExclusive;
                    $rows[] = [
                        'bundle' => ['kind' => 'bundle', 'id' => $bundle['code']],
                        'name' => $this->bundleName($bundle, $hotel),
                        'quantity' => $quantity,
                        'furni_count' => count($bundle['items']),
                        'price' => $this->bundlePrice($bundle),
                        'exclusive_count' => count(array_filter($bundle['items'], static fn(array $e): bool => $e[2])),
                        'first_release_seen_at' => $bundle['first'],
                    ];
                }
            }
        }
        $page = $this->slice($rows, $q, 200, 200, false);
        if ($page instanceof Response) {
            return $page;
        }
        $data = ['furni' => $this->ref($cn, $hotel), 'bundle_exclusive' => $exclusive, 'bundle_count' => count($rows), 'bundles' => $page['rows']];

        return $this->ok($data, $hotel, page: $page['meta'], availability: $rows === [] ? ['state' => 'known_empty', 'reason' => 'not-in-any-bundle'] : ['state' => 'available'], coverage: $this->bundleCoverage());
    }

    // ---- bundles ----------------------------------------------------------------------------

    /** @param array<string, string> $q */
    private function bundles(array $q, ?string $hotel): Response
    {
        $rows = $this->data->bundles;
        if (isset($q['in_shop'])) {
            $rows = array_filter($rows, static fn(array $b): bool => $b['inShop'] === ($q['in_shop'] === 'true'));
        }
        if (isset($q['exclusive'])) {
            $rows = array_filter($rows, static fn(array $b): bool => (array_filter($b['items'], static fn(array $e): bool => $e[2]) !== []) === ($q['exclusive'] === 'true'));
        }
        if (isset($q['contains'])) {
            $rows = array_filter($rows, static fn(array $b): bool => in_array($q['contains'], array_column($b['items'], 0), true));
        }
        $sort = $q['sort'] ?? '-first_release';
        $key = ltrim($sort, '-');
        $rows = array_values($rows);
        usort($rows, function (array $a, array $b) use ($key, $hotel): int {
            $cmp = match ($key) {
                'name' => strcmp($this->bundleName($a, $hotel), $this->bundleName($b, $hotel)),
                'price' => ($a['price'][0] ?? PHP_INT_MAX) <=> ($b['price'][0] ?? PHP_INT_MAX),
                'first_release' => strcmp($a['first'] ?? '', $b['first'] ?? ''),
                default => 0,
            };

            return $cmp !== 0 ? $cmp : strcmp($a['code'], $b['code']);
        });
        if (str_starts_with($sort, '-')) {
            $rows = array_reverse($rows);
        }
        $page = $this->slice($rows, $q, 50, 200, true);
        if ($page instanceof Response) {
            return $page;
        }

        return $this->ok(array_map(fn(array $b): array => $this->bundleSummary($b, $hotel), $page['rows']), $hotel, page: $page['meta'], coverage: $this->bundleCoverage());
    }

    private function bundle(string $code, ?string $hotel): Response
    {
        $bundle = $this->data->bundles[$code] ?? null;
        if ($bundle === null) {
            return MockResponse::problem(404, 'not-found', "No bundle with code $code.");
        }
        $items = [];
        $priced = 0;
        $total = 0;
        $tradeable = 0;
        foreach ($bundle['items'] as [$cn, $quantity, $exclusive]) {
            $price = $hotel === null ? null : ($this->data->prices[$hotel][$cn] ?? null);
            $items[] = ['furni' => $this->ref($cn, $hotel), 'quantity' => $quantity, 'is_exclusive' => $exclusive, 'price' => $price];
            $tradeable++;
            if ($price !== null) {
                $priced++;
                $total += $price * $quantity;
            }
        }
        $data = $this->bundleSummary($bundle, $hotel);
        $data['description'] = $bundle['desc'][$hotel ?? 'com'] ?? null;
        $data['items'] = $items;
        $data['releases'] = $bundle['first'] === null ? [] : array_values(array_unique([$bundle['first'], $bundle['latest'] ?? $bundle['first']]));
        $data['releases'] = array_map(static fn(string $at): array => ['timing' => ['detected_at' => $at, 'occurred_at' => null, 'basis' => 'first_sighting', 'earliest' => null, 'latest' => $at], 'badge' => null], $data['releases']);
        if ($hotel !== null) {
            $data['valuation'] = ['hotel' => $hotel, 'total_value' => $priced === 0 ? null : $total, 'complete' => $priced === $tradeable, 'priced_items' => $priced];
        }

        return $this->ok($data, $hotel, coverage: $this->bundleCoverage());
    }

    // ---- recipes ----------------------------------------------------------------------------

    /** @param array<string, string> $q */
    private function recipes(array $q, ?string $hotel): Response
    {
        $rows = $this->recipesWhere(static fn(array $r): bool => (! isset($q['table']) || $r['table'] === $q['table'])
            && (! isset($q['output']) || $r['output'] === $q['output'])
            && (! isset($q['ingredient']) || in_array($q['ingredient'], array_column($r['ingredients'], 0), true)));
        $key = $q['sort'] ?? 'output';
        usort($rows, static fn(array $a, array $b): int => $key === 'table' ? strcmp($a['table'], $b['table']) : strcmp($a['output'], $b['output']));
        $page = $this->slice($rows, $q, 50, 500, true);
        if ($page instanceof Response) {
            return $page;
        }

        return $this->ok(array_map(fn(array $r): array => $this->recipeSummary($r, $hotel), $page['rows']), $hotel, page: $page['meta'], coverage: $this->recipeCoverage());
    }

    private function recipe(string $output, ?string $hotel): Response
    {
        $all = $this->recipesWhere(static fn(array $r): bool => $r['output'] === $output);
        if ($all === []) {
            return MockResponse::problem(404, 'not-found', "No recipe makes $output.");
        }
        $data = $this->recipeSummary($all[0], $hotel);
        $data['alternatives'] = array_map(fn(array $r): array => $this->recipeSummary($r, $hotel), array_slice($all, 1));

        return $this->ok($data, $hotel, coverage: $this->recipeCoverage());
    }

    /** @param array<string, string> $q */
    private function tables(array $q, ?string $hotel): Response
    {
        $tables = array_values(array_unique([...array_column($this->data->recipes, 'table'), ...$this->data->unreadTables]));
        sort($tables);
        $rows = array_map(function (string $cn) use ($hotel): array {
            $recipes = $this->recipesWhere(static fn(array $r): bool => $r['table'] === $cn);

            return ['table' => $this->ref($cn, $hotel), 'recipe_count' => count($recipes), 'output_count' => count(array_unique(array_column($recipes, 'output')))];
        }, $tables);
        $page = $this->slice($rows, $q, 50, 200, true);
        if ($page instanceof Response) {
            return $page;
        }

        return $this->ok($page['rows'], $hotel, page: $page['meta'], coverage: $this->recipeCoverage());
    }

    /** @param array<string, string> $q */
    private function table(string $cn, array $q, ?string $hotel): Response
    {
        if (! $this->isTable($cn)) {
            return MockResponse::problem(404, 'not-found', "$cn is not a crafting table.");
        }
        $recipes = $this->recipesWhere(static fn(array $r): bool => $r['table'] === $cn);
        $page = $this->slice($recipes, $q, 50, 200, true);
        if ($page instanceof Response) {
            return $page;
        }
        $data = ['table' => $this->ref($cn, $hotel), 'recipe_count' => count($recipes), 'recipes' => array_map(fn(array $r): array => $this->recipeSummary($r, $hotel), $page['rows'])];
        $unread = in_array($cn, $this->data->unreadTables, true);

        return $this->ok($data, $hotel, page: $page['meta'], availability: $unread ? ['state' => 'known_empty', 'reason' => 'recipes-not-read'] : ['state' => 'available'], coverage: $this->recipeCoverage());
    }

    // ---- shared -----------------------------------------------------------------------------

    /** @param Item $item */
    private function carried(array $item, ?string $hotel): bool
    {
        return $hotel === null || (($item['onlyOn'] === null || in_array($hotel, $item['onlyOn'], true)) && ! in_array($hotel, $item['notOn'], true));
    }

    /** @param Item $item */
    private function tradeable(array $item): bool
    {
        return $item['line'] !== 'hc';
    }

    /**
     * @param Item $item
     *
     * @return array{0: string, 1: string} the localized name, and the hotel whose localization it is
     */
    private function name(array $item, ?string $hotel): array
    {
        if ($hotel !== null && isset($item['names'][$hotel])) {
            return [$item['names'][$hotel], $hotel];
        }

        return [$item['names']['com'] ?? $item['cn'], 'com'];
    }

    /**
     * @param Item $item
     *
     * @return array<string, mixed>
     */
    private function summary(array $item, ?string $hotel): array
    {
        [$name, $nameHotel] = $this->name($item, $hotel);

        return [
            'classname' => $item['cn'],
            'name' => $name,
            'name_hotel' => $nameHotel,
            'type' => $item['type'],
            'category' => $item['category'],
            'line' => $item['line'],
            'capabilities' => ['tradeable' => $this->tradeable($item), 'rare' => $item['rare'], 'ltd' => $item['ltd'], 'nft' => false, 'is_clothing' => false],
            'release_year' => $item['year'],
        ];
    }

    /** @return array{kind: string, id: string, name: ?string} */
    private function ref(string $cn, ?string $hotel): array
    {
        $item = $this->data->items[$cn] ?? null;

        return ['kind' => 'furni', 'id' => $cn, 'name' => $item === null ? null : $this->name($item, $hotel)[0]];
    }

    private function isTable(string $cn): bool
    {
        return in_array($cn, $this->data->unreadTables, true) || in_array($cn, array_column($this->data->recipes, 'table'), true);
    }

    /**
     * @param callable(Recipe): bool $keep
     *
     * @return list<Recipe>
     */
    private function recipesWhere(callable $keep): array
    {
        return array_values(array_filter($this->data->recipes, $keep));
    }

    /**
     * @param Recipe $recipe
     *
     * @return array<string, mixed>
     */
    private function recipeSummary(array $recipe, ?string $hotel): array
    {
        $ingredients = [];
        $cost = 0;
        $complete = true;
        foreach ($recipe['ingredients'] as [$cn, $quantity]) {
            $price = $hotel === null ? null : ($this->data->prices[$hotel][$cn] ?? null);
            $ingredients[] = ['furni' => $this->ref($cn, $hotel), 'quantity' => $quantity, 'price' => $price];
            $complete = $complete && $price !== null;
            $cost += ($price ?? 0) * $quantity;
        }
        $row = [
            'output' => $this->ref($recipe['output'], $hotel),
            'output_quantity' => $recipe['qty'],
            'table' => $this->ref($recipe['table'], $hotel),
            'ingredient_count' => count($ingredients),
            'ingredients' => $ingredients,
        ];
        if ($hotel !== null) {
            $anyPriced = array_filter(array_column($ingredients, 'price'), static fn(mixed $p): bool => $p !== null) !== [];
            $row['valuation'] = ['hotel' => $hotel, 'ingredient_cost' => $anyPriced ? $cost : null, 'output_price' => $this->data->prices[$hotel][$recipe['output']] ?? null, 'complete' => $complete];
        }

        return $row;
    }

    /**
     * Recipes as an item's crafting context lists them (the recipe shape without `ingredient_count`).
     *
     * @param list<Recipe> $recipes
     *
     * @return list<array<string, mixed>>
     */
    private function contextRecipes(array $recipes, ?string $hotel): array
    {
        return array_map(fn(array $r): array => array_diff_key($this->recipeSummary($r, $hotel), ['ingredient_count' => true]), $recipes);
    }

    /** @return list<Bundle> */
    private function bundlesContaining(string $cn): array
    {
        return array_values(array_filter($this->data->bundles, static fn(array $b): bool => in_array($cn, array_column($b['items'], 0), true)));
    }

    /** @param Bundle $bundle */
    private function bundleName(array $bundle, ?string $hotel): string
    {
        return $bundle['names'][$hotel ?? 'com'] ?? $bundle['names']['com'] ?? $bundle['code'];
    }

    /**
     * @param Bundle $bundle
     *
     * @return array{credits: int, diamonds: int}|null
     */
    private function bundlePrice(array $bundle): ?array
    {
        return $bundle['price'] === null ? null : ['credits' => $bundle['price'][0] ?? 0, 'diamonds' => $bundle['price'][1] ?? 0];
    }

    /**
     * @param Bundle $bundle
     *
     * @return array<string, mixed>
     */
    private function bundleSummary(array $bundle, ?string $hotel): array
    {
        return [
            'code' => $bundle['code'],
            'name' => $this->bundleName($bundle, $hotel),
            'furni_count' => count($bundle['items']),
            'price' => $this->bundlePrice($bundle),
            'exclusive_count' => count(array_filter($bundle['items'], static fn(array $e): bool => $e[2])),
            'first_release_seen_at' => $bundle['first'],
            'latest_release_seen_at' => $bundle['latest'],
            'in_shop' => $bundle['inShop'],
        ];
    }

    /**
     * One page of rows, with a cursor that only this query accepts (as the real API does).
     *
     * @template T
     *
     * @param list<T>               $rows
     * @param array<string, string> $q
     *
     * @return array{rows: list<T>, meta: array<string, mixed>}|Response
     */
    private function slice(array $rows, array $q, int $default, int $max, bool $withTotal): array|Response
    {
        $limit = isset($q['limit']) ? (int) $q['limit'] : $default;
        if ($limit < 1 || $limit > $max) {
            return MockResponse::problem(400, 'invalid-parameter', "limit must be 1–$max.");
        }
        $signature = substr(md5(serialize(array_diff_key($q, ['cursor' => true, 'limit' => true]))), 0, 8);
        $offset = 0;
        if (isset($q['cursor'])) {
            $decoded = (string) base64_decode(strtr($q['cursor'], '-_', '+/'), true);
            if (! preg_match('~^'.$signature.':(\d+)$~', $decoded, $m)) {
                return MockResponse::problem(400, 'invalid-cursor', 'This cursor belongs to a different query.');
            }
            $offset = (int) $m[1];
        }
        $slice = array_slice($rows, $offset, $limit);
        $next = $offset + $limit < count($rows) ? rtrim(strtr(base64_encode($signature.':'.($offset + $limit)), '+/', '-_'), '=') : null;
        $meta = ['count' => count($slice), 'limit' => $limit, 'next_cursor' => $next];
        if ($withTotal) {
            $meta['total'] = count($rows);
        }

        return ['rows' => $slice, 'meta' => $meta];
    }

    /** @return array<string, mixed> */
    private function coverage(string $dataset, string $note): array
    {
        return ['dataset' => $dataset, 'hotels' => ['nl'], 'since' => '2026-05-01', 'cadence_class' => 'batch', 'note' => $note];
    }

    /** @return array<string, mixed> */
    private function bundleCoverage(): array
    {
        return $this->coverage('bundles', "Bundle contents are observed in the NL catalogue and are the same on every hotel; prices and shop presence are NL's.");
    }

    /** @return array<string, mixed> */
    private function recipeCoverage(): array
    {
        return $this->coverage('recipes', 'Recipes are the same on every hotel but are observed on NL.');
    }

    /**
     * @param array<string, mixed>|null $page
     * @param array<string, mixed>      $availability
     * @param array<string, mixed>|null $coverage
     */
    private function ok(mixed $data, ?string $hotel, ?array $page = null, array $availability = ['state' => 'available'], ?array $coverage = null): Response
    {
        $overrides = ['generated_at' => $this->data->asOf, 'availability' => $availability];
        $overrides['freshness'] = ['as_of' => $this->data->asOf, 'as_of_kind' => 'observed', 'cadence_class' => 'batch', 'cadence_s' => 14400, 'next_expected_at' => null, 'age_s' => 0];
        if ($hotel !== null) {
            $overrides['hotel'] = $hotel;
        }
        if ($coverage !== null) {
            $overrides['coverage'] = $coverage;
        }
        if ($page !== null) {
            $overrides['page'] = $page;
        }

        return MockResponse::envelope($data, MockResponse::meta($overrides), [
            'Cache-Control' => self::CACHE,
            'X-RateLimit-Cost' => '0',
            'ETag' => 'W/"fixture-'.substr(md5((string) json_encode($data)), 0, 12).'"',
        ]);
    }
}
