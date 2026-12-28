<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\User;
use App\Services\Applications\AnnualRentalCalculator;
use App\Services\Applications\ApplicationWorkflow;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts::app')]
#[Title('Application record')]
class extends Component
{
    #[Locked]
    public string $publicId = '';

    public string $newStatusId = '';

    public string $statusRemarks = '';

    public string $remarkBody = '';

    public function mount(string $application): void
    {
        $this->publicId = $application;

        $this->record();
    }

    public function changeStatus(ApplicationWorkflow $workflow): void
    {
        $this->validate([
            'newStatusId' => ['required', 'integer', Rule::exists('application_statuses', 'id')],
            'statusRemarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $record = $this->record();
        $status = ApplicationStatus::query()->findOrFail((int) $this->newStatusId);

        $workflow->changeStatus($record, $status, $this->actor(), $this->statusRemarks);

        $this->reset('newStatusId', 'statusRemarks');

        session()->flash('application_notice', "Status changed to {$status->name}.");
    }

    public function addRemark(ApplicationWorkflow $workflow): void
    {
        $this->validate([
            'remarkBody' => ['required', 'string', 'max:5000'],
        ]);

        $workflow->addRemark($this->record(), $this->remarkBody, $this->actor());

        $this->reset('remarkBody');

        session()->flash('application_notice', 'Note added to the record.');
    }

    public function archive(ApplicationWorkflow $workflow): void
    {
        $record = $this->record();

        if ($record->trashed()) {
            return;
        }

        $workflow->archive($record, $this->actor());

        session()->flash('application_notice', 'Application archived. It can be restored from the register.');

        $this->redirect(route('applications.index'), navigate: true);
    }

    public function restore(ApplicationWorkflow $workflow): void
    {
        $record = $this->record();

        if (! $record->trashed()) {
            return;
        }

        $workflow->restore($record, $this->actor());

        session()->flash('application_notice', 'Application restored.');
    }

    public function deleteArchived(ApplicationWorkflow $workflow): void
    {
        $record = $this->record();

        if (! $record->trashed()) {
            return;
        }

        $workflow->deleteArchived($record, $this->actor());

        session()->flash('application_notice', 'Application "'.$record->application_number.'" was permanently deleted.');

        $this->redirect(route('applications.index', ['tab' => 'archived']), navigate: true);
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $record = $this->record();

        return [
            'record' => $record,
            'statuses' => ApplicationStatus::query()
                ->where('is_active', true)
                ->whereKeyNot($record->application_status_id)
                ->orderBy('sort_order')
                ->get(['id', 'name']),
            'notes' => $record->getRelation('remarks'),
            'chronologyIssues' => $this->chronologyIssues($record),
            'returnFlags' => $this->returnFlags($record),
            'missingFields' => $this->missingFields($record),
            'rentalBreakdown' => app(AnnualRentalCalculator::class)->breakdown(
                $record->total_land_area !== null ? (string) $record->total_land_area : null,
                $record->market_zonal_value !== null ? (string) $record->market_zonal_value : null,
                $record->improvement_value !== null ? (string) $record->improvement_value : null,
            ),
        ];
    }

    private function record(): Application
    {
        return Application::query()
            ->withTrashed()
            ->with([
                'applicationStatus',
                'municipality',
                'barangay',
                'cenro',
                'statusLogs.fromStatus',
                'statusLogs.toStatus',
                'statusLogs.changedBy',
                'remarks.createdBy',
            ])
            ->where('public_id', $this->publicId)
            ->firstOrFail();
    }

    private function actor(): User
    {
        $actor = auth()->user();

        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    /**
     * @return list<string>
     */
    private function chronologyIssues(Application $record): array
    {
        $stages = array_filter([
            'Date of application' => $record->date_of_application,
            'Received by PENRO' => $record->date_received_by_penro,
            'Released from PENRO' => $record->date_released_by_penro,
            'Received by RO' => $record->date_received_by_ro,
            'Approved appraisal' => $record->date_approved_appraisal,
        ]);

        $issues = [];
        $previousLabel = null;
        $previousDate = null;

        foreach ($stages as $label => $date) {
            if ($previousDate !== null && $date->lt($previousDate)) {
                $issues[] = "{$label} ({$date->format('M j, Y')}) is earlier than {$previousLabel} ({$previousDate->format('M j, Y')}).";
            }

            $previousLabel = $label;
            $previousDate = $date;
        }

        return $issues;
    }

    /**
     * @return list<array{source: string, body: string}>
     */
    private function returnFlags(Application $record): array
    {
        $flags = [];

        if ($record->remarks !== null && preg_match('/\breturn(ed|s)?\b/i', $record->remarks) === 1) {
            $flags[] = ['source' => 'Remarks on record', 'body' => $record->remarks];
        }

        /** @var Collection<int, \App\Models\ApplicationRemark> $notes */
        $notes = $record->getRelation('remarks');

        foreach ($notes as $note) {
            if (preg_match('/\breturn(ed|s)?\b/i', $note->body) !== 1) {
                continue;
            }

            if ($note->body === $record->remarks) {
                continue;
            }

            $flags[] = [
                'source' => 'Note · '.($note->created_at?->format('M j, Y')),
                'body' => $note->body,
            ];
        }

        return $flags;
    }

    /**
     * @return list<string>
     */
    private function missingFields(Application $record): array
    {
        return array_keys(array_filter([
            'Land area' => $record->total_land_area === null,
            'Annual rental' => $record->annual_rental === null,
            'Municipality' => $record->municipality_id === null,
            'Barangay' => $record->barangay_id === null,
            'CENRO' => $record->cenro_id === null,
            'Date of application' => $record->date_of_application === null,
        ]));
    }
};
?>

<div class="mx-auto max-w-7xl space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <a
                href="{{ route('applications.index') }}"
                wire:navigate
                class="inline-flex items-center gap-1 text-xs font-semibold text-ink-500 transition hover:text-penro-900"
            >
                <x-icon name="chevron-left" :size="14" />
                Back to register
            </a>

            <div class="mt-1 flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-semibold tracking-tight text-penro-900">{{ $record->application_number }}</h1>

                @if ($record->application_type)
                    <span class="rounded-md bg-parchment-100 px-2 py-0.5 text-xs font-semibold text-ink-600 ring-1 ring-inset ring-line-200">
                        {{ $record->application_type }}
                    </span>
                @endif

                <x-status-badge :status="$record->applicationStatus" />

                @if ($record->trashed())
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-warning-50 px-2.5 py-1 text-[0.68rem] font-semibold text-warning-600 ring-1 ring-inset ring-warning-600/20">
                        <x-icon name="archive" :size="12" />
                        Archived
                    </span>
                @endif
            </div>

            <p class="mt-1 text-sm text-ink-500">
                {{ $record->actual_occupant ?? 'No occupant recorded' }}
                @if ($record->municipality)
                    &middot; {{ $record->municipality->name }}
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @unless ($record->trashed())
                <a
                    href="{{ route('applications.edit', $record) }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-xl border border-line-300 bg-white px-3.5 py-2 text-sm font-semibold text-penro-900 shadow-sm transition hover:border-penro-800/30 hover:bg-parchment-50"
                >
                    <x-icon name="pencil" :size="15" />
                    Edit
                </a>

                <button
                    type="button"
                    wire:click="archive"
                    wire:confirm="Archive this application? It will be hidden from the register but can be restored later."
                    class="inline-flex items-center gap-2 rounded-xl border border-danger-600/25 bg-white px-3.5 py-2 text-sm font-semibold text-danger-600 shadow-sm transition hover:bg-danger-50"
                >
                    <x-icon name="archive" :size="15" />
                    Archive
                </button>
            @else
                <button
                    type="button"
                    wire:click="restore"
                    class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800"
                >
                    <x-icon name="rotate-ccw" :size="15" />
                    Restore record
                </button>

                <button
                    type="button"
                    wire:click="deleteArchived"
                    wire:confirm="Permanently delete this application? This cannot be undone."
                    class="inline-flex items-center gap-2 rounded-xl border border-danger-600/25 bg-white px-3.5 py-2 text-sm font-semibold text-danger-600 shadow-sm transition hover:bg-danger-50"
                >
                    <x-icon name="trash" :size="15" />
                    Delete permanently
                </button>
            @endunless
        </div>
    </div>

    @if (session('application_notice'))
        <div class="flex items-start gap-2.5 rounded-xl border border-success-600/20 bg-success-50 px-4 py-3 text-sm text-ink-700" role="status">
            <x-icon name="check-circle" :size="17" class="mt-0.5 text-success-600" />
            <p>{{ session('application_notice') }}</p>
        </div>
    @endif

    <section class="grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Record summary">
        <x-stat-card
            label="Total land area"
            :value="$record->total_land_area !== null ? number_format((float) $record->total_land_area, 2) : '—'"
            :unit="$record->total_land_area !== null ? 'm²' : null"
            icon="ruler"
        />

        <x-stat-card
            label="Annual rental"
            :value="$record->annual_rental !== null ? '₱'.number_format((float) $record->annual_rental, 2) : '—'"
            icon="banknote"
        />

        <x-stat-card
            label="Location"
            :value="$record->municipality?->name ?? '—'"
            :hint="$record->barangay?->name ?? 'Barangay not recorded'"
            icon="map-pin"
        />

        <x-stat-card
            label="Date of application"
            :value="$record->date_of_application?->format('M j, Y') ?? '—'"
            :hint="$record->sourceYearLabel()"
            icon="calendar"
        />
    </section>

    @if ($chronologyIssues !== [] || $returnFlags !== [] || $missingFields !== [])
        <section class="rounded-2xl border border-warning-600/25 bg-warning-50/60 p-5 sm:p-6" aria-label="Data quality review">
            <div class="flex items-start gap-3">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-white text-warning-600 ring-1 ring-inset ring-warning-600/20">
                    <x-icon name="alert-circle" :size="17" />
                </span>

                <div class="min-w-0">
                    <h2 class="text-sm font-semibold text-penro-900">Needs review</h2>
                    <p class="mt-0.5 text-xs text-ink-600">
                        These findings come from the stored values. They are preserved, not corrected automatically.
                    </p>

                    @if ($chronologyIssues !== [])
                        <div class="mt-3">
                            <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-warning-600">Date order</p>
                            <ul class="mt-1.5 list-disc space-y-1 pl-5 text-xs text-ink-700">
                                @foreach ($chronologyIssues as $issue)
                                    <li wire:key="chronology-{{ $loop->index }}">{{ $issue }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($returnFlags !== [])
                        <div class="mt-3">
                            <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-warning-600">Mentions a return</p>
                            <ul class="mt-1.5 space-y-1.5">
                                @foreach ($returnFlags as $flag)
                                    <li wire:key="return-flag-{{ $loop->index }}" class="rounded-lg bg-white/80 px-3 py-2 text-xs text-ink-700 ring-1 ring-inset ring-warning-600/15">
                                        <span class="font-semibold">{{ $flag['source'] }}:</span>
                                        {{ $flag['body'] }}
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($missingFields !== [])
                        <p class="mt-3 text-xs text-ink-600">
                            <span class="font-semibold text-ink-700">Missing values:</span>
                            {{ implode(', ', $missingFields) }}.
                        </p>
                    @endif
                </div>
            </div>
        </section>
    @endif

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Record details</h2>
                        <p class="mt-1 text-sm text-ink-500">Stored values for this application.</p>
                    </div>

                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                        <x-icon name="file-text" :size="18" />
                    </span>
                </div>

                <dl class="mt-5 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">Actual occupant / lessee / permittee</dt>
                        <dd class="mt-1 text-ink-900">{{ $record->actual_occupant ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">Actual use</dt>
                        <dd class="mt-1 text-ink-900">{{ $record->actual_use ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">Municipality</dt>
                        <dd class="mt-1 text-ink-900">{{ $record->municipality?->name ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">Barangay</dt>
                        <dd class="mt-1 text-ink-900">{{ $record->barangay?->name ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">CENRO</dt>
                        <dd class="mt-1 text-ink-900">
                            {{ $record->cenro?->name ?? '—' }}
                            @if ($record->cenro?->code)
                                <span class="ml-1 text-xs text-ink-500">({{ $record->cenro->code }})</span>
                            @endif
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">Provisional permit number</dt>
                        <dd class="mt-1 text-ink-900">{{ $record->provisional_permit_number ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">Approved provisional permit</dt>
                        <dd class="mt-1 text-ink-900">{{ $record->approved_provisional_permit ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">Market / zonal value</dt>
                        <dd class="mt-1 tabular-nums text-ink-900">{{ $record->market_zonal_value !== null ? '₱'.number_format((float) $record->market_zonal_value, 2) : '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">Value of improvement</dt>
                        <dd class="mt-1 tabular-nums text-ink-900">{{ $record->improvement_value !== null ? '₱'.number_format((float) $record->improvement_value, 2) : '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">Annual rental</dt>
                        <dd class="mt-1 tabular-nums text-ink-900">{{ $record->annual_rental !== null ? '₱'.number_format((float) $record->annual_rental, 2) : '—' }}</dd>
                    </div>
                </dl>

                @if ($rentalBreakdown)
                    <div class="mt-5 rounded-xl border border-line-200 bg-parchment-50 px-4 py-3">
                        <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-ink-500">Rental computation</p>

                        <dl class="mt-2 grid gap-x-6 gap-y-2 text-xs sm:grid-cols-3">
                            <div>
                                <dt class="text-ink-500">Land appraisal (area &times; market/zonal &times; 3%)</dt>
                                <dd class="mt-0.5 font-semibold tabular-nums text-ink-700">₱{{ number_format((float) $rentalBreakdown['land_appraisal'], 2) }}</dd>
                            </div>

                            <div>
                                <dt class="text-ink-500">Improvement appraisal (improvement &times; 1%)</dt>
                                <dd class="mt-0.5 font-semibold tabular-nums text-ink-700">₱{{ number_format((float) $rentalBreakdown['improvement_appraisal'], 2) }}</dd>
                            </div>

                            <div>
                                <dt class="text-ink-500">Computed annual rental</dt>
                                <dd class="mt-0.5 font-semibold tabular-nums text-penro-900">₱{{ number_format((float) $rentalBreakdown['annual_rental'], 2) }}</dd>
                            </div>
                        </dl>
                    </div>
                @endif

                <div class="mt-6 border-t border-line-200 pt-5">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-500">Processing dates</h3>

                    <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ([
                            ['label' => 'Application', 'date' => $record->date_of_application],
                            ['label' => 'Received by PENRO', 'date' => $record->date_received_by_penro],
                            ['label' => 'Released from PENRO', 'date' => $record->date_released_by_penro],
                            ['label' => 'Received by RO', 'date' => $record->date_received_by_ro],
                            ['label' => 'Approved appraisal', 'date' => $record->date_approved_appraisal],
                        ] as $stage)
                            <div wire:key="stage-{{ $loop->index }}">
                                <dt class="text-xs text-ink-500">{{ $stage['label'] }}</dt>
                                <dd class="mt-0.5 font-medium text-ink-900">{{ $stage['date']?->format('M j, Y') ?? '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>

                @if ($record->remarks)
                    <div class="mt-6 border-t border-line-200 pt-5">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-500">Remarks on record</h3>
                        <p class="mt-2 whitespace-pre-line rounded-xl bg-parchment-50 px-4 py-3 text-sm leading-relaxed text-ink-700 ring-1 ring-inset ring-line-200">{{ $record->remarks }}</p>
                    </div>
                @endif
            </section>

            <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Status history</h2>
                        <p class="mt-1 text-sm text-ink-500">Append-only record of every status change.</p>
                    </div>

                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                        <x-icon name="history" :size="18" />
                    </span>
                </div>

                @if ($record->statusLogs->isEmpty())
                    <p class="mt-5 rounded-xl border border-dashed border-line-300 bg-parchment-50 px-4 py-6 text-center text-sm text-ink-500">
                        No status history has been recorded yet.
                    </p>
                @else
                    <ol class="mt-5 space-y-4">
                        @foreach ($record->statusLogs as $log)
                            <li wire:key="status-log-{{ $log->id }}" class="relative flex gap-3">
                                <span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                                    <x-icon name="clock" :size="14" />
                                </span>

                                <div class="min-w-0 flex-1 border-b border-line-200 pb-4 last:border-0 last:pb-0">
                                    <p class="flex flex-wrap items-center gap-1.5 text-sm text-ink-600">
                                        <span>{{ $log->fromStatus?->name ?? 'Initial status' }}</span>
                                        <x-icon name="arrow-right" :size="12" />
                                        <span class="font-semibold text-penro-900">{{ $log->toStatus?->name ?? 'Unknown status' }}</span>
                                    </p>

                                    <p class="mt-1 text-[0.68rem] text-ink-500">
                                        {{ $log->changed_at->translatedFormat('M j, Y · g:i A') }}
                                        &middot; {{ $log->changedBy?->name ?? 'System import' }}
                                    </p>

                                    @if ($log->remarks)
                                        <p class="mt-1.5 rounded-lg bg-parchment-50 px-3 py-2 text-xs leading-relaxed text-ink-600">{{ $log->remarks }}</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Notes</h2>
                        <p class="mt-1 text-sm text-ink-500">Administrative notes added over time.</p>
                    </div>

                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                        <x-icon name="message-square" :size="18" />
                    </span>
                </div>

                @if ($notes->isEmpty())
                    <p class="mt-5 rounded-xl border border-dashed border-line-300 bg-parchment-50 px-4 py-6 text-center text-sm text-ink-500">
                        No notes have been added yet.
                    </p>
                @else
                    <ul class="mt-5 space-y-3">
                        @foreach ($notes as $note)
                            <li wire:key="note-{{ $note->id }}" class="rounded-xl bg-parchment-50 px-4 py-3 ring-1 ring-inset ring-line-200">
                                <p class="whitespace-pre-line text-sm leading-relaxed text-ink-700">{{ $note->body }}</p>

                                <p class="mt-2 text-[0.68rem] text-ink-500">
                                    {{ $note->created_at?->translatedFormat('M j, Y · g:i A') }}
                                    &middot; {{ $note->createdBy?->name ?? 'Imported record' }}
                                </p>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @unless ($record->trashed())
                    <form wire:submit="addRemark" class="mt-4 border-t border-line-200 pt-4">
                        <label for="remarkBody" class="block text-xs font-medium uppercase tracking-wide text-ink-500">Add a note</label>

                        <textarea
                            id="remarkBody"
                            wire:model="remarkBody"
                            rows="2"
                            class="mt-1.5 block w-full rounded-lg border border-line-300 bg-parchment-50 px-3 py-2 text-sm text-ink-900 shadow-sm outline-none transition placeholder:text-ink-500/60 focus:border-penro-800 focus:bg-white focus:ring-2 focus:ring-penro-800/15"
                            placeholder="Add context for this record"
                        ></textarea>

                        @error('remarkBody')
                            <p class="mt-1 text-xs font-medium text-danger-600">{{ $message }}</p>
                        @enderror

                        <div class="mt-2 flex justify-end">
                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                wire:target="addRemark"
                                class="inline-flex items-center gap-2 rounded-lg bg-penro-900 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-penro-800 disabled:cursor-not-allowed disabled:opacity-70"
                            >
                                <x-icon name="plus" :size="13" />
                                Add note
                            </button>
                        </div>
                    </form>
                @endunless
            </section>
        </div>

        <div class="space-y-5">
            @unless ($record->trashed())
                <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="text-base font-semibold text-penro-900">Update status</h2>
                            <p class="mt-1 text-sm text-ink-500">Status is changed manually and kept in history.</p>
                        </div>

                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                            <x-icon name="refresh-cw" :size="18" />
                        </span>
                    </div>

                    <div class="mt-4 rounded-xl bg-parchment-50 px-3.5 py-3 ring-1 ring-inset ring-line-200">
                        <p class="text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Current status</p>
                        <div class="mt-1.5">
                            <x-status-badge :status="$record->applicationStatus" />
                        </div>
                    </div>

                    <form wire:submit="changeStatus" class="mt-4 space-y-3">
                        <x-field name="newStatusId" label="New status" required>
                            <select
                                id="newStatusId"
                                wire:model="newStatusId"
                                class="block w-full rounded-lg border border-line-300 bg-white px-3 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15"
                            >
                                <option value="">Select a status</option>
                                @foreach ($statuses as $status)
                                    <option value="{{ $status->id }}">{{ $status->name }}</option>
                                @endforeach
                            </select>
                        </x-field>

                        <x-field name="statusRemarks" label="Status remarks" hint="Optional. Stored with this change only.">
                            <textarea
                                id="statusRemarks"
                                wire:model="statusRemarks"
                                rows="2"
                                class="block w-full rounded-lg border border-line-300 bg-white px-3 py-2 text-sm text-ink-900 shadow-sm outline-none transition placeholder:text-ink-500/60 focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15"
                                placeholder="Reason or reference for the change"
                            ></textarea>
                        </x-field>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="changeStatus"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-penro-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800 disabled:cursor-not-allowed disabled:opacity-70"
                        >
                            <span wire:loading.remove wire:target="changeStatus" class="inline-flex items-center gap-2">
                                <x-icon name="check" :size="15" />
                                Record status change
                            </span>

                            <span wire:loading wire:target="changeStatus" class="inline-flex items-center gap-2">
                                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="3" />
                                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                                </svg>
                                Saving&hellip;
                            </span>
                        </button>
                    </form>
                </section>
            @endunless

            <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Data quality</h2>
                        <p class="mt-1 text-sm text-ink-500">What is recorded and what is missing.</p>
                    </div>

                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                        <x-icon name="shield-check" :size="18" />
                    </span>
                </div>

                @if ($missingFields === [])
                    <p class="mt-4 flex items-start gap-2 rounded-xl bg-success-50 px-3.5 py-3 text-xs leading-relaxed text-ink-600 ring-1 ring-inset ring-success-600/20">
                        <x-icon name="check-circle" :size="15" class="mt-px text-success-600" />
                        All core fields &mdash; area, rental, location, CENRO, and application date &mdash; are recorded.
                    </p>
                @else
                    <div class="mt-4">
                        <p class="text-xs font-medium text-ink-600">Missing values</p>
                        <ul class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($missingFields as $field)
                                <li wire:key="missing-{{ $loop->index }}" class="rounded-full bg-warning-50 px-2.5 py-1 text-[0.68rem] font-semibold text-warning-600 ring-1 ring-inset ring-warning-600/20">
                                    {{ $field }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <dl class="mt-4 space-y-2 border-t border-line-200 pt-4 text-xs">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-500">Date-order findings</dt>
                        <dd class="font-semibold tabular-nums text-ink-700">{{ count($chronologyIssues) }}</dd>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-500">Return-related remarks</dt>
                        <dd class="font-semibold tabular-nums text-ink-700">{{ count($returnFlags) }}</dd>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-500">Version</dt>
                        <dd class="font-semibold tabular-nums text-ink-700">{{ $record->version }}</dd>
                    </div>
                </dl>
            </section>

            <section class="rounded-2xl border border-line-200 bg-parchment-50 p-5 shadow-sm sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Source trace</h2>
                        <p class="mt-1 text-sm text-ink-500">Where this record came from.</p>
                    </div>

                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-white text-penro-800 ring-1 ring-inset ring-line-200">
                        <x-icon name="database" :size="18" />
                    </span>
                </div>

                <dl class="mt-4 space-y-2.5 text-xs">
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-ink-500">Public ID</dt>
                        <dd class="break-all text-right font-mono text-[0.68rem] font-medium text-ink-700">{{ $record->public_id }}</dd>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-500">Source year</dt>
                        <dd class="font-semibold text-ink-700">{{ $record->sourceYearLabel() }}</dd>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-500">Worksheet</dt>
                        <dd class="font-semibold text-ink-700">{{ $record->source_sheet ?? '—' }}</dd>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-500">Row</dt>
                        <dd class="font-semibold text-ink-700">{{ $record->source_row ?? '—' }}</dd>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-500">Created</dt>
                        <dd class="font-semibold text-ink-700">{{ $record->created_at?->format('M j, Y') ?? '—' }}</dd>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-500">Last updated</dt>
                        <dd class="font-semibold text-ink-700">{{ $record->updated_at?->format('M j, Y') ?? '—' }}</dd>
                    </div>
                </dl>
            </section>
        </div>
    </div>
</div>
