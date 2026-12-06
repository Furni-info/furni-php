<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Enums\RefKind;
use Furni\Meta\Ref;
use PHPUnit\Framework\TestCase;

/** lib/html.php helpers, on the shapes live data actually has. */
final class HtmlHelpersTest extends TestCase
{
    public function test_a_reference_without_a_usable_name_shows_its_id(): void
    {
        self::assertSame('Troon', ref_name(Ref::of(RefKind::Furni, 'throne', name: 'Troon')));
        self::assertSame('throne', ref_name(Ref::of(RefKind::Furni, 'throne')));
        // The live NL price table has an item named "" (BattleShip): a blank link otherwise.
        self::assertSame('BattleShip', ref_name(Ref::of(RefKind::Furni, 'BattleShip', name: '')));
        self::assertSame('BattleShip', ref_name(Ref::of(RefKind::Furni, 'BattleShip', name: '  ')));
    }
}
