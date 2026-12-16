<?php

declare(strict_types=1);

namespace Furni;

/**
 * The documented sorts of the furni catalogue (`/furni`), both directions.
 * `Name` orders by the **displayed** name, so the same query sorts differently per hotel.
 */
enum FurniSort: string
{
    case Classname = 'classname';
    case ClassnameDesc = '-classname';
    case Name = 'name';
    case NameDesc = '-name';
    case Release = 'release';
    case ReleaseDesc = '-release';
    case Revision = 'revision';
    case RevisionDesc = '-revision';
    /** When the catalogue entry was first observed; items with no first observation sort last. @since 1.0.0-beta.4 */
    case FirstSeen = 'first_seen';
    /** @since 1.0.0-beta.4 */
    case FirstSeenDesc = '-first_seen';
}
