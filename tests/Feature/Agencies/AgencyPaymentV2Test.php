<?php

namespace Tests\Feature\Agencies;

use App\Livewire\AgencyRegistration\Wizard;
use App\Models\Agency;
use App\Models\AgencyRegistrationDraft;
use App\Support\LicenseCopy;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * Screen 6 in the new look (AGENCY_WIZARD_V2, decision D3): Card or Bank account chosen above the fields, a card
 * read as soon as it is complete (credit: the surcharge shows in "Due today" and on the one Pay button before
 * anything is charged; debit, prepaid, unknown: none), bank accounts without a surcharge, a declined card,
 * 3D Secure, the processing page and the confirmation. Stripe answers through Tests\Support\FakeStripe, as in
 * AgencyPaymentTest, which keeps covering the payment itself.
 */
class AgencyPaymentV2Test extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private const AGENCY = [
        'legal_name' => 'Lone Star Benefits Group LLC', 'dba' => '', 'agency_type' => 'health_and_life', 'agency_npn' => '', 'fein' => '74-1234567',
        'legal_address' => ['line1' => '400 Congress Ave', 'line2' => 'Suite 210', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701'],
        'phone' => '(512) 555-0142', 'website' => '', 'billing_email' => 'billing@lonestarbenefits.example', 'referral_source' => 'partner',
    ];

    private const PRINCIPAL = [
        'first_name' => 'Dana', 'last_name' => 'Whitfield', 'title' => 'owner', 'email' => 'dana@lonestarbenefits.example',
        'mobile_phone' => '512-555-0199', 'npn' => '18273645', 'license_state' => 'TX', 'license_number' => 'TX-1001', 'license_types' => ['Life', 'Health'], 'authority_confirmed' => true,
    ];

    private const PEOPLE = [
        ['type' => 'licensed_producer', 'first_name' => 'Marcus', 'last_name' => 'Reyes', 'email' => 'marcus@lonestarbenefits.example', 'npn' => '20304050', 'license_state' => 'TX', 'license_number' => 'TX-2002', 'license_types' => ['Life'], 'license_type_other' => '', 'license_file' => '', 'license_file_name' => ''],
        ['type' => 'agency_employee', 'first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'priya@lonestarbenefits.example', 'npn' => '', 'license_state' => '', 'license_number' => '', 'license_types' => [], 'license_type_other' => '', 'license_file' => '', 'license_file_name' => ''],
    ];

    private const CONSENTS = ['terms', 'dues_separate', 'annual_no_refund', 'roster_confirmed'];

    private int $periodEnd;

    protected function setUp(): void
    {
        parent::setUp();

        config(['agency.require_license_copy' => false]);

        $this->seedRoles();
        $this->apiService();
        config([
            'portal.registration.enabled' => true,
            'portal.registration.wizard_v2' => true,
            'services.stripe.key' => 'pk_test_fake',
            'services.stripe.secret' => 'sk_test_fake',
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'America/New_York'));
        $this->periodEnd = now()->addYear()->getTimestamp();

        $prices = array_map(fn (string $key) => ['id' => 'price_'.$key, 'object' => 'price', 'active' => true, 'currency' => 'usd', 'lookup_key' => $key, 'product' => 'prod_agency', 'recurring' => ['interval' => 'year'], 'unit_amount' => 15900],
            ['agency_founding_2to9', 'agency_standard_2to9', 'agency_founding_10to49', 'agency_standard_10to49', 'agency_founding_50plus', 'agency_standard_50plus']);

        $this->stripe
            ->on('GET', '/v1/prices', ['object' => 'list', 'data' => $prices, 'has_more' => false, 'url' => '/v1/prices'])
            ->on('GET', '/v1/products', ['object' => 'list', 'data' => [['id' => 'prod_surcharge', 'object' => 'product', 'metadata' => ['properx_product' => 'card_surcharge']]], 'has_more' => false, 'url' => '/v1/products'])
            ->on('GET', '/v1/confirmation_tokens/ctoken_credit', $this->token('card', ['brand' => 'visa', 'display_brand' => 'visa', 'funding' => 'credit', 'last4' => '4242']))
            ->on('GET', '/v1/confirmation_tokens/ctoken_debit', $this->token('card', ['brand' => 'visa', 'display_brand' => 'visa', 'funding' => 'debit', 'last4' => '5556']))
            ->on('GET', '/v1/confirmation_tokens/ctoken_prepaid', $this->token('card', ['brand' => 'mastercard', 'display_brand' => 'mastercard', 'funding' => 'prepaid', 'last4' => '5100']))
            ->on('GET', '/v1/confirmation_tokens/ctoken_unknown', $this->token('card', ['brand' => 'visa', 'display_brand' => 'visa', 'funding' => 'unknown', 'last4' => '0000']))
            ->on('GET', '/v1/confirmation_tokens/ctoken_bank', $this->token('us_bank_account', ['bank_name' => 'STRIPE TEST BANK', 'last4' => '6789']))
            ->on('POST', '/v1/customers', fn () => ['id' => 'cus_agency', 'object' => 'customer'])
            ->on('POST', '/v1/subscriptions', fn () => $this->subscription('incomplete'))
            ->on('GET', '/v1/subscriptions/sub_agency', fn () => $this->subscription('incomplete'))
            ->on('DELETE', '/v1/subscriptions/sub_agency', fn () => $this->subscription('canceled'));
    }

    /**
     * @param  array<string, string>  $details
     * @return array<string, mixed>
     */
    private function token(string $type, array $details): array
    {
        return ['id' => 'ctoken_x', 'object' => 'confirmation_token', 'expires_at' => now()->addHour()->getTimestamp(), 'payment_method_preview' => ['type' => $type, $type => $details]];
    }

    /**
     * @return array<string, mixed>
     */
    private function subscription(string $status): array
    {
        return [
            'id' => 'sub_agency', 'object' => 'subscription', 'status' => $status, 'customer' => 'cus_agency',
            'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item', 'current_period_end' => $this->periodEnd]]],
            'latest_invoice' => ['id' => 'in_1', 'object' => 'invoice', 'confirmation_secret' => ['client_secret' => 'pi_agency_secret_abc', 'type' => 'payment_intent']],
        ];
    }

    private function intent(string $status): void
    {
        $this->stripe->on('GET', '/v1/payment_intents/pi_agency', ['id' => 'pi_agency', 'object' => 'payment_intent', 'status' => $status, 'customer' => 'cus_agency']);
    }

    private function reviewScreen(bool $consents = true): Testable
    {
        $wizard = Livewire::test(Wizard::class)
            ->set('membership.type', 'agency')->call('next')
            ->set('tier.tier', 'agency_2to9')->call('next');

        foreach (self::AGENCY as $key => $value) {
            $wizard->set("agency.{$key}", $value);
        }

        $wizard->call('next');

        foreach (self::PRINCIPAL as $key => $value) {
            $wizard->set("principal.{$key}", $value);
        }

        $wizard->call('next')->set('people.rows', self::PEOPLE)->call('next');

        if ($consents) {
            foreach (self::CONSENTS as $key) {
                $wizard->set("review.{$key}", true);
            }
        }

        return $wizard->assertHasNoErrors()->assertSet('step', 6);
    }

    public function test_the_screen_shows_the_summary_consents_the_method_choice_and_due_today(): void
    {
        $this->reviewScreen(consents: false)
            ->assertSee('Review and pay')
            ->assertSeeInOrder(['Summary', 'Lone Star Benefits Group LLC', 'Dana Whitfield', '3 people: 2 licensed producers, 1 agency employee', '9 people'])
            ->assertSee('All four are required.')
            ->assertSeeInOrder(['How would you like to pay?', 'Card', 'Credit or debit.', '2.9% surcharge on credit cards.', 'Bank account (ACH)', 'No surcharge'])
            ->assertSet('payWith', 'card')
            ->assertSeeHtml('data-join-payment')
            ->assertSeeInOrder(['Due today', '3 people', '$159 each', 'Membership dues, 1 year', '$477.00', 'Total', '$477.00'])
            ->assertSee('Founding rate')
            ->assertSee('Pay $477.00 and enroll my agency')
            ->assertSeeHtml('data-ready="0"')
            ->assertSeeHtml('data-total="47700"')
            ->assertSee('← Back to Add your people');
    }

    public function test_a_complete_credit_card_is_read_before_the_consents_and_adds_the_surcharge_before_paying(): void
    {
        $this->reviewScreen(consents: false)
            ->call('preparePayment', 'ctoken_credit', true)
            ->assertHasNoErrors()
            ->assertNotDispatched('join-focus')
            ->assertSet('checkout.funding', 'credit')
            ->assertSet('checkout.surcharge', 1383)
            ->assertSeeInOrder(['Membership dues, 1 year', '$477.00', 'Credit card surcharge (2.9%)', '$13.83', 'Total', '$490.83'])
            ->assertSee('We detected a credit card, so a 2.9% surcharge is added. Pay by bank account to avoid it.')
            ->assertSee('Pay $490.83 and enroll my agency')
            ->assertSeeHtml('data-ready="1"')
            ->assertSeeHtml('data-total="49083"');

        $this->assertSame([], $this->stripe->sent('POST', '/v1/subscriptions'));
    }

    public function test_debit_prepaid_and_unknown_cards_pay_no_surcharge(): void
    {
        $wizard = $this->reviewScreen();

        foreach (['ctoken_debit' => 'Visa debit card ···· 5556', 'ctoken_prepaid' => 'Mastercard prepaid card ···· 5100', 'ctoken_unknown' => 'Visa unknown card ···· 0000'] as $token => $label) {
            $wizard->call('preparePayment', $token, true)
                ->assertSet('checkout.surcharge', 0)
                ->assertSet('checkout.total', 47700)
                ->assertSee($label.': no surcharge.')
                ->assertDontSee('Credit card surcharge (2.9%)')
                ->assertSee('Pay $477.00 and enroll my agency');
        }

        $wizard->call('startPayment');
        $this->assertArrayNotHasKey('add_invoice_items', $this->stripe->sent('POST', '/v1/subscriptions')[0]['params']);
    }

    public function test_a_bank_account_pays_no_surcharge_and_switching_the_method_reads_the_details_again(): void
    {
        $wizard = $this->reviewScreen()
            ->call('preparePayment', 'ctoken_credit', true)
            ->assertSet('checkout.surcharge', 1383)
            ->set('payWith', 'us_bank_account')
            ->assertSet('checkout', [])
            ->assertSee('Pay $477.00 and enroll my agency')
            ->call('preparePayment', 'ctoken_bank')
            ->assertSet('checkout.type', 'us_bank_account')
            ->assertSet('checkout.surcharge', 0)
            ->assertSee('STRIPE TEST BANK ···· 6789: no surcharge.');

        $wizard->call('startPayment');
        $this->assertArrayNotHasKey('add_invoice_items', $this->stripe->sent('POST', '/v1/subscriptions')[0]['params']);

        // Anything else is a card.
        $wizard->set('payWith', 'paypal')->assertSet('payWith', 'card');
    }

    public function test_an_exempt_state_shows_no_surcharge_anywhere(): void
    {
        config(['agency.surcharge_exempt_states' => ['TX']]);

        $this->reviewScreen()
            ->assertDontSee('2.9% surcharge on credit cards')
            ->call('preparePayment', 'ctoken_credit', true)
            ->assertSet('checkout.surcharge', 0)
            ->assertSee('Visa credit card ···· 4242: no surcharge.')
            ->assertSee('Pay $477.00 and enroll my agency');
    }

    public function test_paying_still_needs_the_four_consents(): void
    {
        $wizard = $this->reviewScreen(consents: false)
            ->call('preparePayment', 'ctoken_credit')
            ->assertHasErrors(['review.terms', 'review.roster_confirmed']);

        $wizard->call('preparePayment', 'ctoken_credit', true)->assertSet('checkout.funding', 'credit');
        $this->assertNull($wizard->call('startPayment')->effects['returns'][0] ?? null);
        $this->assertSame([], $this->stripe->sent('POST', '/v1/subscriptions'));
    }

    public function test_a_declined_card_shows_the_failure_banner_and_keeps_the_roster(): void
    {
        $this->reviewScreen()->call('preparePayment', 'ctoken_credit', true)->call('startPayment')
            ->call('paymentFailed', 'card_declined', 'generic_decline')
            ->assertSet('checkout', [])
            ->assertSet('step', 6)
            ->assertSeeHtml('id="payment-message"')
            ->assertSeeInOrder(["Your payment didn't go through.", 'Your card was declined, so nothing was charged.', 'Your roster is saved.'])
            ->assertDispatched('join-focus', id: 'payment-message')
            ->assertSee('Pay $477.00 and enroll my agency')
            // The card still in the fields is read again in the background: the message stays.
            ->call('preparePayment', 'ctoken_credit', true)
            ->assertSee('Your card was declined, so nothing was charged.')
            ->assertSee('Pay $490.83 and enroll my agency')
            // The next Pay starts afresh.
            ->call('preparePayment', 'ctoken_debit', false)
            ->assertSet('paymentMessage', '')
            ->assertDontSeeHtml('id="payment-message"');

        $this->assertSame(0, Agency::query()->count());
    }

    public function test_3d_secure_canceled_or_left_unfinished_is_not_a_payment(): void
    {
        $wizard = $this->reviewScreen()->call('preparePayment', 'ctoken_credit', true)->call('startPayment')
            ->call('paymentFailed', 'payment_intent_authentication_failure')
            ->assertSee("Your card's verification was not completed, so nothing was charged.");

        $this->intent('requires_action');
        $wizard->call('preparePayment', 'ctoken_credit', true)->call('startPayment')->call('finishPayment', 'pi_agency')
            ->assertSee("Your card's verification was not completed")
            ->assertSet('enrolledAgencyId', null);

        $this->assertSame(0, Agency::query()->count());
    }

    public function test_a_card_payment_after_3d_secure_shows_the_confirmation(): void
    {
        Notification::fake();
        $this->intent('succeeded');

        $this->reviewScreen()->call('preparePayment', 'ctoken_credit', true)->call('startPayment')->call('finishPayment', 'pi_agency')
            ->assertSee('Your agency has now joined the ProPerX Alliance.')
            ->assertSeeHtml("We've emailed each person an invitation to set up their member account.")
            ->assertSeeInOrder(['Agency', 'Lone Star Benefits Group LLC', 'Tier', '3 people', 'Paid today', '$490.83', 'Visa ending 4242', 'Renews', now()->addYear()->format('F j, Y'), 'founding rate'])
            ->assertSee('Includes the credit card surcharge of $13.83 on dues of $477.00.')
            ->assertSee('Go to agency dashboard')
            ->assertSee('A receipt is on its way to dana@lonestarbenefits.example.')
            ->assertSeeInOrder(['Invitations', 'Dana Whitfield', 'Licensed producer', 'Principal', 'Invitation sent', 'Marcus Reyes', 'Priya Nair', 'Agency employee', 'Invitation sent']);

        $this->assertSame(1, Agency::query()->count());
    }

    public function test_a_bank_payment_shows_the_processing_page(): void
    {
        $this->intent('processing');

        $this->reviewScreen()->set('payWith', 'us_bank_account')->call('preparePayment', 'ctoken_bank')->call('startPayment')->call('finishPayment', 'pi_agency')
            ->assertSee('Your bank payment is processing')
            ->assertSeeHtml("We'll email dana@lonestarbenefits.example as soon as")
            ->assertSeeInOrder(['Lone Star Benefits Group LLC', '3 people', '$477.00', 'bank account', 'Founding rate']);

        $this->assertSame('processing', AgencyRegistrationDraft::query()->sole()->data['payment']['status']);
        $this->assertSame(0, Agency::query()->count());
    }

    public function test_missing_license_copies_keep_the_pay_button_off(): void
    {
        $wizard = $this->reviewScreen();
        config(['agency.require_license_copy' => true]);

        $wizard->call('goTo', 6)
            ->assertSee(LicenseCopy::NEEDED)
            ->assertSee('Upload the license copies listed on the left first.')
            ->assertSeeHtml('aria-describedby="pay-blocked"')
            ->assertDontSeeHtml('data-join-payment ');
    }
}
