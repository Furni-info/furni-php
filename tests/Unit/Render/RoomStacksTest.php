<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Render;

use Furni\Exceptions\TooManyItemsException;
use Furni\Furni;
use Furni\Render\Room\FloorItem;
use Furni\Render\Room\RoomSpec;
use Furni\Render\Room\RoomStack;
use Furni\Render\Room\StackItem;
use Furni\Testing\MockTransport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Room stacks (`stacks[]`) and `"z": "auto"`: the server works the heights out, the SDK sends what you wrote. */
final class RoomStacksTest extends TestCase
{
    /** The wiki's example of endpoint 8, byte for byte (docs.furni.info/reference/render). */
    private const WIKI = '{ "plan": "xxxxx\rx000x\rx000x\rx000x\rxxxxx",
  "stacks": [ { "x": 2, "y": 2, "dir": 2,
                "items": [ "wf_trg_at_given_time", "wf_act_move_furni_as_group", "wf_act_show_message" ] } ] }';

    /** The stacks row of the RoomSpec reference (objects-render), with its object item. */
    private const REFERENCE = '{ "version": 1, "plan": "xxxxx\rx000x\rx000x\rx000x\rxxxxx",
  "items": [ { "classname": "throne", "x": 2, "y": 2, "z": "auto", "dir": 2 } ],
  "stacks": [ { "x": 1, "y": 1, "dir": 2,
                "items": [ "wf_trg_at_given_time",
                           { "classname": "wf_act_show_message", "state": "1", "dir": 4 } ] } ] }';

    private static function plan(): RoomSpec
    {
        return RoomSpec::plan(['xxxxx', 'x000x', 'x000x', 'x000x', 'xxxxx']);
    }

    public function test_a_spec_built_with_withStack_is_the_documented_wire_example(): void
    {
        $built = self::plan()->withStack(RoomStack::at(2, 2, dir: 2)->with('wf_trg_at_given_time', 'wf_act_move_furni_as_group', 'wf_act_show_message'));

        $wire = $built->toArray();
        self::assertSame(1, $wire['version']);
        unset($wire['version']);
        self::assertSame(json_decode(self::WIKI, true, 512, JSON_THROW_ON_ERROR), $wire);
        self::assertStringContainsString('"stacks":[{"x":2,"y":2,"dir":2,"items":["wf_trg_at_given_time","wf_act_move_furni_as_group","wf_act_show_message"]}]', $built->toJson());
    }

    public function test_an_array_spec_with_stacks_is_the_same_spec_as_withStack(): void
    {
        $fromArray = RoomSpec::fromArray(json_decode(self::WIKI, true, 512, JSON_THROW_ON_ERROR));
        $built = self::plan()->withStack(RoomStack::at(2, 2, dir: 2)->with('wf_trg_at_given_time', 'wf_act_move_furni_as_group', 'wf_act_show_message'));

        self::assertSame($built->toJson(), $fromArray->toJson());
        self::assertCount(1, $fromArray->stacks, 'stacks are modelled, not carried as an unknown field');
        self::assertSame([], $fromArray->extra);
    }

    public function test_the_reference_example_round_trips_byte_for_byte_in_its_content(): void
    {
        $doc = json_decode(self::REFERENCE, true, 512, JSON_THROW_ON_ERROR);
        $spec = RoomSpec::fromArray($doc);

        self::assertSame($doc, $spec->toArray());
        self::assertSame($doc, RoomSpec::fromArray($spec->toArray())->toArray());
        self::assertSame('auto', $spec->items[0]->z);

        $item = $spec->stacks[0]->items[1];
        self::assertInstanceOf(StackItem::class, $item);
        self::assertSame(['wf_act_show_message', '1', 4], [$item->classname, $item->state, $item->dir]);
    }

    public function test_a_stack_item_sends_only_what_is_set_and_a_stack_dir_is_optional(): void
    {
        $stack = RoomStack::at(1, 3)->with('a', new StackItem('b', state: '1', dir: 4, ghost: true, hidden: false, animate: false), new StackItem('c'));

        self::assertSame(
            ['x' => 1, 'y' => 3, 'items' => ['a', ['classname' => 'b', 'state' => '1', 'dir' => 4, 'ghost' => true, 'hidden' => false, 'animate' => false], ['classname' => 'c']]],
            $stack->toArray(),
        );
        self::assertSame(['x' => 1, 'y' => 3, 'items' => []], RoomStack::at(1, 3)->toArray(), 'the SDK does not judge an empty stack: the server answers 422 invalid-spec');
    }

    public function test_stacks_accumulate_and_the_spec_stays_immutable(): void
    {
        $a = self::plan()->withStack(RoomStack::at(1, 1)->with('x1'));
        $b = $a->withStack(RoomStack::at(2, 2)->with('x2'), RoomStack::at(3, 3)->with('x3'));

        self::assertCount(1, $a->stacks);
        self::assertSame([[1, 1], [2, 2], [3, 3]], array_map(static fn(RoomStack $s): array => [$s->x, $s->y], $b->stacks));
        self::assertSame([], self::plan()->stacks);
        self::assertStringNotContainsString('stacks', self::plan()->toJson());
    }

    public function test_z_auto_is_sent_as_the_string_and_null_stays_omitted(): void
    {
        $auto = new FloorItem('cn', 1, 1, FloorItem::AUTO);
        self::assertSame(['classname' => 'cn', 'x' => 1, 'y' => 1, 'z' => 'auto'], $auto->toArray());
        self::assertSame('{"version":1,"plan":"0","items":[{"classname":"cn","x":1,"y":1,"z":"auto"}]}', RoomSpec::plan('0')->withItem($auto)->toJson());
        self::assertSame(['classname' => 'cn', 'x' => 1, 'y' => 1], (new FloorItem('cn', 1, 1))->toArray());
        self::assertSame(['classname' => 'cn', 'x' => 1, 'y' => 1, 'z' => 0], (new FloorItem('cn', 1, 1, 0))->toArray(), 'an explicit 0 is sent');
        self::assertSame(1.5, FloorItem::fromArray(['classname' => 'cn', 'x' => 1, 'y' => 1, 'z' => 1.5])->z);
        self::assertSame('auto', FloorItem::fromArray(['classname' => 'cn', 'x' => 1, 'y' => 1, 'z' => 'auto'])->z);
    }

    public function test_any_other_string_z_is_refused_where_it_is_built(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FloorItem('cn', 1, 1, 'top');
    }

    public function test_a_stack_counts_toward_the_item_limit_before_a_cost_3_call_is_sent(): void
    {
        $spec = self::plan()
            ->withItem(...array_fill(0, 1990, new FloorItem('a', 0, 0)))
            ->withStack(RoomStack::at(1, 1)->with(...array_fill(0, 11, 'b')));
        $t = new MockTransport();

        try {
            Furni::client('test-key', transport: $t)->composedRooms()->create($spec);
            self::fail('2,001 items with the stack should throw');
        } catch (TooManyItemsException $e) {
            self::assertStringContainsString('checked by the SDK before sending', $e->getMessage());
        }
        self::assertSame(0, $t->sentCount());
    }
}
