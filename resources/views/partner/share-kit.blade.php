{{--
    The partner's share kit (Partner Pages brief, "Share kit"): its links, QR code and flyer, and
    ready-to-send wording with its own tracking link already in it (App\Partner\ShareKit). "Copy"
    is public/portal/partner.js; without scripts the text can be selected and copied by hand.
--}}
<x-partner.layout :page="$page" :title="$title" :partner="$partner">
    <div class="ppx-agency">
        <div class="ppx-agency__intro">
            <p class="ppx-docs__lead">Everything you need to bring ProPerX to your agents. Every link here is yours: agents who use it are credited to {{ $partner->partner_name }}.</p>
        </div>

        <x-ppx.card title="Your links" heading="h2" id="links">
            <dl class="ppx-kv">
                <div class="ppx-kv__row">
                    <dt>Short link</dt>
                    <dd class="ppx-partner__copy-row">
                        <span id="ppx-copy-short">{{ $shortUrl }}</span>
                        <x-ppx.button variant="secondary" size="sm" data-ppx-copy="ppx-copy-short">Copy<span class="ppx-visually-hidden"> the short link</span></x-ppx.button>
                    </dd>
                </div>
                <div class="ppx-kv__row">
                    <dt>Your page</dt>
                    <dd class="ppx-partner__copy-row">
                        <span id="ppx-copy-page">{{ $pageUrl }}</span>
                        <x-ppx.button variant="secondary" size="sm" data-ppx-copy="ppx-copy-page">Copy<span class="ppx-visually-hidden"> your page’s address</span></x-ppx.button>
                    </dd>
                </div>
                <div class="ppx-kv__row">
                    <dt>Partner code</dt>
                    <dd class="ppx-partner__copy-row">
                        <span id="ppx-copy-code">{{ $partner->code }}</span>
                        <x-ppx.button variant="secondary" size="sm" data-ppx-copy="ppx-copy-code">Copy<span class="ppx-visually-hidden"> the partner code</span></x-ppx.button>
                    </dd>
                </div>
            </dl>
            <p class="ppx-partner__note">Agents who lose the email can type the code on the ProPerX application.</p>
        </x-ppx.card>

        <x-ppx.card title="QR code and flyer" heading="h2" id="qr">
            <div class="ppx-partner__qr">
                <img class="ppx-partner__qr-image" src="{{ $qrCode }}" width="160" height="160" alt="QR code that opens {{ $shortUrlPretty }}">
                <div class="ppx-partner__qr-text">
                    <p>The QR code opens your page. Use the PNG on slides and in email, the SVG for print at any size.</p>
                    <p class="ppx-docs__actions">
                        <x-ppx.button variant="primary" size="sm" icon="download" :href="route('partner.share-kit.qr', 'png')">QR code (PNG)</x-ppx.button>
                        <x-ppx.button variant="secondary" size="sm" icon="download" :href="route('partner.share-kit.qr', 'svg')">QR code for print (SVG)</x-ppx.button>
                        <x-ppx.button variant="secondary" size="sm" icon="download" :href="route('partner.share-kit.flyer')">One-page flyer (PDF)</x-ppx.button>
                    </p>
                </div>
            </div>
        </x-ppx.card>

        @foreach ($messages as $message)
            <x-ppx.card :title="$message['title']" heading="h2" :id="$message['key']">
                <x-slot:action>
                    <x-ppx.button variant="secondary" size="sm" :data-ppx-copy="'ppx-copy-'.$message['key']">Copy<span class="ppx-visually-hidden"> “{{ $message['title'] }}”</span></x-ppx.button>
                </x-slot:action>

                <div class="ppx-partner__message">
                    <p class="ppx-partner__note">{{ $message['hint'] }}</p>
                    @if ($message['subject'])
                        <p class="ppx-partner__subject">
                            <span class="ppx-partner__subject-label">Subject</span>
                            <span id="ppx-copy-{{ $message['key'] }}-subject">{{ $message['subject'] }}</span>
                            <x-ppx.button variant="secondary" size="sm" :data-ppx-copy="'ppx-copy-'.$message['key'].'-subject'">Copy<span class="ppx-visually-hidden"> the subject</span></x-ppx.button>
                        </p>
                    @endif
                    <label class="ppx-visually-hidden" for="ppx-copy-{{ $message['key'] }}">{{ $message['title'] }}</label>
                    <textarea class="ppx-field__input ppx-field__input--area ppx-partner__text" id="ppx-copy-{{ $message['key'] }}" rows="{{ min(18, max(3, substr_count($message['body'], "\n") + 2)) }}" readonly>{{ $message['body'] }}</textarea>
                </div>
            </x-ppx.card>
        @endforeach

        <p class="ppx-visually-hidden" role="status" aria-live="polite" data-ppx-copy-status></p>
    </div>
</x-partner.layout>
