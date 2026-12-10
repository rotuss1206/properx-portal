<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * Input masks (public/portal/join-masks.js) on the portal's forms: fields marked data-jv2-mask, the script
 * loaded once by each layout. Display only: the servers' rules are tested with each form.
 */
class FormMasksTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
    }

    public function test_a_form_row_carries_its_mask_only_when_given_one(): void
    {
        // Pages share the session errors with every view; Blade::render alone does not.
        view()->share('errors', new ViewErrorBag);
        $masked = Blade::render('<x-ppx.form-row name="phone" label="Phone" type="tel" mask="phone" />');
        $plain = Blade::render('<x-ppx.form-row name="city" label="City" />');

        $this->assertStringContainsString('data-jv2-mask="phone"', $masked);
        $this->assertStringNotContainsString('data-jv2-mask', $plain);
    }

    public function test_the_member_profile_masks_the_phone_and_npn_and_loads_the_script_once(): void
    {
        config(['portal.member_area.enabled' => true]);
        $member = $this->member();

        $contact = $this->actingAs($member)->get(route('member.profile', ['edit' => 'contact']))->assertOk()->getContent();
        $this->assertStringContainsString('data-jv2-mask="phone"', $contact);
        $this->assertSame(1, substr_count($contact, 'join-masks.js'));

        $business = $this->get(route('member.profile', ['edit' => 'business']))->assertOk()->getContent();
        $this->assertStringContainsString('data-jv2-mask="npn"', $business);
    }

    public function test_the_enrollment_layout_loads_the_script_once(): void
    {
        config(['portal.registration.enabled' => true]);

        foreach ([false, true] as $v2) {
            config(['portal.registration.wizard_v2' => $v2]);
            $page = $this->get(route('join.agency'))->assertOk()->getContent();

            $this->assertSame(1, substr_count($page, 'join-masks.js'), $v2 ? 'V2' : 'V1');
        }
    }
}
