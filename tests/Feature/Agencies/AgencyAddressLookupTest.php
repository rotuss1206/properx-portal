<?php

namespace Tests\Feature\Agencies;

use App\Livewire\AgencyRegistration\Wizard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Screen 3 of the enrollment: address suggestions and the address check (Azure Maps, AZURE_MAPS_KEY), and
 * Continue staying usable when a request fails or the mailing address is hidden again.
 */
class AgencyAddressLookupTest extends TestCase
{
    use RefreshDatabase;

    private const AGENCY = [
        'legal_name' => 'Lone Star Benefits Group LLC',
        'agency_type' => 'health_and_life',
        'legal_address' => ['line1' => '400 Congress Ave', 'line2' => 'Suite 9', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701'],
        'phone' => '(512) 555-0142',
        'billing_email' => 'billing@lonestarbenefits.example',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'portal.registration.enabled' => true,
            'portal.registration.wizard_v2' => true,
            'services.azure_maps.key' => 'test-key',
        ]);
        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, mixed>  $address
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private static function feature(array $address = [], array $properties = []): array
    {
        return ['type' => 'Feature', 'properties' => [
            'type' => 'Address',
            'confidence' => 'High',
            'matchCodes' => ['Good'],
            'address' => [
                'addressLine' => '400 Congress Ave',
                'locality' => 'Austin',
                'adminDistricts' => [['shortName' => 'TX'], ['shortName' => 'Travis County']],
                'postalCode' => '78701',
                ...$address,
            ],
            ...$properties,
        ]];
    }

    /**
     * @param  list<array<string, mixed>>  $features
     */
    private function azureAnswers(array $features): void
    {
        Http::fake(['atlas.microsoft.com/*' => Http::response(['type' => 'FeatureCollection', 'features' => $features])]);
    }

    private function agencyScreen(): Testable
    {
        $wizard = Livewire::test(Wizard::class)
            ->set('membership.type', 'agency')->call('next')
            ->set('tier.tier', 'agency_2to9')->call('next')
            ->assertSet('step', 3);

        foreach (self::AGENCY as $key => $value) {
            $wizard->set("agency.{$key}", $value);
        }

        return $wizard;
    }

    public function test_suggestions_are_complete_us_addresses_and_the_key_stays_on_the_server(): void
    {
        $this->azureAnswers([
            self::feature(),
            self::feature(),
            self::feature(['postalCode' => '']),
            self::feature([], ['type' => 'RoadBlock']),
            self::feature(['adminDistricts' => [['shortName' => 'ON']]]),
        ]);

        $this->postJson(route('join.agency.addresses'), ['text' => '400 Congr'])
            ->assertOk()
            ->assertExactJson(['addresses' => [['line1' => '400 Congress Ave', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701']]]);

        Http::assertSent(fn (Request $request) => $request->hasHeader('subscription-key', 'test-key')
            && ! str_contains($request->url(), 'test-key')
            && $request['countryRegion'] === 'US'
            && $request['query'] === '400 Congr');

        $this->get('/join/agency')->assertOk()->assertSee('join-address.js', false)->assertDontSee('test-key');
    }

    public function test_short_text_asks_nobody(): void
    {
        Http::fake();

        $this->postJson(route('join.agency.addresses'), ['text' => '400'])->assertOk()->assertExactJson(['addresses' => []]);
        $this->postJson(route('join.agency.addresses'), ['text' => ''])->assertUnprocessable();

        Http::assertNothingSent();
    }

    public function test_suggestions_are_limited_per_ip(): void
    {
        config(['portal.registration.address_requests_per_minute' => 1]);
        $this->azureAnswers([]);

        $this->postJson(route('join.agency.addresses'), ['text' => '400 Congr'])->assertOk();
        $this->postJson(route('join.agency.addresses'), ['text' => '400 Congr'])->assertTooManyRequests();
    }

    public function test_without_a_key_addresses_are_typed_as_before(): void
    {
        config(['services.azure_maps.key' => null]);
        Http::fake();

        $this->postJson(route('join.agency.addresses'), ['text' => '400 Congr'])->assertNotFound();
        $this->get('/join/agency')->assertOk()->assertDontSee('join-address.js', false);
        $this->agencyScreen()->assertDontSeeHtml('data-address-suggest')->call('next')->assertHasNoErrors()->assertSet('step', 4);

        Http::assertNothingSent();
    }

    public function test_a_known_address_goes_on(): void
    {
        $this->azureAnswers([self::feature(['locality' => 'Downtown Austin'], ['confidence' => 'Medium'])]);

        $this->agencyScreen()->assertSeeHtml('data-address-suggest')->call('next')->assertSet('step', 4)->assertSet('addressNotice', '');
    }

    public function test_an_unknown_address_is_asked_about_once(): void
    {
        $this->azureAnswers([self::feature([], ['type' => 'PopulatedPlace', 'matchCodes' => ['UpHierarchy']])]);

        $wizard = $this->agencyScreen()->call('next')
            ->assertSet('step', 3)
            ->assertSee("We couldn't find this legal address.")
            ->assertDontSee('Use this address')
            ->assertDispatched('join-focus', id: 'address-notice');

        // Another address is checked again; the same one is kept.
        $wizard->set('agency.legal_address.line1', '402 Congress Ave')->call('next')->assertSet('step', 3)
            ->call('next')->assertSet('step', 4)->assertSet('agency.legal_address.line1', '402 Congress Ave');
    }

    public function test_a_different_address_is_offered_and_keeps_the_suite(): void
    {
        $this->azureAnswers([self::feature(['postalCode' => '78702'])]);

        $this->agencyScreen()->call('next')
            ->assertSet('step', 3)
            ->assertSee('400 Congress Ave, Austin, TX 78702')
            ->call('useSuggestedAddress')
            ->assertSet('agency.legal_address', ['line1' => '400 Congress Ave', 'line2' => 'Suite 9', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78702'])
            ->assertDontSee('Use this address')
            ->call('next')->assertSet('step', 4);
    }

    public function test_the_question_is_gone_after_going_back(): void
    {
        $this->azureAnswers([]);

        $this->agencyScreen()->call('next')->assertSet('step', 3)->call('back')->call('next')
            ->assertSet('step', 3)->assertSet('addressNotice', '');
    }

    public function test_a_failing_service_never_blocks_and_the_log_has_no_address(): void
    {
        Log::spy();
        Http::fake(['atlas.microsoft.com/*' => Http::response('', 503)]);
        $this->agencyScreen()->call('next')->assertSet('step', 4);

        session()->forget(Wizard::SESSION_KEY);
        Http::swap(new Factory);
        Http::fake(['atlas.microsoft.com/*' => Http::failedConnection('timed out for 400 Congress Ave')]);
        $this->agencyScreen()->call('next')->assertSet('step', 4);

        Log::shouldHaveReceived('warning')->twice()->withArgs(fn (string $message, array $context) => ! str_contains($message.json_encode($context), 'Congress'));
    }

    public function test_hiding_the_mailing_address_takes_its_errors_away(): void
    {
        $this->azureAnswers([self::feature()]);

        $this->agencyScreen()
            ->set('agency.mailing_same_as_legal', false)
            ->call('next')
            ->assertHasErrors(['agency.mailing_address.line1', 'agency.mailing_address.zip'])
            ->set('agency.mailing_same_as_legal', true)
            ->assertHasNoErrors()
            ->assertDontSee('Please check the highlighted fields.')
            ->call('next')->assertSet('step', 4);
    }

    /**
     * Livewire disables the submit button of a wire:submit form itself. With wire:loading.attr="disabled" on
     * it too, a request that failed left Continue disabled until something else redrew the page.
     */
    public function test_no_submit_button_inside_a_livewire_form_is_disabled_twice(): void
    {
        $views = [
            ...glob(resource_path('views/livewire/agency-registration/*.blade.php')),
            ...glob(resource_path('views/livewire/agency-registration-v2/{,steps/}*.blade.php'), GLOB_BRACE),
        ];
        $seen = 0;

        foreach ($views as $view) {
            preg_match_all('/<button type="submit".*?<\/button>/s', file_get_contents($view), $buttons);

            foreach ($buttons[0] as $button) {
                $seen++;

                // form="…": outside the form element, so Livewire leaves it to wire:loading.
                if (! str_contains($button, ' form="')) {
                    $this->assertStringNotContainsString('wire:loading.attr', $button, $view);
                }
            }
        }

        $this->assertGreaterThanOrEqual(4, $seen);
    }

    public function test_both_looks_say_when_a_request_does_not_get_through(): void
    {
        foreach ([true, false] as $newLook) {
            config(['portal.registration.wizard_v2' => $newLook]);

            $this->get('/join/agency')->assertOk()
                ->assertSee('id="join-connection"', false)
                ->assertSee('join-connection.js', false);
        }
    }
}
