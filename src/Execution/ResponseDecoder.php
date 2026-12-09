<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Exceptions\ExceptionMapper;
use Furni\Exceptions\FurniApiException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Http\Response;
use Furni\Http\ResponseInfo;
use Furni\Hydration\HydrationException;
use Furni\Meta\Meta;
use Furni\Support\Redactor;

/**
 * Turns a raw HTTP response into an {@see Envelope} or the right exception:
 *
 * - 2xx `application/json` `{data, meta}` → Envelope (meta hydrated, data kept as received);
 * - 4xx/5xx → a typed {@see FurniApiException} (problem body preserved);
 * - anything else (HTML, a redirect, broken JSON, a body without `data`/`meta`, meta that violates
 *   the contract) → {@see UnexpectedResponseException} with the full response attached.
 *
 * @internal
 */
final class ResponseDecoder
{
    /**
     * @throws FurniApiException
     * @throws UnexpectedResponseException
     */
    public static function envelope(Response $response, ?Redactor $redactor = null): Envelope
    {
        $info = new ResponseInfo($response);
        $status = $response->status;

        if ($status >= 400) {
            throw ExceptionMapper::fromResponse($response, $redactor);
        }
        if ($status >= 300) {
            $location = $response->headers->get('Location');

            throw new UnexpectedResponseException(sprintf(
                'Furni.info answered with a redirect (HTTP %d%s). The SDK never follows redirects: Furni.info does not '
                .'redirect, so this usually means an access proxy or login page is in front of the API, or the base URL is wrong.',
                $status,
                $location === null ? '' : " to {$location}",
            ), $info);
        }
        if ($status < 200 || $status === 204) {
            throw new UnexpectedResponseException(sprintf('Furni.info answered HTTP %d without a representation.', $status), $info);
        }
        if ($info->mediaType() !== 'application/json') {
            throw new UnexpectedResponseException(sprintf(
                'Expected application/json from Furni.info but received %s (HTTP %d). If the API sits behind an access '
                .'proxy, check the base URL and any headers it requires.',
                $info->mediaType() ?? 'no content type',
                $status,
            ), $info);
        }

        $body = $info->json();
        if (! is_array($body) || ! array_key_exists('data', $body) || ! isset($body['meta']) || ! is_array($body['meta'])) {
            throw new UnexpectedResponseException(
                $body === null
                    ? 'Furni.info returned a body that is not valid JSON.'
                    : 'Furni.info returned JSON without the {data, meta} envelope.',
                $info,
            );
        }

        try {
            $meta = Meta::fromArray($body['meta']);
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), $info, $e);
        }

        return new Envelope($body['data'], $meta, $info);
    }
}
