{{--
    Add people in the new look (AGENCY_WIZARD_V2; App\Livewire\Member\AddPeople, same actions and rules as
    livewire/member/add-people): the list, the rows to fix and the add form in the enrollment's style, then the
    cost as the "Confirm and pay" dialog (Figma 12:232) over the list. Field ids follow the enrollment's
    ("people-entry-first_name"), so ManagesPeopleList moves the focus the same way.
--}}
@php
    use App\Enums\PersonType;
    use App\Support\Money;

    $people = $this->people;
    $editing = isset($people->rows[$people->editing]);
    $producer = PersonType::LicensedProducer->value;
    // Licensed producers only while agency employees are off: the chooser is hidden then, unless the
    // person in the form is an employee (an earlier draft), who must be changed or removed.
    $entryType = \App\Livewire\AgencyRegistration\PeopleForm::tidy($people->entry)['type'];
    $showTypes = count($typeChoices) > 1 || ! isset($typeChoices[$entryType]);
    $isProducer = $entryType === $producer;
    $fields = ['type' => 'Person type', 'first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'npn' => 'NPN', 'license_state' => 'State', 'license_number' => 'License number', 'license_types' => 'License type', 'license_type_other' => 'Other license type', 'license_file' => 'License copy'];
    $copyRequired = \App\Support\LicenseCopy::required();
    $reviewing = $stage === 'review' && $review !== [];
@endphp
<div class="pav2-add-page">
    <p class="sr-only" role="status">{{ $peopleStatus }}</p>

    <div class="pav2-add-page" @if ($reviewing) inert @endif>
        <p class="jv2-lead">Add licensed producers{{ \App\Enums\PersonType::employeesEnabled() ? ' and agency employees' : '' }}. You pay for the rest of the current year only; from the next renewal everyone is billed together.</p>

        @if ($message && ! $reviewing)
            <x-join-v2.notice type="danger" id="add-people-message" role="alert" tabindex="-1">{{ $message }}</x-join-v2.notice>
        @endif

        {{-- People to add --}}
        <section class="jv2-section pav2-card" aria-labelledby="add-list-title">
            <div class="pav2-card-head">
                <h2 id="add-list-title">People to add <span class="pav2-count">· {{ count($people->rows) }}</span></h2>
                <span class="pav2-muted">{{ $agency->headcount }} in your agency now</span>
            </div>

            @if ($people->rows === [])
                <p class="pav2-empty">Nobody on the list yet. Add each licensed producer{{ \App\Enums\PersonType::employeesEnabled() ? ' and agency employee' : '' }} below, or upload a spreadsheet. Everyone gets an email invitation once the payment goes through.</p>
            @else
                <ol class="pav2-add-list">
                    @foreach ($people->rows as $index => $row)
                        @php
                            $rowErrors = collect($fields)->map(fn ($label, $key) => $errors->first("people.rows.{$index}.{$key}"))->filter();
                            $name = trim($row['first_name'].' '.$row['last_name']);
                            $isRowProducer = $row['type'] === $producer;
                        @endphp
                        <li @class(['has-error' => $rowErrors->isNotEmpty(), 'is-editing' => $people->editing === $index]) wire:key="person-{{ $index }}">
                            <span class="pav2-add-text">
                                <span><span class="pav2-name">{{ $name }}</span> <span class="pav2-muted">· {{ $personTypes[$row['type']] ?? $row['type'] }}</span></span>
                                <span class="pav2-add-meta">{{ $row['email'] }}@if ($row['npn'] !== '') · NPN {{ $row['npn'] }}@endif @if ($row['license_state'] !== '') · {{ $states[$row['license_state']] ?? $row['license_state'] }}@endif @if ($row['license_number'] !== '') · License {{ $row['license_number'] }}@endif</span>
                                @if ($isRowProducer)
                                    <span class="pav2-add-license">
                                        @if ($row['license_file'] !== '')
                                            <x-join-v2.badge type="ok">Copy uploaded</x-join-v2.badge> <span class="pav2-muted">{{ $row['license_file_name'] }}</span>
                                        @elseif ($copyRequired)
                                            <x-join-v2.badge type="warning"><span aria-hidden="true">!</span>{{ \App\Support\LicenseCopy::NEEDED }}</x-join-v2.badge>
                                        @endif
                                        <label class="jv2-row-upload">{{ $row['license_file'] !== '' ? 'Replace copy' : 'Upload copy' }}<span class="sr-only"> for {{ $name }}</span>
                                            <input class="sr-only" type="file" wire:model="rowLicenseUploads.{{ $index }}" accept="{{ \App\Services\Documents\DocumentVault::acceptedExtensions() }}">
                                        </label>
                                        <span class="jv2-hint" wire:loading wire:target="rowLicenseUploads.{{ $index }}">Uploading…</span>
                                        @error('people.rows.'.$index.'.license_file')<span class="jv2-error">{{ $message }}</span>@enderror
                                    </span>
                                @endif
                                @foreach ($rowErrors as $key => $error)
                                    @continue($key === 'license_file')
                                    <span class="jv2-error"><x-join-v2.icon name="alert" size="16" />{{ $fields[$key] }}: {{ $error }}</span>
                                @endforeach
                            </span>
                            <span class="pav2-add-actions">
                                <button type="button" class="jv2-icon-button" id="person-{{ $index }}-edit" wire:click="editPerson({{ $index }})"><x-join-v2.icon name="edit" /><span class="sr-only">Edit {{ $name }}</span></button>
                                <button type="button" class="jv2-icon-button" wire:click="removePerson({{ $index }})"><x-join-v2.icon name="trash" /><span class="sr-only">Remove {{ $name }}</span></button>
                            </span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        {{-- Rows from the file that could not be added --}}
        @if ($people->problems !== [])
            @php $count = count($people->problems); @endphp
            <section class="jv2-problems" aria-labelledby="problems-title">
                <h2 id="problems-title" tabindex="-1"><x-join-v2.icon name="alert" size="20" />{{ $count }} {{ $count === 1 ? 'row' : 'rows' }} in your file {{ $count === 1 ? 'needs' : 'need' }} fixing</h2>
                <p>Fix these in your file and upload it again, or fix them here one at a time.</p>
                <ol class="jv2-problem-list">
                    @foreach ($people->problems as $index => $problem)
                        @php $name = trim($problem['row']['first_name'].' '.$problem['row']['last_name']); @endphp
                        <li @class(['is-fixing' => $people->fixing === $index]) wire:key="problem-{{ $index }}-{{ $problem['line'] }}">
                            <span id="problem-{{ $index }}-errors"><strong>Row {{ $problem['line'] }}{{ $name !== '' ? ', '.$name : '' }}:</strong>
                                {{ collect($problem['errors'])->map(fn ($message, $field) => ($fields[$field] ?? $field).': '.$message)->implode(' ') }}</span>
                            <span class="jv2-problem-actions">
                                <button type="button" class="jv2-link jv2-link-sm" id="problem-{{ $index }}-fix" wire:click="fixProblem({{ $index }})" aria-describedby="problem-{{ $index }}-errors">{{ $people->fixing === $index ? 'In the form' : 'Fix' }}<span class="sr-only"> row {{ $problem['line'] }}</span></button>
                                <button type="button" class="jv2-link jv2-link-sm" wire:click="skipProblem({{ $index }})">Skip<span class="sr-only"> row {{ $problem['line'] }}</span></button>
                            </span>
                        </li>
                    @endforeach
                </ol>
                <div class="jv2-actions">
                    <button type="button" class="jv2-link" wire:click="skipAllProblems">Skip all</button>
                </div>
            </section>
        @endif

        {{-- Add a person: no person type chosen until the principal picks one --}}
        <section class="jv2-section pav2-card jv2-person-form" aria-labelledby="person-form-heading">
            <h2 id="person-form-heading">{{ $editing ? 'Edit person' : 'Add a person' }}</h2>
            <h3 class="sr-only" id="person-form-title" tabindex="-1">{{ $editing ? 'Edit person' : 'Add a person' }}</h3>
            <div class="pav2-form">
                <x-join-v2.error name="people.entry" />
                @if ($showTypes)
                <fieldset class="jv2-fieldset jv2-field" @if ($errors->has('people.entry.type')) aria-describedby="people-entry-type-error" @endif>
                    <legend class="jv2-label">Person type</legend>
                    <div class="jv2-pills">
                        @foreach ($typeChoices as $value => $label)
                            <x-join-v2.pill :label="$label" name="people-entry-type" wire:model.live="people.entry.type" :value="$value" />
                        @endforeach
                    </div>
                    <x-join-v2.error name="people.entry.type" />
                </fieldset>
                @endif

                <div class="jv2-grid jv2-grid-3">
                    <x-join-v2.input name="people.entry.first_name" wire:keydown.enter.prevent="savePerson" label="First name" required autocomplete="off" maxlength="100" />
                    <x-join-v2.input name="people.entry.last_name" wire:keydown.enter.prevent="savePerson" label="Last name" required autocomplete="off" maxlength="100" />
                    <x-join-v2.input name="people.entry.email" wire:keydown.enter.prevent="savePerson" type="email" label="Email" required data-jv2-mask="email" autocomplete="off" autocapitalize="off" spellcheck="false"
                        hint="Their invitation goes here." />
                </div>

                @if ($isProducer)
                    <div class="jv2-grid jv2-grid-2">
                        <x-join-v2.input name="people.entry.npn" wire:keydown.enter.prevent="savePerson" label="NPN" data-jv2-mask="npn" inputmode="numeric" maxlength="10" autocomplete="off" mono
                            hint="7 to 10 digits, numbers only" />
                        <x-join-v2.select name="people.entry.license_state" label="Resident license state" :options="$states" required />
                    </div>
                    <x-join-v2.license prefix="people.entry" upload="licenseUpload" :file-name="$people->entry['license_file_name']" :types="$people->entry['license_types']" />
                @endif

                <div class="jv2-actions">
                    <button type="button" class="jv2-btn jv2-btn-primary" wire:click="savePerson" wire:loading.attr="disabled">{{ $editing ? 'Save changes' : 'Add to the list' }}</button>
                    @if ($editing || ! $people->entryIsEmpty())
                        <button type="button" class="jv2-link" wire:click="clearPerson">{{ $editing ? 'Cancel' : 'Clear the form' }}</button>
                    @endif
                </div>
            </div>

            <div class="pav2-toolbar pav2-csv">
                <p class="jv2-hint" id="csv-hint">Or upload a spreadsheet: one person per row, saved as CSV (UTF-8, up to 1 MB). People already on the list are not added twice.</p>
                <label class="jv2-btn jv2-btn-outline jv2-file-button">
                    <x-join-v2.icon name="upload" />Upload a spreadsheet
                    <input class="sr-only" type="file" accept=".csv,text/csv" data-join-csv data-status="csv-client-status" aria-describedby="csv-hint" wire:ignore>
                </label>
                <a class="jv2-link jv2-link-sm" href="{{ route('member.agency.people-template') }}" download>Download the template (CSV)</a>
            </div>
            <p class="jv2-error" id="csv-client-status" role="status" hidden wire:ignore></p>
            @if ($importMessage)
                <x-join-v2.notice :type="$importOk ? 'ok' : 'warning'" id="csv-status" role="status" tabindex="-1">{{ $importMessage }}</x-join-v2.notice>
            @endif
        </section>

        <div class="pav2-next">
            <button type="button" class="jv2-btn jv2-btn-pay jv2-btn-lg" wire:click="reviewCost" wire:loading.attr="disabled">Review the cost</button>
            <a class="jv2-link" href="{{ route('member.agency') }}">Cancel</a>
        </div>
    </div>

    {{-- Confirm and pay (Figma 12:232): Stripe's proration lines, the surcharge, the total charged now. --}}
    @if ($reviewing)
        @php
            $added = $review['added'];
            $names = collect($people->rows)->map(fn ($row) => trim($row['first_name'].' '.$row['last_name']));
            $method = preg_replace('/ (?:(?:credit|debit|prepaid) )?card ending /', ' ending ', (string) $review['method']);
        @endphp
        <div class="pav2-backdrop">
            <div class="pav2-dialog is-wide" role="dialog" aria-modal="true" aria-labelledby="add-people-review">
                <div class="pav2-dialog-head">
                    <h2 id="add-people-review" tabindex="-1">Confirm and pay</h2>
                    <button type="button" class="pav2-close" wire:click="backToList" aria-label="Close and go back to the list">×</button>
                </div>
                <div class="pav2-dialog-body">
                    @if ($message)
                        <x-join-v2.notice type="danger" id="add-people-message" role="alert" tabindex="-1">{{ $message }}</x-join-v2.notice>
                    @endif
                    <p>
                        @if ($added === 1)
                            You're adding <strong>{{ $names->first() }}</strong> ({{ $review['producers'] === 1 ? 'licensed producer' : 'agency employee' }}). We'll email them an invitation once you confirm.
                        @else
                            You're adding <strong>{{ $added }} people</strong> ({{ $review['producers'] }} {{ $review['producers'] === 1 ? 'licensed producer' : 'licensed producers' }}@if ($review['employees'] > 0 || \App\Enums\PersonType::employeesEnabled()), {{ $review['employees'] }} {{ $review['employees'] === 1 ? 'agency employee' : 'agency employees' }}@endif): {{ $names->take(3)->implode(', ') }}{{ $added > 3 ? ' and '.($added - 3).' more' : '' }}. We'll email each of them an invitation once you confirm.
                        @endif
                        Your agency goes from {{ $review['before'] }} to {{ $review['after'] }} people.
                        @if (($review['seats_after'] ?? 0) === ($review['seats_before'] ?? -1))
                            Your agency is already billed for {{ $review['seats_after'] }} members (the minimum), so {{ $added === 1 ? 'this adds' : 'they add' }} nothing to the price.
                        @elseif (($review['seats_after'] ?? 0) !== $review['after'])
                            Billed members: {{ $review['seats_before'] }} → {{ $review['seats_after'] }}.
                        @endif
                    </p>
                    @if ($review['tier_changes'])
                        <x-join-v2.notice type="ok">This brings your agency to {{ $review['after'] }} people and moves you up to {{ $review['tier_after'] }}. Everyone's rate becomes {{ Money::format($review['rate']) }} per person / year now, prorated below for the rest of the year.</x-join-v2.notice>
                    @endif
                    @if ($review['no_charge'])
                        <x-join-v2.notice type="ok">With everyone at the lower rate the change would come out below zero, so nothing is charged today and nothing is credited. The new rate applies from your next renewal.</x-join-v2.notice>
                    @endif
                    <dl class="pav2-lines">
                        @foreach ($review['lines'] as $line)
                            <div><dt>{{ $line['description'] }}</dt><dd>{{ Money::exact($line['amount']) }}</dd></div>
                        @endforeach
                        @if ($review['surcharge'] > 0)
                            <div><dt>Credit card surcharge ({{ rtrim(rtrim(number_format(config('agency.credit_card_surcharge_basis_points') / 100, 2), '0'), '.') }}%)</dt><dd>{{ Money::exact($review['surcharge']) }}</dd></div>
                        @endif
                        <div class="is-total"><dt>Charged today to {{ $method }}</dt><dd>{{ Money::exact($review['total']) }}</dd></div>
                    </dl>
                    <p class="jv2-hint">Proration covers today through your renewal date, {{ $review['period_ends'] }}. Dues are non-refundable. If the payment does not go through, nothing changes. You get a receipt by email.</p>
                </div>
                <div class="pav2-dialog-foot">
                    <button type="button" class="jv2-link" wire:click="backToList">Back</button>
                    <button type="button" class="jv2-btn jv2-btn-pay" wire:click="pay" wire:loading.attr="disabled">Pay {{ Money::exact($review['total']) }} and add {{ $added }} {{ $added === 1 ? 'person' : 'people' }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
