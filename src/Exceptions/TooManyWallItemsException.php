<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 too-many-wall-items: a RoomSpec holds at most 500 wall items (a composed room or an ad-hoc room render). */
final class TooManyWallItemsException extends UnprocessableException {}
