{{--
    My agency in the enrollment's new look (AGENCY_WIZARD_V2; Figma "Agency dashboard": roster 12:2, remove 12:499,
    billing and agency profile 13:2), inside the member area's shell (option A). Same data, routes and rules as
    member/agency.blade.php: chips and search (documents.js, nothing sent), "Resend invitation", "Remove" with its
    reason (?remove=id, here a dialog), "Keep", and the agency's details with the FEIN read-only. The billing
    card reads the portal's own records; payment method and invoices stay on /member/billing (its page alone may
    send a form to Stripe's billing page).
--}}
@php
    use App\Enums\AgencyTier;
    use App\Support\AgencyAddress;
    use App\Support\Money;
    use App\Support\UsStates;

    $plan = $billing->plan();
    $rateKind = $summary['rate_kind'];
    $rateBadge = match (true) {
        str_starts_with($rateKind, 'Partner') => 'Partner',
        $plan['founding'] => 'Founding',
        default => null,
    };
    $people_count = $summary['people'];
    $dialog = $removing !== null && $removing['can_remove'];
    $legal = old('legal_address', $legalAddress ?? AgencyAddress::EMPTY);
    $mailing = old('mailing_address', $mailingAddress ?? AgencyAddress::EMPTY);
    $sameAsLegal = (bool) old('mailing_same_as_legal', $agency->mailing_same_as_legal);
    $firstInvalid = collect(['legal_name', 'dba', 'agency_type', 'agency_npn', 'phone', 'billing_email', 'website'])->first(fn ($field) => $errors->has($field));
    $inviteBadge = fn (array $person) => $person['invite_variant'] === 'success' ? ['ok', null] : ['info', 'mail'];
    $licenseBadge = fn (array $person) => match ($person['license_variant']) {
        'success' => ['ok', null],
        'danger' => ['warning', '!'],
        'warning' => ['info', '…'],
        default => ['neutral', '–'],
    };
@endphp
<x-member.layout :page="$page" :title="$title" :styles="['join-v2.css', 'agency-v2.css']">
    <div class="jv2 pav2">
        <div class="pav2-page" @if ($dialog) inert @endif>
            <div class="pav2-head">
                <h2 class="pav2-agency">{{ $agency->legal_name }}</h2>
                <span class="jv2-badge jv2-badge-info pav2-plan">{{ $summary['tier'] ?? 'Agency' }} · {{ $rateKind }}</span>
                @if ($plan['variant'] !== 'success')
                    <span class="jv2-badge jv2-badge-{{ $plan['variant'] === 'danger' ? 'danger' : 'warning' }}">{{ $summary['status'] }}</span>
                @endif
            </div>

            {{-- A staff-created agency, not paid yet (Agency::needsActivation): activation instead of Add people. --}}
            @if ($agency->needsActivation())
                <x-join-v2.notice role="status">ProPerX has set up your agency. To make it active, add the people joining with you (at least one more person) and pay the first year's dues. <a href="{{ route('member.agency.activate') }}">Activate your agency</a></x-join-v2.notice>
            @endif
            @if (session('status'))
                <x-join-v2.notice type="ok" role="status">{{ session('status') }}</x-join-v2.notice>
            @endif
            @if (session('agency_error'))
                <x-join-v2.notice type="danger" role="alert">{{ session('agency_error') }}</x-join-v2.notice>
            @endif
            @if ($summary['minimum_applies'])
                <x-join-v2.notice role="status">Your agency is billed for at least {{ config('agency.minimum_headcount') }} members. Adding {{ \App\Enums\PersonType::employeesEnabled() ? 'your W2 employees or another producer' : 'another licensed producer' }} up to that number costs nothing extra.</x-join-v2.notice>
            @endif

            {{-- People (Figma 12:2) --}}
            <section class="jv2-section pav2-card pav2-people" id="people" aria-labelledby="people-title">
                <div class="pav2-card-head">
                    <h2 id="people-title">People <span class="pav2-count">· {{ $people_count }}</span></h2>
                    @if ($agency->needsActivation())
                        <a class="jv2-btn jv2-btn-primary pav2-add" href="{{ route('member.agency.activate') }}"><x-join-v2.icon name="plus" />Activate your agency</a>
                    @else
                        <a class="jv2-btn jv2-btn-primary pav2-add" href="{{ route('member.agency.add') }}"><x-join-v2.icon name="plus" />Add people</a>
                    @endif
                </div>

                <div class="pav2-tools">
                    <x-ppx.chips class="pav2-chips" data-ppx-chips-swap="people-chips" :options="collect(\App\Member\AgencyPage::FILTERS)->map(fn ($label, $key) => $label.' ('.$counts[$key].')')->all()" :current="$filter" :action="false" :href="fn ($key) => route('member.agency', $key === 'all' ? [] : ['filter' => $key]).'#people'" label="People by status" />
                    <label class="pav2-search" data-ppx-doc-search hidden>
                        <span class="sr-only">Search people</span>
                        <input class="jv2-input" type="search" placeholder="Search people" autocomplete="off">
                    </label>
                </div>

                <div class="pav2-list" data-ppx-chips-area data-ppx-chips-swap="people">
                @if ($people->isEmpty())
                    <p class="pav2-empty">No people in this group.</p>
                @else
                    <table class="pav2-table">
                        <caption class="sr-only">People in your agency</caption>
                        <thead>
                            <tr>
                                <th scope="col">Name</th>
                                <th scope="col">Person type</th>
                                <th scope="col">Invite status</th>
                                <th scope="col">License status</th>
                                <th scope="col" class="pav2-cell-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($people as $person)
                                @php
                                    [$inviteTone, $inviteMark] = $inviteBadge($person);
                                    [$licenseTone, $licenseMark] = $licenseBadge($person);
                                @endphp
                                <tr data-ppx-doc-row data-search="{{ mb_strtolower($person['name'].' '.$person['email'].' '.$person['type'].' '.$person['invite'].' '.$person['license'].' '.$person['account']) }}">
                                    <td class="pav2-cell-name">
                                        <span class="pav2-name">{{ $person['name'] }}</span>
                                        @if ($person['principal'])<span class="jv2-badge jv2-badge-navy">Principal</span>@endif
                                        <span class="pav2-email">{{ $person['email'] }}</span>
                                        @if ($person['account_variant'] === 'danger')
                                            <span class="jv2-badge jv2-badge-danger pav2-sub">Account {{ mb_strtolower($person['account']) }}</span>
                                        @endif
                                        @if ($person['leaves_on'])
                                            <span class="jv2-badge jv2-badge-warning pav2-sub">Leaves {{ $person['leaves_on']->format('M j, Y') }}</span>
                                        @endif
                                    </td>
                                    <td class="pav2-cell-type"><span class="pav2-m-label">Person type</span>{{ $person['type'] === 'Employee' ? 'Agency employee' : 'Licensed producer' }}</td>
                                    <td class="pav2-cell-status">
                                        <span class="pav2-m-label">Invite status</span>
                                        <x-join-v2.badge :type="$inviteTone">@if ($inviteMark)<x-join-v2.icon :name="$inviteMark" size="16" />@endif{{ $person['invite'] }}</x-join-v2.badge>
                                    </td>
                                    <td class="pav2-cell-status">
                                        <span class="pav2-m-label">License status</span>
                                        <x-join-v2.badge :type="$licenseTone">@if ($licenseMark)<span aria-hidden="true">{{ $licenseMark }}</span>@endif{{ $person['license'] ?? 'Not applicable' }}</x-join-v2.badge>
                                        @if ($person['copy_needed'])
                                            <span class="pav2-reason">License copy needed</span>
                                        @endif
                                        @if ($person['reason'])
                                            <span class="pav2-reason">{{ $person['reason'] }}</span>
                                        @endif
                                    </td>
                                    <td @class(['pav2-cell-actions', 'is-empty' => ! $person['can_resend'] && ! $person['leaves_on'] && ! $person['can_remove']])>
                                        <span class="pav2-actions">
                                            @if ($person['can_resend'] && ! $person['leaves_on'])
                                                @if ($person['resend_after'])
                                                    <span class="pav2-muted">Invitation sent recently</span>
                                                @else
                                                    <form method="POST" action="{{ route('member.agency.resend', $person['id']) }}">
                                                        @csrf
                                                        <button type="submit" class="jv2-link jv2-link-sm">Resend invitation<span class="sr-only"> to {{ $person['name'] }}</span></button>
                                                    </form>
                                                @endif
                                            @endif
                                            @if ($person['leaves_on'])
                                                <form method="POST" action="{{ route('member.agency.keep', $person['id']) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="pav2-btn-row">Keep<span class="sr-only"> {{ $person['name'] }} in the agency</span></button>
                                                </form>
                                            @elseif ($person['can_remove'])
                                                <a class="pav2-btn-row" href="{{ route('member.agency', ['remove' => $person['id']]) }}">Remove<span class="sr-only"> {{ $person['name'] }}</span></a>
                                            @endif
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="pav2-empty" data-ppx-doc-none hidden>Nobody matches your search.</p>
                @endif
                </div>
            </section>

            <div class="pav2-columns">
                {{-- Billing (Figma 13:2, left) --}}
                <section class="jv2-section pav2-card" id="billing" aria-labelledby="billing-title">
                    <h2 id="billing-title">Billing</h2>
                    <dl class="pav2-facts">
                        <div><dt>Tier</dt><dd>{{ $summary['tier'] ?? '—' }} · {{ $plan['quantity'] ?? $people_count.' people' }}</dd></div>
                        <div><dt>Rate</dt><dd>
                            @if ($plan['rate'] !== null)
                                {{ Money::format($plan['rate']) }} per person / year
                                @if ($rateBadge)<span class="jv2-badge pav2-rate-badge">{{ $rateBadge }}</span>@endif
                            @else
                                —
                            @endif
                        </dd></div>
                        <div><dt>Annual total</dt><dd>{{ $plan['total'] !== null ? Money::exact($plan['total']) : '—' }}</dd></div>
                        <div><dt>Renews</dt><dd>{{ $plan['renews_at']?->format('F j, Y') ?? '—' }}</dd></div>
                    </dl>
                    <div class="pav2-method">
                        <div>
                            <p class="pav2-method-label">Payment method and invoices</p>
                            <p class="pav2-method-text">Update your card or bank account and see your invoices.</p>
                        </div>
                        <a class="jv2-btn jv2-btn-outline" href="{{ route('member.billing') }}">Open billing</a>
                    </div>
                    <p class="jv2-hint">The annual total is before any credit card surcharge. Payments are processed securely by Stripe.</p>
                </section>

                {{-- Agency profile (Figma 13:2, right): every field of screen 3, the FEIN read-only --}}
                <section class="jv2-section pav2-card" id="details" aria-labelledby="details-title">
                    <h2 id="details-title">Agency profile</h2>
                    @if ($errors->any())
                        <x-join-v2.notice type="danger" role="alert" class="pav2-form-errors">Please check the highlighted fields.</x-join-v2.notice>
                    @endif
                    <form class="pav2-form" method="POST" action="{{ route('member.agency.update') }}" novalidate>
                        @csrf
                        @method('PATCH')
                        <x-agency-v2.field name="legal_name" label="Agency legal name" :value="$agency->legal_name" autocomplete="organization" required :autofocus="$firstInvalid === 'legal_name'" />
                        <x-agency-v2.field name="dba" label="DBA" :value="$agency->dba" hint="Doing business as, if different." :autofocus="$firstInvalid === 'dba'" />
                        <div class="jv2-grid jv2-grid-2">
                            <x-agency-v2.field name="agency_type" label="Agency type" :options="$agencyTypes" :value="$agency->agency_type?->value" required :autofocus="$firstInvalid === 'agency_type'" />
                            <x-agency-v2.field name="agency_npn" label="Agency NPN" :value="$agency->agency_npn" inputmode="numeric" maxlength="10" data-jv2-mask="npn" class="is-mono" hint="Only if the agency holds an entity license." :autofocus="$firstInvalid === 'agency_npn'" />
                        </div>
                        <div class="jv2-field">
                            <span class="jv2-label">FEIN</span>
                            <p class="pav2-static jv2-mono">{{ $agency->fein ?: '—' }}</p>
                            <p class="jv2-hint">{{ $feinHint }}.</p>
                        </div>
                        <div class="jv2-grid jv2-grid-2">
                            <x-agency-v2.field name="phone" type="tel" label="Business phone" :value="$agency->phone" autocomplete="tel" inputmode="tel" data-jv2-mask="phone" required :autofocus="$firstInvalid === 'phone'" />
                            <x-agency-v2.field name="billing_email" type="email" label="Billing email" :value="$agency->billing_email" autocomplete="email" data-jv2-mask="email" autocapitalize="off" spellcheck="false" required hint="Invoices and receipts go here." :autofocus="$firstInvalid === 'billing_email'" />
                        </div>
                        <x-agency-v2.field name="website" label="Website" :value="$agency->website" autocomplete="url" data-jv2-mask="website" inputmode="url" :autofocus="$firstInvalid === 'website'" />

                        @include('member.agency-v2-address', ['prefix' => 'legal_address', 'values' => $legal, 'legend' => 'Business address', 'stored' => $legalAddress === null ? $agency->legal_address : null, 'hint' => 'A street address; no P.O. boxes.'])

                        <div class="pav2-mailing-toggle">
                            <input type="hidden" name="mailing_same_as_legal" value="0">
                            <div class="jv2-check">
                                <input id="agency-mailing-same" type="checkbox" name="mailing_same_as_legal" value="1" @checked($sameAsLegal)>
                                <label for="agency-mailing-same">Mailing address is the same</label>
                            </div>
                        </div>
                        <div class="pav2-mailing">
                            @include('member.agency-v2-address', ['prefix' => 'mailing_address', 'values' => $mailing, 'legend' => 'Mailing address', 'stored' => $mailingAddress === null && ! $agency->mailing_same_as_legal ? $agency->mailing_address : null, 'hint' => null])
                        </div>

                        <div class="jv2-actions">
                            <button type="submit" class="jv2-btn jv2-btn-primary">Save changes</button>
                        </div>
                    </form>
                </section>
            </div>
        </div>

        {{-- Remove a person (Figma 12:499): effective at the renewal, no refund; the reason stays required. --}}
        @if ($dialog)
            @php
                $staying = max(0, $summary['continuing'] - 1);
                $renewalTier = AgencyTier::forHeadcount(max($staying, (int) config('agency.minimum_headcount')));
                $first = $removing['first_name'] !== '' ? $removing['first_name'] : $removing['name'];
                $lastOnes = $staying < (int) config('agency.minimum_headcount');
            @endphp
            <div class="pav2-backdrop">
                <div class="pav2-dialog" role="dialog" aria-modal="true" aria-labelledby="remove-title" aria-describedby="remove-text">
                    <form method="POST" action="{{ route('member.agency.remove', $removing['id']) }}" id="remove-{{ $removing['id'] }}">
                        @csrf
                        <div class="pav2-dialog-body">
                            <h2 id="remove-title">Remove {{ $removing['name'] }}?</h2>
                            <p id="remove-text">The removal takes effect at your next renewal on <strong>{{ $removalDate->format('F j, Y') }}</strong>. {{ $first }} keeps full membership until then.</p>
                            <x-join-v2.notice type="warning">There's no refund for the time remaining.</x-join-v2.notice>
                            <p class="pav2-dialog-small">
                                Your agency will have {{ $staying }} {{ $staying === 1 ? 'person' : 'people' }} at renewal and
                                {{ $agency->tier === $renewalTier ? 'stay at' : 'move to' }} {{ $renewalTier->label() }}.
                                @if ($lastOnes)
                                    It is always billed for at least {{ config('agency.minimum_headcount') }} members.
                                @endif
                                We'll email {{ $first }} a link to apply as an individual member.
                            </p>
                            <x-agency-v2.field name="reason" :label="'Why is '.$first.' leaving?'" :options="$removalReasons" placeholder="Choose a reason" required autofocus />
                        </div>
                        <div class="pav2-dialog-foot">
                            <a class="jv2-link" href="{{ route('member.agency') }}#people">Keep {{ $first }}</a>
                            <button type="submit" class="jv2-btn pav2-btn-danger">Remove at renewal</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>

    <script src="{{ \App\Support\PortalAsset::url('documents.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
</x-member.layout>
