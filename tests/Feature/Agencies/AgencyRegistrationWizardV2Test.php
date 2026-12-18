<?php

namespace Tests\Feature\Agencies;

use App\Livewire\AgencyRegistration\Wizard;
use App\Models\PartnerCode;
use App\Notifications\AgencyEnrollmentContinueLink;
use App\Support\FoundingCutoff;
use App\Support\HealthEnrollment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The enrollment wizard's new look (AGENCY_WIZARD_V2, docs/agency/wizard-redesign-plan.md): the same
 * component and rules as AgencyRegistrationWizardTest, drawn by livewire/agency-registration-v2 in the
 * join/layout-v2 page: the shell (phase 0), screens 1-4 with decisions D1 and D2 (phase 1) and screen 5 (phase 2).
 */
class AgencyRegistrationWizardV2Test extends TestCase
{
    use RefreshDatabase;

    private const AGENCY = [
        'legal_name' => 'Lone Star Benefits Group LLC',
        'agency_type' => 'health_and_life',
        'fein' => '74-1234567',
        'legal_address' => ['line1' => '400 Congress Ave', 'line2' => '', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701'],
        'phone' => '(512) 555-0142',
        'billing_email' => 'billing@lonestarbenefits.example',
    ];

    private const PRINCIPAL = [
        'first_name' => 'Dana',
        'last_name' => 'Whitfield',
        'title' => 'owner',
        'email' => 'dana@lonestarbenefits.example',
        'mobile_phone' => '512-555-0199',
        'npn' => '18273645',
        'license_state' => 'TX',
        'license_number' => 'TX-1001',
        'license_types' => ['Life', 'Health'],
        'authority_confirmed' => true,
    ];

    private const EMPLOYEE = ['type' => 'agency_employee', 'first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'priya@lonestarbenefits.example'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['agency.require_license_copy' => false]);
        config(['portal.registration.enabled' => true, 'portal.registration.wizard_v2' => true]);

        $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'America/New_York'));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function fill(Testable $wizard, string $form, array $values): Testable
    {
        foreach ($values as $key => $value) {
            $wizard->set("{$form}.{$key}", $value);
        }

        return $wizard;
    }

    private function wizardAt(int $step): Testable
    {
        // A fresh enrollment each time, not the draft an earlier call left in the session.
        session()->forget(Wizard::SESSION_KEY);
        $wizard = Livewire::test(Wizard::class);

        if ($step > 1) {
            $wizard->set('membership.type', 'agency')->call('next');
        }
        if ($step > 2) {
            $wizard->set('tier.tier', 'agency_2to9')->call('next');
        }
        if ($step > 3) {
            $this->fill($wizard, 'agency', self::AGENCY)->call('next');
        }
        if ($step > 4) {
            $this->fill($wizard, 'principal', self::PRINCIPAL)->call('next');
        }
        if ($step > 5) {
            $this->fill($wizard, 'people.entry', self::EMPLOYEE)->call('savePerson')->call('next');
        }

        return $wizard->assertHasNoErrors()->assertSet('step', $step);
    }

    public function test_the_current_look_stays_the_default(): void
    {
        config(['portal.registration.wizard_v2' => false]);

        $this->get('/join/agency')->assertOk()
            ->assertSee('1. Membership type')
            ->assertDontSee('join-v2.css');
    }

    public function test_the_new_look_loads_its_own_stylesheet_and_fonts_under_the_strict_csp(): void
    {
        $response = $this->get('/join/agency')->assertOk();

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        preg_match("/'nonce-([^']+)'/", $csp, $nonce);

        $response->assertSee('-csp" nonce="'.$nonce[1].'"', false)
            ->assertSee('portal/join-v2.css?v=', false)
            ->assertSee('portal/fonts/geist-sans-latin-400-normal.woff2', false)
            ->assertSee('<body class="jv2">', false)
            ->assertSee('Agency enrollment')
            ->assertSee('Step 1 of 6 · Membership type')
            // No inline stylesheet: the page's styles are the file's.
            ->assertDontSee('<style>', false);
    }

    public function test_the_stylesheet_points_only_at_files_that_exist(): void
    {
        $css = file_get_contents(public_path('portal/join-v2.css'));

        preg_match_all("/url\\('([^']+)'\\)/", $css, $urls);
        $this->assertNotEmpty($urls[1]);

        foreach ($urls[1] as $url) {
            $this->assertFileExists(public_path('portal/'.$url), $url);
        }

        // The fonts' licences ship with them.
        $this->assertFileExists(public_path('portal/fonts/OFL-geist.txt'));
        $this->assertFileExists(public_path('portal/fonts/OFL-montserrat.txt'));
    }

    public function test_every_icon_the_new_views_use_is_in_the_sprite(): void
    {
        $sprite = file_get_contents(public_path('portal/img/icons.svg'));
        $names = [];

        foreach (glob(resource_path('views/{components/join-v2,livewire/agency-registration-v2}/*.blade.php'), GLOB_BRACE) as $view) {
            preg_match_all('/<x-join-v2\.icon\s+(?::name="\$\w+\s*!==\s*\'\'\s*\?\s*\'(\w+)\'\s*:\s*\'(\w+)\'"|name="([\w-]+)")/', file_get_contents($view), $found);
            $names = [...$names, ...array_filter([...$found[1], ...$found[2], ...$found[3]])];
        }

        $this->assertNotEmpty($names);

        foreach (array_unique($names) as $name) {
            $this->assertStringContainsString('<symbol id="join-'.$name.'"', $sprite, $name);
        }
    }

    public function test_saved_shows_once_a_draft_exists(): void
    {
        Livewire::test(Wizard::class)
            ->assertDontSeeHtml('class="jv2-saved"')
            ->set('membership.type', 'agency')
            ->call('next')
            ->assertSet('step', 2)
            ->assertSeeHtml('class="jv2-saved"');
    }

    public function test_finish_later_is_in_the_header_from_screen_3_and_sends_the_link(): void
    {
        $this->wizardAt(2)->assertDontSee('Finish later');

        Notification::fake();

        $this->wizardAt(4)
            ->assertSee('Finish later')
            ->assertDontSeeHtml('id="save-later-panel"')
            ->set('principal.first_name', 'Dana')
            ->call('openSaveLater')
            ->assertSeeHtml('id="save-later-panel"')
            ->assertSee('Save and continue later')
            ->set('saveLaterEmail', 'dana@lonestarbenefits.example')
            ->call('sendContinueLink')
            ->assertHasNoErrors()
            ->assertSee('emailed a link to');

        $url = null;
        Notification::assertSentOnDemand(AgencyEnrollmentContinueLink::class, function (AgencyEnrollmentContinueLink $notification, array $channels, AnonymousNotifiable $notifiable) use (&$url) {
            $url = $notification->url;

            return $notifiable->routes['mail'] === 'dana@lonestarbenefits.example';
        });

        // The link, in another browser: "Welcome back, Dana." on the screen it opens, once.
        $this->flushSession();
        $this->get($url)->assertRedirect(route('join.agency'));

        Livewire::test(Wizard::class)
            ->assertSet('step', 4)
            ->assertSet('welcomeBackStep', 4)
            ->assertSee('Welcome back, Dana.')
            ->assertSee('We saved your progress. Pick up where you left off.')
            // Gone on the next screen.
            ->call('back')
            ->assertDontSee('Welcome back');

        // The next page of the same session: no greeting again.
        Livewire::test(Wizard::class)->assertSet('welcomeBackStep', null)->assertDontSee('Welcome back');
    }

    public function test_the_progress_marks_done_steps_as_buttons_back(): void
    {
        $this->wizardAt(4)
            ->assertSeeHtml('wire:click="goTo(1)"')
            ->assertSeeHtml('wire:click="goTo(3)"')
            ->assertDontSeeHtml('wire:click="goTo(4)"')
            ->assertSeeHtml('aria-current="step"')
            ->assertSee('Review and pay')
            ->call('goTo', 2)
            ->assertSet('step', 2);
    }

    public function test_every_screen_renders_in_the_new_shell_with_the_price_card_on_screens_5_and_6(): void
    {
        $headings = [1 => "Who's joining?", 2 => 'Choose your tier', 3 => 'Your agency', 4 => 'Agency principal', 5 => 'Add your people', 6 => 'Review and pay'];

        foreach ($headings as $step => $heading) {
            $wizard = $this->wizardAt($step)
                ->assertSeeHtml($heading)
                ->assertSee("Step {$step} of 6");

            if ($step >= 5) {
                $wizard->assertSeeHtml('<aside class="jv2-price')->assertSee($step === 5 ? 'Annual total' : 'Due today');
            } else {
                $wizard->assertDontSeeHtml('<aside class="jv2-price"');
            }
        }
    }

    public function test_tier_cards_show_the_standard_rate_from_jan_1_only_while_founding_rates_last(): void
    {
        // "Save X%" against the standard rate: (179 - 159) / 179, (159 - 149) / 159, (139 - 129) / 139.
        $this->wizardAt(2)
            ->assertSee('$179 from Jan 1')
            ->assertSee('$159')
            ->assertSeeInOrder(['Save 11%', 'Save 6%', 'Save 7%']);

        $this->travelTo(CarbonImmutable::parse('2027-01-02 10:00', 'America/New_York'));

        $this->wizardAt(2)
            ->assertSee('$179')
            ->assertDontSee('from Jan 1')
            ->assertDontSeeHtml('· Save ');

        // A partner rate below the standard one still saves: $149 for 2 to 49 people, $129 for 50+.
        PartnerCode::factory()->create(['code' => 'OHAA-2026']);
        session()->forget(Wizard::SESSION_KEY);
        Livewire::test(Wizard::class)->set('membership.type', 'agency')->set('membership.partner_code', 'OHAA-2026')->call('next')
            ->assertSet('step', 2)->assertSet('membership.partner_code', 'OHAA-2026')
            ->assertSeeInOrder(['Partner rate', 'Save 17%', 'Partner rate', 'Save 7%']);
    }

    public function test_the_price_card_names_the_founding_rate_and_the_rate_after_the_cutoff(): void
    {
        $this->wizardAt(5)
            ->assertSee('Founding rate')
            ->assertSee('$179 each from Jan 1, 2027');

        $this->travelTo(CarbonImmutable::parse('2027-01-02 10:00', 'America/New_York'));

        $this->wizardAt(5)->assertDontSee('Founding rate');
    }

    public function test_the_health_plan_notice_appears_only_after_enrollment_closes(): void
    {
        $this->wizardAt(1)->assertDontSee(HealthEnrollment::CLOSED_NOTICE);
        $this->wizardAt(5)->assertDontSee(HealthEnrollment::CLOSED_NOTICE);

        // 2026-12-20 23:59:59 in New York is still open; a minute later it has closed.
        $this->travelTo(CarbonImmutable::parse('2026-12-20 23:59:00', 'America/New_York'));
        $this->assertFalse(HealthEnrollment::closed());

        $this->travelTo(CarbonImmutable::parse('2026-12-21 00:00:30', 'America/New_York'));
        $this->assertTrue(HealthEnrollment::closed());

        $this->wizardAt(1)->assertSee(HealthEnrollment::CLOSED_NOTICE);
        $this->wizardAt(2)->assertSee(HealthEnrollment::CLOSED_NOTICE);
        $this->wizardAt(5)->assertSee(HealthEnrollment::CLOSED_NOTICE);
    }

    public function test_the_health_plan_closing_time_can_be_configured(): void
    {
        config(['agency.health_enrollment_closes_at' => '2026-11-01 12:00:00']);

        $this->assertTrue(HealthEnrollment::closed());
        $this->assertSame('2026-11-01 12:00:00 America/New_York', HealthEnrollment::closesAt()->format('Y-m-d H:i:s e'));
        $this->assertSame('Jan 1', FoundingCutoff::shortDate());
    }

    public function test_a_partner_code_shows_as_applied_on_screen_1(): void
    {
        PartnerCode::factory()->create(['code' => 'OHAA-2026']);

        Livewire::test(Wizard::class)
            ->assertDontSee('Partner code applied')
            ->set('membership.partner_code', 'OHAA-2026')->call('next')->call('back')
            ->assertSee('Partner code applied');
    }

    public function test_a_partner_link_chooses_my_agency_and_says_where_the_code_came_from(): void
    {
        PartnerCode::factory()->create(['code' => 'OHAA-2026']);

        Livewire::withQueryParams(['code' => 'ohaa-2026'])->test(Wizard::class)
            ->assertSet('membership.type', 'agency')
            ->assertSet('membership.partner_code', 'OHAA-2026')
            ->assertSet('partnerFromLink', true)
            ->assertSee('Applied from your partner link.')
            // Typed over: an ordinary code again.
            ->set('membership.partner_code', 'OHAA-2026')
            ->assertSet('partnerFromLink', false)
            ->assertSee('Partner code applied.');

        // An unknown code is refused as before; the choice is only made for the person.
        Livewire::withQueryParams(['code' => 'NOPE'])->test(Wizard::class)
            ->assertSet('membership.type', 'agency')
            ->call('next')
            ->assertHasErrors(['membership.partner_code']);

        // The current look keeps its behaviour.
        config(['portal.registration.wizard_v2' => false]);
        Livewire::withQueryParams(['code' => 'OHAA-2026'])->test(Wizard::class)
            ->assertSet('membership.type', '')
            ->assertSet('partnerFromLink', false);
    }

    public function test_screen_2_starts_on_the_first_card_unless_a_tier_was_chosen(): void
    {
        // Nothing chosen yet: the first card, Agency.
        Livewire::test(Wizard::class)->set('membership.type', 'agency')->call('next')
            ->assertSet('step', 2)
            ->assertSet('tier.tier', 'agency_2to9')
            ->assertSeeHtml('Selected');

        // With a partner code: "Agency & Agency Plus" (its tier is Agency).
        PartnerCode::factory()->create(['code' => 'OHAA-2026']);
        session()->forget(Wizard::SESSION_KEY);
        Livewire::test(Wizard::class)->set('membership.type', 'agency')->set('membership.partner_code', 'OHAA-2026')->call('next')
            ->assertSet('tier.tier', 'agency_2to9')
            ->assertSee('49 people');

        // The current look keeps its behaviour: nothing chosen.
        config(['portal.registration.wizard_v2' => false]);
        session()->forget(Wizard::SESSION_KEY);
        Livewire::test(Wizard::class)->set('membership.type', 'agency')->call('next')
            ->assertSet('tier.tier', '');
        config(['portal.registration.wizard_v2' => true]);

        // A tier from a link (as from /apply's headcount) is kept.
        session()->forget(Wizard::SESSION_KEY);
        Livewire::withQueryParams(['tier' => 'agency-enterprise'])->test(Wizard::class)
            ->set('membership.type', 'agency')->call('next')
            ->assertSet('tier.tier', 'agency_50plus');
    }

    public function test_the_review_summary_has_an_edit_link_per_item(): void
    {
        $wizard = $this->wizardAt(6)
            ->assertSeeHtml('wire:click="goTo(3)" aria-label="Edit agency"')
            ->assertSeeHtml('wire:click="goTo(4)" aria-label="Edit principal"')
            ->assertSeeHtml('wire:click="goTo(5)" aria-label="Edit people"')
            ->assertSeeHtml('wire:click="goTo(2)" aria-label="Edit tier"');

        $wizard->call('goTo', 3)->assertSet('step', 3)->assertSee('Your agency');
    }

    public function test_fields_say_optional_on_the_label_line_and_carry_their_masks(): void
    {
        $this->wizardAt(3)
            ->assertSeeHtml('<span class="jv2-optional">(optional)</span>')
            ->assertDontSeeHtml('is-below')
            ->assertSeeHtml('data-jv2-mask="phone" inputmode="tel" autocomplete="tel"')
            ->assertSeeHtml('data-jv2-mask="fein"')
            ->assertSeeHtml('data-jv2-mask="npn"')
            ->assertSeeHtml('data-jv2-mask="website"')
            ->assertSeeHtml('data-jv2-mask="email"')
            ->assertSeeHtml('data-jv2-mask="zip"')
            ->assertSeeHtml('<div class="jv2-field-body">');

        // The masks and the focus on a new screen or the first error (keyboard and screen readers).
        $this->get('/join/agency')->assertOk()->assertSee('join-masks.js', false)->assertSee('join-steps.js', false);
        $this->assertFileExists(public_path('portal/join-masks.js'));
        $this->assertFileExists(public_path('portal/join-steps.js'));
    }

    public function test_the_people_screen_opens_and_closes_the_person_form(): void
    {
        $this->wizardAt(5)
            ->assertSeeHtml('id="people-add"')
            ->assertDontSeeHtml('id="person-form"')
            ->assertSee('Principal · Person 1')
            ->assertSee('Your roster')
            ->call('openPersonForm')
            ->assertSeeHtml('id="person-form"')
            ->assertSee('Add a person')
            ->call('closePersonForm')
            ->assertSet('personFormOpen', false)
            ->assertDontSeeHtml('id="person-form"');
    }

    public function test_the_people_screen_asks_for_the_license_copy_only_while_it_is_required(): void
    {
        $wizard = $this->wizardAt(5)
            ->assertSee('license number and license type. NPN is optional.')
            ->assertDontSee('copy of their license');

        config(['agency.require_license_copy' => true]);

        $wizard->call('openPersonForm')->assertSee('license type and a copy of their license (PDF, JPG or PNG). NPN is optional.');
    }

    public function test_the_people_screen_lists_added_people_and_continues_from_the_price_card(): void
    {
        $this->wizardAt(5)
            ->call('openPersonForm')
            ->tap(fn (Testable $wizard) => $this->fill($wizard, 'people.entry', self::EMPLOYEE))
            ->call('savePerson')
            ->assertHasNoErrors()
            ->assertSeeHtml('wire:key="person-0"')
            ->assertSee('Priya Nair')
            ->assertSee('Not applicable')
            ->assertSee('2 people')
            ->assertSeeHtml('form="people-form"')
            ->assertSee('Continue to review and pay')
            ->call('next')
            ->assertSet('step', 6);
    }

    public function test_rows_from_a_file_that_need_fixing_block_continue(): void
    {
        $csv = "type,first_name,last_name,email,npn,state\nagency_employee,Sam,,sam@example.com,,\n";

        $this->wizardAt(5)
            ->call('importPeople', 'people.csv', $csv)
            ->assertSee('1 row in your file needs fixing')
            ->assertSee('Row 2')
            ->assertSee('Fix or skip the rows from your file to continue.')
            ->call('skipAllProblems')
            ->assertDontSee('in your file needs fixing');
    }

    public function test_continue_and_back_keep_their_actions(): void
    {
        $this->wizardAt(3)
            ->assertSeeHtml('wire:submit="next"')
            ->assertSeeHtml('wire:click="back"')
            ->call('back')
            ->assertSet('step', 2);
    }

    public function test_errors_show_the_summary_and_the_field_messages(): void
    {
        $this->wizardAt(3)
            ->call('next')
            ->assertHasErrors(['agency.legal_name'])
            ->assertSee('Please check the highlighted fields.')
            ->assertSeeHtml('aria-invalid="true"');
    }

    public function test_the_confirmation_and_processing_pages_have_the_new_shell(): void
    {
        $this->assertStringContainsString('Agency membership', view('livewire.agency-registration-v2.enrolled', ['enrolled' => null, 'receipt' => []])->render());
        $this->assertStringContainsString('Your bank payment is processing', view('livewire.agency-registration-v2.processing', ['payment' => [], 'total' => '$318.00'])->render());
    }

    public function test_the_base_components_render_with_their_errors_and_hints(): void
    {
        $errors = (new ViewErrorBag)->put('default', new MessageBag(['principal.npn' => ['NPN must be 7 to 10 digits, numbers only.']]));
        view()->share('errors', $errors);

        $html = $this->blade(<<<'BLADE'
            <x-join-v2.input name="principal.npn" label="NPN" mono hint="7 to 10 digits, numbers only" />
            <x-join-v2.select name="principal.license_state" label="Resident license state" :options="['OH' => 'Ohio']" required />
            <x-join-v2.checkbox name="principal.authority_confirmed" boxed>I'm authorized.</x-join-v2.checkbox>
            <x-join-v2.pill label="Licensed producer" name="type" value="licensed_producer" />
            <x-join-v2.choice title="My agency" name="membership" value="agency">Two or more people.</x-join-v2.choice>
            <x-join-v2.notice type="ok">Saved.</x-join-v2.notice>
            <x-join-v2.badge type="busy">Verifying</x-join-v2.badge>
            <x-join-v2.upload id="license-file" model="licenseUpload" label="License copy" hint="PDF, JPG or PNG, up to 10 MB." />
            BLADE);

        $html->assertSee('(optional)')
            ->assertSee('class="jv2-input is-mono"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="principal-npn-hint principal-npn-error"', false)
            ->assertSee('NPN must be 7 to 10 digits, numbers only.')
            ->assertSee('class="jv2-select"', false)
            ->assertSee('jv2-check jv2-check-box', false)
            ->assertSee('class="jv2-pill"', false)
            ->assertSee('Two or more people.')
            ->assertSee('jv2-notice jv2-notice-ok', false)
            ->assertSee('jv2-badge-spinner', false)
            ->assertSee('wire:model="licenseUpload"', false)
            ->assertSee('or drag it here');
    }
}
