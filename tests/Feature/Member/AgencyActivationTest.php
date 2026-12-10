<?php

namespace Tests\Feature\Member;

use App\Enums\AgencyStatus;
use App\Enums\InviteStatus;
use App\Enums\Role;
use App\Jobs\SendAgencyInvitation;
use App\Livewire\Member\ActivateAgency;
use App\Models\Agency;
use App\Models\AuditLog;
use App\Models\MemberProfile;
use App\Models\User;
use App\Notifications\AgencyActivationInvite;
use App\Notifications\AgencyBankPaymentFailed;
use App\Notifications\AgencyEnrolledStaff;
use App\Notifications\AgencyOwnerWelcome;
use App\Notifications\AgencyWelcome;
use App\Nova\Actions\SendActivationInvite;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Nova\Fields\ActionFields;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * An agency staff created in Nova (Pending, no subscription) is activated by its principal on
 * /member/agency/activate: staff send the activation email, the principal adds people (at least one
 * more), pays the first year through Stripe's Payment Element, and the agency becomes active once,
 * whether the page or the webhook gets there first. Stripe is Tests\Support\FakeStripe.
 */
class AgencyActivationTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_test_secret';

    private const PRODUCER = ['type' => 'licensed_producer', 'first_name' => 'Elena', 'last_name' => 'Brooks', 'email' => 'elena@lonestar.example', 'npn' => '30405060', 'license_state' => 'TX', 'license_number' => 'TX-2002', 'license_types' => ['Life'], 'license_type_other' => '', 'license_file' => '', 'license_file_name' => ''];

    /** Two members (the principal and Elena) at the founding Agency rate. */
    private const DUES = 31800;

    private Agency $agency;

    private User $principal;

    private int $periodEnd;

    protected function setUp(): void
    {
        parent::setUp();

        // The license copy rule has its own tests (AgencyLicenseCopyTest).
        config(['agency.require_license_copy' => false]);

        $this->seedRoles();
        $this->apiService();
        config([
            'portal.member_area.enabled' => true,
            'portal.invitations.staff_email' => 'staff@properx.example',
            'services.stripe.key' => 'pk_test_fake',
            'services.stripe.secret' => 'sk_test_fake',
            'services.stripe.webhook_secret' => self::WEBHOOK_SECRET,
            'agency.surcharge_exempt_states' => [],
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'America/New_York'));
        $this->periodEnd = now()->addYear()->getTimestamp();
        Queue::fake([SendAgencyInvitation::class]);

        // As staff create it in Nova: Pending, no Stripe customer or subscription.
        $this->agency = Agency::factory()->create([
            'legal_name' => 'Lone Star Benefits LLC',
            'billing_email' => 'billing@lonestar.example',
            'legal_address' => '400 Congress Ave, Austin, TX 78701',
            'status' => AgencyStatus::Pending,
            'paid_through_at' => null,
            'stripe_customer_id' => null,
            'stripe_subscription_id' => null,
        ]);
        $user = User::factory()->withTwoFactor()->create()->assignRole(Role::Member->value);
        MemberProfile::factory()->active()->for($user)->create(['invite_status' => InviteStatus::AccountActive]);
        $this->agency->update(['principal_user_id' => $user->id]);
        $this->agency->refresh()->syncHeadcount();
        $this->principal = $user->refresh();

        $this->stripeAccount();
    }

    private function stripeAccount(): void
    {
        $prices = array_map(fn (string $key) => ['id' => 'price_'.$key, 'object' => 'price', 'active' => true, 'currency' => 'usd', 'lookup_key' => $key, 'product' => 'prod_agency', 'recurring' => ['interval' => 'year'], 'unit_amount' => 15900],
            ['agency_founding_2to9', 'agency_standard_2to9', 'agency_founding_10to49', 'agency_standard_10to49', 'agency_founding_50plus', 'agency_standard_50plus']);
        $token = fn (string $type, array $details) => ['id' => 'ctoken_x', 'object' => 'confirmation_token', 'expires_at' => now()->addHour()->getTimestamp(), 'payment_method_preview' => ['type' => $type, $type => $details]];

        $this->stripe
            ->on('GET', '/v1/prices', ['object' => 'list', 'data' => $prices, 'has_more' => false, 'url' => '/v1/prices'])
            ->on('GET', '/v1/products', ['object' => 'list', 'data' => [['id' => 'prod_surcharge', 'object' => 'product', 'metadata' => ['properx_product' => 'card_surcharge']]], 'has_more' => false, 'url' => '/v1/products'])
            ->on('GET', '/v1/confirmation_tokens/ctoken_debit', $token('card', ['brand' => 'visa', 'display_brand' => 'visa', 'funding' => 'debit', 'last4' => '5556']))
            ->on('GET', '/v1/confirmation_tokens/ctoken_bank', $token('us_bank_account', ['bank_name' => 'STRIPE TEST BANK', 'last4' => '6789']))
            ->on('POST', '/v1/customers', fn () => ['id' => 'cus_new', 'object' => 'customer'])
            ->on('POST', '/v1/subscriptions', fn () => $this->subscription('incomplete'))
            ->on('GET', '/v1/subscriptions/sub_new', fn () => $this->subscription('active'));
    }

    /**
     * @return array<string, mixed>
     */
    private function subscription(string $status): array
    {
        return [
            'id' => 'sub_new', 'object' => 'subscription', 'status' => $status, 'customer' => 'cus_new',
            'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item', 'current_period_end' => $this->periodEnd]]],
            'latest_invoice' => ['id' => 'in_1', 'object' => 'invoice', 'confirmation_secret' => ['client_secret' => 'pi_new_secret_abc', 'type' => 'payment_intent']],
        ];
    }

    private function intent(string $status): void
    {
        $this->stripe->on('GET', '/v1/payment_intents/pi_new', ['id' => 'pi_new', 'object' => 'payment_intent', 'status' => $status, 'customer' => 'cus_new']);
    }

    /**
     * The principal's list with Elena, the cost reviewed and the four boxes ticked.
     */
    private function review(): Testable
    {
        $component = Livewire::actingAs($this->principal)->test(ActivateAgency::class)
            ->set('people.rows', [self::PRODUCER])
            ->call('reviewCost')
            ->assertHasNoErrors()
            ->assertSet('stage', 'review');

        foreach (['terms', 'dues_separate', 'annual_no_refund', 'roster_confirmed'] as $key) {
            $component->set("review.{$key}", true);
        }

        return $component;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function webhook(string $type, array $object): TestResponse
    {
        $payload = json_encode(['id' => 'evt_'.Str::random(12), 'object' => 'event', 'type' => $type, 'created' => now()->getTimestamp(), 'data' => ['object' => $object]]);
        $timestamp = time();

        return $this->call('POST', route('webhooks.stripe'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$payload}", self::WEBHOOK_SECRET),
        ], $payload);
    }

    /**
     * @return array<string, mixed>
     */
    private function invoice(): array
    {
        return [
            'id' => 'in_1', 'object' => 'invoice', 'customer' => 'cus_new', 'amount_paid' => self::DUES, 'currency' => 'usd',
            'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_new', 'metadata' => ['properx_kind' => 'agency_activation', 'properx_agency_id' => (string) $this->agency->id]]],
            'lines' => ['object' => 'list', 'data' => [['id' => 'il_1', 'object' => 'line_item', 'period' => ['start' => now()->getTimestamp(), 'end' => $this->periodEnd]]]],
        ];
    }

    // Staff

    public function test_staff_send_the_activation_email_only_while_the_agency_needs_it(): void
    {
        Notification::fake();

        (new SendActivationInvite)->handle(new ActionFields(collect(), collect()), collect([$this->agency]));

        Notification::assertSentTo($this->principal, AgencyActivationInvite::class, function (AgencyActivationInvite $mail) {
            $text = implode(' ', $mail->toMail($this->principal)->introLines);

            return str_contains($text, 'Lone Star Benefits LLC') && $mail->toMail($this->principal)->actionUrl === route('member.agency.activate');
        });
        $this->assertNotNull($this->agency->fresh()->activation_invited_at);
        $this->assertSame(1, AuditLog::query()->where('action', 'agency_activation_invited')->count());

        $this->agency->forceFill(['status' => AgencyStatus::Active, 'stripe_subscription_id' => 'sub_other'])->save();
        Notification::fake();

        (new SendActivationInvite)->handle(new ActionFields(collect(), collect()), collect([$this->agency->fresh()]));

        Notification::assertNothingSent();
    }

    // The principal's pages

    public function test_the_principal_is_sent_to_activation_and_nobody_else_gets_in(): void
    {
        $this->actingAs($this->principal)->get(route('member.agency'))
            ->assertOk()
            ->assertSee('Activate your agency')
            ->assertSee(route('member.agency.activate'), false)
            ->assertDontSee(route('member.agency.add'), false);

        $this->actingAs($this->principal)->get(route('member.agency.add'))->assertRedirect(route('member.agency.activate'));

        $page = $this->actingAs($this->principal)->get(route('member.agency.activate'))->assertOk()->assertSee('Review the cost');
        $this->assertStringContainsString('https://js.stripe.com', (string) $page->headers->get('Content-Security-Policy'));

        $stranger = $this->member();
        $this->actingAs($stranger)->get(route('member.agency.activate'))->assertNotFound();
    }

    public function test_an_active_agency_has_nothing_to_activate(): void
    {
        $this->agency->forceFill(['status' => AgencyStatus::Active, 'stripe_subscription_id' => 'sub_other'])->save();

        $this->actingAs($this->principal)->get(route('member.agency.activate'))->assertRedirect(route('member.agency'));
    }

    public function test_the_principal_alone_cannot_activate(): void
    {
        Livewire::actingAs($this->principal)->test(ActivateAgency::class)
            ->call('reviewCost')
            ->assertSet('stage', 'list')
            ->assertSee('Add at least one more person');
    }

    // Payment

    public function test_paying_activates_the_agency_invites_the_people_and_sends_the_receipts(): void
    {
        Notification::fake();

        $component = $this->review()
            ->assertSee('$318')
            ->call('preparePayment', 'ctoken_debit')
            ->assertSet('checkout.total', self::DUES);

        $started = $component->call('startPayment')->effects['returns'][0];
        $this->assertSame(['clientSecret' => 'pi_new_secret_abc', 'confirmationToken' => 'ctoken_debit', 'returnUrl' => route('member.agency.activate')], $started);

        $customer = $this->stripe->sent('POST', '/v1/customers')[0];
        $this->assertSame(['name' => 'Lone Star Benefits LLC', 'email' => 'billing@lonestar.example', 'metadata' => ['properx_kind' => 'agency_activation', 'properx_agency_id' => (string) $this->agency->id]], $customer['params']);
        $subscription = $this->stripe->sent('POST', '/v1/subscriptions')[0];
        $this->assertSame([['price' => 'price_agency_founding_2to9', 'quantity' => 2]], $subscription['params']['items']);
        $this->assertStringStartsWith("properx-agency-activation-subscription-{$this->agency->id}-", $subscription['idempotency_key']);
        $this->assertStringNotContainsString('elena', json_encode($this->stripe->requests));

        $waiting = $this->agency->fresh();
        $this->assertSame(AgencyStatus::Pending, $waiting->status);
        $this->assertSame('started', $waiting->activation['status']);
        $this->assertSame('sub_new', $waiting->activation['subscription']);

        $this->intent('succeeded');
        $component->call('finishPayment', 'pi_new')->assertRedirect(route('member.agency'));

        $agency = $this->agency->fresh();
        $this->assertSame(AgencyStatus::Active, $agency->status);
        $this->assertSame(['cus_new', 'sub_new', 2, 2], [$agency->stripe_customer_id, $agency->stripe_subscription_id, $agency->billed_headcount, $agency->headcount]);
        $this->assertSame($this->periodEnd, $agency->paid_through_at->getTimestamp());
        $this->assertNull($agency->activation);

        $elena = User::query()->where('email', 'elena@lonestar.example')->sole();
        $this->assertSame($agency->id, $elena->memberProfile->agency_id);
        Queue::assertPushed(SendAgencyInvitation::class, 1);
        Queue::assertPushed(SendAgencyInvitation::class, fn (SendAgencyInvitation $job) => $job->memberProfileId === $elena->memberProfile->id && $job->receipt === null);

        Notification::assertSentTo($this->principal, AgencyOwnerWelcome::class);
        Notification::assertSentTo($this->principal, AgencyWelcome::class, fn (AgencyWelcome $mail) => $mail->toMail($this->principal)->actionUrl === route('member.agency'));
        Notification::assertSentOnDemand(AgencyEnrolledStaff::class, fn (AgencyEnrolledStaff $mail) => $mail->activated && $mail->agencyId === $agency->id);
        $this->assertSame(1, AuditLog::query()->where('action', 'agency_activated')->count());
    }

    public function test_the_webhook_and_the_page_activate_the_agency_once(): void
    {
        Notification::fake();

        $component = $this->review()->call('preparePayment', 'ctoken_debit');
        $component->call('startPayment');

        $this->webhook('invoice.paid', $this->invoice())->assertOk()->assertJson(['outcome' => 'agency_activated']);
        $this->assertSame(AgencyStatus::Active, $this->agency->fresh()->status);

        // The browser comes back after the webhook: nothing is done twice. (The webhook ran as the API
        // Service account; the browser's request is the principal's.)
        $this->actingAs($this->principal);
        $this->intent('succeeded');
        $component->call('finishPayment', 'pi_new')->assertRedirect(route('member.agency'));

        $this->assertSame(2, $this->agency->fresh()->headcount);
        Queue::assertPushed(SendAgencyInvitation::class, 1);
        Notification::assertSentToTimes($this->principal, AgencyWelcome::class, 1);
        $this->assertSame(1, AuditLog::query()->where('action', 'agency_activated')->count());
    }

    public function test_a_failed_bank_payment_opens_the_activation_again(): void
    {
        Notification::fake();

        $component = $this->review()->call('preparePayment', 'ctoken_bank');
        $component->call('startPayment');
        $this->intent('processing');
        $component->call('finishPayment', 'pi_new')->assertSee('Your bank payment is on its way');

        $this->assertSame('processing', $this->agency->fresh()->activation['status']);

        $this->webhook('invoice.payment_failed', $this->invoice())->assertOk()->assertJson(['outcome' => 'agency_payment_failed']);

        $agency = $this->agency->fresh();
        $this->assertSame(AgencyStatus::Pending, $agency->status);
        $this->assertSame('failed', $agency->activation['status']);
        Notification::assertSentTo($this->principal, AgencyBankPaymentFailed::class, fn (AgencyBankPaymentFailed $mail) => $mail->activation && $mail->url === route('member.agency.activate'));

        Livewire::actingAs($this->principal)->test(ActivateAgency::class)
            ->assertSet('message', "Your bank didn't complete the payment, so nothing was charged. Please choose another bank account or a card.")
            ->assertSee("Your bank didn't complete the payment")
            // The email says the list is saved: it is back on the page.
            ->assertSet('people.rows.0.email', 'elena@lonestar.example')
            ->assertSee('Elena Brooks')
            ->assertSee('Review the cost');
    }

    public function test_a_declined_payment_changes_nothing(): void
    {
        $component = $this->review()->call('preparePayment', 'ctoken_debit');
        $component->call('startPayment');
        $component->call('paymentFailed', 'card_declined', 'insufficient_funds')
            ->assertSet('checkout', [])
            ->assertNotSet('paymentMessage', '');

        $this->assertSame(AgencyStatus::Pending, $this->agency->fresh()->status);
        $this->assertNull(User::query()->where('email', 'elena@lonestar.example')->first());
        Queue::assertNothingPushed();
    }
}
