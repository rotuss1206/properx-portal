<?php

namespace Tests\Feature\Partner;

use App\Enums\AgencyStatus;
use App\Models\MemberProfile;
use App\Models\PartnerCode;
use App\Models\PartnerOptIn;
use App\Partner\PartnerResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * App\Partner\PartnerResults: what counts as opted in and joined, in which month, and how a
 * person who did both is listed.
 */
class PartnerResultsTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private PartnerCode $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        Carbon::setTestNow('2026-11-20 12:00:00');
        config(['portal.partner_area.opt_ins' => true]);
        $this->partner = PartnerCode::factory()->create(['code' => 'BOOST']);
    }

    public function test_opt_ins_are_not_counted_while_they_are_not_shown(): void
    {
        config(['portal.partner_area.opt_ins' => false]);
        $this->optIn('Maria', 'Alvarez', 'maria@example.test', '2026-10-05 12:00:00');
        $this->optIn('Tom', 'Brennan', 'tom@example.test', '2026-11-05 12:00:00');

        $results = PartnerResults::for($this->partner);

        $this->assertSame(['month' => 0, 'total' => 0], $results->counts['opted_in']);
        // October had opt-ins only: no row and no report for it.
        $this->assertSame(['2026-11'], array_keys($results->months));
    }

    private function optIn(string $first, string $last, string $email, string $at): void
    {
        PartnerOptIn::create([
            'partner_code_id' => $this->partner->id,
            'first_name' => $first,
            'last_name' => $last,
            'email_index' => PartnerOptIn::emailIndex($email),
            'opted_in_at' => $at,
        ]);
    }

    private function memberNamed(string $first, string $last): MemberProfile
    {
        $profile = $this->member()->memberProfile;
        $profile->update(['first_name' => $first, 'last_name' => $last]);

        return $profile;
    }

    public function test_results_carry_counts_and_no_name_or_detail_of_a_person(): void
    {
        $this->optIn('Maria', 'Alvarez', 'maria@example.test', '2026-11-02 15:00:00');
        $tom = $this->memberNamed('Tom', 'Brennan');
        $tom->creditPartner($this->partner);

        $results = PartnerResults::for($this->partner);
        $everything = (string) json_encode([$results->counts, $results->months]);

        $this->assertSame(['key', 'label', 'opted_in', 'joined'], array_keys($results->months['2026-11']));

        foreach (['Maria', 'Alvarez', 'maria@example.test', 'Tom', 'Brennan', $tom->user->email] as $detail) {
            $this->assertStringNotContainsStringIgnoringCase($detail, $everything);
        }
    }

    public function test_an_empty_partner_has_the_current_month_with_zeros(): void
    {
        $results = PartnerResults::for($this->partner);

        $this->assertSame('2026-11', $results->currentMonth);
        $this->assertSame(['month' => 0, 'total' => 0], $results->counts['opted_in']);
        $this->assertSame(['month' => 0, 'total' => 0], $results->counts['joined']);
        $this->assertSame(['2026-11'], array_keys($results->months));
        $this->assertSame('November 2026', $results->months['2026-11']['label']);
        $this->assertSame(0, $results->months['2026-11']['opted_in']);
        $this->assertNull($results->month('2026-10'));
    }

    public function test_each_month_counts_what_happened_in_it(): void
    {
        // Opted in in October, joined in November: an opt-in of October, a member of November.
        $this->optIn('Maria', 'Alvarez', 'maria@example.test', '2026-10-05 15:00:00');
        $maria = $this->memberNamed('Maria', 'Alvarez');
        $maria->user->update(['email' => 'Maria@Example.test']);
        $maria->creditPartner($this->partner);

        // Opted in and joined in November.
        $this->optIn('Tom', 'Brennan', 'tom@example.test', '2026-11-02 15:00:00');
        $tom = $this->memberNamed('Tom', 'Brennan');
        $tom->user->update(['email' => 'tom@example.test']);
        $tom->creditPartner($this->partner);

        // Only opted in, in November.
        $this->optIn('Dana', 'Chu', 'dana@example.test', '2026-11-03 15:00:00');

        $results = PartnerResults::for($this->partner);

        $this->assertSame(['month' => 2, 'total' => 3], $results->counts['opted_in']);
        $this->assertSame(['month' => 2, 'total' => 2], $results->counts['joined']);
        $this->assertSame(['2026-11', '2026-10'], array_keys($results->months));

        $this->assertSame(2, $results->months['2026-11']['opted_in']);
        $this->assertSame(2, $results->months['2026-11']['joined']);
        $this->assertSame(1, $results->months['2026-10']['opted_in']);
        $this->assertSame(0, $results->months['2026-10']['joined']);
    }

    public function test_months_follow_the_portal_time_zone(): void
    {
        // 03:30 UTC on 1 November is still 31 October in New York.
        $this->optIn('Maria', 'Alvarez', 'maria@example.test', '2026-11-01 03:30:00');

        $results = PartnerResults::for($this->partner);

        $this->assertSame(1, $results->months['2026-10']['opted_in']);
        $this->assertSame(0, $results->counts['opted_in']['month']);
    }

    public function test_the_first_partner_keeps_a_member(): void
    {
        $other = PartnerCode::factory()->create(['code' => 'ACME']);
        $profile = $this->memberNamed('Maria', 'Alvarez');

        $profile->creditPartner($this->partner);
        $profile->creditPartner($other);

        $this->assertSame($this->partner->id, $profile->fresh()->partner_code_id);
        $this->assertSame(1, PartnerResults::for($this->partner)->counts['joined']['total']);
        $this->assertSame(0, PartnerResults::for($other)->counts['joined']['total']);
    }

    public function test_people_of_an_agency_enrolled_with_the_code_count_once_it_has_paid(): void
    {
        $agency = $this->agency(3, ['partner_code_id' => $this->partner->id, 'status' => AgencyStatus::Active]);
        $pending = $this->agency(2, ['partner_code_id' => $this->partner->id, 'status' => AgencyStatus::Pending]);
        $elsewhere = $this->agency(2);

        $people = $agency->members()->count();
        $this->assertGreaterThanOrEqual(2, $people);
        $this->assertGreaterThan(0, $pending->members()->count());
        $this->assertGreaterThan(0, $elsewhere->members()->count());

        $results = PartnerResults::for($this->partner);

        // Not the agency that has not paid yet, nor one enrolled without the code.
        $this->assertSame($people, $results->counts['joined']['total']);
        $this->assertSame($people, $results->months['2026-11']['joined']);

        // Someone who came in through another partner on their own stays that partner's.
        $other = PartnerCode::factory()->create(['code' => 'ACME']);
        $agency->members()->first()->creditPartner($other);

        $this->assertSame($people - 1, PartnerResults::for($this->partner)->counts['joined']['total']);
        $this->assertSame(1, PartnerResults::for($other)->counts['joined']['total']);
    }
}
