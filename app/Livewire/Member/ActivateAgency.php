<?php

namespace App\Livewire\Member;

use App\Enums\PersonType;
use App\Livewire\AgencyRegistration\Concerns\ManagesPeopleList;
use App\Livewire\AgencyRegistration\PeopleForm;
use App\Livewire\AgencyRegistration\PrincipalForm;
use App\Livewire\AgencyRegistration\ReviewForm;
use App\Member\AgencyPage;
use App\Models\Agency;
use App\Models\PendingLicenseFile;
use App\Services\Agencies\AgencyCheckout;
use App\Services\Agencies\AgencyEnrollment;
use App\Services\Agencies\AgencyPricingService;
use App\Services\Agencies\AgencyQuote;
use App\Services\Agencies\AgencyRosterChanges;
use App\Services\Agencies\CheckoutException;
use App\Support\Money;
use App\Support\UsStates;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * "Activate your agency" on /member/agency/activate: an agency staff created in Nova has a principal
 * but no subscription (Agency::needsActivation). Its principal, signed in, lists the people joining
 * (at least one: an agency has two members at least), with the enrollment's rules (ManagesPeopleList,
 * PeopleForm), sees the first year's dues (AgencyPricingService, as on /join/agency), gives the four
 * consents (ReviewForm) and pays with Stripe's Payment Element (public/portal/join-payment.js calls
 * preparePayment, startPayment, finishPayment and paymentFailed, as on the enrollment's screen 6).
 * The payment in progress and what it pays for wait in agencies.activation; the agency is activated
 * by AgencyEnrollment::activate, from here or from Stripe's webhook, whichever comes first.
 */
class ActivateAgency extends Component
{
    use ManagesPeopleList, WithFileUploads;

    public PeopleForm $people;

    /** Only the principal's email and NPN, so nobody else on the list repeats them (PeopleForm). */
    public PrincipalForm $principal;

    public ReviewForm $review;

    public string $peopleStatus = '';

    public string $importMessage = '';

    public bool $importOk = false;

    #[Locked]
    public string $stage = 'list';

    public string $message = '';

    public string $paymentMessage = '';

    #[Locked]
    public int $agencyId = 0;

    /**
     * The payment method reviewed (from Stripe's confirmation token) and the amounts for it.
     *
     * @var array{token?: string, type?: string, funding?: ?string, label?: string, subtotal?: int, surcharge?: int, total?: int}
     */
    #[Locked]
    public array $checkout = [];

    /**
     * When each consent was given, kept with the payment (the browser cannot write it).
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $consentsGivenAt = [];

    public function mount(Request $request): mixed
    {
        $agency = $this->agency();
        $profile = auth()->user()->memberProfile;

        $this->agencyId = $agency->getKey();
        $this->principal->email = (string) auth()->user()->email;
        $this->principal->npn = (string) $profile?->npn;

        if (! $agency->needsActivation()) {
            return $this->redirectRoute('member.agency');
        }

        $activation = (array) ($agency->activation ?? []);

        // A bank payment the webhook recorded as failed. The page opens on the list, so show it at the
        // top (paymentMessage only shows in the review stage).
        if (($activation['status'] ?? null) === 'failed' && is_string($activation['message'] ?? null)) {
            $this->message = $activation['message'];
            $this->people->fillFromDraft(['rows' => is_array($activation['people'] ?? null) ? $activation['people'] : []]);
        }

        // Back from a bank or 3D Secure page (Stripe's return_url).
        $intent = $request->query('payment_intent');

        if (is_string($intent) && $intent !== '') {
            $this->finishPayment($intent);
        }

        return null;
    }

    private function agency(): Agency
    {
        $agency = AgencyPage::for(auth()->user())?->agency;

        abort_if($agency === null || ($this->agencyId !== 0 && $agency->getKey() !== $this->agencyId), 404);

        // Read again: the webhook may have activated it, or recorded a failed payment, meanwhile.
        return $agency->fresh() ?? abort(404);
    }

    protected function peopleListOpen(): bool
    {
        return $this->stage === 'list' && ! $this->processing();
    }

    protected function peopleCapacity(): int
    {
        return PeopleForm::MAX_HEADCOUNT - $this->people->headcount();
    }

    protected function peopleChanged(): void
    {
        $this->message = '';
    }

    protected function peopleSaved(): void {}

    /**
     * License copies of people being added belong to the agency until they are created.
     *
     * @return array{0: string, 1: int}
     */
    protected function licenseFileOwner(): array
    {
        return [PendingLicenseFile::OWNER_AGENCY, $this->agency()->getKey()];
    }

    protected function peopleCountText(): string
    {
        $count = count($this->people->rows);

        return $count.' '.($count === 1 ? 'person' : 'people').' on the list, and you.';
    }

    private function focus(string $id): void
    {
        $this->dispatch('join-focus', id: $id);
    }

    /**
     * "Review the cost": the whole list checked again, then the first year's dues.
     */
    public function reviewCost(): void
    {
        if (! $this->peopleListOpen()) {
            return;
        }

        $this->message = '';
        $people = $this->people;
        $people->normalize();

        if ($people->rows === []) {
            $this->message = 'Add at least one more person: an agency membership has two members or more, you included.';
            $this->focus('activate-message');

            return;
        }

        // Every licensed producer needs a license copy before the agency pays (LicenseCopy).
        $missing = array_values(array_unique([...$people->missingLicenseCopies(), ...array_map(
            fn (array $row) => trim($row['first_name'].' '.$row['last_name']),
            array_filter($people->rows, fn (array $row) => $row['license_file'] !== '' && PendingLicenseFile::findFor($row['license_file'], PendingLicenseFile::OWNER_AGENCY, $this->agency()->getKey()) === null),
        )]));

        if ($missing !== []) {
            $this->message = 'Upload a copy of the license for '.implode(', ', $missing).' first.';
            $this->focus('activate-message');

            return;
        }

        if ($people->problems !== [] || ! $people->entryIsEmpty()) {
            $this->message = $people->problems !== []
                ? 'Fix or skip the rows from your CSV first.'
                : 'Add the person in the form to the list first, or clear the form.';
            $this->focus('activate-message');

            return;
        }

        if ($this->peopleCapacity() < 0) {
            $this->message = $people->messages()['rows.max'];
            $this->focus('activate-message');

            return;
        }

        $people->validate($people->rules(), $people->messages(), $people->validationAttributes());

        $this->stage = 'review';
        $this->checkout = [];
        $this->paymentMessage = '';
        $this->focus('activate-review');
    }

    public function backToList(): void
    {
        if ($this->processing()) {
            return;
        }

        $this->stage = 'list';
        $this->checkout = [];
        $this->message = '';
        $this->paymentMessage = '';
    }

    public function updated(string $property): void
    {
        $key = Str::after($property, 'review.');

        if (! str_starts_with($property, 'review.') || ! array_key_exists($key, ReviewForm::CONSENTS)) {
            return;
        }

        if ($this->review->{$key}) {
            $this->consentsGivenAt[$key] = now()->toIso8601String();
        } else {
            unset($this->consentsGivenAt[$key]);
        }

        $this->resetErrorBag($property);
        $this->paymentMessage = '';
    }

    /**
     * "Review payment": Stripe.js turned the Payment Element into a confirmation token; what it
     * says about the payment method decides the credit card surcharge, shown before paying.
     */
    public function preparePayment(string $confirmationToken): void
    {
        if (! $this->paymentOpen()) {
            return;
        }

        $this->paymentMessage = '';
        $this->review->validate();

        try {
            $method = app(AgencyCheckout::class)->paymentMethod($confirmationToken);
        } catch (CheckoutException $e) {
            $this->checkout = [];
            $this->paymentFailedWith($e->getMessage());

            return;
        }

        $quote = $this->priceFor($method['funding']);

        $this->checkout = [
            'token' => $confirmationToken,
            'type' => $method['type'],
            'funding' => $method['funding'],
            'label' => $method['label'],
            'subtotal' => $quote->subtotal,
            'surcharge' => $quote->surcharge,
            'total' => $quote->total,
        ];

        $this->focus('payment-total');
    }

    public function clearPaymentPreview(): void
    {
        $this->checkout = [];
    }

    /**
     * "Pay": checked again on the server, the customer and the subscription are created (or found
     * again: the same click twice creates nothing new) and the browser gets the payment's client
     * secret. Null when the payment cannot go ahead; the page says why.
     *
     * @return array{clientSecret: string, confirmationToken: string, returnUrl: string}|null
     */
    public function startPayment(): ?array
    {
        if (! $this->paymentOpen() || $this->checkout === []) {
            return null;
        }

        $this->paymentMessage = '';
        $this->review->validate();

        $people = $this->people;
        $people->normalize();

        if ($people->rows === [] || ! $people->passes() || $people->missingLicenseCopies() !== []) {
            $this->paymentFailedWith('Please check your list of people before paying: something there needs attention.');

            return null;
        }

        $quote = $this->priceFor($this->checkout['funding'] ?? null);

        if ($quote->total !== ($this->checkout['total'] ?? null)) {
            $this->checkout = ['subtotal' => $quote->subtotal, 'surcharge' => $quote->surcharge, 'total' => $quote->total] + $this->checkout;
            $this->paymentFailedWith('The total is now '.Money::format($quote->total).'. Please check it and choose Pay again.');

            return null;
        }

        $agency = $this->agency();
        $snapshot = $this->snapshot($quote);
        $content = hash('sha256', (string) json_encode(Arr::except($snapshot, ['consents'])));

        try {
            $started = app(AgencyCheckout::class)->startActivation($agency, $quote, $content, (array) ($agency->activation ?? []));
        } catch (CheckoutException $e) {
            $this->paymentFailedWith($e->getMessage());

            return null;
        }

        $agency->forceFill(['activation' => [
            'status' => 'started',
            'customer' => $started['customer'],
            'subscription' => $started['subscription'],
            'payment_intent' => $started['payment_intent'],
            'content' => $content,
            'snapshot' => $snapshot,
            'message' => null,
        ]])->saveQuietly();

        return [
            'clientSecret' => $started['client_secret'],
            'confirmationToken' => (string) $this->checkout['token'],
            'returnUrl' => route('member.agency.activate'),
        ];
    }

    /**
     * After Stripe.js confirmed the payment (or a bank / 3D Secure page sent the principal back):
     * a payment that succeeded activates the agency now; a bank payment still processing waits for
     * the webhook; anything else stays here with the reason.
     */
    public function finishPayment(string $paymentIntentId): mixed
    {
        $agency = $this->agency();
        $activation = (array) ($agency->activation ?? []);

        if (! $agency->needsActivation()) {
            return $this->redirectRoute('member.agency');
        }

        if (! is_string($activation['customer'] ?? null) || ! is_string($activation['subscription'] ?? null)) {
            return null;
        }

        $checkout = app(AgencyCheckout::class);

        try {
            $intent = $checkout->paymentIntent($paymentIntentId);

            if ($intent->customer !== $activation['customer']) {
                throw new CheckoutException(CheckoutException::GENERIC);
            }

            if ($intent->status === 'succeeded') {
                $subscription = $checkout->subscription($activation['subscription']);
                app(AgencyEnrollment::class)->activate($agency, $subscription->id, $activation['customer'], AgencyCheckout::periodEnd($subscription));
                session()->flash('status', 'Your agency membership is active. Everyone you added gets an email invitation; your receipt is in your email.');

                return $this->redirectRoute('member.agency');
            }
        } catch (CheckoutException $e) {
            $this->stage = 'review';
            $this->paymentFailedWith($e->getMessage());

            return null;
        }

        if ($intent->status === 'processing') {
            $agency->forceFill(['activation' => ['status' => 'processing'] + $activation])->saveQuietly();
            $this->checkout = [];

            return null;
        }

        $this->stage = 'review';
        $this->paymentFailed(
            $intent->status === 'requires_action' ? 'payment_intent_authentication_failure' : (string) ($intent->last_payment_error->code ?? ''),
            (string) ($intent->last_payment_error->decline_code ?? ''),
        );

        return null;
    }

    /**
     * Stripe.js reported that the payment did not go through: nothing was charged.
     */
    public function paymentFailed(string $code = '', string $declineCode = ''): void
    {
        if ($this->stage !== 'review') {
            return;
        }

        // The confirmation token is spent: the details are reviewed again.
        $this->checkout = [];
        $this->paymentFailedWith(CheckoutException::forCode(Str::limit($code, 60, ''), Str::limit($declineCode, 60, '')));
    }

    private function paymentFailedWith(string $message): void
    {
        $this->paymentMessage = $message;
        $this->focus('payment-message');
    }

    private function paymentOpen(): bool
    {
        return $this->stage === 'review' && $this->agency()->needsActivation() && ! $this->processing() && AgencyCheckout::isConfigured();
    }

    /**
     * A bank payment is on its way: nothing can change until Stripe says.
     */
    public function processing(): bool
    {
        return ($this->agency()->activation['status'] ?? null) === 'processing';
    }

    /**
     * The first year's dues for the principal and everyone on the list, as the enrollment prices it.
     */
    public function priceFor(?string $cardFunding): AgencyQuote
    {
        $agency = $this->agency();

        return app(AgencyPricingService::class)->quote(
            $this->people->headcount(),
            now(),
            $agency->partnerCode,
            $cardFunding,
            payerState: $agency->legalState(),
            employees: AgencyRosterChanges::kinds($this->people->rows)['employees'],
        );
    }

    /**
     * What is being paid for, as it is now; the agency is activated from this, whatever changes later.
     *
     * @return array<string, mixed>
     */
    private function snapshot(AgencyQuote $quote): array
    {
        return [
            'people' => ['rows' => $this->people->rows],
            'consents' => ['version' => ReviewForm::CONSENT_VERSION, 'given_at' => $this->consentsGivenAt],
            'quote' => [
                'tier' => $quote->tier->value,
                'rate_type' => $quote->rateType->value,
                'rate' => $quote->rate,
                'tier_rate' => $quote->tierRate,
                'headcount' => $quote->headcount,
                'seats' => $quote->seats,
                'minimum_applied' => $quote->minimumApplied(),
                'subtotal' => $quote->subtotal,
                'surcharge' => $quote->surcharge,
                'total' => $quote->total,
                'partner_rate_applied' => $quote->partnerRateApplied,
                'partner_code_id' => $quote->partnerCodeValid ? $this->agency()->partner_code_id : null,
            ],
            'payment_method' => ['type' => $this->checkout['type'] ?? null, 'funding' => $this->checkout['funding'] ?? null],
        ];
    }

    public function render(): View
    {
        $agency = $this->agency();

        return view('livewire.member.activate-agency', [
            'personTypes' => collect(PersonType::cases())->mapWithKeys(fn (PersonType $type) => [$type->value => $type->label()])->all(),
            // The add form's choices: licensed producers only while agency employees are off.
            'typeChoices' => PersonType::options(),
            'states' => UsStates::ALL,
            'agency' => $agency,
            'quote' => $this->stage === 'review' ? $this->priceFor(null) : null,
            'kinds' => AgencyRosterChanges::kinds($this->people->rows),
            'isProcessing' => $this->processing(),
            'stripeKey' => (string) config('services.stripe.key'),
            'consents' => ReviewForm::CONSENTS,
            'termsUrl' => config('portal.registration.terms_url'),
            'privacyUrl' => config('portal.registration.privacy_url'),
            'paymentConfigured' => AgencyCheckout::isConfigured(),
            'surchargeApplies' => app(AgencyPricingService::class)->surchargeApplies($agency->legalState()),
        ]);
    }
}
