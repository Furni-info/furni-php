<?php

declare(strict_types=1);

namespace Furni\Render;

use InvalidArgumentException;

/**
 * `GET /v1/render/room/{id}`: a stored room (an operator capture or a composed room) by its
 * 26-character id. Public and keyless: the id is the capability. Formats: `png`, `webp`, `apng`.
 */
final class StoredRoomRender extends RenderUrl
{
    /** @internal */
    public function __construct(string $baseUrl, private readonly string $id)
    {
        if ($id === '') {
            throw new InvalidArgumentException('A stored room id is not empty.');
        }
        parent::__construct($baseUrl);
    }

    protected function path(): string
    {
        return 'room/'.rawurlencode($this->id);
    }
}
