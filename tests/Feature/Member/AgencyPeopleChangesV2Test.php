<?php

namespace Tests\Feature\Member;

use Carbon\CarbonInterface;

/**
 * Every test of AgencyPeopleChangesTest again with the new look of the agency pages (AGENCY_WIZARD_V2; Figma
 * "Agency dashboard"): same data, Stripe calls and rules, other views. Only the wording that differs is
 * restated here.
 */
class AgencyPeopleChangesV2Test extends AgencyPeopleChangesTest
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.registration.wizard_v2' => true]);
    }

    protected function methodText(string $label): string
    {
        return preg_replace('/ (?:(?:credit|debit|prepaid) )?card ending /', ' ending ', $label);
    }

    protected function leavesText(CarbonInterface $date): string
    {
        return 'Leaves '.$date->format('M j, Y');
    }

    public function test_agency_employees_are_not_offered_while_they_are_off(): void
    {
        config(['agency.employees_enabled' => false]);

        $this->actingAs($this->principal)->get(route('member.agency.add'))->assertOk()
            ->assertSee('portal/agency-v2.css', false)
            ->assertSee('Add licensed producers.')
            ->assertDontSee('gency employee')
            ->assertDontSee('name="people-entry-type"', false);
    }

    public function test_the_cost_shows_in_the_confirm_and_pay_dialog(): void
    {
        $this->review()
            ->assertSet('stage', 'review')
            ->assertSee('role="dialog"', false)
            ->assertSeeInOrder(['Confirm and pay', 'You&#039;re adding', 'licensed producer', 'Your agency goes from 3 to 4 people.'], false)
            ->assertSeeInOrder(['Unused time on 3', 'Remaining time on 4', 'Credit card surcharge (2.9%)', '$2.31', 'Charged today to Visa ending 4242', '$81.81'])
            ->assertSee('Proration covers today through your renewal date')
            ->assertSee('Pay $81.81 and add 1 person')
            ->call('backToList')
            ->assertSet('stage', 'list')
            ->assertDontSee('role="dialog"', false);
    }
}
