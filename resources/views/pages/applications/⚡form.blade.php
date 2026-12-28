<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Barangay;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Applications\AnnualRentalCalculator;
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

        public string $marketZonalValue = '';

        public string $improvementValue = '';

        public string $municipalityId = '';

        public string $barangayName = '';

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

        public string $sourceYear = '';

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
                ->with(['applicationStatus', 'barangay'])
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
            $this->marketZonalValue = $record->market_zonal_value !== null ? (string) $record->market_zonal_value : '';
            $this->improvementValue = $record->improvement_value !== null ? (string) $record->improvement_value : '';
            $this->municipalityId = $record->municipality_id !== null ? (string) $record->municipality_id : '';
            $this->barangayName = $record->barangay?->name ?? '';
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
            $this->sourceYear = $record->source_year !== null ? (string) $record->source_year : '';
            $this->sourceSheet = $record->source_sheet;
            $this->sourceRow = $record->source_row;
        }

        public function updatedMunicipalityId(): void
        {
            $this->barangayName = '';
        }

        public function updatedTotalLandArea(): void
        {
            $this->applyComputedRental();
        }

        public function updatedMarketZonalValue(): void
        {
            $this->applyComputedRental();
        }

        public function updatedImprovementValue(): void
        {
            $this->applyComputedRental();
        }

        public function applyComputedRental(): void
        {
            $computed = app(AnnualRentalCalculator::class)->compute(
                $this->totalLandArea,
                $this->marketZonalValue,
                $this->improvementValue,
            );

            if ($computed !== null) {
                $this->annualRental = $computed;
            }
        }

        /**
         * @return array{land_appraisal: string, improvement_appraisal: string, annual_rental: string}|null
         */
        public function rentalBreakdown(): ?array
        {
            return app(AnnualRentalCalculator::class)->breakdown(
                $this->totalLandArea,
                $this->marketZonalValue,
                $this->improvementValue,
            );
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
                'marketZonalValue' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
                'improvementValue' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
                'municipalityId' => ['nullable', 'integer', Rule::exists('municipalities', 'id')],
                'barangayName' => ['nullable', 'string', 'max:150', function (string $attribute, mixed $value, \Closure $fail): void {
                    $name = is_string($value) ? trim($value) : '';

                    if ($name === '') {
                        return;
                    }

                    if ($this->municipalityId === '') {
                        $fail('Choose a municipality before entering a barangay.');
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
                'sourceYear' => ['required', 'integer', 'min:1900', 'max:2100'],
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
                'barangayName.max' => 'The barangay name is too long.',
                'annualRental.numeric' => 'Enter the annual rental as a number without a currency symbol.',
                'totalLandArea.numeric' => 'Enter the land area as a number without units.',
                'marketZonalValue.numeric' => 'Enter the market or zonal value as a number without a currency symbol.',
                'improvementValue.numeric' => 'Enter the improvement value as a number without a currency symbol.',
                'sourceYear.required' => 'Enter the source year for this application.',
                'sourceYear.integer' => 'Enter the source year as a four-digit number.',
                'sourceYear.min' => 'The source year must be 1900 or later.',
                'sourceYear.max' => 'The source year must be 2100 or earlier.',
            ];
        }

        public function save(ApplicationWriter $writer, AnnualRentalCalculator $calculator): void
        {
            $this->validate();

            $computedRental = $calculator->compute($this->totalLandArea, $this->marketZonalValue, $this->improvementValue);

            // Auto-fill when the formula inputs are complete and the rental field was left blank.
            if ($computedRental !== null && trim($this->annualRental) === '') {
                $this->annualRental = $computedRental;
            }

            $attributes = [
                'application_number' => trim($this->applicationNumber),
                'application_type' => $this->applicationType !== '' ? $this->applicationType : null,
                'actual_use' => $this->nullableString($this->actualUse),
                'actual_occupant' => $this->nullableString($this->actualOccupant),
                'total_land_area' => $this->nullableNumber($this->totalLandArea),
                'market_zonal_value' => $this->nullableNumber($this->marketZonalValue),
                'improvement_value' => $this->nullableNumber($this->improvementValue),
                'municipality_id' => $this->nullableId($this->municipalityId),
                'barangay_id' => $this->resolveBarangayId(),
                'cenro_id' => $this->nullableId($this->cenroId),
                'date_of_application' => $this->nullableString($this->dateOfApplication),
                'date_received_by_penro' => $this->nullableString($this->dateReceivedByPenro),
                'date_released_by_penro' => $this->nullableString($this->dateReleasedByPenro),
                'date_received_by_ro' => $this->nullableString($this->dateReceivedByRo),
                'date_approved_appraisal' => $this->nullableString($this->dateApprovedAppraisal),
                'approved_provisional_permit' => $this->nullableString($this->approvedProvisionalPermit),
                'provisional_permit_number' => $this->nullableString($this->provisionalPermitNumber),
                'annual_rental' => $this->nullableNumber($this->annualRental),
                'source_year' => (int) $this->sourceYear,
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
                ->when($this->applicationId !== null, fn($query) => $query->whereKeyNot($this->applicationId))
                ->exists();

            $rentalBreakdown = $this->rentalBreakdown();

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
                'rentalBreakdown' => $rentalBreakdown,
                'rentalMismatch' => $this->rentalMismatch($rentalBreakdown),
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
        /**
         * @param  array{land_appraisal: string, improvement_appraisal: string, annual_rental: string}|null  $breakdown
         */
        private function rentalMismatch(?array $breakdown): ?string
        {
            $entered = trim($this->annualRental);

            if ($breakdown === null || $entered === '' || ! is_numeric($entered)) {
                return null;
            }

            $enteredFormatted = number_format(round((float) $entered, 2), 2, '.', '');

            return $enteredFormatted !== $breakdown['annual_rental']
                ? $breakdown['annual_rental']
                : null;
        }

        private function resolveBarangayId(): ?int
        {
            $name = $this->nullableString($this->barangayName);
            $municipalityId = $this->nullableId($this->municipalityId);

            if ($name === null || $municipalityId === null) {
                return null;
            }

            $normalized = preg_replace('/\s+/', ' ', $name) ?? $name;

            $existing = Barangay::query()
                ->where('municipality_id', $municipalityId)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($normalized)])
                ->first();

            if ($existing !== null) {
                return $existing->id;
            }

            $barangay = Barangay::query()->create([
                'municipality_id' => $municipalityId,
                'name' => $normalized,
            ]);

            return $barangay->id;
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
                class="inline-flex items-center gap-1 text-xs font-semibold text-ink-500 transition hover:text-penro-900">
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
                        placeholder="FLA/MLA No. 086400-01"
                        autofocus />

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

                <x-field name="sourceYear" label="Source year" required hint="Calendar year of the source appraisal sheet, e.g. 2022.">
                    <input
                        id="sourceYear"
                        type="number"
                        min="1900"
                        max="2100"
                        step="1"
                        wire:model="sourceYear"
                        class="{{ $inputClasses }}"
                        placeholder="e.g. 2022" />
                </x-field>

                <x-field name="actualOccupant" label="Actual occupant / lessee / permittee">
                    <input
                        id="actualOccupant"
                        type="text"
                        wire:model="actualOccupant"
                        class="{{ $inputClasses }}"
                        placeholder="Name or organization" />
                </x-field>

                <x-field name="actualUse" label="Actual use">
                    <input
                        id="actualUse"
                        type="text"
                        wire:model="actualUse"
                        class="{{ $inputClasses }}"
                        placeholder="e.g. Commercial beach resort" />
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

                <x-field name="barangayName" label="Barangay" hint="Select a suggestion or type a new barangay for the selected municipality.">
                    <input
                        id="barangayName"
                        type="text"
                        list="barangay-options"
                        wire:model.blur="barangayName"
                        class="{{ $inputClasses }}"
                        placeholder="{{ $municipalityId === '' ? 'Select a municipality first' : 'Type or choose a barangay' }}"
                        @disabled($municipalityId==='' ) />

                    <datalist id="barangay-options">
                        @foreach ($barangays as $barangay)
                        <option value="{{ $barangay->name }}"></option>
                        @endforeach
                    </datalist>
                </x-field>

                <x-field name="cenroId" label="CENRO">
                    <select id="cenroId" wire:model="cenroId" class="{{ $selectClasses }}">
                        <option value="">Not recorded</option>
                        @foreach ($cenros as $cenro)
                        <option value="{{ $cenro->id }}">{{ $cenro->name }}</option>
                        @endforeach
                    </select>
                </x-field>

                <x-field name="totalLandArea" label="Total land area" hint="Square metres. Used in the annual rental computation.">
                    <input
                        id="totalLandArea"
                        type="number"
                        step="0.01"
                        min="0"
                        wire:model.live.debounce.400ms="totalLandArea"
                        class="{{ $inputClasses }}"
                        placeholder="0.00" />
                </x-field>
            </div>
        </section>

        <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">Appraisal and annual rental</h2>
                    <p class="mt-1 text-sm text-ink-500">
                        Enter the appraisal inputs to compute the annual rental. You can still adjust the annual rental manually before saving.
                    </p>
                </div>

                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                    <x-icon name="banknote" :size="18" />
                </span>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-field name="marketZonalValue" label="Market / zonal value" hint="Value per square metre used for land appraisal.">
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-ink-500">₱</span>

                        <input
                            id="marketZonalValue"
                            type="number"
                            step="0.01"
                            min="0"
                            wire:model.live.debounce.400ms="marketZonalValue"
                            class="{{ $inputClasses }} pl-7"
                            placeholder="0.00" />
                    </div>
                </x-field>

                <x-field name="improvementValue" label="Value of improvement" hint="Total improvement value (not per square metre).">
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-ink-500">₱</span>

                        <input
                            id="improvementValue"
                            type="number"
                            step="0.01"
                            min="0"
                            wire:model.live.debounce.400ms="improvementValue"
                            class="{{ $inputClasses }} pl-7"
                            placeholder="0.00" />
                    </div>
                </x-field>

                <x-field name="annualRental" label="Annual rental" hint="Auto-computed when appraisal inputs are complete. You may edit this value.">
                    <div class="flex gap-2">
                        <div class="relative flex-1">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-ink-500">₱</span>

                            <input
                                id="annualRental"
                                type="number"
                                step="0.01"
                                min="0"
                                wire:model.blur="annualRental"
                                class="{{ $inputClasses }} pl-7"
                                placeholder="0.00" />
                        </div>

                        <button
                            type="button"
                            wire:click="applyComputedRental"
                            class="inline-flex shrink-0 items-center rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800/30 hover:text-penro-900"
                            title="Apply the computed annual rental">
                            Apply
                        </button>
                    </div>

                    @if ($rentalMismatch)
                    <p class="mt-1.5 flex items-start gap-1.5 rounded-lg bg-warning-50 px-2.5 py-2 text-[0.68rem] leading-relaxed text-warning-600">
                        <x-icon name="alert-circle" :size="13" class="mt-px" />
                        Entered annual rental differs from the computed value (₱{{ number_format((float) $rentalMismatch, 2) }}). This will be saved as entered.
                    </p>
                    @endif
                </x-field>
            </div>

            <div class="mt-4 rounded-xl border border-line-200 bg-parchment-50 px-4 py-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-ink-500">Computation</p>
                        <p class="mt-1 text-[0.72rem] leading-relaxed text-ink-500">
                            Land appraisal = land area &times; market/zonal value &times; 3%.
                            Improvement appraisal = improvement value &times; 1%.
                        </p>
                    </div>

                    @if ($rentalBreakdown)
                    <dl class="grid gap-x-6 gap-y-1 text-xs sm:grid-cols-3">
                        <div>
                            <dt class="text-ink-500">Land appraisal</dt>
                            <dd class="font-semibold tabular-nums text-ink-700">₱{{ number_format((float) $rentalBreakdown['land_appraisal'], 2) }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink-500">Improvement appraisal</dt>
                            <dd class="font-semibold tabular-nums text-ink-700">₱{{ number_format((float) $rentalBreakdown['improvement_appraisal'], 2) }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink-500">Computed annual rental</dt>
                            <dd class="font-semibold tabular-nums text-penro-900">₱{{ number_format((float) $rentalBreakdown['annual_rental'], 2) }}</dd>
                        </div>
                    </dl>
                    @else
                    <p class="text-xs text-ink-500">Enter land area, market/zonal value, and improvement value to see the computed annual rental.</p>
                    @endif
                </div>
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="provisionalPermitNumber" label="Provisional permit number">
                    <input
                        id="provisionalPermitNumber"
                        type="text"
                        wire:model="provisionalPermitNumber"
                        class="{{ $inputClasses }}"
                        placeholder="e.g. R8-028-2023 (PSL)" />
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
                        placeholder="Date or permit reference" />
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
                        placeholder="Optional"></textarea>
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

            <dl class="mt-4 grid gap-3 text-xs sm:grid-cols-2">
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
                class="rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-ink-600 transition hover:border-penro-800/30 hover:text-penro-900">
                Cancel
            </a>

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="save"
                class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70">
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