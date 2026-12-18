<?php

namespace Tests\Feature\Partner;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\PartnerCode;
use App\Models\User;
use App\Notifications\PartnerAccountCreated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * Partner logins: staff who manage partner codes create them in Nova (several per partner), the
 * person sets their own password from the emailed link, and signing in leads to the partner area.
 */
class PartnerLoginTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private const PASSWORD = 'Correct-Horse-Battery-9';

    private PartnerCode $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        config(['portal.partner_area.enabled' => true]);

        $this->partner = PartnerCode::factory()->create(['code' => 'BOOST', 'partner_name' => 'Boost Marketing FMO']);
    }

    public function test_a_coordinator_creates_a_partner_login_that_sets_its_own_password(): void
    {
        Notification::fake();

        $this->actingAs($this->staff(Role::MembershipCoordinator))
            ->postJson('/nova-api/partner-logins', [
                'name' => 'Pat Owner',
                'email' => 'pat@boost.example',
                'partnerCode' => $this->partner->id,
            ])
            ->assertCreated();

        $user = User::where('email', 'pat@boost.example')->sole();

        $this->assertSame([Role::Partner->value], $user->getRoleNames()->all());
        $this->assertSame($this->partner->id, $user->partner_code_id);
        $this->assertTrue($user->requiresTwoFactor());
        $this->assertSame(['partner_code' => 'BOOST'], AuditLog::where('action', 'partner_login_created')->sole()->details);

        $url = null;
        Notification::assertSentTo($user, PartnerAccountCreated::class, function (PartnerAccountCreated $notification) use ($user, &$url) {
            $url = $notification->toMail($user)->actionUrl;

            return true;
        });

        $this->assertStringContainsString('/nova/password/reset/', $url);

        $this->post('/nova/logout');
        $this->postJson('/nova/password/reset', [
            'token' => basename((string) parse_url($url, PHP_URL_PATH)),
            'email' => 'pat@boost.example',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertOk();

        // Signing in leads to the partner area, which asks for the two-factor setup first.
        $this->post('/nova/logout');
        $this->postJson('/nova/login', ['email' => 'pat@boost.example', 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('redirect', route('partner.dashboard'));

        $this->get('/partner')->assertRedirect(route('security.two-factor'));
    }

    public function test_a_partner_can_have_several_logins_listed_under_its_code(): void
    {
        $first = $this->partnerLogin($this->partner);
        $second = $this->partnerLogin($this->partner);
        $elsewhere = $this->partnerLogin();

        $ids = collect($this->actingAs($this->staff(Role::MembershipCoordinator))
            ->getJson('/nova-api/partner-logins?viaResource=partner-codes&viaResourceId='.$this->partner->id.'&viaRelationship=users')
            ->assertOk()
            ->json('resources'))->pluck('id.value')->all();

        $this->assertEqualsCanonicalizing([$first->id, $second->id], $ids);
        $this->assertNotContains($elsewhere->id, $ids);
    }

    public function test_only_partner_accounts_are_listed_and_only_by_staff_who_manage_partner_codes(): void
    {
        $login = $this->partnerLogin($this->partner);
        $member = $this->member();

        $ids = collect($this->actingAs($this->staff(Role::ExecutiveDirector))->getJson('/nova-api/partner-logins')->assertOk()->json('resources'))
            ->pluck('id.value')->all();

        $this->assertSame([$login->id], $ids);
        $this->assertNotContains($member->id, $ids);

        $this->actingAs($this->staff(Role::ComplianceSpecialist))->getJson('/nova-api/partner-logins')->assertForbidden();
        $this->actingAs($this->staff(Role::ComplianceSpecialist))
            ->postJson('/nova-api/partner-logins', ['name' => 'X', 'email' => 'x@example.test', 'partnerCode' => $this->partner->id])
            ->assertForbidden();

        // A partner login is not a staff or member account in Nova.
        $this->actingAs($this->staff(Role::ExecutiveDirector))->getJson("/nova-api/staff/{$login->id}")->assertNotFound();
        $this->actingAs($this->staff(Role::ExecutiveDirector))->getJson("/nova-api/members/{$login->id}")->assertNotFound();
    }

    public function test_an_address_that_already_has_an_account_cannot_become_a_partner_login(): void
    {
        $member = $this->member();

        $this->actingAs($this->staff(Role::MembershipCoordinator))
            ->postJson('/nova-api/partner-logins', ['name' => 'Taken', 'email' => $member->email, 'partnerCode' => $this->partner->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertFalse($member->fresh()->isPartner());
    }

    public function test_the_partner_code_shows_its_results_and_the_way_to_the_dashboard(): void
    {
        $fields = collect($this->actingAs($this->staff(Role::MembershipCoordinator))
            ->getJson("/nova-api/partner-codes/{$this->partner->id}")
            ->assertOk()
            ->json('resource.fields'))->pluck('value', 'name');

        $this->assertArrayNotHasKey('Opted In', $fields); // until SmartMode CRM reports opt-ins
        $this->assertSame('0 this month · 0 to date', $fields['Joined As Members']);
        $this->assertStringContainsString("/partner-results/{$this->partner->id}", $fields['Results']);
        $this->assertSame('https://properx.org/partners/boost/', $fields['Partner Page']);
    }
}
