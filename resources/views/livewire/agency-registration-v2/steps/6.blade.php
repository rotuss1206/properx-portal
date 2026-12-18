{{--
    Screen 6 · Review and pay (Figma 8:301 credit card, 8:420 bank account, 8:539 payment failed, 8:658 processing,
    9:2 mobile). The summary, the four required consents (current wording, ReviewForm::CONSENTS), then how to pay
    (decision D3): Card or Bank account (ACH) chosen above the fields; Stripe's Payment Element shows only the chosen
    kind (public/portal/join-payment-v2.js). A card is read as soon as its details are complete: a credit card adds the
    surcharge to the "Due today" card and the Pay button before anything is charged (Wizard::preparePayment, the
    server's amounts); debit, prepaid, unknown cards and bank accounts add nothing. One Pay button, in the navy card.
--}}
@php
    $quote = $this->quote;
    $counts = $this->peopleCounts();
    $partner = $this->partnerCode;
    $missingCopies = $this->missingLicenseCopies;
    $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
    $percent = rtrim(rtrim(number_format(config('agency.credit_card_surcharge_basis_points') / 100, 2), '0'), '.');
    $principalName = trim($principal->first_name.' '.$principal->last_name);
    $agencyName = $agency->legal_name !== '' ? $agency->legal_name : 'your agency';

    $subtotal = $checkout['subtotal'] ?? $quote?->subtotal;
    $surcharge = (int) ($checkout['surcharge'] ?? 0);
    $total = $checkout['total'] ?? $quote?->subtotal;

    // What keeps the Pay button off, and why (the consents are checked when it is pressed).
    $blocked = match (true) {
        ! $paymentConfigured => 'Online payment is not set up yet. Your enrollment is saved; please contact ProPerX to complete it.',
        $quote === null => 'Add your people first.',
        $missingCopies !== [] => 'Upload the license copies listed on the left first.',
        default => null,
    };
@endphp
<div class="jv2-columns jv2-review" data-join-review>
    <div class="jv2-open jv2-review-main">
        <div class="jv2-heading">
            <h1>Review and pay</h1>
        </div>

        @if ($paymentMessage)
            <div class="jv2-notice jv2-notice-danger jv2-payment-failed" id="payment-message" role="alert" tabindex="-1">
                <x-join-v2.icon name="alert" size="20" class="jv2-notice-mark" />
                <div>
                    <p class="jv2-notice-title">Your payment didn't go through.</p>
                    <p>{{ $paymentMessage }} Your roster is saved.</p>
                </div>
            </div>
        @endif

        @include('livewire.agency-registration-v2.steps.health-notice')

        <section class="jv2-section jv2-summary" aria-labelledby="summary-title">
            <h2 id="summary-title">Summary</h2>
            <dl>
                <div><dt>Agency <button type="button" class="jv2-link jv2-link-sm jv2-summary-edit" wire:click="goTo(3)" aria-label="Edit agency">Edit</button></dt><dd>{{ $agency->legal_name }}@if ($agency->dba !== '') <span class="jv2-summary-note">DBA {{ $agency->dba }}</span>@endif</dd></div>
                <div><dt>Principal <button type="button" class="jv2-link jv2-link-sm jv2-summary-edit" wire:click="goTo(4)" aria-label="Edit principal">Edit</button></dt><dd>{{ $principalName }}</dd></div>
                <div><dt>People <button type="button" class="jv2-link jv2-link-sm jv2-summary-edit" wire:click="goTo(5)" aria-label="Edit people">Edit</button></dt><dd>{{ $plural($people->headcount(), 'person', 'people') }}: {{ $plural($counts['producers'], 'licensed producer', 'licensed producers') }}{{ $counts['employees'] > 0 || \App\Enums\PersonType::employeesEnabled() ? ', '.$plural($counts['employees'], 'agency employee', 'agency employees') : '' }}</dd></div>
                @if ($quote)
                    @php $tier = $quote->tier; @endphp
                    <div><dt>Tier <button type="button" class="jv2-link jv2-link-sm jv2-summary-edit" wire:click="goTo(2)" aria-label="Edit tier">Edit</button></dt><dd>{{ $tier->label() }} · {{ $tier->maxHeadcount() === null ? $tier->minHeadcount().'+ people' : $tier->minHeadcount().'–'.$tier->maxHeadcount().' people' }}</dd></div>
                @endif
                @if ($partner)
                    <div><dt>Partner code <button type="button" class="jv2-link jv2-link-sm jv2-summary-edit" wire:click="goTo(1)" aria-label="Edit partner code">Edit</button></dt><dd class="jv2-mono">{{ $partner->code }}</dd></div>
                @endif
            </dl>
        </section>

        <section class="jv2-section jv2-consents" aria-labelledby="consents-title">
            <h2 id="consents-title">Please confirm</h2>
            <p class="jv2-hint">All four are required.</p>
            <div class="jv2-consent-list">
                @foreach ($consents as $key => $text)
                    <div class="jv2-consent">
                        <x-join-v2.checkbox :name="'review.'.$key" model="wire:model.live" boxed>
                            @if ($key === 'terms')
                                I agree to the <a href="{{ $termsUrl }}" target="_blank" rel="noopener">Terms of Service<span class="sr-only"> (opens in a new tab)</span></a>
                                and <a href="{{ $privacyUrl }}" target="_blank" rel="noopener">Privacy Policy<span class="sr-only"> (opens in a new tab)</span></a>.
                            @else
                                {{ $text }}
                            @endif
                        </x-join-v2.checkbox>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="jv2-section jv2-pay" aria-labelledby="pay-title">
            <h2 id="pay-title">How would you like to pay?</h2>

            @if ($missingCopies !== [])
                {{-- The client's rule (LicenseCopy): every licensed producer's license copy before payment. --}}
                <x-join-v2.notice type="warning" id="license-copies-needed" role="status">
                    <strong>{{ \App\Support\LicenseCopy::NEEDED }}:</strong> {{ implode(', ', $missingCopies) }}.
                    Upload each copy on <button type="button" class="jv2-link jv2-link-inline" wire:click="goTo(5)">step 5</button>@if (in_array($principalName, $missingCopies, true)) (yours on <button type="button" class="jv2-link jv2-link-inline" wire:click="goTo(4)">step 4</button>)@endif, then come back to pay.
                </x-join-v2.notice>
            @elseif (! $paymentConfigured)
                <x-join-v2.notice>Online payment is not set up yet. Your enrollment is saved; please contact ProPerX to complete it.</x-join-v2.notice>
            @else
                <fieldset class="jv2-fieldset">
                    <legend class="sr-only">Payment method</legend>
                    <div class="jv2-paychoices">
                        <label class="jv2-paychoice">
                            <input type="radio" name="pay-with" value="{{ \App\Livewire\AgencyRegistration\Wizard::PAY_CARD }}" wire:model.live="payWith" data-join-pay-with>
                            <span>
                                <span class="jv2-paychoice-title">Card</span>
                                <span class="jv2-paychoice-text">Credit or debit.@if ($surchargeApplies) {{ $percent }}% surcharge on credit cards.@endif</span>
                            </span>
                        </label>
                        <label class="jv2-paychoice">
                            <input type="radio" name="pay-with" value="{{ \App\Livewire\AgencyRegistration\Wizard::PAY_BANK }}" wire:model.live="payWith" data-join-pay-with>
                            <span>
                                <span class="jv2-paychoice-title">Bank account (ACH)</span>
                                <span class="jv2-paychoice-text">No surcharge</span>
                            </span>
                        </label>
                    </div>
                </fieldset>

                <div class="jv2-payment-fields">
                    <div class="jv2-payment-element" wire:ignore wire:key="payment-element"
                        data-join-payment data-key="{{ $stripeKey }}" data-amount="{{ $quote?->subtotal ?? 0 }}" data-currency="{{ config('agency.currency') }}"
                        data-return-url="{{ route('join.agency') }}" data-business="{{ config('portal.brand.name', 'ProPerX Alliance') }}"></div>
                    <p class="jv2-error" data-join-payment-error role="alert" hidden wire:ignore></p>

                    @if ($checkout !== [])
                        <x-join-v2.notice id="payment-total" tabindex="-1" role="status" class="jv2-detected">
                            @if ($checkout['type'] === 'card' && $checkout['surcharge'] > 0)
                                We detected a credit card, so a {{ $percent }}% surcharge is added. Pay by bank account to avoid it.
                            @else
                                {{ $checkout['label'] }}: no surcharge.
                            @endif
                        </x-join-v2.notice>
                    @endif
                </div>
            @endif
        </section>
    </div>

    <div class="jv2-aside">
        <aside class="jv2-price jv2-due" aria-labelledby="due-title" aria-live="polite">
            <h2 class="jv2-eyebrow" id="due-title">Due today</h2>
            @if ($quote)
                <p class="jv2-due-line">{{ $plural($quote->headcount, 'person', 'people') }} · {{ $quote->tier->label() }} · {{ \App\Support\Money::format($quote->rate) }} each</p>
                <dl class="jv2-due-lines">
                    <dt>Membership dues, 1 year</dt><dd>{{ \App\Support\Money::exact($subtotal) }}</dd>
                    @if ($surcharge > 0)
                        <dt>Credit card surcharge ({{ $percent }}%)</dt><dd>{{ \App\Support\Money::exact($surcharge) }}</dd>
                    @endif
                </dl>
                <p class="jv2-due-total"><span>Total</span><strong>{{ \App\Support\Money::exact($total) }}</strong></p>
                @if ($quote->minimumApplied())
                    <p class="jv2-price-note" data-minimum-line>{{ $quote->minimumLine() }}</p>
                @endif
                @if ($quote->rateType === \App\Enums\RateType::Founding)
                    <p class="jv2-price-note"><strong>Founding rate</strong> locked for as long as you stay a member.</p>
                @endif
                @if ($quote->partnerCodeValid)
                    <p class="jv2-price-small">{{ $quote->partnerRateApplied ? 'Partner rate applied (code '.$this->membership->partner_code.').' : "Your agency's rate is lower than the partner rate, so we applied it." }}</p>
                @endif
            @endif
            <p class="jv2-price-small">Renews yearly on {{ now()->addYear()->format('F j') }}. Dues are non-refundable and separate from health plan premiums, which the plan administrator bills.</p>

            <button type="button" class="jv2-btn jv2-btn-pay jv2-btn-lg jv2-btn-block" data-join-pay
                data-total="{{ $total ?? 0 }}" data-ready="{{ $checkout !== [] ? '1' : '0' }}"
                @if ($blocked) disabled aria-describedby="pay-blocked" @endif>
                <span class="jv2-pay-spinner" aria-hidden="true"></span>
                <span class="jv2-pay-label" data-label="Pay {{ $total !== null ? \App\Support\Money::exact($total) : '' }} and enroll my agency">Pay {{ $total !== null ? \App\Support\Money::exact($total) : '' }} and enroll my agency</span>
            </button>
            @if ($blocked)
                <p class="jv2-price-reason" id="pay-blocked">{{ $blocked }}</p>
            @endif
            <p class="jv2-price-reason jv2-pay-busy" data-join-payment-busy role="status" hidden wire:ignore></p>
        </aside>
        <div class="jv2-back">
            <button type="button" class="jv2-link" wire:click="back" wire:loading.attr="disabled">← Back to Add your people</button>
        </div>
    </div>
</div>
