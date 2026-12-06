<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Render;

use Furni\Furni;
use Furni\Hotel;
use Furni\Render\Action;
use Furni\Render\Gender;
use Furni\Render\Gesture;
use Furni\Render\GifAlpha;
use Furni\Render\Mannequin;
use Furni\Render\Render;
use Furni\Render\RenderFormat;
use Furni\Render\Room\FloorItem;
use Furni\Render\Room\RoomSpec;
use Furni\Render\StateToken;
use Furni\Render\WearColor;
use Furni\Render\WearPiece;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The canonical URLs of 09-render: every example in the contract, plus the build-time rejections. */
final class RenderUrlTest extends TestCase
{
    private const B = 'https://api.furni.info/v1/render/';

    /** @return iterable<string, array{string, string}> */
    public static function goldens(): iterable
    {
        $r = Render::at();
        $figure = 'hr-828-45.hd-180-1.ch-3030-1408';

        yield 'furni default' => [$r->furni('throne')->url(), self::B.'furni/throne.webp'];
        yield 'furni scaled png' => [$r->furni('throne')->scale(2)->format(RenderFormat::Png)->direction(2)->state(1)->url(), self::B.'furni/throne@2x.png?dir=2&state=1'];
        yield 'furni semantic state' => [$r->furni('rare_dragonlamp')->format(RenderFormat::Apng)->state('active')->url(), self::B.'furni/rare_dragonlamp.apng?state=active'];
        yield 'furni frame' => [$r->furni('rare_dragonlamp')->format(RenderFormat::Png)->state('active')->frame(7)->url(), self::B.'furni/rare_dragonlamp.png?frame=7&state=active'];
        yield 'furni icon' => [$r->furni('throne')->format(RenderFormat::Png)->icon()->url(), self::B.'furni/throne.png?size=icon'];
        yield 'furni revision' => [$r->furni('throne')->scale(2)->format(RenderFormat::Png)->revision(41235)->url(), self::B.'furni/throne@2x.png?rev=41235'];
        yield 'stack marker is encoded' => [$r->furni('rare_fan*6')->url(), self::B.'furni/rare_fan%2A6.webp'];
        yield 'booleans and gif alpha' => [$r->furni('throne')->format(RenderFormat::Gif)->shadow(false)->gifAlpha(GifAlpha::Threshold)->url(), self::B.'furni/throne.gif?gifalpha=threshold&shadow=0'];
        yield 'showcase floor' => [$r->showcase('mini_r24_castle')->format(RenderFormat::Png)->floor('xmas14_sand')->url(), self::B.'furni/mini_r24_castle/room.png?floor=xmas14_sand'];
        yield 'showcase animated' => [$r->showcase('fest_c19_loverstent')->scale(3)->format(RenderFormat::Apng)->floor('tiki_sand')->url(), self::B.'furni/fest_c19_loverstent/room@3x.apng?floor=tiki_sand'];
        yield 'showcase wall' => [$r->showcase('throne')->format(RenderFormat::Png)->wall('easter_c19_forrestbg', width: 128, height: -24)->pad(5)->url(), self::B.'furni/throne/room.png?pad=5&wall=easter_c19_forrestbg&wallh=-24&wallw=128'];
        yield 'avatar everything' => [
            $r->avatar($figure.'.lg-3023-1408.sh-3068-1408')->scale(2)->format(RenderFormat::Png)->direction(2)->headDirection(3)->gesture('agr')->action('sit', 'wav', 'crr=44')->url(),
            self::B.'avatar/hr-828-45.hd-180-1.ch-3030-1408.lg-3023-1408.sh-3068-1408@2x.png?action=sit,wav,crr%3D44&direction=2&gesture=agr&head_direction=3',
        ];
        yield 'avatar dance' => [$r->avatar($figure)->format(RenderFormat::Apng)->effect('dance.1')->url(), self::B.'avatar/'.$figure.'.apng?effect=dance.1'];
        yield 'avatar headshot' => [$r->avatar($figure)->format(RenderFormat::Png)->headOnly(overflow: true)->url(), self::B.'avatar/'.$figure.'.png?headonly=1&overflow=show'];
        yield 'avatar icon' => [$r->avatar($figure)->format(RenderFormat::Png)->icon('hair')->url(), self::B.'avatar/'.$figure.'.png?part=hair&size=icon'];
        yield 'user' => [$r->user('Example-Ana', Hotel::NL)->format(RenderFormat::Png)->url(), self::B.'user/Example-Ana.png?hotel=nl'];
        yield 'user headshot' => [$r->user('Example-Ana', Hotel::NL)->scale(2)->headOnly()->url(), self::B.'user/Example-Ana@2x.webp?headonly=1&hotel=nl'];
        yield 'user try-on' => [$r->user('Example-Ana', Hotel::NL)->format(RenderFormat::Png)->wear(new WearPiece('clothing_ltd23_firedemonoutfit', color: WearColor::Promo))->url(), self::B.'user/Example-Ana.png?hotel=nl&wear=clothing_ltd23_firedemonoutfit%3Apromo'];
        yield 'user name starting with a dot' => [$r->user('.dotted name', Hotel::COM)->url(), self::B.'user/.dotted%20name.webp?hotel=com'];
        yield 'clothing promo' => [$r->clothing('clothing_harajukuhair')->format(RenderFormat::Png)->color(WearColor::Promo)->url(), self::B.'clothing/clothing_harajukuhair.png?color=promo'];
        yield 'clothing mannequin' => [$r->clothing('clothing_harajukuhair')->scale(2)->mannequin(Mannequin::GhostInverted)->direction(4)->gender(Gender::Female)->url(), self::B.'clothing/clothing_harajukuhair@2x.webp?direction=4&gender=F&mannequin=ghost_inverted'];
        yield 'clothing icon' => [$r->clothing('clothing_ltd23_firedemonoutfit')->format(RenderFormat::Png)->icon('chest')->url(), self::B.'clothing/clothing_ltd23_firedemonoutfit.png?part=chest&size=icon'];
        yield 'outfit' => [$r->outfit(new WearPiece('clothing_harajukuhair', color: 'promo'), new WearPiece('clothing_cargopants', color: '3a3a3a'))->format(RenderFormat::Png)->url(), self::B.'outfit.png?wear=clothing_harajukuhair%3Apromo,clothing_cargopants%3A3a3a3a'];
        yield 'outfit part and effect' => [$r->outfit(new WearPiece('clothing_ltd23_firedemonoutfit', 'chest', 'promo'))->scale(2)->format(RenderFormat::Apng)->mannequin(Mannequin::Outline)->effect('dance.2')->url(), self::B.'outfit@2x.apng?effect=dance.2&mannequin=outline&wear=clothing_ltd23_firedemonoutfit%40chest%3Apromo'];
        yield 'part' => [$r->part('hr', 'clothing_harajukuhair_M')->format(RenderFormat::Png)->url(), self::B.'part/hr/clothing_harajukuhair_M.png'];
        yield 'part default at 2x' => [$r->part('hd', 'default_180_F')->scale(2)->url(), self::B.'part/hd/default_180_F@2x.webp'];
        yield 'stored room' => [$r->storedRoom('G0AMRTF58WXFF8PWR09MFBETFZ')->scale(2)->url(), self::B.'room/G0AMRTF58WXFF8PWR09MFBETFZ@2x.webp'];
        yield 'cache buster is last and opt-in' => [$r->furni('throne')->state(1)->cacheBuster(7)->url(), self::B.'furni/throne.webp?cb=7&state=1'];
        yield 'scale above 4 passes through, 1 is omitted' => [$r->furni('throne')->scale(5)->url().' '.$r->furni('throne')->scale(1)->url(), self::B.'furni/throne@5x.webp '.self::B.'furni/throne.webp'];
        yield 'the client uses its base url' => [Furni::client('test-key', baseUrl: 'https://example.test/v1')->render()->furni('throne')->url(), 'https://example.test/v1/render/furni/throne.webp'];
    }

    public function test_the_option_vocabularies_build_the_documented_tokens(): void
    {
        $render = Render::at();
        $avatar = $render->avatar('hr-828-45')->gesture(Gesture::Angry)->action(Action::SIT, Action::WAVE, Action::carry(44), Action::walkFrame(2), Action::sign(3), Action::drink(1));
        self::assertSame('https://api.furni.info/v1/render/avatar/hr-828-45.webp?action=sit,wav,crr%3D44,wlk%3D2,sig%3D3,drk%3D1&gesture=agr', $avatar->url());
        self::assertSame('gesture=smile', parse_url($render->avatar('x')->gesture('smile')->url(), PHP_URL_QUERY), 'a pretty alias passes as a string');
        self::assertSame('state=toggled', parse_url($render->furni('lamp')->state(StateToken::Toggled)->url(), PHP_URL_QUERY));
        self::assertCount(6, Gesture::cases());

        $this->expectException(\InvalidArgumentException::class);
        Action::carry(-1);
    }

    #[DataProvider('goldens')]
    public function test_canonical_urls(string $actual, string $expected): void
    {
        self::assertSame($expected, $actual);
    }

    public function test_an_ad_hoc_room_carries_its_spec_as_base64url(): void
    {
        $spec = RoomSpec::plan(['xxxxx', 'x000x', 'xxxxx'])->withItem(new FloorItem('throne', 2, 2, dir: 2));
        $url = Render::at()->room($spec)->scale(2)->format(RenderFormat::Png)->ticks(60)->url();
        self::assertStringStartsWith(self::B.'room@2x.png?spec=', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        self::assertIsString($q['spec']);
        self::assertDoesNotMatchRegularExpression('/[+\/=]/', $q['spec'], 'base64url, unpadded');
        self::assertSame($spec->toArray(), json_decode((string) base64_decode(strtr($q['spec'], '-_', '+/')), true));
        self::assertSame('60', $q['ticks']);
        self::assertSame(strlen($url), Render::at()->room($spec)->scale(2)->format(RenderFormat::Png)->ticks(60)->urlLength());
    }

    public function test_a_posted_room_has_a_body_and_no_spec_in_its_url(): void
    {
        $spec = RoomSpec::plan('xx')->withDoor(0, 1);
        $posted = Render::at()->postedRoom($spec)->format(RenderFormat::Png)->crop(false);
        self::assertSame(self::B.'room.png?crop=0', $posted->url());
        self::assertSame($spec->toJson(), $posted->body());
        self::assertNull(Render::at()->furni('throne')->body());
    }

    public function test_a_random_colour_marks_the_url_no_store(): void
    {
        $r = Render::at();
        self::assertFalse($r->avatar('hd-180-1')->isNoStore());
        self::assertTrue($r->avatar('hd-180-1')->wear(new WearPiece('hat', color: WearColor::Random))->isNoStore());
        self::assertFalse($r->avatar('hd-180-1')->wear(new WearPiece('hat', color: 'promo'))->isNoStore());
        self::assertTrue($r->outfit(new WearPiece('hat', color: 'random'))->isNoStore());
        self::assertTrue($r->clothing('hat')->color(WearColor::Random)->isNoStore());
        self::assertFalse($r->clothing('hat')->color(WearColor::Random)->color('3a3a3a')->isNoStore(), 'a later colour replaces it');
    }

    public function test_builders_are_immutable(): void
    {
        $base = Render::at()->furni('throne');
        $base->scale(3)->state(1)->cacheBuster(1);
        self::assertSame(self::B.'furni/throne.webp', $base->url());
        self::assertSame($base->url(), (string) $base);
    }

    /** @return iterable<string, array{callable(Render): mixed}> */
    public static function rejections(): iterable
    {
        yield 'a part id with _U' => [static fn(Render $r) => $r->part('hr', 'clothing_x_U')];
        yield 'a part id with no gender' => [static fn(Render $r) => $r->part('hr', 'clothing_x')];
        yield 'a part type that is not two letters' => [static fn(Render $r) => $r->part('hair', 'clothing_x_M')];
        yield 'a user without a real hotel' => [static fn(Render $r) => $r->user('x', Hotel::Unrecognized)];
        yield 'an outfit with no pieces' => [static fn(Render $r) => $r->outfit()];
        yield 'an unknown semantic state' => [static fn(Render $r) => $r->furni('throne')->state('open')];
        yield 'a negative frame' => [static fn(Render $r) => $r->furni('throne')->frame(-1)];
        yield 'a negative avatar frame' => [static fn(Render $r) => $r->avatar('hd-180-1')->frame(-1)];
        yield 'scale 0' => [static fn(Render $r) => $r->furni('throne')->scale(0)];
        yield 'an empty classname' => [static fn(Render $r) => $r->furni('')];
        yield 'a figure with a slash' => [static fn(Render $r) => $r->avatar('hd-180-1/../x')];
        yield 'a bad wear colour' => [static fn(Render $r) => new WearPiece('hat', color: 'red')];
        yield 'a wear classname with a comma' => [static fn(Render $r) => new WearPiece('a,b')];
        yield 'a bad clothing colour' => [static fn(Render $r) => $r->clothing('hat')->color('nope')];
        yield 'a non-letter icon part' => [static fn(Render $r) => $r->avatar('hd-180-1')->icon('ha;t')];
    }

    /** @param callable(Render): mixed $build */
    #[DataProvider('rejections')]
    public function test_what_the_server_rejects_throws_at_build_time(callable $build): void
    {
        $this->expectException(InvalidArgumentException::class);
        $build(Render::at());
    }

    public function test_what_the_server_clamps_passes_through(): void
    {
        $url = Render::at()->showcase('throne')->pad(99)->ticks(999)->wall('w', width: 9999, height: 9999, lift: 99)->direction(9)->url();
        self::assertStringContainsString('pad=99', $url);
        self::assertStringContainsString('ticks=999', $url);
        self::assertStringContainsString('wallw=9999', $url);
        self::assertStringContainsString('wallz=99', $url);
        self::assertStringContainsString('dir=9', $url);
    }
}
