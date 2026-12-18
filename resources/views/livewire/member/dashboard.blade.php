<div class="ppx-dash__tabs">
    <x-ppx.tabs :tabs="$tabs" :current="$tab" label="Dashboard sections" />

    @if ($tab === 'overview')
        {{-- News from ProPerX (App\Member\Announcements): staff write it in Nova; plain text and one https link. --}}
        @if ($announcements->isNotEmpty())
            <x-ppx.card title="News from ProPerX">
                <ul class="ppx-news">
                    @foreach ($announcements as $item)
                        <li class="ppx-news__item">
                            <p class="ppx-news__head">
                                <strong class="ppx-news__title">{{ $item['title'] }}</strong>
                                @if ($item['new'])
                                    <x-ppx.badge variant="success" :dot="false">New</x-ppx.badge>
                                @endif
                                <time class="ppx-news__date" datetime="{{ $item['at']->toDateString() }}">{{ $item['at']->format('j M Y') }}</time>
                            </p>
                            <p class="ppx-news__body">{!! nl2br(e($item['body'])) !!}</p>
                            @if ($item['url'])
                                <a class="ppx-link" href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer">{{ $item['label'] }}<span class="ppx-visually-hidden"> (opens in a new tab)</span></a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ppx.card>
        @endif

        <div class="ppx-stats">
            {{-- Membership --}}
            <section class="ppx-stat ppx-stat--hero" aria-labelledby="ppx-stat-membership">
                <span class="ppx-stat__icon"><x-member.icon name="badge-check" class="ppx-stat__svg" /></span>
                <h3 class="ppx-stat__eyebrow" id="ppx-stat-membership">Membership</h3>
                <p class="ppx-stat__value">{{ $membership['label'] }}</p>
                <p class="ppx-stat__meta">
                    @if ($membership['founding'])
                        <x-ppx.badge variant="founding" :dot="false">Founding member</x-ppx.badge>
                    @endif
                    @if ($membership['term'])
                        <span>{{ $membership['term'] }}</span>
                    @endif
                </p>
            </section>

            {{-- License verification --}}
            <section class="ppx-stat" aria-labelledby="ppx-stat-license">
                <span class="ppx-stat__icon ppx-stat__icon--green"><x-member.icon name="shield" class="ppx-stat__svg" /></span>
                <h3 class="ppx-stat__eyebrow" id="ppx-stat-license">License verification</h3>
                @if ($license['applicable'])
                    <p class="ppx-stat__value">{{ $license['npn'] ? 'NPN '.$license['npn'] : 'NPN not on file' }}</p>
                    <p class="ppx-stat__meta">
                        <x-ppx.badge :variant="$license['variant']">{{ $license['label'] }}</x-ppx.badge>
                        @if ($license['state'])
                            <span>{{ $license['state'] }}</span>
                        @endif
                    </p>
                    @if ($license['copyNeeded'] ?? false)
                        <p class="ppx-stat__note">No copy of your license on file. <a href="{{ route('member.license-documents.upload') }}">Upload your license</a></p>
                    @endif
                    @if ($license['reason'])
                        <p class="ppx-stat__note">{{ $license['reason'] }}
                            @if ($license['fixByDocument'] ?? false)
                                <a href="{{ route('member.profile', ['edit' => 'business']) }}">Update your NPN</a> or <a href="{{ route('member.license-documents.upload') }}">upload a new license document</a>
                            @else
                                <a href="{{ route('member.profile', ['edit' => 'business']) }}">Update your NPN or state</a>
                            @endif
                        </p>
                    @endif
                @else
                    <p class="ppx-stat__value">Not applicable</p>
                    <p class="ppx-stat__meta"><span>Agency staff hold no license.</span></p>
                @endif
            </section>

            {{-- Certificate --}}
            <section class="ppx-stat" aria-labelledby="ppx-stat-certificate">
                <span class="ppx-stat__icon ppx-stat__icon--green"><x-member.icon name="certificate" class="ppx-stat__svg" /></span>
                <h3 class="ppx-stat__eyebrow" id="ppx-stat-certificate">Certificate</h3>
                @if ($certificate['ready'])
                    <p class="ppx-stat__value">Ready</p>
                    <p class="ppx-stat__meta">
                        @if ($certificate['validThrough'])
                            <span>Valid through {{ $certificate['validThrough']->format('j M Y') }}</span>
                        @endif
                    </p>
                    <x-ppx.button variant="secondary" size="small" icon="certificate" :href="route('member.certificate')" class="ppx-stat__action">View certificate</x-ppx.button>
                @else
                    <p class="ppx-stat__value">Unavailable</p>
                    <p class="ppx-stat__meta ppx-stat__meta--wrap"><span>{{ $certificate['reason'] }}</span></p>
                    <a class="ppx-link" href="{{ route('member.certificate') }}">What to do</a>
                @endif
            </section>
        </div>

        @if ($timeline)
            <x-ppx.card title="Membership timeline" variant="timeline">
                <x-slot:action><span class="ppx-card__note">{{ $timeline['cycle'] }} cycle</span></x-slot:action>
                {{-- Points sit in proportion to their dates (ppx-l-* classes, 5 % steps, see App\Member\Overview::timeline). --}}
                <div class="ppx-timeline">
                    <div class="ppx-timeline__track" aria-hidden="true">
                        <span class="ppx-timeline__done ppx-w-{{ $timeline['done'] }}"></span>
                        <span class="ppx-timeline__current ppx-l-{{ $timeline['done'] }} ppx-w-{{ $timeline['today'] - $timeline['done'] }}"></span>
                    </div>
                    <ol class="ppx-timeline__points">
                        @foreach ($timeline['points'] as $point)
                            <li @class(['ppx-timeline__point', 'is-'.$point['state'], 'ppx-l-'.$point['pos'], 'is-start' => $point['pos'] === 0, 'is-end' => $point['pos'] === 100]) @if ($point['key'] === 'today') aria-current="date" @endif>
                                <span class="ppx-timeline__label">{{ $point['label'] }}</span>
                                <time class="ppx-timeline__date" datetime="{{ $point['date']->toDateString() }}">{{ $point['date']->format(in_array($point['key'], ['joined', 'renewed'], true) ? 'M Y' : 'j M Y') }}</time>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </x-ppx.card>
        @endif

        {{-- The way to the Benefits tab from the page people land on. --}}
        @if ($benefits !== [])
            <x-ppx.card title="Your member benefits">
                <x-slot:action>
                    <a class="ppx-link" href="?tab=benefits" wire:click.prevent="show('benefits')">View and enroll</a>
                </x-slot:action>
                <ul class="ppx-benefit-list">
                    @foreach ($benefits as $benefit)
                        <li class="ppx-benefit-list__item">
                            <span class="ppx-benefit-list__icon"><x-member.icon :name="$benefit['icon'] ?? 'badge-check'" class="ppx-benefit-list__svg" /></span>
                            <span>{{ $benefit['title'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </x-ppx.card>
        @endif

        <x-ppx.card title="Recent documents">
            <x-slot:action>
                <a class="ppx-link" href="?tab=documents" wire:click.prevent="show('documents')">View all</a>
            </x-slot:action>
            <x-ppx.doc-table :rows="$recent" caption="Recent documents" />
        </x-ppx.card>
    @elseif ($tab === 'documents')
        <x-ppx.card title="All documents">
            <x-slot:action>
                <x-ppx.chips :options="\App\Member\DocumentList::FILTERS" :current="$filter" :href="fn ($key) => '?tab=documents&filter='.$key" label="Document type" />
            </x-slot:action>
            {{-- wire:ignore.self: the height chips.js keeps survives Livewire's re-render. --}}
            <div class="ppx-dash__documents" data-ppx-chips-area wire:ignore.self>
                <x-ppx.doc-table :rows="$documents" caption="All documents" empty-title="No documents here yet" empty-text="Your license documents, tax documents and certificate appear here." />
            </div>
        </x-ppx.card>

        @if (\App\Member\MemberMenu::visible(auth()->user(), 'license-documents'))
            <p class="ppx-dash__more"><a class="ppx-link" href="{{ route('member.license-documents') }}">Manage license documents</a></p>
        @endif
    @elseif ($tab === 'activity')
        <x-ppx.card title="Activity">
            @if ($activity->isEmpty())
                <x-ppx.empty-state icon="dashboard" title="No activity yet" />
            @else
                <ol class="ppx-activity">
                    @foreach ($activity as $item)
                        <li class="ppx-activity__item">
                            <span class="ppx-activity__icon ppx-activity__icon--{{ $item['tone'] }}"><x-member.icon :name="$item['icon']" class="ppx-activity__svg" /></span>
                            <span class="ppx-activity__text">
                                <span class="ppx-activity__title">{{ $item['title'] }}</span>
                                @if ($item['detail'])
                                    <span class="ppx-activity__detail">{{ $item['detail'] }}</span>
                                @endif
                            </span>
                            <time class="ppx-activity__time" datetime="{{ $item['at']->toIso8601String() }}" title="{{ $item['at']->toDayDateTimeString() }}">{{ $item['at']->diffForHumans() }}</time>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-ppx.card>
    @elseif ($tab === 'benefits')
        {{-- Three to a row as in the mockup; an even count that three do not divide (four) in pairs. --}}
        <div @class(['ppx-benefits', 'ppx-benefits--pairs' => count($benefits) % 3 !== 0 && count($benefits) % 2 === 0])>
            @foreach ($benefits as $benefit)
                <section class="ppx-benefit">
                    <div class="ppx-benefit__top">
                        <span class="ppx-benefit__icon"><x-member.icon :name="$benefit['icon'] ?? 'badge-check'" class="ppx-benefit__svg" /></span>
                        {{-- Enrollment is not recorded (member_area.benefit_statuses), so every benefit is offered. --}}
                        <x-ppx.badge variant="neutral" :dot="false">Available</x-ppx.badge>
                    </div>
                    <h3 class="ppx-benefit__title">{{ $benefit['title'] }}</h3>
                    <p class="ppx-benefit__text">{{ $benefit['description'] ?? '' }}</p>
                    @if (! empty($benefit['note']))
                        <p class="ppx-benefit__note">{{ $benefit['note'] }}</p>
                    @endif
                    @if (! empty($benefit['url']))
                        <a class="ppx-link" href="{{ $benefit['url'] }}" target="_blank" rel="noopener noreferrer">Learn more</a>
                    @endif
                    {{-- Links to the enrollment site in a new tab, nothing embedded; each one hidden while empty. --}}
                    @if (! empty($benefit['enroll_url']) || ! empty($benefit['plan_url']))
                        <div class="ppx-benefit__actions">
                            @if (! empty($benefit['enroll_url']))
                                <x-ppx.button variant="primary" size="small" :href="$benefit['enroll_url']" target="_blank" rel="noopener noreferrer">Enroll<span class="ppx-visually-hidden"> in {{ $benefit['title'] }} (opens in a new tab)</span></x-ppx.button>
                            @endif
                            @if (! empty($benefit['plan_url']))
                                <x-ppx.button variant="outline" size="small" :href="$benefit['plan_url']" target="_blank" rel="noopener noreferrer">View plan options<span class="ppx-visually-hidden"> for {{ $benefit['title'] }} (opens in a new tab)</span></x-ppx.button>
                            @endif
                        </div>
                    @endif
                </section>
            @endforeach
        </div>
    @endif
</div>
