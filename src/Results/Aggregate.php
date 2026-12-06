<?php

declare(strict_types=1);

namespace Furni\Results;

/**
 * A result made of a *root* wire model (how the entity was found) plus, the relations
 * requested with `with()`. Subclasses expose the card fields every representation of the entity
 * carries, the root under a descriptive name (`detail`, `summary`…), and their relations.
 *
 * Naming: `{Noun}` for exact lookups, `{Noun}Entry` for enumerations,
 * `{Noun}Match` for searches.
 */
abstract readonly class Aggregate extends Result {}
