<?php

declare(strict_types=1);

namespace Furni\Results;

use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\RelationNotApplicableException;
use Furni\Exceptions\RelationNotLoadedException;
use Furni\Http\ResponseInfo;
use Furni\Meta\Availability;
use Furni\Meta\GroupAvailability;
use Furni\Meta\Meta;
use Furni\RelationState;
use UnitEnum;

/**
 * One relation of one result, with its state always inspectable. Pure data:
 * reading it never makes a request, and it serializes with its state.
 *
 * ```php
 * $relation = $hotel->relation(HotelData::Presence);
 * $relation->state;          // RelationState::Loaded | NotRequested | NotApplicable | Unavailable
 * $relation->value();        // the value, or throws the state's exception
 * $relation->valueOrNull();  // explicit, opt-in null: you chose to collapse the states
 * ```
 *
 * @template-covariant T of object
 */
final readonly class Relation
{
    /**
     * @param T|null $value
     */
    private function __construct(
        public UnitEnum $key,
        public RelationState $state,
        private ?object $value,
        /** Which entity this relation belongs to, for messages ("hotel nl"). */
        private string $entity,
        /** The representation that delivered or refused it: its meta and response. */
        private ?Meta $meta = null,
        private ?ResponseInfo $response = null,
        private ?Availability $availability = null,
        private ?GroupAvailability $groupAvailability = null,
        private ?string $reason = null,
        private ?RelationFailure $failure = null,
    ) {}

    /** @return self<object> */
    public static function notRequested(UnitEnum $key, string $entity): self
    {
        return new self($key, RelationState::NotRequested, null, $entity);
    }

    /** @return self<object> */
    public static function notApplicable(UnitEnum $key, string $entity, string $reason): self
    {
        return new self($key, RelationState::NotApplicable, null, $entity, reason: $reason);
    }

    /**
     * @template V of object
     *
     * @param V $value
     *
     * @return self<V>
     */
    public static function loaded(UnitEnum $key, string $entity, object $value, ?Meta $meta, ?ResponseInfo $response): self
    {
        return new self($key, RelationState::Loaded, $value, $entity, $meta, $response);
    }

    /** @return self<object> */
    public static function unavailable(
        UnitEnum $key,
        string $entity,
        string $reason,
        ?Meta $meta = null,
        ?ResponseInfo $response = null,
        ?Availability $availability = null,
        ?GroupAvailability $groupAvailability = null,
        ?RelationFailure $failure = null,
    ): self {
        return new self($key, RelationState::Unavailable, null, $entity, $meta, $response, $availability, $groupAvailability, $reason, $failure);
    }

    /**
     * The value, or the state's exception: `RelationNotLoadedException` (not requested),
     * `RelationNotApplicableException`, or `DataUnavailableException` (with what the server said).
     *
     * @return T
     */
    public function value(): object
    {
        return match ($this->state) {
            RelationState::Loaded => $this->value ?? throw new \LogicException('A loaded relation has a value.'),
            RelationState::NotRequested => throw RelationNotLoadedException::for($this->key, $this->entity),
            RelationState::NotApplicable => throw new RelationNotApplicableException(sprintf('%s does not apply to %s: %s', self::label($this->key), $this->entity, (string) $this->reason)),
            RelationState::Unavailable => throw new DataUnavailableException(
                sprintf('%s is unavailable for %s: %s', self::label($this->key), $this->entity, (string) $this->reason),
                $this->availability,
                $this->response,
                $this->groupAvailability,
                $this->failure,
            ),
        };
    }

    /** @return T|null the value when loaded; null in every other state (you chose to collapse them) */
    public function valueOrNull(): ?object
    {
        return $this->state === RelationState::Loaded ? $this->value : null;
    }

    public function isLoaded(): bool
    {
        return $this->state === RelationState::Loaded;
    }

    /** The availability the server stated for it (a response's, or an embedded group's), if any. */
    public function availability(): Availability|GroupAvailability|null
    {
        return $this->groupAvailability ?? $this->availability;
    }

    /** Why it is not loaded (for NotApplicable and Unavailable), in words. */
    public function reason(): ?string
    {
        return $this->reason;
    }

    /** In allowPartial() mode: the request failure that made it unavailable. */
    public function failure(): ?RelationFailure
    {
        return $this->failure;
    }

    /** The meta of the representation that delivered (or refused) it: its own freshness and availability. */
    public function meta(): ?Meta
    {
        return $this->meta;
    }

    public function response(): ?ResponseInfo
    {
        return $this->response;
    }

    /** "HotelData::Presence" */
    public static function label(UnitEnum $key): string
    {
        return (new \ReflectionClass($key))->getShortName().'::'.$key->name;
    }
}
