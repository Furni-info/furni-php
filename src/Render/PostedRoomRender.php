<?php

declare(strict_types=1);

namespace Furni\Render;

use Furni\Render\Options\RoomOptions;
use Furni\Render\Room\RoomSpec;

/**
 * `POST /v1/render/room`: an ad-hoc room with the spec in the body (real rooms exceed URL limits).
 * Nothing is stored. It has a URL for its options but no image URL to embed: send it with
 * {@see Render::fetch()}.
 */
final class PostedRoomRender extends RenderUrl
{
    use RoomOptions;

    private string $json;

    /** @internal */
    public function __construct(string $baseUrl, RoomSpec $spec)
    {
        parent::__construct($baseUrl);
        $this->json = $spec->toJson();
    }

    protected function path(): string
    {
        return 'room';
    }

    public function body(): string
    {
        return $this->json;
    }
}
