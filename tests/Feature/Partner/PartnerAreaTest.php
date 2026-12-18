<?php

namespace Tests\Feature\Partner;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\MemberProfile;
use App\Models\PartnerCode;
use App\Models\PartnerOptIn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * The partner area (/partner): who gets in, what a partner sees of its agents (last name and
 * first initial, its own only), the monthly report, the share kit, the account page, and staff's
 * view of a partner's results.
 */
class PartnerAreaTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private PartnerCode $partner;

    private User $login;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        config(['portal.partner_area.enabled' => true]);

        $this->partner = PartnerCode::factory()->create(['code' => 'BOOST', 'partner_name' => 'Boost Marketing FMO']);
        $this->login = $this->partnerLogin($this->partner);
    }

    private function optIn(PartnerCode $partner, string $first, string $last, string $email, ?string $at = null): PartnerOptIn
    {
        return PartnerOptIn::create([
            'partner_code_id' => $partner->id,
            'first_name' => $first,
            'last_name' => $last,
            'email_index' => PartnerOptIn::emailIndex($email),
            'opted_in_at' => $at ?? now(),
        ]);
    }

    private function creditedMember(PartnerCode $partner, string $first, string $last): MemberProfile
    {
        $profile = $this->member()->memberProfile;
        $profile->update(['first_name' => $first, 'last_name' => $last]);
        $profile->creditPartner($partner);

        return $profile;
    }

    // Access

    public function test_while_off_the_area_does_not_exist(): void
    {
        config(['portal.partner_area.enabled' => false]);

        $this->get('/partner')->assertNotFound();
        $this->actingAs($this->login)->get('/partner')->assertNotFound();
        $this->actingAs($this->login)->get('/partner/share-kit')->assertNotFound();
    }

    public function test_a_partner_login_gets_in_and_guests_are_sent_to_sign_in(): void
    {
        $this->get('/partner')->assertRedirect();
        $this->assertGuest();

        $this->actingAs($this->login)->get('/partner')
            ->assertOk()
            ->assertSee('Boost Marketing FMO')
            ->assertSee('Code BOOST');
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function staffRoles(): array
    {
        return array_combine(
            array_map(fn (Role $role) => $role->value, Role::staff()),
            array_map(fn (Role $role) => [$role], Role::staff()),
        );
    }

    #[DataProvider('staffRoles')]
    public function test_staff_are_sent_to_nova(Role $role): void
    {
        $this->actingAs($this->staff($role))->get('/partner')->assertRedirect('/nova');
    }

    public function test_members_and_logins_without_a_partner_are_refused(): void
    {
        $this->actingAs($this->member())->get('/partner')->assertForbidden();

        $orphan = User::factory()->withTwoFactor()->create()->assignRole(Role::Partner->value);
        $this->actingAs($orphan)->get('/partner')->assertForbidden();
    }

    public function test_two_factor_setup_comes_first(): void
    {
        $this->actingAs($this->partnerLogin($this->partner, withTwoFactor: false))
            ->get('/partner')
            ->assertRedirect(route('security.two-factor'));
    }

    public function test_nova_and_the_member_area_are_closed_to_partner_logins(): void
    {
        config(['portal.member_area.enabled' => true]);

        $this->actingAs($this->login)->get('/nova/dashboards/main')->assertRedirect(route('partner.dashboard'));
        $this->actingAs($this->login)->getJson('/nova-api/partner-codes')->assertForbidden();
        $this->actingAs($this->login)->get('/member')->assertForbidden();
    }

    // Dashboard

    public function test_opt_ins_are_left_out_until_they_are_reported(): void
    {
        $this->optIn($this->partner, 'Zebediah', 'Alvarez', 'zebediah.alvarez@example.test');
        $this->creditedMember($this->partner, 'Quillon', 'Chu');

        $this->actingAs($this->login)->get('/partner')
            ->assertOk()
            ->assertSee('Joined as members')
            ->assertSee('1 to date')
            ->assertDontSee('Opted in')
            ->assertDontSee('opted in');
    }

    public function test_after_open_enrollment_the_dashboard_names_the_life_event_route(): void
    {
        $this->travelTo('2026-12-21 12:00:00');

        $this->actingAs($this->login)->get('/partner')
            ->assertOk()
            ->assertSee('Open enrollment ended December 20, 2026.')
            ->assertSee('Members can still enroll after a qualifying life event')
            ->assertDontSee('Open now');
    }

    public function test_the_dashboard_shows_counts_and_never_a_name(): void
    {
        config(['portal.partner_area.opt_ins' => true]);
        $this->travelTo('2026-12-14 12:00:00');

        $this->optIn($this->partner, 'Zebediah', 'Alvarez', 'zebediah.alvarez@example.test');
        $this->optIn($this->partner, 'Tom', 'Brennan', 'tom.brennan@example.test', now()->subMonthNoOverflow()->toDateTimeString());
        $this->creditedMember($this->partner, 'Quillon', 'Chu');

        $this->actingAs($this->login)->get('/partner')
            ->assertOk()
            ->assertSee('Month by month')
            ->assertSee('names and member details are not shown here')
            ->assertSee('2 to date')            // opted in
            ->assertSee('1 to date')            // joined
            ->assertSee('Open now')             // group health
            ->assertSee('Open enrollment runs through December 20, 2026. Coverage starts January 1, 2027.')
            ->assertSee('a qualifying life event')
            ->assertSee('aria-controls="ppx-help-menu"', false) // help panel in the header
            ->assertDontSee('Zebediah')
            ->assertDontSee('Alvarez')
            ->assertDontSee('Brennan')
            ->assertDontSee('Quillon')
            ->assertDontSee('Chu')
            ->assertDontSee('zebediah.alvarez@example.test')
            ->assertDontSee('$');
    }

    public function test_a_partner_never_sees_another_partners_agents(): void
    {
        $other = PartnerCode::factory()->create(['code' => 'ACME']);
        $this->optIn($other, 'Olive', 'Zimmer', 'olive@example.test');
        $this->creditedMember($other, 'Quinn', 'Yardley');

        $this->actingAs($this->login)->get('/partner')
            ->assertOk()
            ->assertDontSee('Zimmer')
            ->assertDontSee('Yardley');
    }

    public function test_a_paused_partner_still_sees_its_results_with_a_notice(): void
    {
        $this->partner->update(['active' => false]);

        $this->actingAs($this->login->fresh())->get('/partner')
            ->assertOk()
            ->assertSee('Your partner link is paused.');
    }

    // Monthly report

    public function test_the_monthly_report_downloads_as_a_pdf_and_is_audited(): void
    {
        $this->optIn($this->partner, 'Maria', 'Alvarez', 'maria.alvarez@example.test');
        $month = now(config('portal.schedule_timezone'))->format('Y-m');

        $response = $this->actingAs($this->login)->get("/partner/report/{$month}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString("ProPerX-boost-report-{$month}.pdf", (string) $response->headers->get('Content-Disposition'));
        $this->assertSame(['month' => $month], AuditLog::where('action', 'partner_report_downloaded')->sole()->details);
    }

    public function test_a_month_without_agents_has_no_report(): void
    {
        $this->actingAs($this->login)->get('/partner/report/2020-01')->assertNotFound();
        $this->actingAs($this->login)->get('/partner/report/2020-13')->assertNotFound();
    }

    // Staff

    public function test_staff_who_manage_partner_codes_see_a_partners_results(): void
    {
        $this->optIn($this->partner, 'Maria', 'Alvarez', 'maria.alvarez@example.test');
        $month = now(config('portal.schedule_timezone'))->format('Y-m');

        // Also while the partner area itself is off.
        config(['portal.partner_area.enabled' => false]);

        $coordinator = $this->staff(Role::MembershipCoordinator);

        $this->actingAs($coordinator)->get("/partner-results/{$this->partner->id}")
            ->assertOk()
            ->assertSee('Staff view of Boost Marketing FMO (BOOST)')
            ->assertDontSee('Alvarez')
            ->assertSee("/partner-results/{$this->partner->id}/report/{$month}");

        $this->actingAs($coordinator)->get("/partner-results/{$this->partner->id}/report/{$month}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_nobody_else_opens_the_staff_view(): void
    {
        $url = "/partner-results/{$this->partner->id}";

        $this->actingAs($this->staff(Role::ComplianceSpecialist))->get($url)->assertNotFound();
        $this->actingAs($this->login)->get($url)->assertNotFound();
        $this->actingAs($this->member())->get($url)->assertNotFound();
    }

    // Share kit

    public function test_the_share_kit_carries_the_partners_own_links(): void
    {
        $this->actingAs($this->login)->get('/partner/share-kit')
            ->assertOk()
            ->assertSee('https://properx.org/boost<', false)
            ->assertSee('QR code that opens properx.org/boost')
            ->assertSee('https://properx.org/partners/boost/')
            ->assertSee('utm_source=boost&amp;utm_medium=email&amp;utm_campaign=partner-launch', false)
            ->assertSee('utm_medium=sms', false)
            ->assertSee('Email to your agents (short)')
            ->assertSee('LinkedIn post')
            ->assertSee('Text message')
            ->assertDontSee('compensation for every');
    }

    public function test_the_qr_code_downloads_as_png_and_svg_and_the_flyer_as_pdf(): void
    {
        $png = $this->actingAs($this->login)->get('/partner/share-kit/qr.png')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", $png->getContent());

        $svg = $this->actingAs($this->login)->get('/partner/share-kit/qr.svg')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('<svg', $svg->getContent());

        $flyer = $this->actingAs($this->login)->get('/partner/share-kit/flyer.pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $flyer->getContent());

        $this->actingAs($this->login)->get('/partner/share-kit/qr.gif')->assertNotFound();
    }

    // Account

    public function test_a_partner_updates_its_contact_details(): void
    {
        $this->actingAs($this->login)->patch('/partner/account', [
            'contact_name' => 'Pat Owner',
            'contact_email' => 'pat@boost.example',
            'contact_phone' => '(512) 555-0142',
            'website' => 'https://boost.example',
        ])->assertRedirect(route('partner.account'));

        $this->partner->refresh();
        $this->assertSame('Pat Owner', $this->partner->contact_name);
        $this->assertSame('https://boost.example', $this->partner->website);
        // Name and code are ProPerX's.
        $this->assertSame('BOOST', $this->partner->code);

        $this->actingAs($this->login)->patch('/partner/account', ['contact_email' => 'nope', 'website' => 'javascript:alert(1)', 'partner_name' => 'Renamed', 'code' => 'OTHER'])
            ->assertSessionHasErrorsIn('details', ['contact_email', 'website']);

        $this->assertSame('Boost Marketing FMO', $this->partner->fresh()->partner_name);
        $this->assertSame('BOOST', $this->partner->fresh()->code);
    }

    public function test_a_partner_uploads_replaces_and_removes_its_logo(): void
    {
        $this->actingAs($this->login)->post('/partner/account/logo', ['logo' => UploadedFile::fake()->image('logo.png', 600, 200)])
            ->assertRedirect(route('partner.account'));

        $first = $this->partner->fresh()->logo_path;
        $this->assertStringStartsWith('partner-logos/', $first);
        $this->assertStringEndsWith('.png', $first);
        $this->assertStringNotContainsString('logo.png', $first);
        Storage::disk('azure')->assertExists($first);

        $this->actingAs($this->login)->get("/partner-logo/{$this->partner->id}")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($this->login)->post('/partner/account/logo', ['logo' => UploadedFile::fake()->image('new.jpg', 600, 200)]);

        $second = $this->partner->fresh()->logo_path;
        $this->assertStringEndsWith('.jpg', $second);
        Storage::disk('azure')->assertMissing($first);

        $this->actingAs($this->login)->delete('/partner/account/logo')->assertRedirect(route('partner.account'));

        $this->assertNull($this->partner->fresh()->logo_path);
        Storage::disk('azure')->assertMissing($second);
        $this->actingAs($this->login)->get("/partner-logo/{$this->partner->id}")->assertNotFound();
        $this->assertSame(3, AuditLog::where('action', 'partner_logo_changed')->count());
    }

    public function test_a_logo_must_be_a_png_or_jpg_image(): void
    {
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $renamed = UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $this->actingAs($this->login)->post('/partner/account/logo', ['logo' => $svg])->assertSessionHasErrorsIn('logo', ['logo']);
        $this->actingAs($this->login)->post('/partner/account/logo', ['logo' => $renamed])->assertSessionHasErrorsIn('logo', ['logo']);

        $this->assertNull($this->partner->fresh()->logo_path);
    }

    public function test_a_logo_is_shown_to_its_own_partner_and_to_staff_only(): void
    {
        $this->actingAs($this->login)->post('/partner/account/logo', ['logo' => UploadedFile::fake()->image('logo.png', 600, 200)]);
        $url = "/partner-logo/{$this->partner->id}";

        $this->actingAs($this->partnerLogin())->get($url)->assertNotFound();
        $this->actingAs($this->member())->get($url)->assertNotFound();
        $this->actingAs($this->staff(Role::ComplianceSpecialist))->get($url)->assertNotFound();
        $this->actingAs($this->staff(Role::MembershipCoordinator))->get($url)->assertOk();
    }

    public function test_the_account_page_lists_the_partners_logins_and_changes_the_password(): void
    {
        $colleague = $this->partnerLogin($this->partner);
        $stranger = $this->partnerLogin();

        $this->actingAs($this->login)->get('/partner/account')
            ->assertOk()
            ->assertSee($this->login->email)
            ->assertSee($colleague->email)
            ->assertDontSee($stranger->email);

        $this->actingAs($this->login)->patch('/partner/account/password', [
            'current_password' => 'password',
            'password' => 'Correct-Horse-Battery-9',
            'password_confirmation' => 'Correct-Horse-Battery-9',
        ])->assertRedirect(route('partner.account'));

        $this->assertTrue(Hash::check('Correct-Horse-Battery-9', $this->login->fresh()->password));

        $this->actingAs($this->login->fresh())->patch('/partner/account/password', [
            'current_password' => 'wrong',
            'password' => 'Another-Horse-Battery-9',
            'password_confirmation' => 'Another-Horse-Battery-9',
        ])->assertSessionHasErrorsIn('password', ['current_password']);
    }
}
