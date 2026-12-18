<?php

namespace Tests\Feature\Security;

use App\Auth\TwoFactorReset;
use App\Enums\Role;
use App\Http\Controllers\Security\TwoFactorSetupController;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\TwoFactorWasReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesPortalUsers;
use Tests\Concerns\FakesPasskeys;
use Tests\TestCase;

/**
 * "Reset two-factor" in Nova (App\Nova\Actions\ResetTwoFactor, App\Auth\TwoFactorReset): an
 * Executive Director removes every method of someone who is locked out, who is told by email and
 * sets one up again at their next sign-in. Nobody else may, and never for oneself.
 */
class TwoFactorResetTest extends TestCase
{
    use CreatesPortalUsers, FakesPasskeys, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        config(['portal.member_area.enabled' => true]);
        Notification::fake();
    }

    private function reset(User $actor, User $target, string $resource = 'members'): TestResponse
    {
        $response = $this->actingAs($actor)
            ->postJson("/nova-api/{$resource}/action?action=reset-two-factor", ['resources' => (string) $target->id]);
        auth()->logout();

        return $response;
    }

    private function untouched(User $user): void
    {
        $this->assertTrue($user->fresh()->hasAuthenticatorApp());
        $this->assertNotNull($user->fresh()->two_factor_recovery_codes);
        $this->assertSame(0, AuditLog::where('action', 'mfa_reset')->count());
        Notification::assertNothingSent();
    }

    public function test_an_executive_director_resets_every_method_of_a_member(): void
    {
        config(['session.driver' => 'database']);

        $director = $this->staff(Role::ExecutiveDirector);
        $member = $this->member();
        $member->forceFill(['two_factor_email_confirmed_at' => now()])->save();

        // A passkey too, registered through the real routes.
        $this->actingAs($member)->withSession([TwoFactorSetupController::FRESH_LOGIN_KEY => time()]);
        $options = $this->postJson(route('security.two-factor.passkey.options'))->assertOk()->json('options');
        $this->postJson(route('security.two-factor.passkey.store'), ['name' => 'Phone', 'credential' => $this->passkeyAttestation($options)])
            ->assertSuccessful();
        auth()->logout();
        $this->assertCount(3, $member->fresh()->twoFactorMethods());

        DB::table('sessions')->insert(['id' => 'phone', 'user_id' => $member->id, 'payload' => '', 'last_activity' => time()]);

        $this->reset($director, $member)
            ->assertOk()
            ->assertJson(['message' => 'Two-factor authentication is reset. They set it up again at their next sign-in.']);

        $member = $member->fresh();
        $this->assertSame([], $member->twoFactorMethods());
        $this->assertNull($member->two_factor_secret);
        $this->assertNull($member->two_factor_confirmed_at);
        $this->assertNull($member->two_factor_recovery_codes);
        $this->assertNull($member->two_factor_email_confirmed_at);
        $this->assertSame(0, $member->passkeys()->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $member->id)->count());

        $entry = AuditLog::where('action', 'mfa_reset')->sole();
        $this->assertSame($director->id, $entry->user_id);
        $this->assertSame($member->id, $entry->resource_id);
        $this->assertSame(['methods' => ['passkey', 'app', 'email'], 'passkeys' => 1], $entry->details);

        Notification::assertSentToTimes($member, TwoFactorWasReset::class, 1);
        $mail = (new TwoFactorWasReset)->toMail($member);
        $this->assertSame('Your ProPerX Alliance two-factor authentication was reset', $mail->subject);
        $this->assertStringContainsString('If you did not ask for this', implode(' ', $mail->outroLines));
    }

    public function test_after_a_reset_the_password_signs_in_and_leads_to_setup(): void
    {
        $member = $this->member();

        $this->reset($this->staff(Role::ExecutiveDirector), $member)->assertOk();

        $this->postJson('/nova/login', ['email' => $member->email, 'password' => 'password'])->assertSuccessful();
        $this->assertAuthenticatedAs($member);
        $this->get('/nova/dashboards/my-membership')->assertRedirect(route('security.two-factor'));
    }

    public function test_it_works_on_staff_and_partner_accounts(): void
    {
        $director = $this->staff(Role::ExecutiveDirector);
        $coordinator = $this->staff(Role::MembershipCoordinator);
        $otherDirector = $this->staff(Role::ExecutiveDirector);
        $partner = $this->partnerLogin();

        $this->reset($director, $coordinator, 'staff')->assertOk();
        $this->reset($director, $otherDirector, 'staff')->assertOk();
        $this->reset($director, $partner, 'partner-logins')->assertOk();

        foreach ([$coordinator, $otherDirector, $partner] as $user) {
            $this->assertFalse($user->fresh()->hasConfirmedTwoFactor());
            Notification::assertSentToTimes($user, TwoFactorWasReset::class, 1);
        }
    }

    public function test_other_staff_cannot_reset(): void
    {
        $member = $this->member();

        foreach ([Role::MembershipCoordinator, Role::ComplianceSpecialist] as $role) {
            $staff = $this->staff($role);

            $this->assertFalse($staff->can('resetTwoFactor', $member));
            $this->reset($staff, $member);
        }

        $this->untouched($member);
    }

    public function test_an_executive_director_cannot_reset_their_own(): void
    {
        $director = $this->staff(Role::ExecutiveDirector);

        $this->assertFalse($director->can('resetTwoFactor', $director));
        $this->reset($director, $director, 'staff');

        $this->untouched($director);
    }

    public function test_there_is_nothing_to_reset_without_a_method(): void
    {
        $director = $this->staff(Role::ExecutiveDirector);
        $member = $this->member(withTwoFactor: false);

        $this->assertFalse($director->can('resetTwoFactor', $member));
        $this->assertFalse(app(TwoFactorReset::class)->reset($member));
        $this->assertSame(0, AuditLog::where('action', 'mfa_reset')->count());
        Notification::assertNothingSent();
    }

    public function test_several_accounts_are_reset_together_and_the_others_skipped(): void
    {
        $director = $this->staff(Role::ExecutiveDirector);
        $members = [$this->member(), $this->member()];
        $without = $this->member(withTwoFactor: false);

        $this->actingAs($director)
            ->postJson('/nova-api/members/action?action=reset-two-factor', ['resources' => [$members[0]->id, $members[1]->id, $without->id]])
            ->assertOk()
            ->assertJson(['message' => 'Two-factor authentication is reset for 2 accounts. 1 skipped (nothing to reset, or your own account).']);

        foreach ($members as $member) {
            $this->assertFalse($member->fresh()->hasConfirmedTwoFactor());
            Notification::assertSentToTimes($member, TwoFactorWasReset::class, 1);
        }

        Notification::assertNotSentTo($without, TwoFactorWasReset::class);
        $this->assertSame(2, AuditLog::where('action', 'mfa_reset')->count());
    }

    public function test_select_all_matching_resets_nobody(): void
    {
        $member = $this->member();
        $this->actingAs($this->staff(Role::ExecutiveDirector));

        $offered = $this->getJson('/nova-api/members/actions?display=index&resources=all')->assertOk()->json('actions.*.uriKey');
        $this->assertNotContains('reset-two-factor', $offered);

        $this->postJson('/nova-api/members/action?action=reset-two-factor', ['resources' => 'all']);
        $this->untouched($member);
    }
}
