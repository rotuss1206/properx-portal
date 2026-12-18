<?php

namespace Tests\Feature\Member;

use App\Enums\DeliveryStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReminderType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\MemberSetupLink;
use App\Models\ReminderLog;
use App\Models\User;
use App\Notifications\MemberSetupReminder;
use App\Services\Members\MemberSetupLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * app:send-setup-reminders: individual members who never signed in or have no two-factor method,
 * three reminders at most, a week apart, and nothing while it is switched off.
 */
class SetupRemindersTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        config(['portal.member_setup.reminders_enabled' => true, 'portal.member_area.enabled' => true]);
        Notification::fake();
    }

    private function joined(int $daysAgo, bool $signedIn = false, bool $withTwoFactor = false): User
    {
        $member = $this->member(withTwoFactor: $withTwoFactor);
        $member->forceFill(['created_at' => now()->subDays($daysAgo), 'last_login_at' => $signedIn ? now()->subDays($daysAgo) : null])->save();
        $member->memberProfile->update(['first_name' => 'Morgan']);

        return $member;
    }

    private function remindersRun(string $options = ''): PendingCommand
    {
        return $this->artisan(trim('app:send-setup-reminders '.$options))->assertSuccessful();
    }

    public function test_nothing_goes_while_it_is_off_and_a_dry_run_only_counts(): void
    {
        config(['portal.member_setup.reminders_enabled' => false]);
        $this->joined(30);

        $this->remindersRun()->expectsOutputToContain('off')->run();
        $this->remindersRun('--dry-run')->expectsOutputToContain('due now: 1. Nothing was sent.')->run();

        Notification::assertNothingSent();
        $this->assertSame(0, ReminderLog::count());
        $this->assertSame(0, MemberSetupLink::count());
    }

    public function test_someone_who_never_signed_in_gets_a_working_link_three_times_a_week_apart(): void
    {
        $member = $this->joined(2);

        $this->remindersRun()->run();
        Notification::assertNothingSent();

        $this->travel(1)->days();
        $this->remindersRun()->run();
        $this->remindersRun()->run();
        Notification::assertSentToTimes($member, MemberSetupReminder::class, 1);

        $mail = Notification::sent($member, MemberSetupReminder::class)->last()->toMail($member);
        $this->assertSame('Hello Morgan,', $mail->greeting);
        $this->assertStringContainsString('alliance benefits', implode(' ', $mail->introLines));
        $this->get($mail->actionUrl)->assertOk()->assertSee('Set up your account');
        $this->assertTrue(AuditLog::where('action', 'member_setup_link_sent')->sole()->details['reminder']);

        foreach ([2, 3, 3] as $sent) {
            $this->travel(7)->days();
            $this->remindersRun()->run();
            Notification::assertSentToTimes($member, MemberSetupReminder::class, $sent);
        }

        $this->assertSame(
            ReminderType::setup(),
            ReminderLog::query()->where('user_id', $member->id)->orderBy('id')->get()->pluck('reminder_type')->all(),
        );
        $this->assertSame('Account set-up reminder 3', ReminderType::AccountSetup3->label());
    }

    public function test_someone_without_two_factor_is_sent_to_the_sign_in_page(): void
    {
        $member = $this->joined(10, signedIn: true);

        $this->remindersRun()->run();

        $mail = Notification::sent($member, MemberSetupReminder::class)->sole()->toMail($member);
        $this->assertStringEndsWith('/login', $mail->actionUrl);
        $this->assertStringContainsString('two-factor', implode(' ', $mail->introLines));
        $this->assertSame(0, MemberSetupLink::count());
    }

    public function test_it_leaves_everyone_else_alone(): void
    {
        $this->joined(30, signedIn: true, withTwoFactor: true);
        $this->joined(30)->forceFill(['disabled_at' => now()])->save();
        $this->joined(30)->memberProfile->forceFill(['payment_status' => PaymentStatus::Canceled, 'paid_through_at' => null])->save();
        $this->agency(2)->members->each(fn ($profile) => $profile->user->forceFill([
            'created_at' => now()->subDays(30), 'last_login_at' => null, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null,
        ])->save());
        $this->staff(Role::MembershipCoordinator, withTwoFactor: false)->forceFill(['created_at' => now()->subDays(30)])->save();

        // Staff sent this one a link two days ago: not replaced.
        $recent = $this->joined(30);
        app(MemberSetupLinks::class)->send($recent->memberProfile);
        $this->travel(2)->days();

        $this->remindersRun()->run();

        Notification::assertSentTimes(MemberSetupReminder::class, 0);
        $this->assertSame(0, ReminderLog::count());
    }

    public function test_a_failed_email_is_logged_and_the_next_member_still_gets_theirs(): void
    {
        $failing = $this->joined(10);
        $other = $this->joined(10);

        $this->mock(MemberSetupLinks::class)->shouldReceive('send')->twice()
            ->andReturnUsing(fn ($profile) => $profile->user_id === $failing->id
                ? throw new \RuntimeException('mail down')
                : new MemberSetupLink);

        $this->artisan('app:send-setup-reminders')->assertFailed();

        $this->assertSame(DeliveryStatus::Failed, $failing->reminderLogs()->sole()->delivery_status);
        $this->assertSame(DeliveryStatus::Sent, $other->reminderLogs()->sole()->delivery_status);
    }
}
