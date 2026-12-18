{{--
    The partner's dashboard (Partner Pages brief, "Dashboard"; App\Partner\PartnerResults): counts
    for this month and to date, then the same counts month by month. "Opted in" is shown only
    while portal.partner_area.opt_ins is on (SmartMode CRM reports the opt-ins). Counts only: no agent or
    member is named and no detail of a person is shown. Also staff's view of one partner
    ($staffView). No dollar amounts: compensation is not shown here.
--}}
<x-partner.layout :page="$page" :title="$title" :partner="$partner" :staff-view="$staffView" :nova-url="$novaUrl ?? null">
    <div class="ppx-agency">
        <div class="ppx-agency__intro">
            <p class="ppx-docs__lead">Agents who came to ProPerX through your link, your QR code or your code {{ $partner->code }}.</p>
        </div>

        <div class="ppx-stats ppx-stats--partner{{ $optIns ? '' : ' ppx-stats--partner-3' }}" aria-label="Results for {{ $currentMonth }} and to date">
            <section class="ppx-stat ppx-stat--hero" aria-labelledby="ppx-partner-name">
                <span class="ppx-stat__icon"><x-member.icon name="badge-check" class="ppx-stat__svg" /></span>
                <h2 class="ppx-stat__eyebrow">Partner</h2>
                <p class="ppx-stat__value" id="ppx-partner-name">{{ $partner->partner_name }}</p>
                <p class="ppx-stat__meta">
                    <x-ppx.badge :variant="$partner->isValid() ? 'on-navy-success' : 'on-navy-warning'">{{ $partner->isValid() ? 'Active' : 'Paused' }}</x-ppx.badge>
                    <span>Code {{ $partner->code }}</span>
                </p>
            </section>

            @if ($optIns)
            <section class="ppx-stat" aria-labelledby="ppx-partner-opted-in">
                <span class="ppx-stat__icon ppx-stat__icon--green"><x-member.icon name="check" class="ppx-stat__svg" /></span>
                <h2 class="ppx-stat__eyebrow" id="ppx-partner-opted-in">Opted in · {{ $currentMonth }}</h2>
                <p class="ppx-stat__value">{{ number_format($counts['opted_in']['month']) }}</p>
                <p class="ppx-stat__meta"><span>{{ number_format($counts['opted_in']['total']) }} to date</span></p>
            </section>
            @endif

            <section class="ppx-stat" aria-labelledby="ppx-partner-joined">
                <span class="ppx-stat__icon ppx-stat__icon--green"><x-member.icon name="profile" class="ppx-stat__svg" /></span>
                <h2 class="ppx-stat__eyebrow" id="ppx-partner-joined">Joined as members · {{ $currentMonth }}</h2>
                <p class="ppx-stat__value">{{ number_format($counts['joined']['month']) }}</p>
                <p class="ppx-stat__meta"><span>{{ number_format($counts['joined']['total']) }} to date</span></p>
            </section>

            <section class="ppx-stat" aria-labelledby="ppx-partner-health">
                <span class="ppx-stat__icon ppx-stat__icon--green"><x-member.icon name="benefit-health" class="ppx-stat__svg" /></span>
                @if ($healthEnrollment)
                    <h2 class="ppx-stat__eyebrow" id="ppx-partner-health">Enrolled in group health</h2>
                    <p class="ppx-stat__value">{{ $counts['enrolled']['total'] }}</p>
                    <p class="ppx-stat__meta"><span>to date</span></p>
                @else
                    {{-- No count: information about the plan's enrollment only. --}}
                    <h2 class="ppx-stat__eyebrow" id="ppx-partner-health">Group health enrollment</h2>
                    <p class="ppx-stat__value">{{ $healthStatus['status'] }}</p>
                    <p class="ppx-stat__meta"><span>{{ $healthStatus['note'] }}</span></p>
                @endif
            </section>
        </div>

        <x-ppx.card title="Month by month" heading="h2" id="months">
            <div class="ppx-doc-table__wrap">
                <table class="ppx-doc-table ppx-partner__table">
                    <caption class="ppx-visually-hidden">{{ $optIns ? 'Agents who opted in and joined, by month' : 'Agents who joined, by month' }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">Month</th>
                            @if ($optIns)<th scope="col">Opted in</th>@endif
                            <th scope="col">Joined as members</th>
                            <th scope="col">Report</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($months as $month)
                            <tr id="month-{{ $month['key'] }}">
                                <td data-label="Month">{{ $month['label'] }}</td>
                                @if ($optIns)<td data-label="Opted in">{{ number_format($month['opted_in']) }}</td>@endif
                                <td data-label="Joined as members">{{ number_format($month['joined']) }}</td>
                                <td data-label="Report"><x-ppx.button variant="secondary" size="sm" icon="download" :href="$month['report_url']">Report (PDF)<span class="ppx-visually-hidden"> for {{ $month['label'] }}</span></x-ppx.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ppx.card>

        <p class="ppx-partner__footnote">These are counts only: to protect agents' privacy, names and member details are not shown here.@if ($healthEnrollment) Group health enrollment is one count to date, and a small number is shown only as "fewer than".@else Group health enrollments are not counted here.@endif Questions about your results: {{ config('portal.partner_area.support_phone') }} or <a href="mailto:{{ config('portal.partner_area.support_email') }}">{{ config('portal.partner_area.support_email') }}</a>.</p>
    </div>
</x-partner.layout>
