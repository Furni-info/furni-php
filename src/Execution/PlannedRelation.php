<?php

declare(strict_types=1);

namespace Furni\Execution;

/**
 * One relation step as the plan shows it, before any I/O: which relation, how it will be
 * obtained, and how many requests it may make initially.
 */
final readonly class PlannedRelation
{
    public function __construct(
        /** e.g. "HotelData::Presence" */
        public string $relation,
        /** "server embed", "per-entity request", "complete paged relation", "satisfied by the root" */
        public string $strategy,
        /** The operation it requests, or the root's for embeds and root-satisfied relations. */
        public string $operation,
        /** Requests per root entity before continuation pages (0 for embeds and root-satisfied). */
        public int $requestsPerEntity,
        /** Upper bound of initial requests (null: unbounded root). */
        public ?int $initialRequests,
        public ?string $note = null,
    ) {}
}
