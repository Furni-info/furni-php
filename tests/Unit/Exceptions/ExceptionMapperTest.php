<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Exceptions;

use Furni\Exceptions\AmbiguousIdentifierException;
use Furni\Exceptions\BadRequestException;
use Furni\Exceptions\CapturePendingException;
use Furni\Exceptions\ExceptionMapper;
use Furni\Exceptions\ForbiddenException;
use Furni\Exceptions\ForbiddenOriginException;
use Furni\Exceptions\FurniApiException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\InvalidCustomIdException;
use Furni\Exceptions\InvalidMetaException;
use Furni\Exceptions\InvalidParameterException;
use Furni\Exceptions\InvalidSpecException;
use Furni\Exceptions\MetaTooLargeException;
use Furni\Exceptions\MethodNotAllowedException;
use Furni\Exceptions\NoArtAtSizeException;
use Furni\Exceptions\NotAcceptableException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\PayloadTooLargeException;
use Furni\Exceptions\PrivateProfileException;
use Furni\Exceptions\Problem;
use Furni\Exceptions\QuotaExceededException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Exceptions\RetryableException;
use Furni\Exceptions\SceneTooLargeException;
use Furni\Exceptions\SecretKeyRequiredException;
use Furni\Exceptions\ServerException;
use Furni\Exceptions\SuspendedException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Exceptions\TooManyItemsException;
use Furni\Exceptions\TooManyWallItemsException;
use Furni\Exceptions\UnauthorizedException;
use Furni\Exceptions\UnknownLandscapeException;
use Furni\Exceptions\UnknownParameterException;
use Furni\Exceptions\UnprocessableException;
use Furni\Http\Headers;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExceptionMapperTest extends TestCase
{
    /**
     * Every slug in the OpenAPI problem registry (`x-furni-errors`, 51 slugs; openapi.yaml at 2612e62).
     *
     * @return iterable<string, array{int, string, class-string<FurniApiException>}>
     */
    public static function registry(): iterable
    {
        $specific = [
            [400, 'bad-request', BadRequestException::class],
            [400, 'invalid-parameter', InvalidParameterException::class],
            [400, 'unknown-parameter', UnknownParameterException::class],
            [400, 'invalid-cursor', InvalidCursorException::class],
            [401, 'unauthorized', UnauthorizedException::class],
            [403, 'suspended', SuspendedException::class],
            [409, 'ambiguous-identifier', AmbiguousIdentifierException::class],
            [404, 'no-such-hand-item', \Furni\Exceptions\NoSuchHandItemException::class],
            [404, 'no-hand-item-art', \Furni\Exceptions\NoHandItemArtException::class],
            [422, 'no-art-at-size', NoArtAtSizeException::class],
            [422, 'scene-too-large', SceneTooLargeException::class],
            [422, 'unknown-landscape', UnknownLandscapeException::class],
            [422, 'too-many-items', TooManyItemsException::class],
            [422, 'too-many-wall-items', TooManyWallItemsException::class],
            [422, 'invalid-custom-id', InvalidCustomIdException::class],
            [422, 'invalid-meta', InvalidMetaException::class],
            [422, 'meta-too-large', MetaTooLargeException::class],
            [423, 'capture-pending', CapturePendingException::class],
            [403, 'secret-key-required', SecretKeyRequiredException::class],
            [403, 'forbidden-origin', ForbiddenOriginException::class],
            [403, 'private-profile', PrivateProfileException::class],
            [404, 'not-found', NotFoundException::class],
            [405, 'method-not-allowed', MethodNotAllowedException::class],
            [406, 'not-acceptable', NotAcceptableException::class],
            [413, 'payload-too-large', PayloadTooLargeException::class],
            [422, 'invalid-spec', InvalidSpecException::class],
            [429, 'rate-limit-exceeded', RateLimitExceededException::class],
            [429, 'quota-exceeded', QuotaExceededException::class],
            [503, 'temporarily-unavailable', TemporarilyUnavailableException::class],
        ];
        foreach ($specific as [$status, $slug, $class]) {
            yield $slug => [$status, $slug, $class];
        }

        // Render / composed-room slugs: those without a dedicated class land by status class.
        $byStatus = [
            400 => ['invalid-classname', 'invalid-state', 'invalid-frame', 'frame-out-of-range', 'invalid-rev', 'invalid-figure', 'invalid-username', 'no-wear', 'multipart-icon', 'invalid-part', 'invalid-type', 'invalid-partid', 'missing-spec'],
            404 => ['unknown-furni', 'item-not-found', 'revision-not-found', 'user-not-found', 'no-such-part', 'unknown-render-id', 'unknown-room'],
            422 => ['unresolvable-figure', 'unresolvable-clothing', 'unresolvable-part', 'unresolvable-items', 'unknown-effect', 'no-wardrobe-parts', 'unknown-floor', 'unknown-wall'],
            500 => ['render-failed'],
        ];
        $classes = [400 => BadRequestException::class, 404 => NotFoundException::class, 422 => UnprocessableException::class, 500 => ServerException::class];
        foreach ($byStatus as $status => $slugs) {
            foreach ($slugs as $slug) {
                yield $slug => [$status, $slug, $classes[$status]];
            }
        }
    }

    /** @param class-string<FurniApiException> $expected */
    #[DataProvider('registry')]
    public function test_every_registry_slug_maps(int $status, string $slug, string $expected): void
    {
        $e = ExceptionMapper::fromResponse(MockResponse::problem($status, $slug, 'Something about it.'));

        self::assertSame($expected, $e::class);
        self::assertSame($slug, $e->slug());
        self::assertSame($status, $e->status());
    }

    public function test_the_registry_has_58_slugs(): void
    {
        self::assertCount(58, iterator_to_array(self::registry()));
    }

    public function test_problem_and_request_id_are_preserved(): void
    {
        $e = ExceptionMapper::fromResponse(MockResponse::problem(400, 'invalid-parameter', "Parameter 'q' must be at least 2 characters.", ['param' => 'q', 'future_member' => [1, 2]]));

        self::assertInstanceOf(InvalidParameterException::class, $e);
        self::assertSame('q', $e->param());
        self::assertSame(MockResponse::REQUEST_ID, $e->requestId());
        self::assertSame("Parameter 'q' must be at least 2 characters. [request ".MockResponse::REQUEST_ID.']', $e->getMessage());
        $problem = $e->problem();
        self::assertNotNull($problem);
        self::assertSame(['future_member' => [1, 2]], $problem->extensions);
        self::assertSame([1, 2], $problem->toArray()['future_member']);
        self::assertSame(400, $e->getCode());
    }

    public function test_rate_limits_expose_layer_and_retry_after(): void
    {
        $e = ExceptionMapper::fromResponse(MockResponse::problem(429, 'rate-limit-exceeded', 'Burst rate limit exceeded; tokens refill continuously.', ['layer' => 'burst', 'retry_after_s' => 4], ['Retry-After' => '3']));

        self::assertInstanceOf(RateLimitExceededException::class, $e);
        self::assertSame('burst', $e->layer());
        self::assertSame(3, $e->retryAfter(), 'the header wins over the body mirror');
    }

    public function test_retry_after_falls_back_to_the_problem_member(): void
    {
        $e = ExceptionMapper::fromResponse(MockResponse::problem(503, 'temporarily-unavailable', 'The dataset is being prepared; try again shortly.', ['retry_after_s' => 300]));

        self::assertInstanceOf(TemporarilyUnavailableException::class, $e);
        self::assertSame(300, $e->retryAfter());
        self::assertSame(ServerException::class, get_parent_class(TemporarilyUnavailableException::class), 'catching ServerException covers 503');
    }

    public function test_time_based_refusals_are_retryable_and_say_when(): void
    {
        $received = new \DateTimeImmutable('2026-09-17T10:00:00Z');
        $limited = ExceptionMapper::fromResponse(MockResponse::problem(429, 'rate-limit-exceeded', 'Daily budget spent.', ['layer' => 'daily'], ['Retry-After' => '3600'])->withReceivedAt($received));
        $resting = ExceptionMapper::fromResponse(MockResponse::problem(503, 'temporarily-unavailable', 'Back soon.')->withReceivedAt($received));
        $full = ExceptionMapper::fromResponse(MockResponse::problem(429, 'quota-exceeded', 'Your stored rooms are full.'));

        self::assertInstanceOf(RetryableException::class, $limited);
        self::assertSame('2026-09-17T11:00:00+00:00', $limited->retryAt()?->format(DATE_ATOM), 'from the receipt, not the client clock');
        self::assertInstanceOf(RetryableException::class, $resting);
        self::assertSame([null, null], [$resting->retryAfter(), $resting->retryAt()], 'no advice given');
        self::assertInstanceOf(QuotaExceededException::class, $full, 'a full resource quota: not retryable, it does not reset by time');
    }

    public function test_a_proxy_429_without_a_problem_body_is_still_a_rate_limit(): void
    {
        $e = ExceptionMapper::fromResponse(new Response(429, new Headers(['Content-Type' => 'text/html', 'Retry-After' => '1']), '<html>Too Many Requests</html>'));

        self::assertInstanceOf(RateLimitExceededException::class, $e);
        self::assertNull($e->problem());
        self::assertNull($e->layer());
        self::assertNull($e->slug());
        self::assertSame(1, $e->retryAfter());
        self::assertStringContainsString('without a problem document (content type text/html)', $e->getMessage());
    }

    public function test_unknown_slugs_and_statuses_land_sensibly(): void
    {
        self::assertInstanceOf(BadRequestException::class, ExceptionMapper::fromResponse(MockResponse::problem(400, 'some-future-slug')));
        self::assertInstanceOf(ForbiddenException::class, ExceptionMapper::fromResponse(MockResponse::problem(403, 'some-future-reason')));
        self::assertSame(FurniApiException::class, ExceptionMapper::fromResponse(MockResponse::problem(418, 'teapot'))::class);
        self::assertInstanceOf(ServerException::class, ExceptionMapper::fromResponse(new Response(502)));
    }

    public function test_a_malformed_problem_body_does_not_hide_the_error(): void
    {
        $e = ExceptionMapper::fromResponse(new Response(404, new Headers(['Content-Type' => 'application/problem+json', 'X-Request-Id' => 'ABC']), '{not json'));

        self::assertInstanceOf(NotFoundException::class, $e);
        self::assertNull($e->problem());
        self::assertSame('ABC', $e->requestId());
    }

    public function test_problem_members_are_typed_leniently(): void
    {
        $problem = Problem::fromArray(['type' => 'https://example.test/other', 'status' => '400', 'title' => 'x', 'layer' => 5]);

        self::assertNull($problem->slug, 'a foreign type URI has no Furni slug');
        self::assertNull($problem->status);
        self::assertNull($problem->layer);
        self::assertSame('400', $problem->toArray()['status']);
    }

    public function test_retry_after_accepts_an_http_date(): void
    {
        $date = gmdate(\Furni\RateLimit\RetryAfter::HTTP_DATE, time() + 120);
        $e = ExceptionMapper::fromResponse(MockResponse::problem(503, 'temporarily-unavailable', 'x', [], ['Retry-After' => $date]));

        self::assertInstanceOf(TemporarilyUnavailableException::class, $e);
        self::assertGreaterThanOrEqual(118, $e->retryAfter());
        self::assertLessThanOrEqual(120, $e->retryAfter());
    }

    public function test_no_art_at_size_lists_the_sizes_that_have_art(): void
    {
        $e = ExceptionMapper::fromResponse(MockResponse::problem(422, 'no-art-at-size', 'No art at 32.', [], ['X-Available-Sizes' => '64, 32']));

        self::assertInstanceOf(NoArtAtSizeException::class, $e);
        self::assertSame([32, 64], $e->availableSizes());
        $bare = ExceptionMapper::fromResponse(MockResponse::problem(422, 'no-art-at-size', 'None.'));
        self::assertInstanceOf(NoArtAtSizeException::class, $bare);
        self::assertSame([], $bare->availableSizes(), 'no header: none');
    }
}
