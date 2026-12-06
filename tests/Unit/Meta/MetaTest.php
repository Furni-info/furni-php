<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Meta;

use Furni\Enums\AsOfKind;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\CadenceClass;
use Furni\Enums\ProvenanceKind;
use Furni\Enums\RefKind;
use Furni\Enums\TimingBasis;
use Furni\Hotel;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use Furni\Meta\Meta;
use Furni\Meta\Ref;
use Furni\Meta\Timing;
use Furni\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

final class MetaTest extends TestCase
{
    /** @return array<array-key, mixed> */
    private static function meta(string $fixture): array
    {
        $envelope = Fixtures::json($fixture);
        self::assertIsArray($envelope['meta']);

        return $envelope['meta'];
    }

    public function test_furni_detail_meta_from_the_frozen_example(): void
    {
        $meta = Meta::fromArray(self::meta('envelopes/furni.show.throne.nl.json'));

        self::assertSame('2026-09-17T10:00:00+00:00', $meta->generatedAt->format(DATE_ATOM));
        self::assertSame(Hotel::NL, $meta->hotel);
        self::assertSame('2026-09-17T08:12:00+00:00', $meta->freshness->asOf->format(DATE_ATOM));
        self::assertSame(AsOfKind::Observed, $meta->freshness->asOfKind);
        self::assertSame(CadenceClass::Batch, $meta->freshness->cadenceClass);
        self::assertSame(14400, $meta->freshness->cadenceSeconds);
        self::assertSame(700, $meta->freshness->ageSeconds);
        self::assertTrue($meta->availability->isAvailable());
        self::assertTrue($meta->availability->complete);
        self::assertNull($meta->coverage);
        self::assertNull($meta->page);

        self::assertSame(ProvenanceKind::Fact, $meta->provenance->default);
        self::assertSame(ProvenanceKind::Derived, $meta->provenance->of('catalog.release_year'));
        self::assertSame(ProvenanceKind::Observed, $meta->provenance->of('observations.first_seen_at'));
        self::assertSame(ProvenanceKind::Fact, $meta->provenance->of('name'));
    }

    public function test_paginated_meta_with_coverage(): void
    {
        $meta = Meta::fromArray(self::meta('envelopes/furni.revisions.throne.json'));

        self::assertNotNull($meta->page);
        self::assertSame(3, $meta->page->total);
        self::assertFalse($meta->page->hasMore());
        self::assertNotNull($meta->coverage);
        self::assertSame('revisions', $meta->coverage->dataset);
        self::assertSame(Hotel::known(), $meta->coverage->hotels);
        self::assertSame('2012-12-01', $meta->coverage->since?->format('Y-m-d'));
        self::assertNull($meta->hotel, 'meta.hotel is present only when ?hotel= was sent');
    }

    public function test_known_empty_page_without_total(): void
    {
        $meta = Meta::fromArray(self::meta('envelopes/furni.upcoming.json'));

        self::assertTrue($meta->availability->isKnownEmpty());
        self::assertSame('no-match', $meta->availability->reason);
        self::assertNull($meta->page?->total, 'upcoming publishes no total; it is never estimated');
        self::assertNull($meta->freshness->nextExpectedAt);
        $coverage = $meta->coverage;
        self::assertNotNull($coverage);
        self::assertTrue($coverage->covers(Hotel::NL));
        self::assertFalse($coverage->covers(Hotel::DE));
    }

    public function test_group_availability_and_freshness(): void
    {
        $meta = Meta::fromArray(Fixtures::json('envelopes/hotels.index.presence.meta.json'));

        $presence = $meta->availability->group('presence');
        self::assertNotNull($presence);
        self::assertSame(AvailabilityState::NotCollected, $presence->state);
        self::assertSame('presence-not-started', $presence->reason);
        self::assertSame(AvailabilityState::Unavailable, $meta->availability->group('market')?->state, 'unavailable is legal on a group');
        $presenceFreshness = $meta->freshness->group('presence');
        self::assertNotNull($presenceFreshness);
        self::assertSame(CadenceClass::NearRealtime, $presenceFreshness->cadenceClass);
        self::assertNull($presenceFreshness->cadenceSeconds);
        self::assertSame(ProvenanceKind::Derived, $meta->provenance->of('presence.online.estimated'));
        self::assertSame(ProvenanceKind::Observed, $meta->provenance->of('presence.online.confirmed'));
    }

    public function test_additive_fields_are_tolerated_and_kept(): void
    {
        $raw = self::meta('envelopes/furni.show.throne.nl.json');
        $raw['future_block'] = ['anything' => true];
        $raw['availability'] = ['state' => 'recalculating', 'new_field' => 1];
        $freshness = $raw['freshness'];
        self::assertIsArray($freshness);
        $freshness['as_of_kind'] = 'predicted';
        $raw['freshness'] = $freshness;

        $meta = Meta::fromArray($raw);

        self::assertSame(['anything' => true], $meta->raw('future_block'));
        self::assertSame(AvailabilityState::Unrecognized, $meta->availability->state);
        self::assertSame('recalculating', $meta->availability->raw()['state']);
        self::assertSame(AsOfKind::Unrecognized, $meta->freshness->asOfKind);
    }

    public function test_contract_violations_fail_loudly_with_the_path(): void
    {
        $raw = self::meta('envelopes/furni.show.throne.nl.json');
        $freshness = $raw['freshness'];
        self::assertIsArray($freshness);
        unset($freshness['as_of']);
        $raw['freshness'] = $freshness;

        $this->expectException(HydrationException::class);
        $this->expectExceptionMessage('meta.freshness.as_of');
        Meta::fromArray($raw);
    }

    public function test_incomplete_availability(): void
    {
        $raw = self::meta('envelopes/furni.show.throne.nl.json');
        $raw['availability'] = ['state' => 'available', 'complete' => false, 'reason' => 'partial-walk'];

        self::assertFalse(Meta::fromArray($raw)->availability->complete);
        self::assertSame(AvailabilityReason::Unrecognized, Meta::fromArray($raw)->availability->completenessReason, 'a slug this SDK does not know');
        self::assertSame('partial-walk', Meta::fromArray($raw)->availability->reason, 'the string stays as received');
    }

    public function test_reasons_are_typed_and_the_completeness_reason_is_found(): void
    {
        $raw = self::meta('envelopes/furni.show.throne.nl.json');
        $read = static function (array $availability) use ($raw): \Furni\Meta\Availability {
            $raw['availability'] = $availability;

            return Meta::fromArray($raw)->availability;
        };

        $plain = $read(['state' => 'available']);
        self::assertNull($plain->reasonCode);
        self::assertNull($plain->completenessReason, 'complete: no completeness reason');

        $empty = $read(['state' => 'known_empty', 'reason' => 'item-never-priced']);
        self::assertSame(AvailabilityReason::ItemNeverPriced, $empty->reasonCode);
        self::assertNull($empty->completenessReason);

        $listingsOnly = $read(['state' => 'available', 'complete' => false, 'reason' => 'grouped-entries-not-collected', 'detail' => 'Grouped offers are not collected yet.']);
        self::assertSame(AvailabilityReason::GroupedEntriesNotCollected, $listingsOnly->completenessReason, 'available: the reason is the completeness reason');

        $staleAndIncomplete = $read(['state' => 'stale', 'reason' => 'sweep-overdue', 'complete' => false, 'detail' => 'unresolved-listings-omitted']);
        self::assertSame(AvailabilityReason::SweepOverdue, $staleAndIncomplete->reasonCode, 'the state keeps its own reason');
        self::assertSame(AvailabilityReason::UnresolvedListingsOmitted, $staleAndIncomplete->completenessReason, 'and detail names the completeness slug');
        self::assertSame('unresolved-listings-omitted', $staleAndIncomplete->detail);

        $staleOnly = $read(['state' => 'stale', 'reason' => 'price-head-stale']);
        self::assertSame(AvailabilityReason::PriceHeadStale, $staleOnly->reasonCode);
        self::assertNull($staleOnly->completenessReason);
    }

    public function test_ref_omits_unknown_name_and_hotel(): void
    {
        $ref = Ref::fromReader(Reader::of(['kind' => 'clothing', 'id' => 'clothing_harajukuhair']));

        self::assertSame(RefKind::Clothing, $ref->kind);
        self::assertSame('clothing_harajukuhair', $ref->id);
        self::assertNull($ref->name);
        self::assertNull($ref->hotel);
    }

    public function test_timing_keeps_a_null_lower_bound(): void
    {
        $timing = Timing::fromReader(Reader::of([
            'detected_at' => '2012-12-01T00:00:00Z', 'occurred_at' => null, 'basis' => 'capture', 'earliest' => null, 'latest' => '2012-12-01T00:00:00Z',
        ]));

        self::assertSame(TimingBasis::Capture, $timing->basis);
        self::assertNull($timing->earliest, 'an unknown lower bound is never inferred');
        self::assertNull($timing->occurredAt);
    }
}
