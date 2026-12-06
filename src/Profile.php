<?php

declare(strict_types=1);

namespace Furni;

use Furni\Exceptions\ConfigurationException;

/**
 * How long the SDK is willing to wait: retries, `Retry-After`, budget pacing, timeouts and the wall
 * budget of one terminal operation. Profiles never change *what* the SDK requests; fan-out limits
 * and semantics are identical in every profile.
 *
 * - {@see Profile::interactive()} is the **default in every environment**: someone is waiting.
 * - {@see Profile::background()} is explicit: workers, cron, sync jobs.
 * - {@see Profile::auto()} is an explicit convenience that picks by PHP SAPI. It is never the default.
 *
 * The numbers are provisional pre-1.0 tuning, not API. Adjust any of them with {@see with()}.
 */
final readonly class Profile
{
    /**
     * @param float|null $pacingMaxWait null: pace as long as the budget requires
     * @param float|null $wallBudget    seconds one terminal operation may take in total; null: unbounded
     * @param int        $maxInFlight   requests the SDK keeps in flight at once for concurrent work (pool size)
     */
    public function __construct(
        public string $name,
        public float $connectTimeout,
        public float $timeout,
        public int $transportRetries,
        public float $transportBackoff,
        public float $transportBackoffCap,
        public int $rateLimitRetries,
        public float $rateLimitMaxWait,
        public int $unavailableRetries,
        public float $unavailableMaxWait,
        public ?float $pacingMaxWait,
        public ?float $wallBudget,
        public int $maxInFlight = 6,
    ) {
        if ($maxInFlight < 1) {
            throw new ConfigurationException('Profile maxInFlight must be at least 1.');
        }
        if ($wallBudget !== null && $wallBudget <= 0) {
            throw new ConfigurationException('Profile wallBudget must be positive; use null for unbounded.');
        }
        foreach (['connectTimeout' => $connectTimeout, 'timeout' => $timeout] as $field => $value) {
            if ($value <= 0) {
                throw new ConfigurationException("Profile {$field} must be positive.");
            }
        }
        foreach ([
            'transportRetries' => $transportRetries, 'rateLimitRetries' => $rateLimitRetries, 'unavailableRetries' => $unavailableRetries,
            'transportBackoff' => $transportBackoff, 'transportBackoffCap' => $transportBackoffCap,
            'rateLimitMaxWait' => $rateLimitMaxWait, 'unavailableMaxWait' => $unavailableMaxWait,
            'pacingMaxWait' => $pacingMaxWait ?? 0, 'wallBudget' => $wallBudget ?? 0,
        ] as $field => $value) {
            if ($value < 0) {
                throw new ConfigurationException("Profile {$field} must not be negative.");
            }
        }
    }

    /** Someone is waiting (a page view, a command a human watches). The default everywhere. */
    public static function interactive(): self
    {
        return new self(
            name: 'interactive',
            connectTimeout: 3.0,
            timeout: 10.0,
            transportRetries: 1,
            transportBackoff: 0.2,
            transportBackoffCap: 1.0,
            rateLimitRetries: 1,
            rateLimitMaxWait: 1.0,
            unavailableRetries: 0,
            unavailableMaxWait: 0.0,
            pacingMaxWait: 2.0,
            wallBudget: 10.0,
        );
    }

    /** Nobody is waiting (queue workers, cron, sync jobs). Always chosen explicitly. */
    public static function background(): self
    {
        return new self(
            name: 'background',
            connectTimeout: 5.0,
            timeout: 30.0,
            transportRetries: 3,
            transportBackoff: 0.5,
            transportBackoffCap: 30.0,
            rateLimitRetries: 5,
            rateLimitMaxWait: 60.0,
            unavailableRetries: 2,
            unavailableMaxWait: 300.0,
            pacingMaxWait: null,
            wallBudget: null,
        );
    }

    /**
     * An explicit convenience: background under `cli`/`phpdbg`, interactive otherwise. Never used
     * unless asked for: a CLI process may just as well be a script a human is watching.
     */
    public static function auto(?string $sapi = null): self
    {
        return in_array($sapi ?? PHP_SAPI, ['cli', 'phpdbg'], true) ? self::background() : self::interactive();
    }

    /** A copy with some values changed; everything else is kept. */
    public function with(
        ?string $name = null,
        ?float $connectTimeout = null,
        ?float $timeout = null,
        ?int $transportRetries = null,
        ?float $transportBackoff = null,
        ?float $transportBackoffCap = null,
        ?int $rateLimitRetries = null,
        ?float $rateLimitMaxWait = null,
        ?int $unavailableRetries = null,
        ?float $unavailableMaxWait = null,
        float|false|null $pacingMaxWait = false,
        float|false|null $wallBudget = false,
        ?int $maxInFlight = null,
    ): self {
        return new self(
            name: $name ?? $this->name,
            connectTimeout: $connectTimeout ?? $this->connectTimeout,
            timeout: $timeout ?? $this->timeout,
            transportRetries: $transportRetries ?? $this->transportRetries,
            transportBackoff: $transportBackoff ?? $this->transportBackoff,
            transportBackoffCap: $transportBackoffCap ?? $this->transportBackoffCap,
            rateLimitRetries: $rateLimitRetries ?? $this->rateLimitRetries,
            rateLimitMaxWait: $rateLimitMaxWait ?? $this->rateLimitMaxWait,
            unavailableRetries: $unavailableRetries ?? $this->unavailableRetries,
            unavailableMaxWait: $unavailableMaxWait ?? $this->unavailableMaxWait,
            // false = keep; null = unbounded; a number = that bound
            pacingMaxWait: $pacingMaxWait === false ? $this->pacingMaxWait : $pacingMaxWait,
            wallBudget: $wallBudget === false ? $this->wallBudget : $wallBudget,
            maxInFlight: $maxInFlight ?? $this->maxInFlight,
        );
    }
}
