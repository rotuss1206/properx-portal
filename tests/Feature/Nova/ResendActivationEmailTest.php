<?php

namespace Tests\Feature\Nova;

use App\Enums\InviteStatus;
use App\Enums\LicenseVerification;
use App\Enums\Role;
use App\Models\AgencyInvitation;
use App\Models\MemberSetupLink;
use App\Models\User;
use App\Notifications\AgencyInvitationEmail;
use App\Notifications\MemberSetupLinkEmail;
use App\Notifications\MemberSetupReminder;
use App\Nova\Filters\MemberAccountSetup;
use App\Services\Members\MemberSetupLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Nova\Http\Requests\NovaRequest;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * Staff's "Resend activation email" on member accounts, for one or many: each member gets the email
 * that gets them signed in and set up; the rest are skipped.
 */
class ResendActivationEmailTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        config(['portal.member_area.enabled' => true]);
        Notification::fake();
    }

    /**
     * @param  list<User>  $users
     */
    private function resend(array $users, ?User $staff = null): TestResponse
    {
        return $this->actingAs($staff ?? $this->staff(Role::MembershipCoordinator))
            ->postJson('/nova-api/members/action?action=resend-activation-email', ['resources' => array_map(fn (User $user) => $user->id, $users)]);
    }

    private function invited(): User
    {
        $profile = $this->agency(2)->members()->get()->first(fn ($profile) => ! $profile->isPrincipalOfAgency());
        $profile->forceFill(['invite_status' => InviteStatus::Invited])->save();

        return $profile->user;
    }

    public function test_each_member_gets_the_email_they_need_and_the_rest_are_skipped(): void
    {
        $never = $this->member(withTwoFactor: false);
        $invited = $this->invited();
        $half = $this->member(withTwoFactor: false);
        $half->forceFill(['last_login_at' => now()->subDay()])->save();
        $ready = $this->member();
        $ready->forceFill(['last_login_at' => now()->subDay()])->save();
        $disabled = $this->member(withTwoFactor: false);
        $disabled->forceFill(['disabled_at' => now()])->save();

        $this->resend([$never, $invited, $half, $ready, $disabled])
            ->assertOk()
            ->assertJson(['message' => '3 activation emails sent. 2 skipped (already set up or disabled).']);

        Notification::assertSentToTimes($never, MemberSetupLinkEmail::class, 1);
        Notification::assertSentToTimes($invited, AgencyInvitationEmail::class, 1);
        Notification::assertSentToTimes($half, MemberSetupReminder::class, 1);
        Notification::assertNothingSentTo($ready);
        Notification::assertNothingSentTo($disabled);
        $this->assertSame(1, MemberSetupLink::count());
        $this->assertSame(1, AgencyInvitation::where('member_profile_id', $invited->memberProfile->id)->whereNull('revoked_at')->count());
    }

    public function test_someone_moved_to_an_agency_who_never_signed_in_gets_an_invitation(): void
    {
        $moved = $this->invited();
        $moved->memberProfile->forceFill(['invite_status' => InviteStatus::AccountActive])->save();
        $moved->forceFill(['last_login_at' => null])->save();

        $this->resend([$moved])->assertOk()->assertJson(['message' => '1 activation email sent.']);

        Notification::assertSentToTimes($moved, AgencyInvitationEmail::class, 1);
        $this->assertSame(InviteStatus::Invited, $moved->memberProfile->fresh()->invite_status);
    }

    public function test_one_failed_email_does_not_stop_the_others(): void
    {
        $failing = $this->member(withTwoFactor: false);
        $other = $this->member(withTwoFactor: false);

        $this->mock(MemberSetupLinks::class)->shouldReceive('send')->twice()
            ->andReturnUsing(fn ($profile) => $profile->user_id === $failing->id ? throw new \RuntimeException('mail down') : new MemberSetupLink);

        $this->resend([$failing, $other])->assertOk()
            ->assertJson(['danger' => '1 activation email sent. 1 could not be sent; try those again in a few minutes.']);
    }

    public function test_only_staff_who_can_update_members_may_send(): void
    {
        $this->resend([$this->member(withTwoFactor: false)], $this->staff(Role::ComplianceSpecialist));

        Notification::assertNothingSent();
    }

    public function test_the_filter_lists_accounts_that_are_not_set_up(): void
    {
        $never = $this->member(withTwoFactor: false);
        $never->memberProfile->update(['license_verification' => LicenseVerification::Verified]);
        $half = $this->member(withTwoFactor: false);
        $half->forceFill(['last_login_at' => now()])->save();
        $half->memberProfile->update(['license_verification' => LicenseVerification::PendingReview]);
        $this->member()->forceFill(['last_login_at' => now()])->save();

        $ids = fn (string $value) => (new MemberAccountSetup)
            ->apply(NovaRequest::create('/'), User::query()->role(Role::Member->value), $value)->orderBy('id')->pluck('id')->all();

        $this->assertSame([$never->id, $half->id], $ids('all'));
        $this->assertSame([$never->id], $ids('verified'));
    }
}
