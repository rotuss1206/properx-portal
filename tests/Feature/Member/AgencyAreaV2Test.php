<?php

namespace Tests\Feature\Member;

use App\Enums\LicenseVerification;
use Illuminate\Testing\TestResponse;

/**
 * Every test of AgencyAreaTest again with the new look of the agency pages (AGENCY_WIZARD_V2; Figma "Agency
 * dashboard"): same data, routes and rules, other views. Only the wording that differs is restated here.
 */
class AgencyAreaV2Test extends AgencyAreaTest
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.registration.wizard_v2' => true]);
    }

    protected function assertSummaryAndPeople(TestResponse $response): void
    {
        $response->assertSeeInOrder(['Lone Star Benefits LLC', 'Agency · Founding rate', 'People', '· 3']);
        $response->assertSeeInOrder(['Dana Whitfield', 'Principal', 'Licensed producer', 'Account active']);
        $response->assertSeeInOrder(['Marcus Reyes', 'Licensed producer', 'Invitation sent', 'Needs attention', 'The NPN does not match the state.', 'Resend invitation']);
        $response->assertSeeInOrder(['Priya Nair', 'Account inactive', 'Agency employee', 'Account active', 'Not applicable']);
        $response->assertSeeInOrder(['Billing', 'Tier', 'Agency', 'Rate', '$159 per person / year', 'Founding', 'Annual total', 'Renews', $this->agency->paid_through_at->format('F j, Y')]);
    }

    protected function sentRecentlyText(): string
    {
        return 'Invitation sent recently';
    }

    public function test_the_new_look_only_with_the_switch(): void
    {
        $this->actingAs($this->principal)->get(route('member.agency'))
            ->assertOk()
            ->assertSee('portal/join-v2.css', false)
            ->assertSee('portal/agency-v2.css', false)
            ->assertSee('portal/join-masks.js', false)
            ->assertSeeInOrder(['Agency profile', 'Agency legal name', 'Agency type', 'FEIN', '12-3456789', 'Business phone', 'Billing email', 'Business address', 'Mailing address is the same', 'Save changes'])
            ->assertSee('name="legal_address[line1]"', false)
            ->assertSee(route('member.billing'), false);

        config(['portal.registration.wizard_v2' => false]);

        $this->get(route('member.agency'))->assertOk()->assertDontSee('portal/agency-v2.css', false)->assertSee('Tier and rate');
        $this->get(route('member.agency.add'))->assertOk()->assertDontSee('portal/agency-v2.css', false);
    }

    public function test_remove_opens_a_dialog_with_the_renewal_and_no_refund(): void
    {
        $response = $this->actingAs($this->principal)->get(route('member.agency', ['remove' => $this->producer->id]))->assertOk();

        $response->assertSee('role="dialog"', false)
            ->assertSeeInOrder([
                'Remove Marcus Reyes?',
                'The removal takes effect at your next renewal on',
                $this->agency->paid_through_at->format('F j, Y'),
                'Marcus keeps full membership until then.',
                'There&#039;s no refund for the time remaining.',
                'Your agency will have 2 people at renewal and',
                'stay at',
                'Agency.',
                'Why is Marcus leaving?',
                'Keep Marcus',
                'Remove at renewal',
            ], false)
            ->assertSee('action="'.route('member.agency.remove', $this->producer).'"', false);

        // The principal has no Remove, and gets no dialog.
        $this->get(route('member.agency', ['remove' => $this->principal->memberProfile->id]))->assertOk()->assertDontSee('role="dialog"', false);
    }

    public function test_agency_employees_are_not_offered_while_they_are_off(): void
    {
        config(['agency.employees_enabled' => false]);
        $this->employee->forceFill(['agency_id' => null])->saveQuietly();
        $this->producer->forceFill(['agency_id' => null])->saveQuietly();
        $this->agency->syncHeadcount();

        $this->actingAs($this->principal)->get(route('member.agency'))->assertOk()
            ->assertSee('portal/agency-v2.css', false)
            ->assertSee('Adding another licensed producer up to that number costs nothing extra.')
            ->assertDontSee('W2');
    }

    public function test_a_failed_save_shows_the_fields_to_fix(): void
    {
        $this->producer->forceFill(['license_verification' => LicenseVerification::Verified])->saveQuietly();

        $this->actingAs($this->principal)->followingRedirects()
            ->patch(route('member.agency.update'), ['legal_name' => '', 'agency_type' => 'health_life', 'phone' => '123', 'billing_email' => 'nope', 'legal_address' => ['line1' => 'PO Box 4', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701'], 'mailing_same_as_legal' => '1'])
            ->assertOk()
            ->assertSee('Please check the highlighted fields.')
            ->assertSee('id="agency-legal-name" name="legal_name"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('agency-billing-email-error', false);

        $this->assertSame('Lone Star Benefits LLC', $this->agency->fresh()->legal_name);
    }
}
