<?php

declare(strict_types=1);

namespace Furni\Render;

use Furni\Hotel;
use Furni\Render\Options\PoseOptions;
use InvalidArgumentException;

/**
 * `GET /v1/render/user/{username}?hotel=`: a live Habbo's current avatar, with every avatar option.
 * The subject is resolved at request time, so the same URL can yield new pixels when the player
 * changes outfit (cache `max-age` is one hour). The hotel is required: names are not unique across hotels.
 */
final class UserRender extends RenderUrl
{
    use PoseOptions;

    /** @internal */
    public function __construct(string $baseUrl, private readonly string $username, Hotel $hotel)
    {
        if ($username === '') {
            throw new InvalidArgumentException('A username is not empty.');
        }
        if ($hotel === Hotel::Unrecognized) {
            throw new InvalidArgumentException('A user render needs a real hotel.');
        }
        parent::__construct($baseUrl, ['hotel' => $hotel->value]);
    }

    protected function path(): string
    {
        return 'user/'.rawurlencode($this->username);
    }

    public function headOnly(bool $overflow = false): static
    {
        return $this->with('headonly', true)->with('overflow', $overflow ? 'show' : null);
    }

    public function wear(WearPiece ...$pieces): static
    {
        $random = array_filter($pieces, static fn(WearPiece $p): bool => $p->isRandom()) !== [];

        return $this->with('wear', $pieces === [] ? null : implode(',', array_map('strval', $pieces)))->markNoStore($random);
    }

    public function icon(string $part): static
    {
        if ($part === '' || preg_match('/^[A-Za-z]+$/', $part) !== 1) {
            throw new InvalidArgumentException('An icon part is a section name or key (the server answers invalid-part).');
        }

        return $this->with('size', 'icon')->with('part', $part);
    }
}
