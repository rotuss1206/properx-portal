{{--
    The enrollment wizard in its new look (portal.registration.wizard_v2; docs/agency/wizard-redesign-plan.md).
    Same component and data as livewire/agency-registration/wizard: only the drawing differs.
    Screens 1-2 sit on the page at full width, 3-4 in a narrower card, 5-6 beside the navy price card
    (Figma frames 10:320, 10:401, 10:496, 10:599, 5:2, 8:301). Each screen's markup is in steps/N.
--}}
@php
    $saved = session()->has(\App\Livewire\AgencyRegistration\Wizard::SESSION_KEY);
    $narrow = in_array($step, [3, 4], true);
@endphp
<div>
    <x-join-v2.header :saved="$saved" :finish-later="$step >= 3" :finish-later-open="$saveLaterOpen" />

    <main @class(['jv2-main', 'is-narrow' => $narrow])>
        <x-join-v2.progress :steps="$steps" :step="$step" />

        {{-- "Finish later" (from screen 3, Agency spec 5.6): a one-time link to the principal's email. --}}
        @if ($step >= 3 && $saveLaterOpen)
            <section class="jv2-save-later" id="save-later-panel" aria-labelledby="save-later-title">
                <h2 id="save-later-title" tabindex="-1">Save and continue later</h2>
                @if (trim($principal->email) !== '')
                    <p class="jv2-lead">We'll save your answers and email a one-time link to the principal, <strong>{{ $principal->email }}</strong>. It opens this screen again.</p>
                @else
                    <p class="jv2-lead">We'll save your answers and email a one-time link that opens this screen again.</p>
                    <x-join-v2.input name="saveLaterEmail" type="email" label="Principal's email" required autocomplete="email" data-jv2-mask="email" autocapitalize="off" spellcheck="false"
                        hint="The link goes here. This also becomes the principal's login." wire:keydown.enter.prevent="sendContinueLink" />
                @endif
                <div class="jv2-actions">
                    <button type="button" class="jv2-btn jv2-btn-outline" wire:click="sendContinueLink" wire:loading.attr="disabled">Email me the link</button>
                    <button type="button" class="jv2-link" wire:click="openSaveLater">Close</button>
                </div>
                @if ($saveLaterStatus)
                    <x-join-v2.notice :type="$saveLaterSent ? 'ok' : 'info'" class="jv2-save-later-status" id="save-later-status" role="status" tabindex="-1">{{ $saveLaterStatus }}</x-join-v2.notice>
                @endif
            </section>
        @endif

        {{-- Opened again from a "Finish later" link (Figma 7:332): shown on that screen only. --}}
        @if ($welcomeBackStep === $step)
            <div class="jv2-notice jv2-strip jv2-welcome" role="status">
                <span class="jv2-welcome-dot" aria-hidden="true"></span>
                <p><strong>Welcome back{{ trim($principal->first_name) !== '' ? ', '.trim($principal->first_name) : '' }}.</strong> We saved your progress. Pick up where you left off.</p>
            </div>
        @endif

        <div class="jv2-screen" wire:key="step-{{ $step }}">
            @include('livewire.agency-registration-v2.steps.'.$step)
        </div>
    </main>
</div>
