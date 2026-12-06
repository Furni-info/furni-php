<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query;

use Furni\Context\ContextSpec;
use Furni\Context\QueryContext;
use Furni\Exceptions\HotelContextRequiredException;
use Furni\Execution\CostBasis;
use Furni\Execution\Planner;
use Furni\Furni;
use Furni\Hotel;
use Furni\Query\QuerySpec;
use Furni\Query\Terminal;
use Furni\Runtime;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

final class PlannerTest extends TestCase
{
    private Runtime $runtime;

    protected function setUp(): void
    {
        $this->runtime = Furni::client('k', transport: new MockTransport())->runtime();
    }

    private function context(?Hotel $hotel = null): QueryContext
    {
        return new QueryContext($this->runtime, new ContextSpec($hotel));
    }

    public function test_the_hotel_is_applied_where_the_contract_declares_it(): void
    {
        foreach (['furni.show', 'furni.index', 'meta.coverage', 'figures.decode', 'recipes.show', 'furni.lines'] as $operation) {
            $plan = Planner::compile($this->context(Hotel::NL), new QuerySpec($operation, ['cn' => 'x', 'figure' => 'hd-1', 'output' => 'x']), Terminal::Get);
            self::assertSame(Hotel::NL, $plan->root->query['hotel'] ?? null, $operation);
        }
    }

    public function test_hotel_independent_operations_ignore_the_context(): void
    {
        foreach (['furni.names', 'furni.revisions', 'clothing.parts', 'hotels.index', 'meta.health', 'meta.quota', 'meta.changelog'] as $operation) {
            $plan = Planner::compile($this->context(Hotel::DE), new QuerySpec($operation, ['cn' => 'x']), Terminal::Get);
            self::assertArrayNotHasKey('hotel', $plan->root->query, $operation);
        }
    }

    public function test_the_canonical_context_never_adds_a_hotel(): void
    {
        $plan = Planner::compile($this->context(), new QuerySpec('furni.show', ['cn' => 'throne']), Terminal::Get);

        self::assertSame([], $plan->root->query);
    }

    public function test_hotel_required_operations_fail_before_io_without_a_hotel(): void
    {
        $this->expectException(HotelContextRequiredException::class);
        $this->expectExceptionMessage('furni.resolve');
        Planner::compile($this->context(), new QuerySpec('furni.resolve', [], ['id' => 18277]), Terminal::Action);
    }

    public function test_sort_and_limit_join_the_query(): void
    {
        $plan = Planner::compile($this->context(), new QuerySpec('furni.index', [], ['rare' => true], sort: '-name'), Terminal::Page, 48);

        self::assertSame(['rare' => true, 'sort' => '-name', 'limit' => 48], $plan->root->query);
        self::assertSame(48, $plan->maxRootResults);
        self::assertSame(0, $plan->initialFanOut);
        self::assertSame([], $plan->relationSteps);
    }

    public function test_cost_estimates_are_labelled_learned_or_default(): void
    {
        $spec = new QuerySpec('furni.index');
        $plan = Planner::compile($this->context(), $spec, Terminal::Page);
        self::assertSame(2, $plan->estimatedCost()->max, 'the contract\'s declared cost until one is seen');
        self::assertSame(CostBasis::Default, $plan->estimatedCost()->basis);

        $this->runtime->costs->record('furni.index', 200, 3);
        $plan = Planner::compile($this->context(), $spec, Terminal::Page);
        self::assertSame(3, $plan->estimatedCost()->max, 'a learned cost replaces the declared one: the server decides');
        self::assertSame(CostBasis::Learned, $plan->estimatedCost()->basis);
        self::assertSame(['furni.index' => 3], $plan->estimatedCost()->perOperation);
        self::assertStringContainsString('cost        0 to 3 (learned)', (string) $plan);
    }

    public function test_query_specs_are_immutable(): void
    {
        $a = new QuerySpec('furni.index');
        $b = $a->withFilters(['rare' => true, 'wall' => null])->withSort('-name')->withTake(10);
        $c = $b->withFilters(['rare' => false]);

        self::assertSame([], $a->filters);
        self::assertSame(['rare' => true], $b->filters, 'null means "not set"');
        self::assertSame(['rare' => false], $c->filters, 'later values win');
        self::assertSame('-name', $c->sort);
        self::assertSame(10, $c->take);
    }

    public function test_relations_accumulate_as_a_set_in_declaration_order(): void
    {
        $spec = (new QuerySpec('hotels.index'))
            ->withRelations([Terminal::First, Terminal::List])
            ->withRelations([Terminal::List, Terminal::Page]);

        self::assertSame([Terminal::First, Terminal::List, Terminal::Page], $spec->relations);
        self::assertFalse($spec->withFanOutLimit(false)->fanOutLimit);
        self::assertTrue($spec->withPartial(true)->partial);
    }
}
