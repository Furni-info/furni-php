<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query;

use Furni\Cache\Cache;
use Furni\Client;
use Furni\Data\Figures\OutfitPart;
use Furni\Data\Figures\PartCapabilities;
use Furni\Enums\Gender;
use Furni\Enums\PriceState;
use Furni\Enums\RefKind;
use Furni\Exceptions\InvalidParameterException;
use Furni\Exceptions\InvalidSpecException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Exceptions\TransportException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Exceptions\UnknownParameterException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Headers;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\Resources\FiguresResource;
use Furni\Results\Figures\DecodedFigure;
use Furni\Results\Figures\EncodedFigure;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * `figures()->decode()` and `encode()` against contract fixtures (schemas 08 examples) and
 * clearly named synthetic edge cases (tests/Fixtures/figures/README.md).
 */
final class FiguresTest extends TestCase
{
    private const FIGURE = 'hr-3871-45.hd-180-1.ch-3030-1408.lg-3023-1408';

    private MockTransport $transport;

    /** @var list<Response> answers served before the fixture routing */
    private array $scripted = [];

    private function client(?string $key = 'test-key'): Client
    {
        $this->transport = new MockTransport(function (Request $request): Response {
            $next = array_shift($this->scripted);
            if ($next !== null) {
                return $next;
            }
            $hotel = MockTransport::queryOf($request)['hotel'] ?? null;
            $name = $request->operation === 'figures.encode' ? 'encoded' : 'decoded';

            return self::fixture($name.($hotel === 'nl' ? '.nl' : ''));
        });
        $clock = new FakeClock();

        return Furni::client($key, transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::interactive()->with(transportRetries: 0), cache: Cache::memory());
    }

    private static function fixture(string $name): Response
    {
        $fixture = Fixtures::json("figures/{$name}.json");
        /** @var array<string, string> $headers */
        $headers = $fixture['headers'];

        return MockResponse::json(200, $fixture['body'], $headers);
    }

    private function sent(int $index = 0): Request
    {
        return $this->transport->sent()[$index] ?? self::fail("No request #{$index} was sent.");
    }

    // Query construction and dispatch

    public function test_figures_is_descriptive_and_input_errors_are_caught_before_any_request(): void
    {
        $client = $this->client();
        $resources = [$client->figures(), $client->hotel(Hotel::NL)->figures()];
        self::assertContainsOnlyInstancesOf(FiguresResource::class, $resources);

        foreach ([
            'no items' => static fn() => $client->figures()->encode([]),
            'a comma in a classname' => static fn() => $client->figures()->encode(['a,b']),
            'a colon in a classname' => static fn() => $client->figures()->encode(['hat:1']),
            'a space' => static fn() => $client->figures()->encode(['shirt basic']),
            'a non-ASCII classname' => static fn() => $client->figures()->encode(['shírt']),
            'an empty classname' => static fn() => $client->figures()->encode(['']),
            'a negative colour' => static fn() => $client->figures()->encode(['hat' => [-1]]),
            'a bare colour list' => static fn() => $client->figures()->encode([[45]]),
            'unisex is not a figure gender' => static fn() => $client->figures()->encode(['hat'], gender: Gender::Unisex),
            'an undocumented gender' => static fn() => $client->figures()->encode(['hat'], gender: 'X'),
            'an empty figure' => static fn() => $client->figures()->decode(''),
            'a blank figure' => static fn() => $client->figures()->decode('   '),
            'the encode path' => static fn() => $client->figures()->decode('encode'),
        ] as $case => $call) {
            try {
                $call();
                self::fail("{$case}: expected InvalidArgumentException");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        self::assertSame(0, $this->transport->sentCount(), 'no request for building or for invalid input');
    }

    public function test_decode_is_one_keyless_request_to_the_escaped_figure_path(): void
    {
        $client = $this->client();

        $decoded = $client->figures()->decode(self::FIGURE);

        self::assertSame(1, $this->transport->sentCount());
        self::assertSame('figures.decode', $this->sent()->operation);
        self::assertSame('GET', $this->sent()->method);
        self::assertSame('https://api.furni.info/v1/figures/'.self::FIGURE, $this->sent()->url, 'canonical: no query at all');
        self::assertFalse($this->sent()->headers->has('Authorization'), 'keyless: the configured key is never sent');
        self::assertSame(self::FIGURE, $decoded->figure);
    }

    public function test_the_figure_path_is_one_percent_encoded_segment(): void
    {
        $client = $this->client();
        $this->scripted = [MockResponse::problem(400, 'invalid-parameter', 'Unparseable figure string.', ['param' => 'figure'])];

        try {
            $client->figures()->decode('hr-1/../x?y=1#z %');
        } catch (InvalidParameterException) {
        }

        self::assertSame('https://api.furni.info/v1/figures/hr-1%2F..%2Fx%3Fy%3D1%23z%20%25', $this->sent()->url);
    }

    public function test_encode_serializes_items_in_order_and_omits_options_not_given(): void
    {
        $client = $this->client();

        $client->figures()->encode(['clothing_harajukuhair' => [45], 'shirt_basic']);

        self::assertSame('figures.encode', $this->sent()->operation);
        self::assertSame('https://api.furni.info/v1/figures/encode?items=clothing_harajukuhair%3A45,shirt_basic', $this->sent()->url);
        self::assertSame(['items' => 'clothing_harajukuhair:45,shirt_basic'], MockTransport::queryOf($this->sent()), 'no gender, base or hotel: the server defaults apply');
        self::assertFalse($this->sent()->headers->has('Authorization'));
    }

    public function test_encode_sends_explicit_options_and_escapes_the_items_parameter(): void
    {
        $client = $this->client();

        $client->figures()->encode(['rare_fan*6' => [61, 1408], 'hat_pom' => 92, 'shirt_basic' => [], 'lg.x-1'], gender: Gender::Female, base: false);
        $client->figures()->encode(['shirt_basic'], gender: 'M', base: true);

        self::assertSame(
            'https://api.furni.info/v1/figures/encode?base=false&gender=F&items=rare_fan%2A6%3A61-1408,hat_pom%3A92,shirt_basic,lg.x-1',
            $this->sent(0)->url,
        );
        self::assertSame(['base' => 'true', 'gender' => 'M', 'items' => 'shirt_basic'], MockTransport::queryOf($this->sent(1)));
    }

    public function test_items_keep_order_and_duplicates_as_given(): void
    {
        $client = $this->client();

        $client->figures()->encode(['shirt_basic', 'clothing_harajukuhair' => [45, 61, 1408], 'hat_pom', 'shirt_basic' => [3]]);

        self::assertSame('shirt_basic,clothing_harajukuhair:45-61-1408,hat_pom,shirt_basic:3', MockTransport::queryOf($this->sent())['items']);
    }

    public function test_the_items_length_limit_is_the_contracts_1000_characters(): void
    {
        $client = $this->client();
        $exactly1000 = [str_repeat('a', 499), str_repeat('b', 500)];      // 499 + ',' + 500

        $client->figures()->encode($exactly1000);
        self::assertSame(1000, strlen(MockTransport::queryOf($this->sent())['items']));

        try {
            $client->figures()->encode([str_repeat('a', 500), str_repeat('b', 500)]);
            self::fail('expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('1001 characters', $e->getMessage());
        }
        self::assertSame(1, $this->transport->sentCount());
    }

    public function test_a_client_without_a_key_can_use_both(): void
    {
        $client = $this->client(key: null);

        $encoded = $client->figures()->encode(['clothing_harajukuhair' => [45]]);
        $decoded = $client->figures()->decode($encoded->figure);

        self::assertSame(2, $this->transport->sentCount());
        self::assertSame($encoded->figure, $decoded->figure);
        foreach ($this->transport->sent() as $request) {
            self::assertFalse($request->headers->has('Authorization'));
        }
    }

    public function test_hotel_context_localizes_both_operations(): void
    {
        $nl = $this->client()->hotel(Hotel::NL)->figures();

        $encoded = $nl->encode(['clothing_harajukuhair' => [45], 'shirt_basic']);
        $decoded = $nl->decode($encoded->figure);

        self::assertSame(['hotel' => 'nl', 'items' => 'clothing_harajukuhair:45,shirt_basic'], MockTransport::queryOf($this->sent(0)));
        self::assertSame('https://api.furni.info/v1/figures/'.self::FIGURE.'?hotel=nl', $this->sent(1)->url);
        self::assertSame('Harajuku Haar', $encoded->parts[0]->furni?->name);
        self::assertSame('Harajuku Haar', $decoded->parts[0]->furni?->name);
        self::assertSame(Hotel::NL, $decoded->meta()->hotel);
        self::assertSame($encoded->figure, $decoded->figure, 'localization changes names, never the figure');
    }

    // Hydration

    public function test_an_encoded_figure_is_fully_typed(): void
    {
        $encoded = $this->client()->figures()->encode(['clothing_harajukuhair' => [45], 'shirt_basic']);

        self::assertSame(self::FIGURE, $encoded->figure);
        self::assertSame([], $encoded->unresolved);
        self::assertTrue($encoded->isComplete());
        self::assertSame(['hr', 'hd', 'ch', 'lg'], array_map(static fn(OutfitPart $p): string => $p->part, $encoded->parts), 'server order');

        $hair = $encoded->parts[0];
        self::assertSame('Hair', $hair->partName);
        self::assertSame(3871, $hair->setId);
        self::assertSame(['F6D059'], $hair->colors);
        self::assertSame(RefKind::Clothing, $hair->furni?->kind);
        self::assertSame('clothing_harajukuhair', $hair->classname());
        self::assertEquals(new PartCapabilities(tradeable: true, ltd: false, nft: false), $hair->capabilities);
        self::assertNull($hair->price, 'no market head without a hotel');

        $head = $encoded->part('hd');
        self::assertNotNull($head);
        self::assertNull($head->furni, 'base body parts have no item');
        self::assertNull($head->classname());
        self::assertNull($head->capabilities);
        self::assertNull($encoded->part('ha'));
        self::assertSame('hr', $hair->raw()['part']);
        self::assertSame(self::FIGURE, $encoded->raw()['figure']);
    }

    public function test_a_decoded_figure_is_fully_typed_with_its_meta_response_and_execution(): void
    {
        $decoded = $this->client()->figures()->decode(self::FIGURE);

        self::assertSame(Gender::Male, $decoded->gender);
        self::assertSame([], $decoded->unknownParts);
        self::assertTrue($decoded->isFullyResolved());
        self::assertCount(4, $decoded->parts);
        self::assertSame('Shirt', $decoded->part('ch')?->partName);
        self::assertSame('static', $decoded->meta()->freshness->cadenceClass->value);
        self::assertNull($decoded->meta()->freshness->cadenceSeconds);
        self::assertSame(200, $decoded->response()->status());
        self::assertSame(1, $decoded->execution()->requests);
        self::assertSame(0, $decoded->execution()->cost);
    }

    public function test_unknown_segments_null_gender_and_short_colour_lists_are_preserved(): void
    {
        $client = $this->client();
        $this->scripted = [self::fixture('synthetic.decoded-unknown')];

        $decoded = $client->hotel(Hotel::NL)->figures()->decode('hr-3871-45-61.zz-1-1.hd-180-1-9999.hr-999999-1');

        self::assertSame('hr-3871-45-61.hd-180-1', $decoded->figure, 'the server\'s normalized form, relayed as is');
        self::assertNull($decoded->gender, 'semantic null: the parts do not settle it');
        self::assertSame(['zz-1-1', 'hr-999999-1'], $decoded->unknownParts, 'in order, unchanged');
        self::assertFalse($decoded->isFullyResolved());
        self::assertSame(['F6D059', '2D2D2D'], $decoded->parts[0]->colors);
        self::assertSame(Hotel::NL, $decoded->parts[0]->price?->hotel);
        self::assertSame(12, $decoded->parts[0]->price->currentPrice);
        self::assertSame(PriceState::Priced, $decoded->parts[0]->price->state);
    }

    public function test_unresolved_items_are_reported_not_replaced(): void
    {
        $client = $this->client();
        $this->scripted = [self::fixture('synthetic.encoded-unresolved')];

        $encoded = $client->figures()->encode(['clothing_harajukuhair' => [45], 'clothing_doesnotexist', 'clothing_femaleonly']);

        self::assertSame(['clothing_doesnotexist', 'clothing_femaleonly'], $encoded->unresolved);
        self::assertFalse($encoded->isComplete());
        self::assertSame('hr-3871-45.hd-180-1.ch-210-66.lg-270-82', $encoded->figure);
        self::assertNull($encoded->parts[0]->price?->currentPrice, 'a head without a current price');
        self::assertSame(PriceState::Unknown, $encoded->parts[0]->price?->state, 'the head keeps its state: unknown stock, not a bare null');
        self::assertNull($encoded->part('ch')?->furni, 'the default body, not a substitute for the unresolved items');
    }

    public function test_an_expired_part_head_keeps_its_state_and_stamp(): void
    {
        $client = $this->client();
        $fixture = Fixtures::json('figures/synthetic.decoded-unknown.json');
        $expired = ['hotel' => 'nl', 'state' => 'expired', 'current_price' => null, 'average_price' => null, 'sold_count' => null, 'open_offers' => null,
            'freshness' => ['as_of' => '2026-08-03T14:02:10Z', 'as_of_kind' => 'observed', 'cadence_class' => 'near_realtime', 'cadence_s' => null, 'next_expected_at' => null, 'age_s' => 4824532]];
        $base = $fixture['body'];
        self::assertIsArray($base);
        $body = array_replace_recursive($base, ['data' => ['parts' => [0 => ['price' => $expired]]]]);
        /** @var array<string, string> $headers */
        $headers = $fixture['headers'];
        $this->scripted = [MockResponse::json(200, $body, $headers)];

        $head = $client->hotel(Hotel::NL)->figures()->decode('hr-3871-45-61.hd-180-1')->parts[0]->price;

        self::assertNotNull($head, 'an expired head is a head, never a missing price');
        self::assertSame(PriceState::Expired, $head->state);
        self::assertNull($head->currentPrice);
        self::assertSame('2026-08-03T14:02:10+00:00', $head->freshness->asOf->format(DATE_ATOM), 'the old stamp is preserved');
    }

    public function test_an_unrecognized_gender_is_forward_compatible(): void
    {
        $client = $this->client();
        $this->scripted = [MockResponse::envelope(['figure' => 'hd-180-1', 'gender' => 'X', 'parts' => [], 'unknown_parts' => []])];

        $decoded = $client->figures()->decode('hd-180-1');

        self::assertSame(Gender::Unrecognized, $decoded->gender);
        self::assertSame('X', $decoded->raw()['gender']);
    }

    public function test_a_contract_violation_is_an_unexpected_response(): void
    {
        $client = $this->client();
        $this->scripted = [MockResponse::envelope(['parts' => [], 'unresolved' => []])];

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('data.figure');
        $client->figures()->encode(['shirt_basic']);
    }

    // The round trip

    public function test_the_round_trip_is_string_exact(): void
    {
        $client = $this->client();

        $encoded = $client->figures()->encode(['clothing_harajukuhair' => [45], 'shirt_basic'], gender: Gender::Male);
        $decoded = $client->figures()->decode($encoded->figure);

        self::assertSame($encoded->figure, $decoded->figure);
        self::assertSame('https://api.furni.info/v1/figures/'.self::FIGURE, $this->sent(1)->url, 'the encoded string is sent exactly');
    }

    // Errors

    public function test_a_malformed_figure_is_an_invalid_parameter_naming_figure(): void
    {
        $client = $this->client();
        $this->scripted = [MockResponse::problem(400, 'invalid-parameter', 'Unparseable figure string.', ['param' => 'figure'])];

        try {
            $client->figures()->decode('not a figure');
            self::fail('expected InvalidParameterException');
        } catch (InvalidParameterException $e) {
            self::assertSame('figure', $e->param());
            self::assertSame(400, $e->response()->status());
            self::assertSame('Unparseable figure string.', $e->problem()?->detail);
            self::assertSame(MockResponse::REQUEST_ID, $e->requestId());
        }
    }

    public function test_encode_errors_keep_their_parameter_and_response(): void
    {
        $client = $this->client();
        $this->scripted = [
            MockResponse::problem(400, 'invalid-parameter', 'At most 20 items can be encoded at once.', ['param' => 'items']),
            MockResponse::problem(422, 'invalid-spec', 'None of the items could be encoded.', ['param' => 'items']),
            MockResponse::problem(400, 'unknown-parameter', 'Unknown parameter.', ['param' => 'colour']),
            MockResponse::problem(503, 'temporarily-unavailable', 'Figure data is loading.'),
        ];

        try {
            $client->figures()->encode(['shirt_basic']);
            self::fail('expected InvalidParameterException');
        } catch (InvalidParameterException $e) {
            self::assertSame('items', $e->param());
        }
        try {
            $client->figures()->encode(['clothing_doesnotexist']);
            self::fail('expected InvalidSpecException');
        } catch (InvalidSpecException $e) {
            self::assertSame(422, $e->response()->status());
            self::assertSame('items', $e->problem()?->param);
        }
        try {
            $client->figures()->encode(['shirt_basic']);
            self::fail('expected UnknownParameterException');
        } catch (UnknownParameterException $e) {
            self::assertSame('colour', $e->problem()?->param);
        }
        try {
            $client->figures()->encode(['shirt_basic']);
            self::fail('expected TemporarilyUnavailableException');
        } catch (TemporarilyUnavailableException $e) {
            self::assertSame(503, $e->response()->status());
        }
    }

    public function test_transport_and_perimeter_failures_surface_as_themselves(): void
    {
        $client = $this->client();
        $this->scripted = [
            new Response(200, new Headers(['Content-Type' => 'text/html']), '<html>Sign in</html>'),
            new Response(302, new Headers(['Location' => 'https://login.example.test/'])),
        ];

        foreach (['figures.decode', 'figures.encode'] as $operation) {
            try {
                $operation === 'figures.decode' ? $client->figures()->decode(self::FIGURE) : $client->figures()->encode(['shirt_basic']);
                self::fail('expected UnexpectedResponseException');
            } catch (UnexpectedResponseException) {
                $this->addToAssertionCount(1);
            }
        }

        $failing = Furni::client(transport: new MockTransport(static fn(Request $r): never => throw TransportException::failed($r, 'Connection refused')), profile: Profile::interactive()->with(transportRetries: 0));
        $this->expectException(TransportException::class);
        $failing->figures()->decode(self::FIGURE);
    }

    // Cache, accounting, purity

    public function test_answers_are_cached_per_request_identity_and_accounted_keyless(): void
    {
        $client = $this->client();

        $first = $client->figures()->decode(self::FIGURE);
        $second = $client->figures()->decode(self::FIGURE);
        $client->hotel(Hotel::NL)->figures()->decode(self::FIGURE);
        $client->figures()->encode(['shirt_basic']);
        $client->figures()->encode(['shirt_basic']);

        self::assertSame(3, $this->transport->sentCount(), 'identical requests are served from the static answer; a hotel is another request');
        self::assertSame(1, $first->execution()->network);
        self::assertSame(1, $second->execution()->cacheHits);
        self::assertSame(0, $second->execution()->network);
        self::assertSame(0, $client->runtime()->costs->observedTotal(), 'keyless utilities cost 0');
    }

    public function test_results_are_pure_and_serializable(): void
    {
        $client = $this->client();
        $encoded = $client->figures()->encode(['clothing_harajukuhair' => [45]]);
        $decoded = $client->figures()->decode($encoded->figure);
        $sent = $this->transport->sentCount();

        $encodedCopy = unserialize(serialize($encoded));
        $decodedCopy = unserialize(serialize($decoded));

        self::assertInstanceOf(EncodedFigure::class, $encodedCopy);
        self::assertInstanceOf(DecodedFigure::class, $decodedCopy);
        self::assertEquals($encoded, $encodedCopy);
        self::assertEquals($decoded, $decodedCopy);
        self::assertSame($decodedCopy->figure, $encodedCopy->figure);
        $read = [];
        foreach ([...$encodedCopy->parts, ...$decodedCopy->parts] as $part) {
            $read[] = [$part->furni?->name, $part->capabilities?->tradeable, $part->price?->currentPrice, $part->colors];
        }
        self::assertCount(8, $read);
        self::assertSame($sent, $this->transport->sentCount(), 'reading results never makes requests');
    }
}
