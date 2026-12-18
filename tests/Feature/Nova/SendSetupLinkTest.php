<?php

namespace Tests\Feature\Nova;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\MemberProfile;
use App\Models\MemberSetupLink;
use App\Models\User;
use App\Notifications\MemberSetupLinkEmail;
use App\Nova\Filters\MemberNeverSignedIn;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Nova\Http\Requests\NovaRequest;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * Staff's "Send set-up link" for individual members who have never signed in: the email, the
 * one-time link's page, replaced, used and expired links, who it applies to, and the filter.
 */
class SendSetupLinkTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        config(['portal.member_area.enabled' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00', 'America/New_York'));

        // Created from a paid application; the hour-long invitation was missed.
        $this->member = $this->member(withTwoFactor: false);
        $this->member->memberProfile->update(['first_name' => 'Morgan']);
    }

    private function send(User $member, ?User $staff = null): TestResponse
    {
        $response = $this->actingAs($staff ?? $this->staff(Role::MembershipCoordinator))
            ->postJson('/nova-api/member-profiles/action?action=send-set-up-link', ['resources' => (string) $member->memberProfile->id]);
        auth()->logout();

        return $response;
    }

    private function tokenFor(User $user): string
    {
        $url = Notification::sent($user, MemberSetupLinkEmail::class)->last()->toMail($user)->actionUrl;

        return basename(parse_url($url, PHP_URL_PATH));
    }

    public function test_staff_send_a_link_and_the_member_sets_a_password_and_goes_on_to_two_factor(): void
    {
        Notification::fake();

        $this->send($this->member)->assertOk()->assertJson(['message' => 'Set-up link sent.']);

        Notification::assertSentTo($this->member, MemberSetupLinkEmail::class, function (MemberSetupLinkEmail $mail) {
            $message = $mail->toMail($this->member);

            return $message->subject === 'Set up your ProPerX Alliance member account'
                && $message->greeting === 'Hello Morgan,'
                && str_contains(implode(' ', $message->outroLines), 'December 16, 2026');
        });
        $token = $this->tokenFor($this->member);
        $this->assertNull(MemberSetupLink::query()->where('token_hash', $token)->first(), 'Only the hash is stored.');

        $this->get(route('join.setup', $token))->assertOk()->assertSee('Set up your account')->assertSee($this->member->email);

        $this->post(route('join.setup.password', $token), ['password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])
            ->assertRedirect(route('member.dashboard'));

        $this->assertAuthenticatedAs($this->member);
        $this->assertTrue(Hash::check('a-long-password-1', $this->member->fresh()->password));
        $this->assertNotNull($this->member->fresh()->last_login_at);
        // Two-factor setup comes first.
        $this->get(route('member.dashboard'))->assertRedirect(route('security.two-factor'));

        $this->assertSame(1, AuditLog::query()->where('action', 'member_setup_link_sent')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'member_setup_password_set')->count());

        // Used once.
        auth()->logout();
        $this->get(route('join.setup', $token))->assertGone()->assertSee('This link has already been used');
        $this->post(route('join.setup.password', $token), ['password' => 'another-password-2', 'password_confirmation' => 'another-password-2'])->assertGone();
        $this->assertTrue(Hash::check('a-long-password-1', $this->member->fresh()->password));
    }

    public function test_a_new_link_replaces_the_old_one_and_links_expire(): void
    {
        Notification::fake();

        $this->send($this->member)->assertOk();
        $old = $this->tokenFor($this->member);
        $this->send($this->member)->assertOk();
        $new = $this->tokenFor($this->member);

        $this->assertNotSame($old, $new);
        $this->get(route('join.setup', $old))->assertGone()->assertSee('This link has been replaced');
        $this->get(route('join.setup', $new))->assertOk();
        $this->assertSame(1, AuditLog::query()->where('action', 'member_setup_link_sent')->latest('id')->first()->details['revoked']);

        $this->travel(15)->days();
        $this->get(route('join.setup', $new))->assertGone()->assertSee('This link has expired');
        $this->get(route('join.setup', str_repeat('x', 48)))->assertGone()->assertSee("This link can't be used", escape: false);
    }

    public function test_it_leaves_signed_in_accounts_agency_people_and_staff_alone(): void
    {
        Notification::fake();

        $signedIn = $this->member(withTwoFactor: false);
        $signedIn->forceFill(['last_login_at' => now()->subDay()])->save();
        $this->send($signedIn)->assertOk()->assertJsonMissing(['message' => 'Set-up link sent.']);

        $agency = $this->agency(2);
        $agencyPerson = $agency->members()->first()->user;
        $agencyPerson->forceFill(['last_login_at' => null])->save();
        $this->send($agencyPerson)->assertOk()->assertJsonMissing(['message' => 'Set-up link sent.']);

        Notification::assertNothingSent();
        $this->assertSame(0, MemberSetupLink::query()->count());
    }

    /**
     * The portal's look (AGENCY_WIZARD_V2) changes only the layout: the same form and action.
     */
    public function test_the_pages_follow_the_portal_look_with_the_same_form(): void
    {
        config(['portal.registration.wizard_v2' => $this->newLook]);
        Notification::fake();
        $this->send($this->member);
        $token = $this->tokenFor($this->member);

        $this->assertLook($this->get(route('join.setup', $token))->assertOk())
            ->assertSee('action="'.route('join.setup.password', $token).'"', false)
            ->assertSee('name="password_confirmation"', false);
        $this->assertLook($this->get(route('join.setup', str_repeat('a', 48)))->assertGone());
    }

    protected bool $newLook = false;

    private function assertLook(TestResponse $response): TestResponse
    {
        if ($this->newLook) {
            return $response->assertSee('portal/join-v2.css', false)->assertSee('class="jv2-legacy"', false);
        }

        return $response->assertDontSee('join-v2.css', false)->assertDontSee('jv2-legacy', false)
            ->assertSee('<h1>Your ProPerX Alliance membership</h1>', false);
    }

    public function test_only_staff_who_can_update_members_send_links(): void
    {
        Notification::fake();

        $this->send($this->member, $this->staff(Role::ComplianceSpecialist))->assertForbidden();
        Notification::assertNothingSent();
    }

    public function test_the_filter_lists_individual_members_who_never_signed_in(): void
    {
        $signedIn = $this->member(withTwoFactor: false);
        $signedIn->forceFill(['last_login_at' => now()])->save();
        $agency = $this->agency(2);

        $ids = (new MemberNeverSignedIn)
            ->apply(NovaRequest::create('/'), MemberProfile::query(), ['never' => true])
            ->pluck('id')->all();

        $this->assertContains($this->member->memberProfile->id, $ids);
        $this->assertNotContains($signedIn->memberProfile->id, $ids);
        $this->assertSame([], array_intersect($ids, $agency->members()->pluck('id')->all()));
    }
}
