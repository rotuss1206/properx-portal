{{--
    Screen 5 · Add your people (Figma 5:2; empty 5:335; errors 7:2; mobile 8:2; partner 22:335). Same list,
    actions and rules as before (ManagesPeopleList, PeopleForm): the principal is person 1 (changed on
    screen 4); others are added one at a time in the "Add a person" panel (Enter adds) or from a CSV; rows
    that cannot be added wait in the red panel. Kept from the current rules: a principal alone may continue
    (billed for the minimum), the type of a person changes through Edit (no select per row), and the license
    status says what is true before ProPerX checks it (copy uploaded, copy needed, not applicable).
--}}
@php
    $people = $this->people;
    $headcount = $people->headcount();
    $editing = isset($people->rows[$people->editing]);
    $fixingLine = $people->problems[$people->fixing]['line'] ?? null;
    // Licensed producers only while agency employees are off: the chooser is hidden then, unless the
    // person in the form is an employee (an earlier draft), who must be changed or removed.
    $entryType = \App\Livewire\AgencyRegistration\PeopleForm::tidy($people->entry)['type'];
    $showTypes = count($typeChoices) > 1 || ! isset($typeChoices[$entryType]);
    $isProducer = $entryType === \App\Enums\PersonType::LicensedProducer->value;
    $producer = \App\Enums\PersonType::LicensedProducer->value;
    $fields = ['type' => 'Person type', 'first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'npn' => 'NPN', 'license_state' => 'State', 'license_number' => 'License number', 'license_types' => 'License type', 'license_type_other' => 'Other license type', 'license_file' => 'License copy'];
    $copyRequired = \App\Support\LicenseCopy::required();
    $entryErrors = collect($errors->getMessages())->keys()->contains(fn ($key) => str_starts_with($key, 'people.entry'));
    $panelOpen = $personFormOpen || $editing || $fixingLine !== null || ! $people->entryIsEmpty() || $entryErrors;
    $rowErrorsAny = collect($errors->getMessages())->keys()->contains(fn ($key) => str_starts_with($key, 'people.rows.'));
    $blocked = $people->problems !== [] ? 'Fix or skip the rows from your file to continue.' : null;
    $copyStatus = function (string $type, string $file) use ($producer, $copyRequired) {
        if ($type !== $producer) {
            return ['neutral', '–', 'Not applicable'];
        }
        if ($file !== '') {
            return ['ok', '✓', 'Copy uploaded'];
        }

        return $copyRequired ? ['warning', '!', \App\Support\LicenseCopy::NEEDED] : ['neutral', '–', 'No copy yet'];
    };
@endphp
<div class="jv2-columns jv2-people">
    <form class="jv2-open jv2-people-main" id="people-form" wire:submit="next" novalidate>
        @include('livewire.agency-registration-v2.steps.errors')

        <div class="jv2-heading">
            <h1 class="jv2-h1-people">Add your people</h1>
            <p class="jv2-lead">Everyone you add gets full ProPerX membership. Licensed producers need their resident license state, license number{{ $copyRequired ? ', license type and a copy of their license (PDF, JPG or PNG)' : ' and license type' }}. NPN is optional.{{ \App\Enums\PersonType::employeesEnabled() ? " Agency employees don't." : '' }}</p>
        </div>

        <p class="sr-only" role="status">{{ $peopleStatus }}</p>

        {{-- Action bar (Figma 5:67) --}}
        <div class="jv2-section jv2-toolbar">
            <button type="button" class="jv2-btn jv2-btn-primary" id="people-add" wire:click="openPersonForm" aria-controls="person-form"
                aria-expanded="{{ $panelOpen ? 'true' : 'false' }}"><x-join-v2.icon name="plus" />Add person</button>
            <label class="jv2-btn jv2-btn-outline jv2-file-button">
                <x-join-v2.icon name="upload" />Upload a spreadsheet
                <input class="sr-only" type="file" accept=".csv,text/csv" data-join-csv data-status="csv-client-status" aria-describedby="csv-hint" wire:ignore>
            </label>
            <a class="jv2-link jv2-link-15" href="{{ route('join.agency.people-template') }}" download>Download the template (CSV)</a>
            <p class="jv2-hint jv2-toolbar-hint" id="csv-hint">One person per row, saved as CSV (UTF-8, up to 1 MB). People already on your roster are not added twice.</p>
        </div>
        <p class="jv2-error" id="csv-client-status" role="status" hidden wire:ignore></p>
        @if ($importMessage && $people->problems === [])
            <x-join-v2.notice :type="$importOk ? 'ok' : 'info'" id="csv-status" role="status" tabindex="-1">{{ $importMessage }}</x-join-v2.notice>
        @endif

        @if ($people->principalOnly())
            {{-- The client's rule: an agency always pays for at least two members, so a principal alone may continue. --}}
            <x-join-v2.notice class="jv2-strip" id="people-minimum">
                @if (\App\Enums\PersonType::employeesEnabled())
                <strong>Add your W2 employees.</strong> Only you are on the roster so far. Agency employees need no license, and your agency pays for at least {{ $minimumHeadcount }} members anyway. You can continue as you are and add people later.
                @else
                <strong>Add another licensed producer.</strong> Only you are on the roster so far, and your agency pays for at least {{ $minimumHeadcount }} members anyway. You can continue as you are and add people later.
                @endif
                @if ($individualUrl)
                    Just you? <a href="{{ $individualUrl }}">Switch to individual membership</a>.
                @endif
            </x-join-v2.notice>
        @endif
        <x-join-v2.error name="people.rows" />

        {{-- Add a person (Figma 7:2, "Add a person" panel) --}}
        @if ($panelOpen)
            <section class="jv2-person-form" id="person-form" aria-labelledby="person-form-title">
                <h2 id="person-form-title" tabindex="-1">{{ $editing ? 'Edit person '.($people->editing + 2) : ($fixingLine ? 'Fix row '.$fixingLine : 'Add a person') }}</h2>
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
                    <button type="button" class="jv2-btn jv2-btn-primary" wire:click="savePerson" wire:loading.attr="disabled">{{ $editing ? 'Save changes' : 'Add to roster' }}</button>
                    <button type="button" class="jv2-link" wire:click="closePersonForm">Cancel</button>
                </div>
            </section>
        @endif

        {{-- Rows from the file that could not be added (Figma 7:2, red panel) --}}
        @if ($people->problems !== [])
            @php $count = count($people->problems); @endphp
            <section class="jv2-problems" aria-labelledby="problems-title">
                <h2 id="problems-title" tabindex="-1"><x-join-v2.icon name="alert" size="20" />{{ $count }} {{ $count === 1 ? 'row' : 'rows' }} in your file {{ $count === 1 ? 'needs' : 'need' }} fixing</h2>
                <p>{{ $importMessage !== '' ? $importMessage.' ' : '' }}Fix these in your file and upload it again, or fix them here one at a time.</p>
                <x-join-v2.error name="people.problems" />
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
                    <label class="jv2-btn jv2-btn-outline jv2-file-button">
                        Upload a corrected file
                        <input class="sr-only" type="file" accept=".csv,text/csv" data-join-csv data-status="csv-client-status" wire:ignore>
                    </label>
                    <button type="button" class="jv2-link" wire:click="skipAllProblems">Skip all</button>
                </div>
            </section>
        @endif

        {{-- The roster (Figma 5:78) --}}
        <section class="jv2-section jv2-roster" aria-labelledby="people-list-title">
            <h2 id="people-list-title">Your roster <span class="jv2-count">· {{ $headcount }} {{ $headcount === 1 ? 'person' : 'people' }}</span></h2>
            <table class="jv2-table">
                <thead>
                    <tr><th scope="col">Name</th><th scope="col">Person type</th><th scope="col">NPN</th><th scope="col">State</th><th scope="col">License status</th><th scope="col"><span class="sr-only">Actions</span></th></tr>
                </thead>
                <tbody>
                    @php [$tone, $mark, $text] = $copyStatus($producer, $principal->license_file); @endphp
                    <tr class="is-principal">
                        <td class="jv2-cell-name">
                            <span class="jv2-person-name">{{ trim($principal->first_name.' '.$principal->last_name) ?: 'Principal' }}</span>
                            <span class="jv2-badge jv2-badge-navy">Principal · Person 1</span>
                            <span class="jv2-person-email">{{ $principal->email }}</span>
                        </td>
                        <td class="jv2-cell-type"><span class="jv2-m-label">Person type</span>{{ $personTypes[$producer] }}</td>
                        <td class="jv2-cell-npn"><span class="jv2-m-only">NPN </span>{{ $principal->npn !== '' ? $principal->npn : '—' }}</td>
                        <td class="jv2-cell-state">{{ $principal->license_state !== '' ? $principal->license_state : '—' }}</td>
                        <td class="jv2-cell-status"><span class="jv2-badge jv2-badge-{{ $tone }}"><span aria-hidden="true">{{ $mark }}</span>{{ $text }}</span></td>
                        <td class="jv2-cell-actions">
                            <button type="button" class="jv2-icon-button" wire:click="goTo(4)" title="Change on step 4"><x-join-v2.icon name="edit" /><span class="sr-only">Change the principal on step 4</span></button>
                        </td>
                    </tr>
                    @foreach ($people->rows as $index => $row)
                        @php
                            $rowErrors = collect($fields)->map(fn ($label, $field) => $errors->first("people.rows.{$index}.{$field}"))->filter();
                            $name = trim($row['first_name'].' '.$row['last_name']);
                            $isRowProducer = $row['type'] === $producer;
                            [$tone, $mark, $text] = $copyStatus($row['type'], $row['license_file']);
                        @endphp
                        <tr @class(['has-error' => $rowErrors->isNotEmpty(), 'is-editing' => $people->editing === $index]) wire:key="person-{{ $index }}">
                            <td class="jv2-cell-name">
                                <span class="jv2-person-name">{{ $name !== '' ? $name : 'Person '.($index + 2) }}</span>
                                @if ($people->editing === $index)<span class="jv2-badge jv2-badge-info">Editing</span>@endif
                                <span class="jv2-person-email">{{ $row['email'] }}</span>
                            </td>
                            <td class="jv2-cell-type"><span class="jv2-m-label">Person type</span>{{ $personTypes[$row['type']] ?? '—' }}</td>
                            <td @class(['jv2-cell-npn', 'is-muted' => ! $isRowProducer])><span class="jv2-m-only">NPN </span>{{ $isRowProducer ? ($row['npn'] !== '' ? $row['npn'] : '—') : 'Not needed' }}</td>
                            <td @class(['jv2-cell-state', 'is-muted' => ! $isRowProducer])>{{ $isRowProducer && $row['license_state'] !== '' ? $row['license_state'] : '—' }}</td>
                            <td class="jv2-cell-status">
                                <span class="jv2-badge jv2-badge-{{ $tone }}"><span aria-hidden="true">{{ $mark }}</span>{{ $text }}</span>
                                @if ($isRowProducer)
                                    {{-- A spreadsheet brings no file: each producer's copy is uploaded here (LicenseCopy). --}}
                                    <label class="jv2-row-upload">
                                        {{ $row['license_file'] !== '' ? 'Replace copy' : 'Upload copy' }}<span class="sr-only"> for {{ $name }}</span>
                                        <input class="sr-only" type="file" wire:model="rowLicenseUploads.{{ $index }}" accept="{{ \App\Services\Documents\DocumentVault::acceptedExtensions() }}">
                                    </label>
                                    <span class="jv2-hint" wire:loading wire:target="rowLicenseUploads.{{ $index }}">Uploading…</span>
                                @endif
                            </td>
                            <td class="jv2-cell-actions">
                                <button type="button" class="jv2-icon-button" id="person-{{ $index }}-edit" wire:click="editPerson({{ $index }})"
                                    @if ($rowErrors->isNotEmpty()) aria-describedby="person-{{ $index }}-errors" @endif><x-join-v2.icon name="edit" /><span class="sr-only">Edit {{ $name }}</span></button>
                                <button type="button" class="jv2-icon-button" wire:click="removePerson({{ $index }})"><x-join-v2.icon name="trash" /><span class="sr-only">Remove {{ $name }}</span></button>
                            </td>
                        </tr>
                        @if ($rowErrors->isNotEmpty())
                            <tr class="has-error jv2-row-errors" wire:key="person-{{ $index }}-errors">
                                <td colspan="6">
                                    <ul id="person-{{ $index }}-errors">
                                        @foreach ($rowErrors as $field => $message)
                                            <li class="jv2-error"><x-join-v2.icon name="alert" size="16" />{{ $fields[$field] }}: {{ $message }}</li>
                                        @endforeach
                                    </ul>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </section>

        <div class="jv2-back">
            <button type="button" class="jv2-link" wire:click="back" wire:loading.attr="disabled">← Back to Agency principal</button>
        </div>
    </form>

    <div class="jv2-aside">
        @if ($tierNotice)
            <x-join-v2.notice :type="$tierMovedUp ? 'ok' : 'info'" class="jv2-tier-notice" role="status">{{ $tierNotice }}</x-join-v2.notice>
        @endif
        @include('livewire.agency-registration-v2.price-card', ['continue' => true, 'blocked' => $blocked])
        @if ($rowErrorsAny && ! $blocked)
            <p class="jv2-aside-reason">Fix the highlighted rows to continue.</p>
        @endif
    </div>

    {{-- Below 1024 px: the price pinned to the bottom of the screen (Figma 8:2) --}}
    @php $quote = $this->quote; @endphp
    <div class="jv2-price-bar" aria-label="Your price">
        @if ($tierNotice)
            <p @class(['jv2-price-bar-notice', 'is-up' => $tierMovedUp])>{{ $tierNotice }}</p>
        @endif
        @if ($quote)
            <p class="jv2-price-bar-line">
                <span>{{ $quote->headcount }} {{ $quote->headcount === 1 ? 'person' : 'people' }} · {{ $quote->tier->label() }} · {{ \App\Support\Money::format($quote->rate) }} each</span>
                <strong>{{ \App\Support\Money::format($quote->subtotal) }}/yr</strong>
            </p>
            @if ($quote->rateType === \App\Enums\RateType::Founding)
                <p class="jv2-price-bar-founding"><strong>Founding rate</strong> · {{ \App\Support\Money::format(min($quote->tier->rate(\App\Enums\RateType::Standard), $quote->partnerCodeValid ? \App\Services\Agencies\AgencyPricingService::partnerRate($quote->tier) : PHP_INT_MAX)) }} each from {{ \App\Support\FoundingCutoff::at()->format('M j, Y') }}</p>
            @endif
        @endif
        <button type="submit" form="people-form" class="jv2-btn jv2-btn-pay jv2-btn-block" wire:loading.attr="disabled" @if ($blocked) disabled @endif>Continue</button>
    </div>
</div>
