<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Furni\Client;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Hotel;
use Illuminate\Http\JsonResponse;

/**
 * GET /furni/{hotel}/{classname}: one furni, localized to the hotel. The client is injected: the
 * provider decides how it is configured, and tests can swap the transport.
 */
class FurniController extends Controller
{
    public function show(Client $furni, string $hotel, string $classname): JsonResponse
    {
        try {
            $item = $furni->hotel(Hotel::fromInput($hotel))->furni()->find($classname);
        } catch (RateLimitExceededException $e) {
            // Your key's budget is spent for now: say so, and when to come back.
            return response()->json(['error' => 'busy'], 503, array_filter(['Retry-After' => $e->retryAfter()]));
        } catch (TemporarilyUnavailableException $e) {
            report($e); // the message carries Furni.info's request id, for support
            return response()->json(['error' => 'furni.info is unavailable'], 503);
        } catch (FurniException $e) {
            report($e);
            return response()->json(['error' => 'furni.info could not answer'], 502);
        }

        if ($item === null) {
            abort(404);
        }

        return response()->json([
            'classname' => $item->classname,
            'name' => $item->name,
            'observed_at' => $item->meta()->freshness->asOf->format(DATE_ATOM),
            'served_from' => $item->response()->cache()->status->value,
        ]);
    }
}
