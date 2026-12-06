<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Events;

use Furni\Client;
use Furni\Diagnostics\RepeatedRequests;
use Furni\Events\Event;
use Furni\Events\RequestFinished;
use Furni\Exceptions\TransportException;
use Furni\Furni;
use Furni\FurniData;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;

/**
 * Diagnostics are passive and safe: a throwing listener or logger never changes an SDK result,
 * enabling them changes no request, and no secret reaches any diagnostic surface.
 */
final class DiagnosticsSafetyTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures';

    /** Synthetic sentinels: never real credentials. */
    private const KEY = 'v4.local.SENTINEL-API-KEY-3f9a';

    private const EXTRA = ['X-Perimeter-Client-Id' => 'SENTINEL-PERIMETER-ID-81c2', 'X-Perimeter-Client-Secret' => 'SENTINEL-PERIMETER-SECRET-44d0'];

    private const SECRETS = ['SENTINEL-API-KEY', 'SENTINEL-PERIMETER-ID', 'SENTINEL-PERIMETER-SECRET', 'SENTINEL-COOKIE'];

    private static function client(MockTransport $transport, ?RecordingLogger $logger = null, ?RepeatedRequests $repeats = null): Client
    {
        $clock = new FakeClock();

        return Furni::client(self::KEY, headers: self::EXTRA, transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock), logger: $logger, repeatedRequests: $repeats);
    }

    // --- failure policy -------------------------------------------------------------------------

    public function test_a_throwing_listener_never_changes_the_result(): void
    {
        $logger = new RecordingLogger();
        $client = self::client(MockTransport::fixtures(self::FIXTURES), $logger);
        $seen = [];
        $client->events()->listen(static function (): void {
            throw new \LogicException('listener bug');
        });
        $client->events()->listen(static function (Event $e) use (&$seen): void {
            $seen[] = $e::name();
        });

        $item = $client->furni()->get('throne');

        self::assertSame('throne', $item->classname);
        self::assertSame(['attempt.finished', 'request.finished'], $seen, 'later listeners still run');
        $errors = array_values(array_filter($logger->lines, static fn(array $l): bool => $l['level'] === 'error'));
        self::assertCount(2, $errors, 'each failure is reported to the logger');
        self::assertSame(\LogicException::class, $errors[0]['context']['listenerError']);
    }

    public function test_the_sdk_exception_is_preserved_when_a_listener_throws(): void
    {
        $client = self::client(new MockTransport(static fn() => MockResponse::problem(503, 'temporarily-unavailable', 'down')));
        $client->events()->listen(static function (): void {
            throw new \RuntimeException('listener bug');
        });

        $this->expectException(\Furni\Exceptions\TemporarilyUnavailableException::class);
        $client->furni()->get('throne');
    }

    public function test_a_throwing_logger_is_ignored_and_never_recurses(): void
    {
        $logger = new RecordingLogger();
        $logger->throws = true;
        $client = self::client(MockTransport::fixtures(self::FIXTURES), $logger);
        $client->events()->listen(static function (): void {
            throw new \LogicException('and a broken listener');
        });

        self::assertSame('throne', $client->furni()->get('throne')->classname);
        self::assertSame([], $logger->lines);
    }

    public function test_calls_made_inside_a_listener_do_not_emit_events(): void
    {
        $client = self::client(MockTransport::fixtures(self::FIXTURES));
        $names = [];
        $client->events()->listen(static function (Event $e) use ($client, &$names): void {
            $names[] = $e::name().' '.$e->operation;
            if ($e instanceof RequestFinished && $e->operation === 'furni.show') {
                $client->meta()->health()->get(); // would recurse forever if delivered
            }
        });

        $client->furni()->get('throne');

        self::assertSame(['attempt.finished furni.show', 'request.finished furni.show'], $names);
        self::assertCount(2, $client->runtime()->transport instanceof MockTransport ? $client->runtime()->transport->sent() : [], 'the nested call itself ran');
    }

    public function test_forget_removes_a_listener(): void
    {
        $client = self::client(MockTransport::fixtures(self::FIXTURES));
        $count = 0;
        $listener = static function () use (&$count): void {
            $count++;
        };
        $client->events()->listen($listener);
        $client->furni()->get('throne');
        $client->events()->forget($listener);
        $client->furni()->get('hc_chr');

        self::assertSame(2, $count);
        self::assertFalse($client->events()->active());
    }

    // --- passive ------------------------------------------------------------------------------

    public function test_diagnostics_change_no_request_and_no_result(): void
    {
        $run = static function (bool $observed): array {
            $transport = MockTransport::fixtures(self::FIXTURES);
            $client = self::client($transport, $observed ? new RecordingLogger() : null, $observed ? new RepeatedRequests(threshold: 1) : null);
            if ($observed) {
                $client->events()->listen(static function (): void {});
            }
            $nl = $client->hotel(Hotel::NL);
            $out = [
                $nl->furni()->get('throne')->name,
                $nl->furni()->get('throne')->name,
                $client->hotel(Hotel::COM)->furni()->search('angel')->with(FurniData::Revisions)->list()->execution()->summary(),
                $client->furni()->find('missing') === null,
                $client->furni()->find('missing') === null,
                $client->meta()->quota()->get()->tier->value,
                $client->concurrently(static fn() => $client->meta()->health()->get()->api->value, static fn() => $client->furni()->get('hc_chr')->classname)->toArray(),
            ];

            return [$out, array_map(static fn(Request $r): string => $r->method.' '.$r->url, $transport->sent())];
        };

        self::assertSame($run(false), $run(true));
    }

    // --- redaction ----------------------------------------------------------------------------

    public function test_no_secret_reaches_events_logs_or_warnings(): void
    {
        $logger = new RecordingLogger();
        $leaky = 'cURL error 7: connect failed; Authorization: Bearer '.self::KEY.'; Cookie: session=SENTINEL-COOKIE-1; X-Perimeter-Client-Secret: '.self::EXTRA['X-Perimeter-Client-Secret'];
        $transport = new MockTransport(static function (Request $request) use ($leaky): \Furni\Http\Response {
            if (str_contains($request->url, '/meta/quota')) {
                return MockResponse::envelope(Fixtures::data('meta.quota'));
            }
            if (str_contains($request->url, 'fails')) {
                throw TransportException::failed($request, $leaky);
            }
            if (str_contains($request->url, 'flaky') && $request->headers->get('X-Test-Seen') === null) {
                return MockResponse::problem(503, 'temporarily-unavailable', 'try later');
            }

            return MockTransport::fixtures(self::FIXTURES)->send($request);
        });
        $client = self::client($transport, $logger, new RepeatedRequests(threshold: 2));
        $events = [];
        $client->events()->listen(static function (Event $e) use (&$events): void {
            $events[] = $e;
        });

        $client->furni()->get('throne');                                   // success
        try {
            $client->furni()->get('fails');                                // transport failure, retried, then failed
        } catch (TransportException) {
        }
        try {
            $client->withProfile(\Furni\Profile::background())->furni()->get('flaky'); // 503 retries
        } catch (\Furni\Exceptions\FurniException) {
        }
        for ($i = 0; $i < 4; $i++) {
            $client->meta()->quota()->get();                               // repeated-request warning
        }
        try {
            $client->raw()->get('/meta/health', ['token' => self::KEY]);   // a careless raw() query
        } catch (\Furni\Exceptions\FurniException) {
        }

        $names = array_unique(array_map(static fn(Event $e): string => $e::name(), $events));
        sort($names);
        self::assertSame(['attempt.finished', 'debug.repeated-request', 'request.failed', 'request.finished', 'retry.scheduled'], $names, 'every event kind was exercised');

        $surfaces = $logger->dump().serialize($events).json_encode($events).print_r($events, true).var_export(array_map(static fn(Event $e): array => $e->toArray(), $events), true);
        ob_start();
        var_dump($events, $client->events(), $client->runtime()->redactor);
        $surfaces .= (string) ob_get_clean();
        foreach (self::SECRETS as $secret) {
            self::assertStringNotContainsString($secret, $surfaces, "{$secret} leaked into a diagnostic surface");
        }
        self::assertStringContainsString('connect failed', $surfaces, 'the useful part of the message survives');
        self::assertStringContainsString('Authorization: [redacted]', $surfaces, 'a credential-shaped header line is redacted to its end');
        self::assertStringContainsString('token=[redacted]', $surfaces, 'a key placed in a query string is scrubbed from URLs');
    }
}
