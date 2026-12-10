<?php

namespace Tests\Feature\Security;

use App\Auth\AccountAccess;
use App\Auth\EmailCodes;
use App\Enums\Role;
use App\Enums\TwoFactorMethod;
use App\Http\Controllers\Security\TwoFactorSetupController;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\TwoFactorEmailCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\CreatesPortalUsers;
use Tests\Concerns\FakesPasskeys;
use Tests\TestCase;

/**
 * Several two-factor methods per person (passkey, authenticator app, emailed codes): choosing one
 * with its rating, setting each up, signing in with each, adding a second and removing one, never
 * the last. The authenticator app's own steps are in TwoFactorSetupTest.
 */
class TwoFactorMethodsTest extends TestCase
{
    use CreatesPortalUsers, FakesPasskeys, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        config(['portal.member_area.enabled' => true]);
    }

    private function freshlySignedIn(User $user): static
    {
        return $this->actingAs($user)->withSession([TwoFactorSetupController::FRESH_LOGIN_KEY => time()]);
    }

    /**
     * The code of the email that was "sent" (the notification keeps it private, as it should).
     */
    private function emailedCode(User $user): string
    {
        $code = null;

        Notification::assertSentTo($user, TwoFactorEmailCode::class, function (TwoFactorEmailCode $mail) use (&$code, $user) {
            preg_match('/\*\*(\d{3}) (\d{3})\*\*/', implode("\n", $mail->toMail($user)->introLines), $digits);
            $code = $digits[1].$digits[2];

            return true;
        });

        return $code;
    }

    private function withEmailCodes(User $user): User
    {
        $user->forceFill(['two_factor_email_confirmed_at' => now()])->save();

        return $user;
    }

    /**
     * Registers the test authenticator's passkey for the signed-in person, through the real routes.
     */
    private function createPasskey(string $name = 'Work laptop'): TestResponse
    {
        $options = $this->postJson(route('security.two-factor.passkey.options'))->assertOk()->json('options');

        return $this->postJson(route('security.two-factor.passkey.store'), [
            'name' => $name,
            'credential' => $this->passkeyAttestation($options),
        ]);
    }

    private function signInWithPasskey(User $user): TestResponse
    {
        $options = $this->getJson(route('security.passkey.options'))->assertOk()->json('options');

        return $this->postJson(route('security.passkey.login'), [
            'credential' => $this->passkeyAssertion($options, $user->getPasskeyUserHandle()),
        ]);
    }

    private function signInWithPassword(User $user): TestResponse
    {
        return $this->postJson('/nova/login', ['email' => $user->email, 'password' => 'password']);
    }

    public function test_the_methods_are_offered_strongest_first_with_their_rating(): void
    {
        $member = $this->member(withTwoFactor: false);

        $this->freshlySignedIn($member)->get(route('security.two-factor'))
            ->assertOk()
            ->assertSeeInOrder(['Passkey', 'Strongest protection', 'Authenticator app', 'Strong protection', 'Emailed code', 'Basic protection'])
            ->assertSee('Only as safe as your mailbox')
            ->assertSee('Recommended')
            ->assertSee('value="passkey"', false)
            ->assertSee('value="app"', false)
            ->assertSee('value="email"', false);

        $this->post(route('security.two-factor.start'), ['method' => 'sms'])->assertSessionHasErrors('method');
    }

    public function test_emailed_codes_can_be_switched_off(): void
    {
        config(['portal.two_factor.email_codes' => false]);
        Notification::fake();

        $member = $this->member(withTwoFactor: false);

        $this->freshlySignedIn($member)->get(route('security.two-factor'))
            ->assertOk()
            ->assertDontSee('Emailed code')
            ->assertDontSee('value="email"', false);

        $this->post(route('security.two-factor.start'), ['method' => 'email'])->assertSessionHasErrors('method');
        Notification::assertNothingSent();

        // Someone who had only emailed codes sets up another method at their next sign-in.
        $emailOnly = $this->withEmailCodes($this->member(withTwoFactor: false));

        $this->assertFalse($emailOnly->hasConfirmedTwoFactor());
        $this->actingAs($emailOnly)->get('/member')->assertRedirect(route('security.two-factor'));
    }

    public function test_emailed_codes_are_set_up_with_a_code_from_the_email(): void
    {
        Notification::fake();

        $member = $this->member(withTwoFactor: false);

        $this->freshlySignedIn($member)->post(route('security.two-factor.start'), ['method' => 'email'])
            ->assertRedirect(route('security.two-factor.email'));

        $code = $this->emailedCode($member);

        $this->get(route('security.two-factor.email'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Basic protection')
            ->assertDontSee($member->email)
            ->assertDontSee($code);

        $wrong = $code === '000000' ? '000001' : '000000';

        $this->from(route('security.two-factor.email'))->post(route('security.two-factor.email.confirm'), ['code' => $wrong])
            ->assertRedirect(route('security.two-factor.email'))
            ->assertSessionHasErrors('code');
        $this->assertFalse($member->fresh()->hasConfirmedTwoFactor());

        $this->post(route('security.two-factor.email.confirm'), ['code' => substr($code, 0, 3).' '.substr($code, 3)])
            ->assertRedirect(route('security.two-factor.recovery'));

        $member->refresh();
        $this->assertTrue($member->hasEmailCodes());
        $this->assertSame([TwoFactorMethod::Email], $member->twoFactorMethods());
        $this->assertCount(8, $member->recoveryCodes());

        // The rest stays closed until the codes are acknowledged.
        $this->get('/member')->assertRedirect(route('security.two-factor'));
        $this->get(route('security.two-factor.recovery'))->assertOk()->assertSee($member->recoveryCodes()[0]);
        $this->post(route('security.two-factor.finish'), ['saved' => '1'])->assertRedirect(route('member.dashboard'));
        $this->get('/member')->assertOk();

        $logged = AuditLog::where('user_id', $member->id)->get();
        $this->assertSame(['method' => 'email'], $logged->firstWhere('action', 'mfa_enrolled')->details);
        $this->assertStringNotContainsString($code, $logged->toJson());
    }

    public function test_an_emailed_code_works_once_expires_and_stops_after_wrong_tries(): void
    {
        Notification::fake();

        $member = $this->member(withTwoFactor: false);
        $codes = app(EmailCodes::class);

        $this->assertTrue($codes->send($member));
        $this->assertFalse($codes->send($member), 'a second email within the minute');

        $code = $this->emailedCode($member);

        $this->assertTrue($codes->check($member, $code));
        $this->assertFalse($codes->check($member, $code), 'used once');

        $this->travel(2)->minutes();
        $codes->send($member);
        Notification::assertSentToTimes($member, TwoFactorEmailCode::class, 2);

        for ($try = 0; $try < 5; $try++) {
            $this->assertFalse($codes->check($member, 'abcdef'));
        }

        $codes->forget($member);
        $this->travel(2)->minutes();
        Notification::fake();
        $codes->send($member);
        $fresh = $this->emailedCode($member);

        $this->travel(11)->minutes();
        $this->assertFalse($codes->check($member, $fresh), 'expired');
    }

    public function test_five_wrong_tries_void_an_emailed_code(): void
    {
        Notification::fake();

        $member = $this->member(withTwoFactor: false);
        $codes = app(EmailCodes::class);

        $codes->send($member);
        $code = $this->emailedCode($member);
        $wrong = $code === '000000' ? '000001' : '000000';

        for ($try = 0; $try < 5; $try++) {
            $this->assertFalse($codes->check($member, $wrong));
        }

        $this->assertFalse($codes->check($member, $code));
    }

    public function test_a_passkey_is_created_with_the_device_and_then_signs_in_alone(): void
    {
        $member = $this->member(withTwoFactor: false);

        $this->freshlySignedIn($member)->post(route('security.two-factor.start'), ['method' => 'passkey'])
            ->assertRedirect(route('security.two-factor.passkey'));

        $this->get(route('security.two-factor.passkey'))
            ->assertOk()
            ->assertSee('Create passkey')
            ->assertSee('passkey-unlock.svg')
            ->assertSee('Sign in with a passkey');

        $this->createPasskey()->assertOk()->assertJson(['redirect' => route('security.two-factor.recovery')]);

        $member->refresh();
        $this->assertSame([TwoFactorMethod::Passkey], $member->twoFactorMethods());
        $this->assertSame('Work laptop', $member->passkeys()->sole()->name);
        $this->assertNull($member->two_factor_secret);
        $this->assertCount(8, $member->recoveryCodes());

        $this->get('/member')->assertRedirect(route('security.two-factor'));
        $this->post(route('security.two-factor.finish'), ['saved' => '1'])->assertRedirect(route('member.dashboard'));
        $this->assertSame(['method' => 'passkey'], AuditLog::where('user_id', $member->id)->where('action', 'mfa_enrolled')->sole()->details);

        // Signing in: the passkey alone, no password and no code.
        $this->post(route('nova.logout'));
        $this->assertGuest();

        $this->signInWithPasskey($member)->assertOk()->assertJson(['redirect' => route('member.dashboard')]);
        $this->assertAuthenticatedAs($member);
        $this->get('/member')->assertOk();
        $this->assertSame(1, AuditLog::where('user_id', $member->id)->where('action', 'login')->count());
        $this->assertNotNull($member->passkeys()->sole()->last_used_at);
    }

    public function test_a_passkey_answer_to_another_challenge_is_refused(): void
    {
        $member = $this->member(withTwoFactor: false);

        $this->freshlySignedIn($member);

        $stale = $this->postJson(route('security.two-factor.passkey.options'))->json('options');
        $this->postJson(route('security.two-factor.passkey.options'))->assertOk();

        $this->postJson(route('security.two-factor.passkey.store'), ['name' => 'Laptop', 'credential' => $this->passkeyAttestation($stale)])
            ->assertStatus(422);

        $this->assertFalse($member->fresh()->hasPasskey());

        // The same at sign-in: an answer signed for an earlier challenge does not sign anyone in.
        $this->createPasskey()->assertOk();
        $this->post(route('security.two-factor.finish'), ['saved' => '1']);
        $this->post(route('nova.logout'));

        $stale = $this->getJson(route('security.passkey.options'))->json('options');
        $this->getJson(route('security.passkey.options'))->assertOk();

        $this->postJson(route('security.passkey.login'), ['credential' => $this->passkeyAssertion($stale, $member->getPasskeyUserHandle())])
            ->assertStatus(422)
            ->assertJsonValidationErrors('credential');
        $this->assertGuest();
    }

    public function test_the_passkey_pages_need_a_fresh_password(): void
    {
        $member = $this->member(withTwoFactor: false);

        $this->actingAs($member)->withSession([TwoFactorSetupController::FRESH_LOGIN_KEY => time() - 1000]);

        $this->get(route('security.two-factor.passkey'))->assertRedirect(route('security.two-factor'));
        $this->postJson(route('security.two-factor.passkey.options'))->assertStatus(409)->assertJson(['redirect' => route('security.two-factor')]);
        $this->assertFalse($member->fresh()->hasPasskey());
    }

    public function test_a_disabled_account_cannot_sign_in_with_its_passkey(): void
    {
        $member = $this->member(withTwoFactor: false);

        $this->freshlySignedIn($member);
        $this->createPasskey()->assertOk();
        $this->post(route('security.two-factor.finish'), ['saved' => '1']);
        $this->post(route('nova.logout'));

        AccountAccess::disable($member);

        $this->signInWithPasskey($member)->assertStatus(422)->assertJsonValidationErrors('credential');
        $this->assertGuest();
    }

    public function test_a_password_alone_does_not_sign_in_someone_with_emailed_codes(): void
    {
        Notification::fake();

        $member = $this->withEmailCodes($this->member(withTwoFactor: false));
        app(GenerateNewRecoveryCodes::class)($member);

        $this->signInWithPassword($member)->assertOk()->assertJson(['redirect' => route('security.sign-in')]);
        $this->assertGuest();

        $code = $this->emailedCode($member);

        $this->get(route('security.sign-in'))
            ->assertOk()
            ->assertSee('6-digit code')
            ->assertSee('Use a recovery code')
            ->assertDontSee($member->email)
            ->assertDontSee('Sign in with a passkey');

        $wrong = $code === '000000' ? '000001' : '000000';

        $this->post(route('security.sign-in.verify'), ['code' => $wrong])
            ->assertRedirect(route('security.sign-in'))
            ->assertSessionHasErrors('code');
        $this->assertGuest();
        // Nobody is signed in yet: the entry names the account as its subject.
        $this->assertSame(1, AuditLog::where('action', 'mfa_challenge_failed')->where('resource_id', $member->id)->count());

        $this->post(route('security.sign-in.verify'), ['code' => $code])->assertRedirect(route('member.dashboard'));
        $this->assertAuthenticatedAs($member);
        $this->get('/member')->assertOk();

        // The pending login is used up.
        $this->post(route('nova.logout'));
        $this->get(route('security.sign-in'))->assertRedirect(url('/nova/login'));
        $this->post(route('security.sign-in.verify'), ['code' => $code])->assertRedirect(url('/nova/login'));
        $this->assertGuest();
    }

    public function test_a_recovery_code_signs_in_once_at_the_second_step(): void
    {
        Notification::fake();

        $member = $this->withEmailCodes($this->member(withTwoFactor: false));
        app(GenerateNewRecoveryCodes::class)($member);
        $recoveryCode = $member->fresh()->recoveryCodes()[0];

        $this->signInWithPassword($member);

        $this->get(route('security.sign-in', ['recovery' => 1]))->assertOk()->assertSee('Recovery code');

        $this->post(route('security.sign-in.verify'), ['recovery_code' => 'not-a-code'])
            ->assertRedirect(route('security.sign-in', ['recovery' => 1]))
            ->assertSessionHasErrors('recovery_code');
        $this->assertGuest();

        $this->post(route('security.sign-in.verify'), ['recovery_code' => $recoveryCode])->assertRedirect(route('member.dashboard'));
        $this->assertAuthenticatedAs($member);
        $this->assertNotContains($recoveryCode, $member->fresh()->recoveryCodes());
        $this->assertCount(8, $member->fresh()->recoveryCodes());
    }

    public function test_a_password_alone_does_not_sign_in_someone_whose_method_is_a_passkey(): void
    {
        Notification::fake();

        $member = $this->member(withTwoFactor: false);

        $this->freshlySignedIn($member);
        $this->createPasskey()->assertOk();
        $this->post(route('security.two-factor.finish'), ['saved' => '1']);
        $this->post(route('nova.logout'));

        $this->signInWithPassword($member)->assertOk()->assertJson(['redirect' => route('security.sign-in')]);
        $this->assertGuest();
        Notification::assertNothingSent();

        $this->get(route('security.sign-in'))
            ->assertOk()
            ->assertSee('this account signs in with a passkey')
            ->assertSee('Sign in with a passkey')
            ->assertDontSee('6-digit code');

        // Nothing to guess here: a code is not accepted for an account without emailed codes.
        $this->post(route('security.sign-in.verify'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->signInWithPasskey($member)->assertOk();
        $this->assertAuthenticatedAs($member);
    }

    public function test_the_authenticator_app_keeps_its_own_code_page_and_offers_the_other_ways(): void
    {
        $member = $this->member();

        $this->signInWithPassword($member)->assertOk()->assertJson(['two_factor' => true]);
        $this->assertGuest();

        // Only the app: the portal's second step has nothing to add.
        $this->get(route('security.sign-in'))->assertRedirect(route('nova.two-factor.login'));

        $this->withEmailCodes($member);
        $this->get(route('security.sign-in'))
            ->assertOk()
            ->assertSee('Use the code from your authenticator app')
            ->assertSee('Send a new code');

        $code = app(Google2FA::class)->getCurrentOtp(decrypt($member->two_factor_secret));
        $this->postJson('/nova/user-security/two-factor-challenge', ['code' => $code])->assertOk();
        $this->assertAuthenticatedAs($member);
    }

    public function test_nobody_reaches_the_second_step_without_a_right_password(): void
    {
        $member = $this->withEmailCodes($this->member(withTwoFactor: false));

        $this->get(route('security.sign-in'))->assertRedirect(url('/nova/login'));
        $this->post(route('security.sign-in.verify'), ['code' => '123456'])->assertRedirect(url('/nova/login'));
        $this->post(route('security.sign-in.resend'))->assertRedirect(url('/nova/login'));

        $this->postJson('/nova/login', ['email' => $member->email, 'password' => 'wrong'])->assertStatus(422);
        $this->get(route('security.sign-in'))->assertRedirect(url('/nova/login'));
        $this->assertGuest();
    }

    public function test_a_second_method_is_added_without_new_recovery_codes(): void
    {
        Notification::fake();

        $member = $this->member();
        $codes = $member->recoveryCodes();

        $this->freshlySignedIn($member)->get(route('security.two-factor'))
            ->assertOk()
            ->assertSee('Your sign-in methods')
            ->assertSee('Add this method')
            ->assertSee('Back to the portal')
            ->assertDontSee('value="app"', false)
            ->assertSee('value="passkey"', false)
            ->assertSee('value="email"', false);

        // The app is on already.
        $this->post(route('security.two-factor.start'), ['method' => 'app'])->assertRedirect(route('security.two-factor'));

        $this->createPasskey('Phone')->assertOk()->assertJson(['redirect' => route('security.two-factor')]);

        $this->post(route('security.two-factor.start'), ['method' => 'email']);
        $this->post(route('security.two-factor.email.confirm'), ['code' => $this->emailedCode($member)])
            ->assertRedirect(route('security.two-factor'))
            ->assertSessionHas('status', 'Emailed code added.');

        $member->refresh();
        $this->assertSame([TwoFactorMethod::Passkey, TwoFactorMethod::App, TwoFactorMethod::Email], $member->twoFactorMethods());
        $this->assertSame($codes, $member->recoveryCodes());
        $this->get('/member')->assertOk();

        $this->get(route('security.two-factor'))->assertOk()->assertSee('Phone')->assertSee('Add another passkey');
    }

    public function test_adding_the_app_to_a_passkey_account_keeps_the_saved_recovery_codes(): void
    {
        $member = $this->member(withTwoFactor: false);

        $this->freshlySignedIn($member);
        $this->createPasskey()->assertOk();
        $this->post(route('security.two-factor.finish'), ['saved' => '1']);

        $codes = $member->fresh()->recoveryCodes();

        $this->withSession([TwoFactorSetupController::FRESH_LOGIN_KEY => time()])
            ->post(route('security.two-factor.start'), ['method' => 'app'])
            ->assertRedirect(route('security.two-factor.scan'));

        $this->assertSame($codes, $member->fresh()->recoveryCodes());

        $code = app(Google2FA::class)->getCurrentOtp(decrypt($member->fresh()->two_factor_secret));

        $this->post(route('security.two-factor.confirm'), ['code' => $code])
            ->assertRedirect(route('security.two-factor'))
            ->assertSessionHas('status', 'Authenticator app added.');

        $this->assertTrue($member->fresh()->hasAuthenticatorApp());
        $this->assertSame($codes, $member->fresh()->recoveryCodes());
    }

    public function test_the_last_method_cannot_be_removed(): void
    {
        $appOnly = $this->member();

        $this->freshlySignedIn($appOnly)->post(route('security.two-factor.remove', 'app'))
            ->assertRedirect(route('security.two-factor'))
            ->assertSessionHasErrorsIn('remove', 'method');
        $this->assertTrue($appOnly->fresh()->hasAuthenticatorApp());

        $emailOnly = $this->withEmailCodes($this->member(withTwoFactor: false));

        $this->freshlySignedIn($emailOnly)->post(route('security.two-factor.remove', 'email'))
            ->assertSessionHasErrorsIn('remove', 'method');
        $this->assertTrue($emailOnly->fresh()->hasEmailCodes());

        $this->get(route('security.two-factor'))->assertOk()->assertSee('Your account has basic protection only.');

        $passkeyOnly = $this->member(withTwoFactor: false);

        $this->freshlySignedIn($passkeyOnly);
        $this->createPasskey()->assertOk();
        $this->post(route('security.two-factor.finish'), ['saved' => '1']);

        $this->withSession([TwoFactorSetupController::FRESH_LOGIN_KEY => time()])
            ->post(route('security.two-factor.passkey.remove', $passkeyOnly->passkeys()->sole()))
            ->assertSessionHasErrorsIn('remove', 'method');
        $this->assertTrue($passkeyOnly->fresh()->hasPasskey());

        $this->post(route('security.two-factor.remove', 'passkey'))->assertNotFound();
        $this->post(route('security.two-factor.remove', 'sms'))->assertNotFound();
    }

    public function test_one_of_two_methods_can_be_removed_and_the_recovery_codes_stay(): void
    {
        $member = $this->withEmailCodes($this->member());
        $codes = $member->recoveryCodes();

        $this->freshlySignedIn($member)->post(route('security.two-factor.remove', 'app'))
            ->assertRedirect(route('security.two-factor'))
            ->assertSessionHas('status', 'Authenticator app removed.');

        $member->refresh();
        $this->assertSame([TwoFactorMethod::Email], $member->twoFactorMethods());
        $this->assertNull($member->two_factor_secret);
        $this->assertSame($codes, $member->recoveryCodes());
        $this->assertSame(['method' => 'app'], AuditLog::where('user_id', $member->id)->where('action', 'mfa_disabled')->sole()->details);
        $this->get('/member')->assertOk();
    }

    public function test_removing_a_method_later_in_the_session_asks_for_the_password(): void
    {
        $member = $this->withEmailCodes($this->member());
        $member->forceFill(['password' => 'correct-password'])->save();

        $this->actingAs($member)->withSession([TwoFactorSetupController::FRESH_LOGIN_KEY => time() - 1000]);

        $this->get(route('security.two-factor'))->assertOk()->assertSee('Your password');

        $this->post(route('security.two-factor.remove', 'email'))->assertSessionHasErrorsIn('remove', 'password');
        $this->post(route('security.two-factor.remove', 'email'), ['password' => 'wrong'])->assertSessionHasErrorsIn('remove', 'password');
        $this->assertTrue($member->fresh()->hasEmailCodes());

        $this->post(route('security.two-factor.remove', 'email'), ['password' => 'correct-password'])
            ->assertRedirect(route('security.two-factor'));
        $this->assertFalse($member->fresh()->hasEmailCodes());
    }

    public function test_someone_elses_passkey_cannot_be_removed(): void
    {
        $owner = $this->member();

        $this->freshlySignedIn($owner);
        $this->createPasskey()->assertOk();

        $other = $this->withEmailCodes($this->member());

        $this->freshlySignedIn($other)->post(route('security.two-factor.passkey.remove', $owner->passkeys()->sole()))->assertNotFound();
        $this->assertTrue($owner->fresh()->hasPasskey());

        // Its owner can: the app is still there.
        $this->freshlySignedIn($owner)->post(route('security.two-factor.passkey.remove', $owner->passkeys()->sole()))
            ->assertRedirect(route('security.two-factor'));
        $this->assertFalse($owner->fresh()->hasPasskey());
    }

    public function test_staff_set_up_a_passkey_and_see_their_methods_in_the_profile_of_the_member_area(): void
    {
        $staff = $this->staff(Role::MembershipCoordinator, withTwoFactor: false);

        $this->freshlySignedIn($staff);
        $this->createPasskey()->assertOk();
        $this->post(route('security.two-factor.finish'), ['saved' => '1'])->assertRedirect(url('/nova'));
        $this->get('/nova/dashboards/main')->assertOk();

        $member = $this->withEmailCodes($this->member(withTwoFactor: false));

        $this->actingAs($member)->get(route('member.profile'))
            ->assertOk()
            ->assertSee('Emailed code')
            ->assertSee('Basic protection')
            ->assertSee('Add or remove a method');
    }
}
