<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * Why a response has the availability it has: every slug the contract
 * declares for an operation, in one vocabulary. Each operation uses a closed subset of it.
 *
 * Read it as `$availability->reasonCode`; `$availability->reason` keeps the string exactly as
 * received. A slug this SDK version does not know is `Unrecognized`.
 */
enum AvailabilityReason: string
{
    use WireEnum;

    // Catalogue.
    case AssetsNotExtracted = 'assets-not-extracted';
    case BaselineOnly = 'baseline-only';
    case NoCraftingRelations = 'no-crafting-relations';
    case NoLootRelations = 'no-loot-relations';
    case NoMatch = 'no-match';
    case NotInAnyBundle = 'not-in-any-bundle';
    case PresenceNotStarted = 'presence-not-started';
    case RecipesNotRead = 'recipes-not-read';

    // Hotel summary embeds (`/hotels?include=`).
    case SummaryNotStarted = 'summary-not-started';
    case ActiveCountsNotStarted = 'active-counts-not-started';
    case ConfirmationOverdue = 'confirmation-overdue';

    // Live market.
    case NoPricedItemsMatch = 'no-priced-items-match';
    case ItemNeverPriced = 'item-never-priced';
    /** An item whose classname begins `nft_`: Habbo's Marketplace does not trade it, so no price exists. @since 1.0.0-beta.3 */
    case NotMarketplaceTraded = 'not-marketplace-traded';
    case PriceHeadStale = 'price-head-stale';
    case NoOpenOffers = 'no-open-offers';
    case NoOpenOffersMatch = 'no-open-offers-match';
    case SweepOverdue = 'sweep-overdue';
    case HotelOfferBookNotCollected = 'hotel-offer-book-not-collected';
    case UnresolvedListingsOmitted = 'unresolved-listings-omitted';
    case GroupedEntriesNotCollected = 'grouped-entries-not-collected';
    case NotLimitedEdition = 'not-limited-edition';
    case NoSerialsSeen = 'no-serials-seen';

    // Users, groups, rooms, achievements.
    case UserNotVisited = 'user-not-visited';
    case ProgressionNotCollected = 'progression-not-collected';
    case PrivateProfile = 'private-profile';
    case HiddenOrEmpty = 'hidden-or-empty';
    case OwnListNotCollected = 'own-list-not-collected';
    case FriendsNotCollected = 'friends-not-collected';
    case ListNotRepulled = 'list-not-repulled';
    case PresenceStale = 'presence-stale';
    case NeverObservedWearing = 'never-observed-wearing';
    case BadgesNotCollected = 'badges-not-collected';
    case NoBadges = 'no-badges';
    case AchievementsNotCollected = 'achievements-not-collected';
    case NoProgress = 'no-progress';
    case GroupsNotCollected = 'groups-not-collected';
    case NoGroups = 'no-groups';
    case RoomsNotCollected = 'rooms-not-collected';
    case NoRooms = 'no-rooms';
    case NoCompleteWalk = 'no-complete-walk';
    case NoMembers = 'no-members';
    case NoSnapshotsInRange = 'no-snapshots-in-range';
    case CatalogueNotRefreshed = 'catalogue-not-refreshed';
    case NoProgressCollected = 'no-progress-collected';
    /** A daily-derived window reaches before the history's `coverage.oldest_available` (read it from `coverage`; it can move earlier after a backfill;). */
    case AcquisitionIncomplete = 'acquisition-incomplete';

    // Streams.
    case NoChangesObserved = 'no-changes-observed';
    case NoBaselinePull = 'no-baseline-pull';
    case PresenceNotTracked = 'presence-not-tracked';
    /** The API has not confirmed the profile public within the last 24 h: online status unknown (02). */
    case PublicStatusUnconfirmed = 'public-status-unconfirmed';
    case NoSessionsInRange = 'no-sessions-in-range';
    case NoEventsInWindow = 'no-events-in-window';
    case ActivityFeedLagging = 'activity-feed-lagging';

    // Presence.
    case PresenceHistoryNotRetained = 'presence-history-not-retained';
    case RangeBeforeSeries = 'range-before-series';

    // Badges.
    case BadgeNotOnHotel = 'badge-not-on-hotel';
    case BadgeArtNotMirrored = 'badge-art-not-mirrored';
    case NoObservedOwners = 'no-observed-owners';
    case NeverObservedWorn = 'never-observed-worn';
    case NotColorable = 'not-colorable';
    case BoardEmpty = 'board-empty';
    case InsightNotRefreshed = 'insight-not-refreshed';

    // Hotel-wide search and similar items.
    case SectionUnavailable = 'section-unavailable';
    case SectionTimeout = 'section-timeout';
    case SectionFailed = 'section-failed';
    case NoSimilarItems = 'no-similar-items';

    // Market log and movers (unresolved-listings-omitted belongs to the market).
    case EventFeedLagging = 'event-feed-lagging';
    case EventFeedNotCollected = 'event-feed-not-collected';
    case NoMoversMatch = 'no-movers-match';
    case WindowNotCollected = 'window-not-collected';

    // Market history (hourly and daily; `DailyNotCollected` = no daily point served for the hotel yet).
    case BucketsNotClosed = 'buckets-not-closed';
    case DailyNotCollected = 'daily-not-collected';
    case HourlyNotCollected = 'hourly-not-collected';
    case HourlyNotObserved = 'hourly-not-observed';
    case NoActivityInWindow = 'no-activity-in-window';

    // Shop.
    case HotelShopNotCollected = 'hotel-shop-not-collected';
    case ShopObservationOverdue = 'shop-observation-overdue';
    case CatalogIndexNotArchived = 'catalog-index-not-archived';
    case PageHasNoOffers = 'page-has-no-offers';
    case NoOffersMatch = 'no-offers-match';
    case NoLimitedOffers = 'no-limited-offers';
    case NeverInShopSinceTracking = 'never-in-shop-since-tracking';

    // Historical insights.
    case NoDealsMatch = 'no-deals-match';
    case NoTrendingItems = 'no-trending-items';
    case NoVolumeInWindow = 'no-volume-in-window';
    case StatsNotRefreshed = 'stats-not-refreshed';
    case HistoryAcquisitionUnverified = 'history-acquisition-unverified';

    case Unrecognized = '';
}
