<?php

declare(strict_types=1);

namespace Furni\Render;

use Furni\Render\Options\RoomOptions;
use Furni\Render\Room\RoomSpec;

/**
 * `GET /v1/render/room?spec=`: an ad-hoc room, the spec riding in the URL as base64url JSON. Fine
 * for small scenes: {@see urlLength()} tells you when to use {@see PostedRoomRender} (POST) instead.
 */
final class RoomRender extends RenderUrl
{
    use RoomOptions;

    /** @internal */
    public function __construct(string $baseUrl, RoomSpec $spec)
    {
        parent::__construct($baseUrl, ['spec' => rtrim(strtr(base64_encode($spec->toJson()), '+/', '-_'), '=')]);
    }

    protected function path(): string
    {
        return 'room';
    }

    public function urlLength(): int
    {
        return strlen($this->url());
    }
}
