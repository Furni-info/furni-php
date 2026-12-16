<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use Furni\Http\Response;
use Furni\Http\ResponseInfo;
use Furni\Support\Redactor;

/**
 * Maps an error response to the most specific exception: by problem slug first, then by HTTP status
 * class, so unknown future slugs still land somewhere sensible. The problem body and the response
 * are always preserved on the exception.
 *
 * @internal
 */
final class ExceptionMapper
{
    /** @var array<string, class-string<FurniApiException>> */
    private const BY_SLUG = [
        'bad-request' => BadRequestException::class,
        'invalid-parameter' => InvalidParameterException::class,
        'unknown-parameter' => UnknownParameterException::class,
        'invalid-cursor' => InvalidCursorException::class,
        'unauthorized' => UnauthorizedException::class,
        'suspended' => SuspendedException::class,
        'secret-key-required' => SecretKeyRequiredException::class,
        'forbidden-origin' => ForbiddenOriginException::class,
        'private-profile' => PrivateProfileException::class,
        'not-found' => NotFoundException::class,
        'no-such-hand-item' => NoSuchHandItemException::class,
        'no-hand-item-art' => NoHandItemArtException::class,
        'method-not-allowed' => MethodNotAllowedException::class,
        'not-acceptable' => NotAcceptableException::class,
        'payload-too-large' => PayloadTooLargeException::class,
        'invalid-spec' => InvalidSpecException::class,
        'no-art-at-size' => NoArtAtSizeException::class,
        'ambiguous-identifier' => AmbiguousIdentifierException::class,
        'scene-too-large' => SceneTooLargeException::class,
        'unknown-landscape' => UnknownLandscapeException::class,
        'too-many-items' => TooManyItemsException::class,
        'too-many-wall-items' => TooManyWallItemsException::class,
        'invalid-custom-id' => InvalidCustomIdException::class,
        'invalid-meta' => InvalidMetaException::class,
        'meta-too-large' => MetaTooLargeException::class,
        'capture-pending' => CapturePendingException::class,
        'rate-limit-exceeded' => RateLimitExceededException::class,
        'quota-exceeded' => QuotaExceededException::class,
        'temporarily-unavailable' => TemporarilyUnavailableException::class,
    ];

    /** @var array<int, class-string<FurniApiException>> */
    private const BY_STATUS = [
        400 => BadRequestException::class,
        401 => UnauthorizedException::class,
        403 => ForbiddenException::class,
        404 => NotFoundException::class,
        405 => MethodNotAllowedException::class,
        406 => NotAcceptableException::class,
        413 => PayloadTooLargeException::class,
        422 => UnprocessableException::class,
        429 => RateLimitExceededException::class,
        503 => TemporarilyUnavailableException::class,
    ];

    /**
     * @param Redactor|null $redactor what to scrub from the message and the problem: the client's own
     *                                secrets, when known. Without one, anything shaped like a credential. `response()` stays raw.
     */
    public static function fromResponse(Response $response, ?Redactor $redactor = null): FurniApiException
    {
        $redactor ??= Redactor::shapeOnly();
        $info = new ResponseInfo($response, $redactor);
        $problem = self::problem($info, $redactor);
        $class = self::classFor($response->status, $problem?->slug);

        return new $class($redactor->scrub(self::message($info, $problem)), $info, $problem);
    }

    /** @return class-string<FurniApiException> */
    public static function classFor(int $status, ?string $slug): string
    {
        if ($slug !== null && isset(self::BY_SLUG[$slug])) {
            return self::BY_SLUG[$slug];
        }

        return self::BY_STATUS[$status] ?? ($status >= 500 ? ServerException::class : FurniApiException::class);
    }

    private static function problem(ResponseInfo $info, Redactor $redactor): ?Problem
    {
        if ($info->mediaType() !== 'application/problem+json') {
            return null;
        }
        $body = $info->json();

        // A server's error text can repeat what it was sent: the problem the exception carries is scrubbed.
        return is_array($body) && ! array_is_list($body) && is_array($scrubbed = $redactor->scrubDeep($body)) ? Problem::fromArray($scrubbed) : null;
    }

    private static function message(ResponseInfo $info, ?Problem $problem): string
    {
        $message = $problem->detail ?? $problem->title ?? null;
        if ($message === null || $message === '') {
            $message = sprintf(
                'Furni.info (or a proxy in front of it) answered HTTP %d without a problem document%s.',
                $info->status(),
                $info->mediaType() === null ? '' : " (content type {$info->mediaType()})",
            );
        }
        if ($problem?->slug === 'invalid-cursor') {
            // Restart guidance, stated once and here: the SDK never restarts a walk by itself.
            $message .= ' A cursor only continues the exact query that produced it; start again from the first page without a cursor.';
        }
        $requestId = $info->requestId() ?? $problem?->requestId;

        return $requestId === null ? $message : "{$message} [request {$requestId}]";
    }
}
