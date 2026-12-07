{{--
    The agency has joined (Figma 9:118, mobile 9:236): what was paid and when it renews, the way into the portal,
    and everyone with their invitation's status. The principal's email (AgencyWelcome) carries the receipt.
--}}
@php
    $principal = $enrolled?->members->first(fn ($member) => $member->agency_role === \App\Enums\AgencyRole::Principal);
    $paidWith = (string) ($receipt['label'] ?? '');
    // "Visa ending 4242" as in the design: the card's funding is not repeated here.
    $paidWith = str_replace('···· ', 'ending ', (string) preg_replace('/ (credit|debit|prepaid) card /', ' ', $paidWith));
    $signIn = (string) (config('portal.agency_welcome.login_url') ?: url('/nova/login'));
@endphp
<div>
    <x-join-v2.header title="Agency membership" />
    <main class="jv2-main jv2-done">
        <section class="jv2-done-card" aria-labelledby="done-title">
            <img class="jv2-done-mark" src="{{ asset('portal/img/join/agency-joined.svg') }}" alt="" width="56" height="56">
            <h1 id="done-title">Your agency has now joined the ProPerX Alliance.</h1>
            <p class="jv2-lead">We've emailed each person an invitation to set up their member account.</p>

            @if ($enrolled)
                <dl class="jv2-facts">
                    <div><dt>Agency</dt><dd>{{ $enrolled->legal_name }}</dd></div>
                    <div><dt>Tier</dt><dd>{{ $enrolled->tier->label() }} · {{ $enrolled->members->count() }} {{ $enrolled->members->count() === 1 ? 'person' : 'people' }}</dd></div>
                    @if ($receipt !== [])
                        <div>
                            <dt>Paid today</dt>
                            <dd>{{ \App\Support\Money::exact((int) ($receipt['total'] ?? 0)) }}@if ($paidWith !== '') · {{ $paidWith }}@endif</dd>
                        </div>
                    @endif
                    <div>
                        <dt>Renews</dt>
                        <dd>{{ $enrolled->paid_through_at?->timezone(config('agency.founding_cutoff_timezone'))->format('F j, Y') ?? 'In a year' }} · {{ strtolower($enrolled->rate_type->label()) }} rate</dd>
                    </div>
                </dl>
                @if (($receipt['surcharge'] ?? 0) > 0)
                    <p class="jv2-done-note">Includes the credit card surcharge of {{ \App\Support\Money::exact((int) $receipt['surcharge']) }} on dues of {{ \App\Support\Money::exact((int) ($receipt['subtotal'] ?? 0)) }}.@if (! empty($receipt['minimum_line'])) {{ $receipt['minimum_line'] }}.@endif</p>
                @elseif (! empty($receipt['minimum_line']))
                    <p class="jv2-done-note">{{ $receipt['minimum_line'] }}.</p>
                @endif
            @endif

            <div class="jv2-done-actions">
                <a class="jv2-btn jv2-btn-primary" href="{{ $signIn }}">Go to agency dashboard</a>
                @if ($principal?->user)
                    <p>A receipt is on its way to {{ $principal->user->email }}.</p>
                @endif
            </div>
        </section>

        @if ($enrolled)
            <section class="jv2-invites" aria-labelledby="invites-title">
                <h2 id="invites-title">Invitations</h2>
                <ol>
                    @foreach ($enrolled->members as $member)
                        <li>
                            <span>
                                <span class="jv2-invite-name">{{ trim($member->first_name.' '.$member->last_name) }}</span>
                                <span class="jv2-invite-meta">{{ $member->user?->email }} · {{ $member->person_type?->label() }}@if ($member->agency_role === \App\Enums\AgencyRole::Principal) · Principal @endif</span>
                            </span>
                            @if ($member->invite_status === \App\Enums\InviteStatus::AccountActive)
                                <x-join-v2.badge type="ok">{{ $member->invite_status->label() }}</x-join-v2.badge>
                            @elseif ($member->invite_status === \App\Enums\InviteStatus::Invited)
                                <x-join-v2.badge type="info"><x-join-v2.icon name="mail" size="16" />{{ $member->invite_status->label() }}</x-join-v2.badge>
                            @else
                                <x-join-v2.badge>{{ $member->invite_status?->label() }}</x-join-v2.badge>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </main>
</div>
