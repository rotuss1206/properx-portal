{{--
    The list of people being added, with the add / edit form and the CSV (ManagesPeopleList), shared by
    Add people (Member\AddPeople) and Activate your agency (Member\ActivateAgency). $listNote is the
    note beside the list's title. Field ids follow the enrollment's ("people-entry-first_name"), so the
    shared list logic moves the focus the same way.
--}}
@php
    $people = $this->people;
    $editing = isset($people->rows[$people->editing]);
    // Licensed producers only while agency employees are off: the chooser is hidden then, unless the
    // person in the form is an employee (an earlier draft), who must be changed or removed.
    $entryType = \App\Livewire\AgencyRegistration\PeopleForm::tidy($people->entry)['type'];
    $showTypes = count($typeChoices) > 1 || ! isset($typeChoices[$entryType]);
    $isProducer = $entryType === \App\Enums\PersonType::LicensedProducer->value;
    $fields = ['type' => 'Person type', 'first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'npn' => 'NPN', 'license_state' => 'State', 'license_number' => 'License number', 'license_types' => 'License type', 'license_type_other' => 'Other license type', 'license_file' => 'License copy'];
    $entryTypes = (array) ($people->entry['license_types'] ?? []);
    $field = fn (string $name) => $errors->first('people.entry.'.$name);
@endphp
<x-ppx.card title="People to add" heading="h2">
    <x-slot:action><span class="ppx-card__note">{{ $listNote }}</span></x-slot:action>

    @if ($people->rows === [])
        <x-ppx.empty-state icon="profile" title="Nobody on the list yet" :text="'Add each licensed producer'.(\App\Enums\PersonType::employeesEnabled() ? ' and agency employee' : '').' below, or upload a CSV. Everyone gets an email invitation once the payment goes through.'" />
    @else
        <ol class="ppx-add__list">
            @foreach ($people->rows as $index => $row)
                @php($rowErrors = collect($fields)->map(fn ($label, $key) => $errors->first("people.rows.{$index}.{$key}"))->filter())
                @php($name = trim($row['first_name'].' '.$row['last_name']))
                <li @class(['ppx-add__person', 'has-error' => $rowErrors->isNotEmpty(), 'is-editing' => $people->editing === $index]) wire:key="person-{{ $index }}">
                    <span class="ppx-add__text">
                        <span class="ppx-agency__person">{{ $name }} <x-ppx.badge :variant="$row['type'] === 'agency_employee' ? 'neutral' : 'success'" :dot="false">{{ $personTypes[$row['type']] ?? $row['type'] }}</x-ppx.badge></span>
                        <span class="ppx-agency__email">{{ $row['email'] }}@if ($row['npn'] !== '') · NPN {{ $row['npn'] }}@endif @if ($row['license_state'] !== '') · {{ $states[$row['license_state']] ?? $row['license_state'] }}@endif @if ($row['license_number'] !== '') · License {{ $row['license_number'] }}@endif</span>
                        @if ($row['type'] === \App\Enums\PersonType::LicensedProducer->value)
                            <span class="ppx-add__license">
                                @if ($row['license_file'] !== '')
                                    <x-ppx.badge variant="success" :dot="false">License copy</x-ppx.badge> {{ $row['license_file_name'] }}
                                @elseif (\App\Support\LicenseCopy::required())
                                    <x-ppx.badge variant="warning" :dot="false">{{ \App\Support\LicenseCopy::NEEDED }}</x-ppx.badge>
                                @endif
                                <label class="ppx-link ppx-add__upload">{{ $row['license_file'] !== '' ? 'Replace copy' : 'Upload license copy' }}<span class="ppx-visually-hidden"> for {{ $name }}</span>
                                    <input class="ppx-visually-hidden" type="file" wire:model="rowLicenseUploads.{{ $index }}" accept="{{ \App\Services\Documents\DocumentVault::acceptedExtensions() }}">
                                </label>
                                @error('people.rows.'.$index.'.license_file')<span class="ppx-field__error">{{ $message }}</span>@enderror
                            </span>
                        @endif
                        @foreach ($rowErrors as $key => $error)
                            <span class="ppx-agency__reason">{{ $fields[$key] }}: {{ $error }}</span>
                        @endforeach
                    </span>
                    <span class="ppx-add__actions">
                        <x-ppx.button variant="secondary" size="sm" id="person-{{ $index }}-edit" wire:click="editPerson({{ $index }})">Edit<span class="ppx-visually-hidden"> {{ $name }}</span></x-ppx.button>
                        <x-ppx.button variant="secondary" size="sm" wire:click="removePerson({{ $index }})">Remove<span class="ppx-visually-hidden"> {{ $name }}</span></x-ppx.button>
                    </span>
                </li>
            @endforeach
        </ol>
    @endif
</x-ppx.card>

@if ($people->problems !== [])
    <x-ppx.card title="Rows to fix" heading="h2">
        <x-slot:action><button type="button" class="ppx-link" wire:click="skipAllProblems">Skip all</button></x-slot:action>
        <h3 class="ppx-visually-hidden" id="problems-title" tabindex="-1">Rows to fix</h3>
        <ol class="ppx-add__list">
            @foreach ($people->problems as $index => $problem)
                <li class="ppx-add__person has-error" wire:key="problem-{{ $index }}-{{ $problem['line'] }}">
                    <span class="ppx-add__text">
                        <span class="ppx-agency__person">Row {{ $problem['line'] }} · {{ trim($problem['row']['first_name'].' '.$problem['row']['last_name']) ?: 'No name' }}</span>
                        @foreach ($problem['errors'] as $key => $error)
                            <span class="ppx-agency__reason">{{ $fields[$key] ?? $key }}: {{ $error }}</span>
                        @endforeach
                    </span>
                    <span class="ppx-add__actions">
                        <x-ppx.button variant="secondary" size="sm" id="problem-{{ $index }}-fix" wire:click="fixProblem({{ $index }})">Fix</x-ppx.button>
                        <x-ppx.button variant="secondary" size="sm" wire:click="skipProblem({{ $index }})">Skip</x-ppx.button>
                    </span>
                </li>
            @endforeach
        </ol>
    </x-ppx.card>
@endif

<x-ppx.card :title="$editing ? 'Edit person' : 'Add a person'" heading="h2">
    <h3 class="ppx-visually-hidden" id="person-form-title" tabindex="-1">{{ $editing ? 'Edit person' : 'Add a person' }}</h3>
    <div class="ppx-form">
        @error('people.entry')<p class="ppx-field__error">{{ $message }}</p>@enderror
        @if ($showTypes)
        <div class="ppx-form__row" role="radiogroup" aria-labelledby="people-entry-type-label">
            <span class="ppx-form__label" id="people-entry-type-label">Person type</span>
            <div class="ppx-form__control ppx-add__types">
                @foreach ($typeChoices as $value => $label)
                    <label class="ppx-check">
                        <input type="radio" name="people-entry-type" wire:model.live="people.entry.type" value="{{ $value }}">
                        <span><strong>{{ $label }}</strong> · {{ $value === 'licensed_producer' ? 'holds a resident insurance license (NPN)' : 'works for the agency, no license' }}</span>
                    </label>
                @endforeach
                @if ($field('type'))<p class="ppx-field__error">{{ $field('type') }}</p>@endif
            </div>
        </div>
        @endif
        @foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email'] as $name => $label)
            <div class="ppx-form__row">
                <label class="ppx-form__label" for="people-entry-{{ $name }}">{{ $label }}</label>
                <div class="ppx-form__control">
                    <input class="ppx-field__input" id="people-entry-{{ $name }}" type="{{ $name === 'email' ? 'email' : 'text' }}" @if ($name === 'email') data-jv2-mask="email" @endif wire:model="people.entry.{{ $name }}" wire:keydown.enter.prevent="savePerson" autocomplete="off" @if ($field($name)) aria-invalid="true" @endif>
                    @if ($field($name))<p class="ppx-field__error">{{ $field($name) }}</p>@endif
                </div>
            </div>
        @endforeach
        @if ($isProducer)
            <div class="ppx-form__row">
                <label class="ppx-form__label" for="people-entry-npn">Individual NPN</label>
                <div class="ppx-form__control">
                    <input class="ppx-field__input" id="people-entry-npn" data-jv2-mask="npn" inputmode="numeric" maxlength="10" wire:model="people.entry.npn" wire:keydown.enter.prevent="savePerson" autocomplete="off" @if ($field('npn')) aria-invalid="true" @endif>
                    @if ($field('npn'))<p class="ppx-field__error">{{ $field('npn') }}</p>@else<p class="ppx-field__hint">Optional: 7 to 10 digits, if they have it.</p>@endif
                </div>
            </div>
            <div class="ppx-form__row">
                <label class="ppx-form__label" for="people-entry-license_state">Resident license state</label>
                <div class="ppx-form__control">
                    <select class="ppx-field__input" id="people-entry-license_state" wire:model="people.entry.license_state">
                        <option value="">Choose…</option>
                        @foreach ($states as $code => $state)
                            <option value="{{ $code }}">{{ $state }}</option>
                        @endforeach
                    </select>
                    @if ($field('license_state'))<p class="ppx-field__error">{{ $field('license_state') }}</p>@endif
                </div>
            </div>
            <div class="ppx-form__row">
                <label class="ppx-form__label" for="people-entry-license_number">License number</label>
                <div class="ppx-form__control">
                    <input class="ppx-field__input" id="people-entry-license_number" maxlength="50" wire:model="people.entry.license_number" wire:keydown.enter.prevent="savePerson" autocomplete="off" @if ($field('license_number')) aria-invalid="true" @endif>
                    @if ($field('license_number'))<p class="ppx-field__error">{{ $field('license_number') }}</p>@endif
                </div>
            </div>
            <div class="ppx-form__row" role="group" aria-labelledby="people-entry-license_types-label">
                <span class="ppx-form__label" id="people-entry-license_types-label">License type(s) held</span>
                <div class="ppx-form__control ppx-add__types">
                    @foreach (\App\Support\LicenseTypes::choices() as $i => $choice)
                        <label class="ppx-check"><input type="checkbox" wire:model.live="people.entry.license_types" value="{{ $choice }}" id="people-entry-license_types-{{ $i }}"> {{ $choice }}</label>
                    @endforeach
                    @if ($field('license_types'))<p class="ppx-field__error">{{ $field('license_types') }}</p>@endif
                </div>
            </div>
            @if (in_array(\App\Support\LicenseTypes::OTHER, $entryTypes, true))
                <div class="ppx-form__row">
                    <label class="ppx-form__label" for="people-entry-license_type_other">Other license type</label>
                    <div class="ppx-form__control">
                        <input class="ppx-field__input" id="people-entry-license_type_other" maxlength="100" wire:model="people.entry.license_type_other" autocomplete="off">
                        @if ($field('license_type_other'))<p class="ppx-field__error">{{ $field('license_type_other') }}</p>@endif
                    </div>
                </div>
            @endif
            <div class="ppx-form__row">
                <label class="ppx-form__label" for="people-entry-license_file">Copy of the license @unless (\App\Support\LicenseCopy::required())(optional)@endunless</label>
                <div class="ppx-form__control">
                    @if (($people->entry['license_file_name'] ?? '') !== '')<p class="ppx-field__hint"><x-ppx.badge variant="success" :dot="false">Uploaded</x-ppx.badge> {{ $people->entry['license_file_name'] }}</p>@endif
                    <input id="people-entry-license_file" type="file" wire:model="licenseUpload" accept="{{ \App\Services\Documents\DocumentVault::acceptedExtensions() }}">
                    <p class="ppx-field__hint" wire:loading wire:target="licenseUpload">Uploading…</p>
                    @if ($field('license_file'))<p class="ppx-field__error">{{ $field('license_file') }}</p>@else<p class="ppx-field__hint">PDF, JPG or PNG, up to 10 MB. ProPerX checks it before the license is verified.@unless (\App\Support\LicenseCopy::required()) The person can also upload it after signing in.@endunless</p>@endif
                </div>
            </div>
        @endif
        <div class="ppx-form__actions">
            <x-ppx.button variant="secondary" wire:click="savePerson">{{ $editing ? 'Save changes' : 'Add to the list' }}</x-ppx.button>
            @if ($editing || ! $people->entryIsEmpty())
                <button type="button" class="ppx-link" wire:click="clearPerson">{{ $editing ? 'Cancel' : 'Clear the form' }}</button>
            @endif
        </div>
    </div>

    <div class="ppx-add__csv">
        <p class="ppx-field__hint" id="csv-hint">Or upload a spreadsheet: one person per row, as CSV (UTF-8, up to 1 MB). People already on the list are not added twice.</p>
        <div class="ppx-add__csv-actions">
            <x-ppx.button variant="secondary" size="sm" :href="route('member.agency.people-template')" download>Download template</x-ppx.button>
            <label class="ppx-btn ppx-btn--secondary ppx-btn--sm ppx-add__upload">
                Upload CSV
                <input class="ppx-visually-hidden" type="file" accept=".csv,text/csv" data-join-csv data-status="csv-client-status" aria-describedby="csv-hint" wire:ignore>
            </label>
        </div>
        <p class="ppx-field__error" id="csv-client-status" role="status" hidden wire:ignore></p>
        @if ($importMessage)
            <p @class(['ppx-notice', 'ppx-notice--success' => $importOk, 'ppx-notice--warning' => ! $importOk]) id="csv-status" role="status" tabindex="-1">{{ $importMessage }}</p>
        @endif
    </div>
</x-ppx.card>
