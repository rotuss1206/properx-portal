<?php

namespace Tests\Feature\Agencies;

use App\Enums\AgencyStatus;
use App\Enums\AgencyTier;
use App\Enums\InviteStatus;
use App\Enums\RateType;
use App\Enums\Role;
use App\Models\Agency;
use App\Models\MemberProfile;
use App\Models\User;
use App\Notifications\AgencyActivationInvite;
use App\Notifications\AgencyBankPaymentFailed;
use App\Notifications\AgencyEnrolledStaff;
use App\Notifications\AgencyEnrollmentContinueLink;
use App\Notifications\AgencyInvitationEmail;
use App\Notifications\AgencyMail;
use App\Notifications\AgencyMembershipCanceled;
use App\Notifications\AgencyOwnerWelcome;
use App\Notifications\AgencyPaymentFailed;
use App\Notifications\AgencyPeopleAdded;
use App\Notifications\AgencyWelcome;
use App\Notifications\Member\AgencyEndingAtRenewal;
use App\Notifications\Member\AgencyInvitationNotice;
use App\Notifications\Member\AgencyMembershipEnded;
use App\Notifications\Member\AgencyRemovalScheduled;
use App\Notifications\Member\LicenseNeedsAttention;
use App\Notifications\Member\MembershipExpired;
use App\Notifications\Member\MovedToAgency;
use App\Notifications\Member\PaymentOverdueReminder;
use App\Notifications\Member\RenewalReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * The agency emails' own frame (App\Notifications\AgencyMail; Figma 13:221): every agency email uses it, members'
 * other emails keep the portal's; the footer's phone and postal address; first names only, no one else's name.
 */
class AgencyMailFrameTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private MemberProfile $person;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        config(['portal.member_area.enabled' => true, 'portal.registration.individual_url' => 'https://properx.test/apply']);

        $this->agency = Agency::factory()->create([
            'legal_name' => 'Lone Star Benefits LLC',
            'tier' => AgencyTier::Agency,
            'rate_type' => RateType::Founding,
            'status' => AgencyStatus::Active,
            'paid_through_at' => now()->addMonths(6),
        ]);
        $this->principal = $this->agencyUser(['first_name' => 'Dana', 'last_name' => 'Whitfield'], InviteStatus::AccountActive);
        $this->agency->update(['principal_user_id' => $this->principal->id]);
        $this->person = $this->agencyUser(['first_name' => 'Marcus', 'last_name' => 'Reyes', 'license_verification_note' => 'The NPN does not match the state.'])->memberProfile;
        $this->agency->refresh()->syncHeadcount();
        $this->principal->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function agencyUser(array $attributes, InviteStatus $invite = InviteStatus::Invited): User
    {
        $user = User::factory()->withTwoFactor()->create()->assignRole(Role::Member->value);
        MemberProfile::factory()->inAgency($this->agency, $invite)->for($user)->create($attributes);

        return $user->load('memberProfile');
    }

    /**
     * @return array{html: string, text: string}
     */
    private function render(MailMessage $mail): array
    {
        $markdown = app(Markdown::class)->theme($mail->theme ?? 'default');

        return [
            'html' => (string) $markdown->render($mail->markdown, $mail->data()),
            'text' => (string) $markdown->renderText($mail->markdown, $mail->data()),
        ];
    }

    /**
     * Every agency email with the person it goes to.
     *
     * @return array<string, array{0: Notification, 1: User}>
     */
    private function agencyEmails(): array
    {
        $receipt = ['subtotal' => 47700, 'surcharge' => 1383, 'total' => 49083, 'tier' => 'agency_2to9', 'rate_type' => 'founding', 'headcount' => 3, 'rate' => 15900];
        $lines = [['description' => 'Remaining time on 1 × ProPerX Agency Membership', 'amount' => 7950]];
        $date = now()->addMonths(6)->toDateString();
        $staff = $this->staff(Role::MembershipCoordinator);

        return [
            'welcome' => [new AgencyWelcome('token', now()->addDays(14), $receipt, now()->addYear()), $this->principal],
            'welcome, activated' => [new AgencyWelcome(null, null, $receipt, now()->addYear()), $this->principal],
            'activation invite' => [new AgencyActivationInvite('Dana', 'Lone Star Benefits LLC'), $this->principal],
            'bank payment failed, activation' => [new AgencyBankPaymentFailed('https://portal.test/member/agency/activate', activation: true), $this->principal],
            'staff, activated' => [new AgencyEnrolledStaff($this->agency->id, activated: true), $staff],
            'owner welcome' => [new AgencyOwnerWelcome('Dana'), $this->principal],
            'invitation' => [new AgencyInvitationEmail('token', now()->addDays(14)), $this->person->user],
            'reminder day 3' => [new AgencyInvitationEmail('token', now()->addDays(11), true, 3), $this->person->user],
            'reminder day 7' => [new AgencyInvitationEmail('token', now()->addDays(7), true, 7), $this->person->user],
            'staff' => [new AgencyEnrolledStaff($this->agency->id), $staff],
            'payment failed' => [new AgencyPaymentFailed('https://invoice.stripe.test/i/1'), $this->principal],
            'people added' => [new AgencyPeopleAdded(3, 'agency_2to9', false, 15900, $lines, 7950, 231, 8181, $date, 'Visa credit card ending 4242'), $this->principal],
            'bank failed' => [new AgencyBankPaymentFailed('https://portal.test/join/agency/continue/x'), $this->principal],
            'continue link' => [new AgencyEnrollmentContinueLink('https://portal.test/join/agency/continue/x'), $this->principal],
            'canceled' => [new AgencyMembershipCanceled($this->agency->id, AgencyMembershipCanceled::NOW), $this->principal],
            'ending at renewal' => [new AgencyEndingAtRenewal($date), $this->person->user],
            'invitation notice' => [new AgencyInvitationNotice(AgencyInvitationNotice::NOT_ACCEPTED, [$this->person->id]), $this->principal],
            'membership ended' => [new AgencyMembershipEnded, $this->person->user],
            'removal scheduled' => [new AgencyRemovalScheduled($date), $this->person->user],
            'license, principal' => [new LicenseNeedsAttention($this->person->id, LicenseNeedsAttention::AGENCY, true), $this->principal],
            'moved to agency' => [new MovedToAgency, $this->person->user],
            'renewal' => [new RenewalReminder(RenewalReminder::AGENCY, 14, $date, ['people' => 3, 'tier' => 'Agency', 'amount' => 47700, 'method' => 'Visa ending 4242']), $this->principal],
            'expired' => [new MembershipExpired(RenewalReminder::AGENCY), $this->principal],
            'overdue' => [new PaymentOverdueReminder(RenewalReminder::AGENCY, $date), $this->principal],
        ];
    }

    public function test_every_agency_email_has_the_agency_frame_and_no_one_else_s_name(): void
    {
        foreach ($this->agencyEmails() as $name => [$notification, $to]) {
            $mail = $notification->toMail($to);
            $this->assertSame(AgencyMail::THEME, $mail->theme, $name);
            $this->assertSame(AgencyMail::TEMPLATE, $mail->markdown, $name);

            ['html' => $html, 'text' => $text] = $this->render($mail);

            $this->assertStringContainsString('src="cid:properx-white-logo"', $html, $name);
            $this->assertStringNotContainsString('cid:properx-logo"', $html, $name);
            $this->assertSame(1, preg_match_all('/<img\b/i', $html), $name);
            $this->assertStringContainsString('#163c6d', $html, "{$name}: theme inlined");
            $this->assertStringContainsString('#f5c02e', $html, "{$name}: yellow button");
            $this->assertStringNotContainsString('© '.date('Y'), $html, $name);
            $this->assertStringContainsString('ProPerX Alliance', $text, $name);
            $this->assertStringNotContainsString('<td', $text, "{$name}: plain text");

            // The reader's own first name at most; never another person's or the agency's name, nor any surname.
            // The activation invite names the agency (staff set it up; AgencyActivationInvite).
            $names = $notification instanceof AgencyActivationInvite ? ['Whitfield', 'Reyes'] : ['Whitfield', 'Reyes', 'Lone Star'];
            foreach ([...$names, $this->person->user->email] as $private) {
                $this->assertStringNotContainsString($private, $mail->subject.$html.$text, "{$name}: {$private}");
            }

            if ($to->isNot($this->principal)) {
                $this->assertStringNotContainsString('Dana', $html.$text, $name);
            }
            if ($to->isNot($this->person->user)) {
                $this->assertStringNotContainsString('Marcus', $html.$text, $name);
            }

            // Staff need no phone line; the client's welcome has its own contact block and signature.
            $contact = $notification instanceof AgencyEnrolledStaff || $notification instanceof AgencyOwnerWelcome ? 0 : 1;
            $this->assertSame($contact, substr_count($html, 'Questions? Call 888-388-1720'), $name);
        }
    }

    public function test_the_footer_shows_the_postal_address_only_when_set(): void
    {
        $mail = (new AgencyMembershipEnded)->toMail($this->person->user);

        config(['portal.brand.mailing_address' => '']);
        ['html' => $html] = $this->render($mail);
        $this->assertStringContainsString('<p style="', $html);
        $this->assertMatchesRegularExpression('#>ProPerX Alliance</p>#', $html);

        config(['portal.brand.mailing_address' => '123 Main St, Medina, OH 44256']);
        ['html' => $html, 'text' => $text] = $this->render($mail);
        $this->assertStringContainsString('ProPerX Alliance · 123 Main St, Medina, OH 44256', $html);
        $this->assertStringContainsString('ProPerX Alliance · 123 Main St, Medina, OH 44256', $text);
    }

    public function test_figma_s_blocks_heading_box_and_button(): void
    {
        $emails = $this->agencyEmails();
        $html = fn (string $name) => $this->render($emails[$name][0]->toMail($emails[$name][1]))['html'];

        $this->assertStringContainsString('Your agency is enrolled, Dana.', $html('welcome'));
        $this->assertStringContainsString('each of the other 2 people', $html('welcome'));
        $this->assertStringContainsString('Your agency added you to ProPerX Alliance.', $html('invitation'));
        $this->assertStringContainsString('3 days ago', $html('reminder day 3'));
        $this->assertStringNotContainsString('principal know', $html('reminder day 3'));
        $this->assertStringContainsString('We’ve let your agency’s principal know.', $html('reminder day 7'));
        $this->assertStringContainsString('3 people added', $html('people added'));
        $this->assertStringContainsString('Paid · Visa credit card ending 4242', $html('people added'));
        $this->assertStringContainsString('We couldn’t verify a license on your roster.', $html('license, principal'));
        $this->assertStringContainsString('Your membership renews in 14 days.', $html('renewal'));

        $this->assertSame('Fix details', $emails['license, principal'][0]->toMail($this->principal)->actionText);
        $this->assertSame(route('member.agency'), $emails['license, principal'][0]->toMail($this->principal)->actionUrl);
        $this->assertSame('https://properx.test/apply', $emails['membership ended'][0]->toMail($this->person->user)->actionUrl);
        $this->assertSame('Review renewal', $emails['renewal'][0]->toMail($this->principal)->actionText);
    }

    public function test_members_other_emails_keep_the_portal_frame(): void
    {
        $individual = $this->member();

        foreach ([
            new RenewalReminder(RenewalReminder::INDIVIDUAL, 14, now()->addDays(14)->toDateString(), ['amount' => 19900]),
            new MembershipExpired(RenewalReminder::INDIVIDUAL),
            new PaymentOverdueReminder(RenewalReminder::INDIVIDUAL, now()->addWeek()->toDateString()),
            new LicenseNeedsAttention($individual->memberProfile->id, LicenseNeedsAttention::OWN, true),
        ] as $notification) {
            $mail = $notification->toMail($individual);
            $this->assertNull($mail->theme, $notification::class);
            $this->assertSame('notifications::email', $mail->markdown, $notification::class);
            $this->assertStringContainsString('src="cid:properx-logo"', $this->render($mail)['html']);
        }
    }

    public function test_the_white_logo_travels_inside_the_message(): void
    {
        config(['mail.default' => 'array']);

        $this->person->user->notify(new AgencyMembershipEnded);

        $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $inline = collect($sent->getAttachments())->filter(fn ($part) => $part->getDisposition() === 'inline')->values();

        $this->assertCount(1, $inline);
        $this->assertSame(file_get_contents(public_path('portal/img/logo-white@2x.png')), $inline[0]->getBody());
    }
}
