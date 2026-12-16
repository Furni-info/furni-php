<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 too-many-items: a RoomSpec holds at most 2,000 floor items (a composed room or an ad-hoc room render). */
final class TooManyItemsException extends UnprocessableException {}
