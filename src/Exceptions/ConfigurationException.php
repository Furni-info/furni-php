<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use InvalidArgumentException;

/** The client was configured with an invalid option. Raised locally, before any I/O. */
final class ConfigurationException extends InvalidArgumentException implements FurniException {}
