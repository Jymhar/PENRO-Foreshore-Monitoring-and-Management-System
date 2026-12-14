<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Barangay;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Applications\ApplicationWriter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts::app')]
#[Title('Application form')]
class extends Component
{
    #[Locked]
    public ?int $applicationId = null;

    #[Locked]
    public bool $editing = false;

    public string $applicationNumber = '';

    public string $applicationType = 'FLA';

    public string $actualUse = '';

    public string $actualOccupant = '';

    public string $totalLandArea = '';

    public string $municipalityId = '';

    public string $barangayId = '';

    public string $cenroId = '';

    public string $dateOfApplication = '';

    public string $dateReceivedByPenro = '';

    public string $dateReleasedByPenro = '';

    public string $dateReceivedByRo = '';

    public string $dateApprovedAppraisal = '';

    public string $approvedProvisionalPermit = '';

    public string $provisionalPermitNumber = '';

    public string $annualRental = '';

    public string $applicationStatusId = '';

    public string $remarks = '';

    public string $currentStatusName = '';

    public ?int $sourceYear = null;

    public ?string $sourceSheet = null;

    public ?int $sourceRow = null;

    public ?string $publicId = null;

    public function mount(?string $application = null): void
    {
        if ($application === null) {
            $this->applicationStatusId = (string) ApplicationStatus::query()
                ->where('name', 'Pending')
                ->value('id');

            return;
        }

        $record = Application::query()
            ->with('applicationStatus')
            ->where('public_id', $application)
            ->firstOrFail();

        $this->editing = true;
        $this->applicationId = $record->id;
        $this->publicId = $record->public_id;
        $this->applicationNumber = $record->application_number;
        $this->applicationType = $record->application_type ?? '';
        $this->actualUse = $record->actual_use ?? '';
        $this->actualOccupant = $record->actual_occupant ?? '';
        $this->totalLandArea = $record->total_land_area !== null ? (string) $record->total_land_area : '';
        $this->municipalityId = $record->municipality_id !== null ? (string) $record->municipality_id : '';
        $this->barangayId = $record->barangay_id !== null ? (string) $record->barangay_id : '';
        $this->cenroId = $record->cenro_id !== null ? (string) $record->cenro_id : '';
        $this->dateOfApplication = $record->date_of_application?->format('Y-m-d') ?? '';
        $this->dateReceivedByPenro = $record->date_received_by_penro?->format('Y-m-d') ?? '';
        $this->dateReleasedByPenro = $record->date_released_by_penro?->format('Y-m-d') ?? '';
        $this->dateReceivedByRo = $record->date_received_by_ro?->format('Y-m-d') ?? '';
        $this->dateApprovedAppraisal = $record->date_approved_appraisal?->format('Y-m-d') ?? '';
        $this->approvedProvisionalPermit = $record->approved_provisional_permit ?? '';
        $this->provisionalPermitNumber = $record->provisional_permit_number ?? '';
        $this->annualRental = $record->annual_rental !== null ? (string) $record->annual_rental : '';
        $this->applicationStatusId = (string) $record->application_status_id;
        $this->currentStatusName = $record->applicationStatus?->name ?? 'Unknown status';
        $this->remarks = $record->remarks ?? '';
        $this->sourceYear = $record->source_year;
        $this->sourceSheet = $record->source_sheet;
        $this->sourceRow = $record->source_row;
    }

    public function updatedMunicipalityId(): void
    {
        if ($this->barangayId === '') {
            return;
        }

        $belongsToMunicipality = $this->municipalityId !== ''
            && Barangay::query()
                ->whereKey((int) $this->barangayId)
                ->where('municipality_id', (int) $this->municipalityId)
                ->exists();

        if (! $belongsToMunicipality) {
            $this->barangayId = '';
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'applicationNumber' => ['required', 'string', 'max:100'],
            'applicationType' => ['nullable', 'string', Rule::in(['FLA', 'MLA'])],
            'actualUse' => ['nullable', 'string', 'max:255'],
            'actualOccupant' => ['nullable', 'string', 'max:255'],
            'totalLandArea' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'municipalityId' => ['nullable', 'integer', Rule::exists('municipalities', 'id')],
            'barangayId' => ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }

                if ($this->municipalityId === '') {
                    $fail('Choose a municipality before selecting a barangay.');

                    return;
                }

                $exists = Barangay::query()
                    ->whereKey((int) $value)
                    ->where('municipality_id', (int) $this->municipalityId)
                    ->exists();

                if (! $exists) {
                    $fail('The selected barangay does not belong to the selected municipality.');
                }
            }],
            'cenroId' => ['nullable', 'integer', Rule::exists('cenros', 'id')],
            'dateOfApplication' => ['nullable', 'date'],
            'dateReceivedByPenro' => ['nullable', 'date'],
            'dateReleasedByPenro' => ['nullable', 'date'],
            'dateReceivedByRo' => ['nullable', 'date'],
            'dateApprovedAppraisal' => ['nullable', 'date'],
            'approvedProvisionalPermit' => ['nullable', 'string', 'max:255'],
            'provisionalPermitNumber' => ['nullable', 'string', 'max:100'],
            'annualRental' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'applicationStatusId' => ['required', 'integer', Rule::exists('application_statuses', 'id')],
            'remarks' => ['nullable', 'string', 'max:65535'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'applicationNumber.required' => 'An application number is required.',
            'applicationStatusId.required' => 'Select the initial status for this application.',
            'barangayId.integer' => 'Choose a barangay from the list.',
            'annualRental.numeric' => 'Enter the annual rental as a number without a currency symbol.',
            'totalLandArea.numeric' => 'Enter the land area as a number without units.',
        ];
    }

    public function save(ApplicationWriter $writer): void
    {
        $this->validate();

        $attributes = [
            'application_number' => trim($this->applicationNumber),
            'application_type' => $this->applicationType !== '' ? $this->applicationType : null,
            'actual_use' => $this->nullableString($this->actualUse),
            'actual_occupant' => $this->nullableString($this->actualOccupant),
            'total_land_area' => $this->nullableNumber($this->totalLandArea),
            'municipality_id' => $this->nullableId($this->municipalityId),
            'barangay_id' => $this->nullableId($this->barangayId),
            'cenro_id' => $this->nullableId($this->cenroId),
            'date_of_application' => $this->nullableString($this->dateOfApplication),
            'date_received_by_penro' => $this->nullableString($this->dateReceivedByPenro),
            'date_released_by_penro' => $this->nullableString($this->dateReleasedByPenro),
            'date_received_by_ro' => $this->nullableString($this->dateReceivedByRo),
            'date_approved_appraisal' => $this->nullableString($this->dateApprovedAppraisal),
            'approved_provisional_permit' => $this->nullableString($this->approvedProvisionalPermit),
            'provisional_permit_number' => $this->nullableString($this->provisionalPermitNumber),
            'annual_rental' => $this->nullableNumber($this->annualRental),
            'remarks' => $this->nullableString($this->remarks),
        ];

        $actor = auth()->user();

        abort_unless($actor instanceof User, 403);

        if ($this->editing) {
            $application = Application::query()->findOrFail($this->applicationId);

            $writer->update($application, $attributes, $actor);

            session()->flash('application_notice', 'Application updated.');

            $this->redirect(route('applications.show', $application), navigate: true);

            return;
        }

        $attributes['application_status_id'] = (int) $this->applicationStatusId;

        $application = $writer->create($attributes, $actor);

        session()->flash('application_notice', 'Application created.');

        $this->redirect(route('applications.show', $application), navigate: true);
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $duplicateExists = trim($this->applicationNumber) !== ''
            && Application::query()
                ->where('application_number', trim($this->applicationNumber))
                ->when($this->applicationId !== null, fn ($query) => $query->whereKeyNot($this->applicationId))
                ->exists();

        return [
            'statuses' => ApplicationStatus::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(['id', 'name']),
            'municipalities' => Municipality::query()->orderBy('name')->get(['id', 'name']),
            'barangays' => $this->municipalityId !== ''
                ? Barangay::query()
                    ->where('municipality_id', (int) $this->municipalityId)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : collect(),
            'cenros' => Cenro::query()->orderBy('name')->get(['id', 'name', 'code']),
            'duplicateExists' => $duplicateExists,
        ];
    }

    private function nullableString(string $value): ?string
    {
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableNumber(string $value): ?string
    {
        return trim($value) === '' ? null : trim($value);
    }

    private function nullableId(string $value): ?int
    {
        return $value === '' ? null : (int) $value;
    }
};
?>

@php
    $inputClasses = 'block w-full rounded-lg border border-line-300 bg-parchment-50 px-3 py-2 text-sm text-ink-900 shadow-sm outline-none transition placeholder:text-ink-500/60 focus:border-penro-800 focus:bg-white focus:ring-2 focus:ring-penro-800/15';
    $selectClasses = $inputClasses.' pr-8';
@endphp

<div class="mx-auto max-w-5xl space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a
                href="{{ $editing ? route('applications.show', $publicId) : route('applications.index') }}"
                wire:navigate
                class="inline-flex items-center gap-1 text-xs font-semibold text-ink-500 transition hover:text-penro-900"
            >
                <x-icon name="chevron-left" :size="14" />
                {{ $editing ? 'Back to record' : 'Back to register' }}
            </a>

            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-penro-900">
                {{ $editing ? 'Edit application' : 'New application' }}
            </h1>

            <p class="mt-1 max-w-2xl text-sm leading-relaxed text-ink-500">
                @if ($editing)
                    Update the stored details for <span class="font-semibold text-ink-700">{{ $applicationNumber }}</span>.
                    Status changes are recorded separately from the record page.
                @else
                    Record a foreshore or miscellaneous lease application. Blank fields stay blank; nothing is estimated.
                @endif
            </p>
        </div>

        @if ($editing)
            <x-status-badge :status="$currentStatusName" />
        @endif
    </div>

    @if ($errors->any())
        <div class="rounded-xl border border-danger-600/25 bg-danger-50 px-4 py-3.5" role="alert">
            <p class="flex items-center gap-2 text-sm font-semibold text-danger-600">
                <x-icon name="alert-circle" :size="16" />
                Please correct {{ $errors->count() }} {{ \Illuminate\Support\Str::plural('field', $errors->count()) }} before saving.
            </p>

            <ul class="mt-2 list-disc space-y-1 pl-6 text-xs text-ink-600">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form wire:submit="save" class="space-y-5">
        <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">Application</h2>
                    <p class="mt-1 text-sm text-ink-500">Identity of the lease application and its occupant.</p>
                </div>

                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                    <x-icon name="file-text" :size="18" />
                </span>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <x-field name="applicationNumber" label="Application number" required hint="Stored exactly as written, including prefixes and punctuation.">
                    <input
                        id="applicationNumber"
                        type="text"
                        wire:model="applicationNumber"
                        class="{{ $inputClasses }}"
                        placeholder="FLA No. 086400-01"
                        autofocus
                    />

                    @if ($duplicateExists)
                        <p class="mt-1.5 flex items-start gap-1.5 rounded-lg bg-warning-50 px-2.5 py-2 text-[0.68rem] leading-relaxed text-warning-600">
                            <x-icon name="alert-circle" :size="13" class="mt-px" />
                            Another record already uses this number. Application numbers are not globally unique, so this is allowed, but confirm it is not a duplicate.
                        </p>
                    @endif
                </x-field>

                <x-field name="applicationType" label="Application type">
                    <select id="applicationType" wire:model="applicationType" class="{{ $selectClasses }}">
                        <option value="">Not recorded</option>
                        <option value="FLA">FLA &mdash; Foreshore Lease Application</option>
                        <option value="MLA">MLA &mdash; Miscellaneous Lease Application</option>
                    </select>
                </x-field>

                <x-field name="actualOccupant" label="Actual occupant / lessee / permittee">
                    <input
                        id="actualOccupant"
                        type="text"
                        wire:model="actualOccupant"
                        class="{{ $inputClasses }}"
                        placeholder="Name or organization"
                    />
                </x-field>

                <x-field name="actualUse" label="Actual use">
                    <input
                        id="actualUse"
                        type="text"
                        wire:model="actualUse"
                        class="{{ $inputClasses }}"
                        placeholder="e.g. Commercial beach resort"
                    />
                </x-field>

                @unless ($editing)
                    <x-field name="applicationStatusId" label="Initial status" required hint="A status history entry is created with this first status.">
                        <select id="applicationStatusId" wire:model="applicationStatusId" class="{{ $selectClasses }}">
                            <option value="">Select a status</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->id }}">{{ $status->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                @endunless
            </div>
        </section>

        <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">Location and area</h2>
                    <p class="mt-1 text-sm text-ink-500">Barangays are limited to the selected municipality.</p>
                </div>

                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                    <x-icon name="map-pin" :size="18" />
                </span>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-field name="municipalityId" label="Municipality">
                    <select id="municipalityId" wire:model.live="municipalityId" class="{{ $selectClasses }}">
                        <option value="">Not recorded</option>
                        @foreach ($municipalities as $municipality)
                            <option value="{{ $municipality->id }}">{{ $municipality->name }}</option>
                        @endforeach
                    </select>
                </x-field>

                <x-field name="barangayId" label="Barangay">
                    <select id="barangayId" wire:model="barangayId" class="{{ $selectClasses }}" @disabled($municipalityId === '')>
                        <option value="">Not recorded</option>
                        @foreach ($barangays as $barangay)
                            <option value="{{ $barangay->id }}">{{ $barangay->name }}</option>
                        @endforeach
                    </select>
                </x-field>

                <x-field name="cenroId" label="CENRO">
                    <select id="cenroId" wire:model="cenroId" class="{{ $selectClasses }}">
                        <option value="">Not recorded</option>
                        @foreach ($cenros as $cenro)
                            <option value="{{ $cenro->id }}">{{ $cenro->name }}</option>
                        @endforeach
                    </select>
                </x-field>

                <x-field name="totalLandArea" label="Total land area" hint="Square metres. Leave blank when the source has no value.">
                    <input
                        id="totalLandArea"
                        type="number"
                        step="0.01"
                        min="0"
                        wire:model="totalLandArea"
                        class="{{ $inputClasses }}"
                        placeholder="0.00"
                    />
                </x-field>
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="annualRental" label="Annual rental" hint="Philippine pesos. Leave blank when no appraisal amount is recorded.">
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-ink-500">₱</span>

                        <input
                            id="annualRental"
                            type="number"
                            step="0.01"
                            min="0"
                            wire:model="annualRental"
                            class="{{ $inputClasses }} pl-7"
                            placeholder="0.00"
                        />
                    </div>
                </x-field>

                <x-field name="provisionalPermitNumber" label="Provisional permit number">
                    <input
                        id="provisionalPermitNumber"
                        type="text"
                        wire:model="provisionalPermitNumber"
                        class="{{ $inputClasses }}"
                        placeholder="e.g. R8-028-2023 (PSL)"
                    />
                </x-field>
            </div>
        </section>

        <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">Processing dates</h2>
                    <p class="mt-1 text-sm text-ink-500">Leave any stage blank when its date is not recorded.</p>
                </div>

                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                    <x-icon name="calendar" :size="18" />
                </span>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-field name="dateOfApplication" label="Date of application">
                    <input id="dateOfApplication" type="date" wire:model="dateOfApplication" class="{{ $inputClasses }}" />
                </x-field>

                <x-field name="dateReceivedByPenro" label="Received by PENRO">
                    <input id="dateReceivedByPenro" type="date" wire:model="dateReceivedByPenro" class="{{ $inputClasses }}" />
                </x-field>

                <x-field name="dateReleasedByPenro" label="Released from PENRO">
                    <input id="dateReleasedByPenro" type="date" wire:model="dateReleasedByPenro" class="{{ $inputClasses }}" />
                </x-field>

                <x-field name="dateReceivedByRo" label="Received by RO">
                    <input id="dateReceivedByRo" type="date" wire:model="dateReceivedByRo" class="{{ $inputClasses }}" />
                </x-field>

                <x-field name="dateApprovedAppraisal" label="Approved appraisal">
                    <input id="dateApprovedAppraisal" type="date" wire:model="dateApprovedAppraisal" class="{{ $inputClasses }}" />
                </x-field>

                <x-field name="approvedProvisionalPermit" label="Approved provisional permit" hint="The source records either a date or a permit reference here.">
                    <input
                        id="approvedProvisionalPermit"
                        type="text"
                        wire:model="approvedProvisionalPermit"
                        class="{{ $inputClasses }}"
                        placeholder="Date or permit reference"
                    />
                </x-field>
            </div>
        </section>

        <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">Remarks</h2>
                    <p class="mt-1 text-sm text-ink-500">Preserve source wording exactly. Notes added over time appear on the record page.</p>
                </div>

                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                    <x-icon name="message-square" :size="18" />
                </span>
            </div>

            <div class="mt-5">
                <x-field name="remarks" label="Remarks on record">
                    <textarea
                        id="remarks"
                        wire:model="remarks"
                        rows="4"
                        class="{{ $inputClasses }}"
                        placeholder="Optional"
                    ></textarea>
                </x-field>
            </div>
        </section>

        @if ($editing)
            <section class="rounded-2xl border border-line-200 bg-parchment-50 p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold text-penro-900">Source trace</h2>
                        <p class="mt-1 text-xs text-ink-500">Read-only identifiers preserved from the imported workbook.</p>
                    </div>

                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-[0.68rem] font-medium text-ink-500 ring-1 ring-inset ring-line-200">
                        <x-icon name="database" :size="12" />
                        {{ $publicId }}
                    </span>
                </div>

                <dl class="mt-4 grid gap-3 text-xs sm:grid-cols-3">
                    <div>
                        <dt class="text-ink-500">Source year</dt>
                        <dd class="mt-0.5 font-semibold text-ink-700">{{ $sourceYear !== null ? 'CY '.$sourceYear : 'Not imported' }}</dd>
                    </div>

                    <div>
                        <dt class="text-ink-500">Worksheet</dt>
                        <dd class="mt-0.5 font-semibold text-ink-700">{{ $sourceSheet ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-ink-500">Row</dt>
                        <dd class="mt-0.5 font-semibold text-ink-700">{{ $sourceRow ?? '—' }}</dd>
                    </div>
                </dl>
            </section>
        @endif

        <div class="flex flex-wrap items-center justify-end gap-2 rounded-2xl border border-line-200 bg-white px-4 py-3 shadow-sm sm:px-5">
            <a
                href="{{ $editing ? route('applications.show', $publicId) : route('applications.index') }}"
                wire:navigate
                class="rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-ink-600 transition hover:border-penro-800/30 hover:text-penro-900"
            >
                Cancel
            </a>

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="save"
                class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70"
            >
                <span wire:loading.remove wire:target="save" class="inline-flex items-center gap-2">
                    <x-icon name="save" :size="15" />
                    {{ $editing ? 'Save changes' : 'Create application' }}
                </span>

                <span wire:loading wire:target="save" class="inline-flex items-center gap-2">
                    <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="3" />
                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                    </svg>
                    Saving&hellip;
                </span>
            </button>
        </div>
    </form>
</div>
