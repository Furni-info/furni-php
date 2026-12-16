<?php

declare(strict_types=1);

/*
 * The words for badges, clothing statistics and leaderboards (S7). The rules:
 * - counts are what they count, each with its own date: Habbo's official count, the count among
 *   Habbos Furni.info has fully collected, and "ever seen owning it" are never merged;
 * - a sample says it is a sample, and of how many;
 * - a share is of the Habbos Furni.info tracks, never of every player;
 * - a leaderboard ranks among those Furni.info has collected or discovered, never "the hotel".
 * Every number in these sentences comes from the answer, schema 07 or the method documents, cited.
 */

use Furni\Board;
use Furni\Data\Badges\BadgeHotelFacet;
use Furni\Data\Badges\BadgeOwner;
use Furni\Data\Badges\BadgeSummary;
use Furni\Data\Clothing\ColorStat;
use Furni\Data\Clothing\PopularEntry;
use Furni\Data\Clothing\Popularity;
use Furni\Data\Clothing\Wearer;
use Furni\Data\Insights\LeaderboardEntry;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\PopularityLabel;
use Furni\Enums\RarityTier;
use Furni\Enums\RefKind;
use Furni\Meta\Availability;
use Furni\Meta\Meta;

/** A rarity tier in words, or null for one this site doesn't know. */
function rarity_label(?RarityTier $tier): ?string
{
    return match ($tier) {
        RarityTier::Unique => 'unique',
        RarityTier::Legendary => 'legendary',
        RarityTier::Mythical => 'mythical',
        RarityTier::Epic => 'epic',
        RarityTier::Rare => 'rare',
        RarityTier::Uncommon => 'uncommon',
        RarityTier::Common => 'common',
        default => null,
    };
}

/**
 * A badge's three counts on one hotel, each said as what it counts and as of when. Habbo's count is
 * Habbo's number; schema 07: "rechecked every 7–30 days: weekly while the badge is still being
 * earned, monthly otherwise". The observed counts are only of fully collected Habbos.
 *
 * @return list<array{label: string, value: string, note: string}>
 */
function badge_counts(BadgeHotelFacet $facet): array
{
    $observed = $facet->observed;

    return [
        [
            'label' => 'Habbo’s count',
            'value' => $facet->officialOwnerCount === null ? 'Not fetched yet' : number_format($facet->officialOwnerCount).' holders',
            'note' => $facet->officialOwnerCount === null
                ? 'Furni.info hasn’t asked Habbo for this badge’s count yet. That isn’t zero.'
                : 'Habbo’s own number, checked '.day($facet->freshness->asOf).'. Habbo’s counts are rechecked every 7 to 30 days.',
        ],
        [
            'label' => 'Among fully collected Habbos',
            'value' => number_format($observed->ownerCount),
            'note' => 'Habbos whose whole badge set Furni.info has collected and who hold it'.($observed->earners30d > 0 ? '; '.plural($observed->earners30d, 'was', 'were').' first seen with it in the last 30 days' : '').'. Only a part of the hotel.',
        ],
        [
            'label' => 'First seen',
            'value' => $observed->firstSeenAt === null ? 'Not seen yet' : day($observed->firstSeenAt),
            'note' => 'The first fully collected Habbo Furni.info saw holding it: not when the badge was released.',
        ],
    ];
}

/** One badge in a list: name, code, rarity, Habbo's count and the collected count, each labelled. */
function badge_summary_row(BadgeSummary $badge): string
{
    $facet = $badge->facet;
    $rarity = $facet === null ? null : rarity_label($facet->rarityTier);
    $counts = $facet === null ? '' : '<br><span class="muted">'
        .($facet->officialOwnerCount === null ? 'Habbo’s count not fetched yet' : e(number_format($facet->officialOwnerCount)).' by Habbo’s count')
        .' · '.e(number_format($facet->observed->ownerCount)).' among fully collected Habbos</span>';

    return '<li><span>'.badge_art_html($badge->code, $badge->name, $badge->image).' <a href="'.e(url('/badge.php', ['code' => $badge->code])).'"><b>'.e($badge->name ?? $badge->code).'</b></a> <code>'.e($badge->code).'</code>'
        .($rarity !== null ? ' <span class="pill pill--'.e($facet->rarityTier->value ?? '').'">'.e($rarity).'</span>' : '')
        .($badge->achievement !== null ? ' <span class="pill">achievement</span>' : '')
        .$counts.'</span></li>';
}

/** One Habbo in a badge's owner sample, with Furni.info's first sighting of the badge on them. */
function badge_owner_row(BadgeOwner $owner): string
{
    // 07 /badges/{code}/owners Caveats: no `earliest` means it was already there at the first collection.
    $when = $owner->timing->earliest === null
        ? 'already held when first collected, '.day($owner->firstSeenAt)
        : 'first seen with it '.day($owner->firstSeenAt);

    return '<li>'.user_line($owner->user).'<span class="muted">'.$when.'</span></li>';
}

/**
 * How big a sample is, from the answer: "20 of 1,834 public holders Furni.info has seen".
 *
 * @param string $what what the larger set is, e.g. "public holders Furni.info has seen"
 */
function sample_line(Meta $meta, int $shown, string $what): string
{
    $of = $meta->population?->of;

    return $of === null
        ? 'A sample of '.number_format($shown).' '.$what.'.'
        : number_format($shown).' of '.number_format($of).' '.$what.'.';
}

/**
 * A badge, clothing or leaderboard answer's notes.
 *
 * @return list<array{kind: string, text: string}>
 */
function stats_notes(Availability $availability, string $hotelName): array
{
    $reason = $availability->reasonCode;
    $note = match ($availability->state) {
        AvailabilityState::KnownEmpty => ['kind' => 'empty', 'text' => match ($reason) {
            AvailabilityReason::NoMatch => 'No badge matches.',
            AvailabilityReason::NeverObservedWorn => 'Furni.info hasn’t seen a Habbo on '.$hotelName.' wearing it yet. That isn’t “nobody owns it”.',
            AvailabilityReason::NotColorable => 'It comes in one colour, so there are no colourways to count.',
            AvailabilityReason::NoMoversMatch => 'No item moved in a way that matches these filters.',
            AvailabilityReason::BoardEmpty => 'Nothing is ranked on this board yet: nothing Furni.info has collected qualifies.',
            AvailabilityReason::NoObservedOwners => 'No fully collected Habbo has been seen holding it yet. That isn’t “nobody has it”.',
            default => 'Furni.info looked, and there is nothing here.',
        }],
        AvailabilityState::NotCollected => ['kind' => 'not-collected', 'text' => match ($reason) {
            AvailabilityReason::WindowNotCollected => 'This window isn’t collected yet on '.$hotelName.'. That isn’t “nothing moved”.',
            default => 'Not collected yet on '.$hotelName.'. That doesn’t mean there is nothing.',
        }],
        AvailabilityState::NotCovered => ['kind' => 'not-covered', 'text' => match ($reason) {
            AvailabilityReason::BadgeNotOnHotel => 'This badge isn’t on '.$hotelName.', as far as Furni.info knows.',
            default => 'Furni.info doesn’t cover this here.',
        }],
        AvailabilityState::Available => null,
        default => ['kind' => 'unavailable', 'text' => 'Unavailable right now: Furni.info couldn’t serve this part.'],
    };

    return $note === null ? [] : [$note];
}

/**
 * The figure part types the popular list filters by. The codes are Habbo's own; the names are this
 * site's words for the wardrobe's sections.
 */
const CLOTHING_PARTS = [
    'hr' => 'Hair', 'ha' => 'Hats', 'he' => 'Head accessories', 'ea' => 'Eyewear', 'fa' => 'Face accessories',
    'ch' => 'Tops', 'cc' => 'Jackets', 'ca' => 'Chest accessories', 'cp' => 'Prints', 'lg' => 'Trousers',
    'sh' => 'Shoes', 'wa' => 'Belts',
];

/** A popularity label in words. */
function popularity_label(PopularityLabel $label): string
{
    return match ($label) {
        PopularityLabel::VeryNiche => 'Very niche',
        PopularityLabel::Niche => 'Niche',
        PopularityLabel::Common => 'Common',
        PopularityLabel::Popular => 'Popular',
        PopularityLabel::WildlyPopular => 'Wildly popular',
        default => 'Unlabelled',
    };
}

/**
 * Where a label sits, in the method’s terms (the clothing-popularity method, 2026.11):
 * the item’s wearer_count against the hotel's breaks p15/p40/p65/p85 over all items with at
 * least one current wearer, pooled across part types; a break is a discrete rank (the value at
 * ⌊p/100·(n−1)⌋ of the ascending counts); a count equal to a break takes the lower label; zero
 * current wearers is very_niche.
 */
function popularity_label_break(PopularityLabel $label): string
{
    return match ($label) {
        PopularityLabel::VeryNiche => 'at or below the 15% mark',
        PopularityLabel::Niche => 'above the 15% mark, up to the 40% mark',
        PopularityLabel::Common => 'above the 40% mark, up to the 65% mark',
        PopularityLabel::Popular => 'above the 65% mark, up to the 85% mark',
        PopularityLabel::WildlyPopular => 'above the 85% mark',
        default => 'a label this site doesn’t know yet',
    };
}

/** What the marks are, as the method defines them (the clothing-popularity method, cited above). */
function popularity_marks_text(string $hotelName): string
{
    return 'The labels compare how many Habbos were wearing an item when last seen with every item at least one tracked Habbo on '
        .$hotelName.' was wearing, all body parts together. Line those items up from least to most worn: the 15% mark is the wearer count of the item 15% of the way along, and likewise 40%, 65% and 85%. A count exactly on a mark takes the lower label; an item nobody was wearing is very niche.';
}

/**
 * One item's popularity on one hotel, each figure said as what it counts (the clothing-popularity method,
 * 2026.11): ever seen owning (each Habbo once, whatever set or colour); seen wearing (the last
 * observed figure); the share of tracked Habbos; rank within its part type; the 30-day trend.
 *
 * @return list<array{label: string, value: string, note: string}>
 */
function popularity_facts(Popularity $p, ?int $tracked, string $hotelName): array
{
    $trend = $p->trend;

    return [
        [
            'label' => 'Ever seen owning it',
            'value' => plural($p->ownerCount, 'Habbo', 'Habbos'),
            'note' => 'Every Habbo Furni.info has ever seen wearing it, counted once whatever set or colour; some have since sold it. Not “owners now”.',
        ],
        [
            'label' => 'Seen wearing it',
            'value' => plural($p->wearerCount, 'Habbo', 'Habbos'),
            'note' => 'Wearing it when Furni.info last saw them, which for a rarely seen Habbo can be months ago.',
        ],
        [
            'label' => 'Share of tracked Habbos',
            'value' => $p->oneIn === null ? 'None seen' : '1 in '.number_format($p->oneIn),
            'note' => 'Of the '.($tracked === null ? '' : number_format($tracked).' ').'Habbos Furni.info tracks on '.$hotelName.', not of every player, counting those ever seen owning it.',
        ],
        [
            'label' => 'Rank',
            'value' => '#'.number_format($p->rank).' of '.number_format($p->of),
            'note' => 'Among the items of its body part seen worn on '.$hotelName.', by how many were wearing each when last seen.',
        ],
        [
            'label' => $trend === null ? 'Change' : 'Change over '.$trend->windowDays.' days',
            'value' => $trend === null ? 'No comparison yet' : signed_count($trend->ownerDelta).' / '.signed_count($trend->wearerDelta),
            'note' => $trend === null
                ? 'Furni.info doesn’t have a count from long enough ago to compare with yet.'
                : 'Ever seen owning it / seen wearing it, against the counts '.$trend->windowDays.' days earlier.',
        ],
    ];
}

/** A change with its sign: "+412", "−38", "0". */
function signed_count(int $n): string
{
    return ($n > 0 ? '+' : ($n < 0 ? '−' : '')).number_format(abs($n));
}

/** A colour swatch for a hex from the answer; anything that isn't a 6-digit hex is shown as text only. */
function swatch(string $hex): string
{
    return preg_match('/^[0-9A-Fa-f]{6}$/', $hex) === 1
        ? '<span class="swatch" style="--swatch: #'.$hex.'" aria-hidden="true"></span><code>#'.e(strtoupper($hex)).'</code>'
        : '<code>'.e($hex).'</code>';
}

/** One colourway: identified by its first colour only (the clothing-popularity method). */
function colorway_row(ColorStat $c): string
{
    return '<li><span>'.implode(' ', array_map(swatch(...), $c->colors)).'</span><span class="muted">'
        .e(plural($c->wearerCount, 'Habbo', 'Habbos')).' seen wearing it · '.e((string) (int) floor($c->share * 100)).'% of them</span></li>';
}

/** One Habbo in a wearer sample, with the colours seen and when. */
function wearer_row(Wearer $w): string
{
    return '<li>'.user_line($w->user).'<span class="muted">'.implode(' ', array_map(swatch(...), $w->colors)).' seen wearing it '.day($w->observedAt).'</span></li>';
}

/** One item in the popular list. */
function popular_row(PopularEntry $entry, string $hotelName): string
{
    $p = $entry->popularity;

    return '<li><span><span class="rank">#'.e(number_format($entry->rank)).'</span> <a href="'.e(url('/clothing.php', ['cn' => $entry->furni->classname])).'"><b>'.e($entry->furni->name).'</b></a> <span class="pill">'.e(popularity_label($p->label)).'</span>'
        .'<br><span class="muted">'.e(plural($p->wearerCount, 'Habbo', 'Habbos')).' seen wearing it · '.e(plural($p->ownerCount, 'Habbo', 'Habbos')).' ever seen owning it'
        .($p->oneIn !== null ? ' · 1 in '.e(number_format($p->oneIn)).' tracked on '.e($hotelName) : '').'</span></span></li>';
}

/**
 * The six boards, each said as what it ranks and among whom. furni-app docs/methods/leaderboards.md
 * (2026.11), the board table: badge-collectors and levels rank `enriched_users` (players whose full
 * badge set or profile was collected); rarest-badges ranks badges with an official count, fewest
 * first; rooms and groups are the discovered ones; clothing counts tracked wearers.
 *
 * @return array{tab: string, title: string, among: string}
 */
function board_words(Board $board, string $hotelName): array
{
    return match ($board) {
        Board::BadgeCollectors => ['tab' => 'Badge collectors', 'title' => 'Most badges', 'among' => 'among the Habbos whose whole badge set Furni.info has collected on '.$hotelName.', not every player there'],
        Board::Levels => ['tab' => 'Levels', 'title' => 'Highest levels', 'among' => 'among the Habbos whose profile Furni.info has collected on '.$hotelName.', not every player there'],
        Board::RarestBadges => ['tab' => 'Rarest badges', 'title' => 'Rarest badges', 'among' => 'by Habbo’s own count, fewest holders first, among the badges on '.$hotelName.' Habbo has counted'],
        Board::TopRatedRooms => ['tab' => 'Top-rated rooms', 'title' => 'Top-rated rooms', 'among' => 'among the rooms Furni.info has discovered on '.$hotelName.', a part of the hotel'],
        Board::LargestGroups => ['tab' => 'Largest groups', 'title' => 'Largest groups', 'among' => 'among the groups Furni.info has discovered on '.$hotelName.', by their last complete member count'],
        Board::MostWornClothing => ['tab' => 'Most worn clothing', 'title' => 'Most worn clothing', 'among' => 'by how many of the Habbos Furni.info tracks on '.$hotelName.' were seen wearing it'],
    };
}

/** A board's population line from the answer, or null without one: "Out of 84,210 Habbos." */
function board_population(?Furni\Meta\Population $population, Board $board): ?string
{
    if ($population === null) {
        return null;
    }
    if ($board === Board::MostWornClothing) {
        return 'Counted over '.plural($population->size, 'tracked Habbo', 'tracked Habbos').'.';
    }
    $what = match ($board) {
        Board::BadgeCollectors, Board::Levels => 'Habbos',
        Board::RarestBadges => 'badges',
        Board::TopRatedRooms => 'rooms',
        Board::LargestGroups => 'groups',
    };

    return 'Out of '.plural($population->size, rtrim($what, 's'), $what).'.';
}

/** An entry's value with its unit, from the answer's value_label; an unknown label is shown as given. */
function board_value(LeaderboardEntry $entry): string
{
    $n = (int) round($entry->value);

    return match ($entry->valueLabel) {
        'badges' => plural($n, 'badge', 'badges'),
        'level' => 'level '.number_format($n),
        'rating' => 'rating '.number_format($n),
        'members' => plural($n, 'member', 'members'),
        'wearers' => plural($n, 'Habbo', 'Habbos').' seen wearing it',
        'official_owner_count' => number_format($n).' by Habbo’s count',
        default => number_format($entry->value, $entry->value === (float) $n ? 0 : 2).' '.$entry->valueLabel,
    };
}

/** When an entry's own value was observed (leaderboards.md, the as_of column): never the board's refresh. */
function board_as_of(LeaderboardEntry $entry): string
{
    $what = match ($entry->valueLabel) {
        'badges' => 'badges collected',
        'level' => 'profile collected',
        'rating' => 'room last seen',
        'members' => 'members counted',
        'wearers' => 'counted',
        'official_owner_count' => 'Habbo’s count checked',
        default => 'observed',
    };

    return $what.' '.day($entry->asOf);
}

/** One board entry: rank, the subject linked to its page, its value and when that value was seen. */
function board_row(LeaderboardEntry $entry): string
{
    $s = $entry->subject;
    $subject = match ($s->kind) {
        RefKind::User => user_link($s),
        RefKind::Clothing => '<a href="'.e(url('/clothing.php', ['cn' => $s->id])).'">'.e(ref_name($s)).'</a>',
        RefKind::Badge => '<a href="'.e(url('/badge.php', ['code' => $s->id])).'">'.e(ref_name($s)).'</a>',
        default => ref_link($s, 'a room no longer held'),
    };

    return '<li><span><span class="rank">#'.e(number_format($entry->rank)).'</span> '.$subject.'</span><span class="muted"><b>'.e(board_value($entry)).'</b> · '.board_as_of($entry).'</span></li>';
}

/** A Habbo on a board: initials and name, linked; never the imager. */
function user_link(Furni\Meta\Ref $user): string
{
    return '<span class="who">'.avatar(ref_name($user), 'sm').'<a href="'.e(url('/habbo.php', ['id' => $user->id], $user->hotel)).'">'.e(ref_name($user)).'</a></span>';
}

/** Why a badge has no facet on this hotel, from its `facet` group (07 /badges/{code}), or null. */
function badge_facet_note(?Furni\Meta\GroupAvailability $facet, string $hotelName): ?string
{
    if ($facet === null || $facet->state === AvailabilityState::Available) {
        return null;
    }

    return match ($facet->reasonCode) {
        AvailabilityReason::BadgeNotOnHotel => 'This badge isn’t on '.$hotelName.', as far as Furni.info knows.',
        default => 'This hotel’s counts for this badge aren’t available.',
    };
}

/** The notes above a block, as status boxes. */
function stats_boxes(Availability $availability, string $hotelName): void
{
    foreach (stats_notes($availability, $hotelName) as $note) {
        echo '<p class="avail avail--'.e($note['kind']).'" role="status">'.e($note['text']).'</p>';
    }
}
