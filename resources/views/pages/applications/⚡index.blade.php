<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Applications\ApplicationWorkflow;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new
    #[Layout('layouts::app')]
    #[Title('Application register')]
    class extends Component
    {
        use WithPagination;

        #[Url(as: 'q', except: '')]
        public string $search = '';

        #[Url(except: '')]
        public string $status = '';

        #[Url(except: '')]
        public string $municipality = '';

        #[Url(except: '')]
        public string $cenro = '';

        #[Url(except: '')]
        public string $year = '';

        #[Url(as: 'missing', except: false)]
        public bool $missingOnly = false;

        #[Url(as: 'missing-rental', except: false)]
        public bool $missingRentalOnly = false;

        #[Url(as: 'tab', except: 'active')]
        public string $tab = 'active';

        #[Url(except: 'date')]
        public string $sort = 'date';

        #[Url(except: 'desc')]
        public string $direction = 'desc';

        public ?int $deletingApplicationId = null;

        public string $deletingApplicationNumber = '';

        public ?int $archivingApplicationId = null;

        public string $archivingApplicationNumber = '';

        public function updated(string $property): void
        {
            if (in_array($property, [
                'search',
                'status',
                'municipality',
                'cenro',
                'year',
                'missingOnly',
                'missingRentalOnly',
                'tab',
                'sort',
                'direction',
            ], true)) {
                $this->resetPage();
            }
        }

        public function resetFilters(): void
        {
            $this->search = '';
            $this->status = '';
            $this->municipality = '';
            $this->cenro = '';
            $this->year = '';
            $this->missingOnly = false;
            $this->missingRentalOnly = false;
            $this->tab = 'active';
            $this->sort = 'date';
            $this->direction = 'desc';

            $this->resetPage();
        }

        public function sortBy(string $column): void
        {
            $allowed = ['date', 'number', 'occupant', 'area', 'rental', 'status', 'year'];

            if (! in_array($column, $allowed, true)) {
                return;
            }

            if ($this->sort === $column) {
                $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
            } else {
                $this->sort = $column;
                $this->direction = in_array($column, ['date', 'area', 'rental', 'year'], true) ? 'desc' : 'asc';
            }

            $this->resetPage();
        }

        /**
         * @return array<string, mixed>
         */
        public function with(): array
        {
            $query = Application::query()
                ->with(['applicationStatus', 'municipality', 'barangay', 'cenro']);

            if ($this->tab === 'archived') {
                $query->onlyTrashed();
            }

            $term = trim($this->search);

            if ($term !== '') {
                $escaped = addcslashes($term, '%_\\');

                $query->where(function ($builder) use ($escaped): void {
                    $builder->where('application_number', 'like', "%{$escaped}%")
                        ->orWhere('actual_occupant', 'like', "%{$escaped}%")
                        ->orWhere('actual_use', 'like', "%{$escaped}%");
                });
            }

            if ($this->status !== '' && ctype_digit($this->status)) {
                $query->where('application_status_id', (int) $this->status);
            }

            if ($this->municipality !== '' && ctype_digit($this->municipality)) {
                $query->where('municipality_id', (int) $this->municipality);
            }

            if ($this->cenro !== '' && ctype_digit($this->cenro)) {
                $query->where('cenro_id', (int) $this->cenro);
            }

            if ($this->year !== '' && ctype_digit($this->year)) {
                $query->where('source_year', (int) $this->year);
            }

            if ($this->missingOnly) {
                $query->where(function ($builder): void {
                    $builder->whereNull('total_land_area')
                        ->orWhereNull('annual_rental')
                        ->orWhereNull('municipality_id')
                        ->orWhereNull('date_of_application');
                });
            }

            if ($this->missingRentalOnly) {
                $query->whereNull('annual_rental');
            }

            $direction = $this->direction === 'asc' ? 'asc' : 'desc';

            if ($this->sort === 'status') {
                $query->orderBy(
                    ApplicationStatus::query()
                        ->select('sort_order')
                        ->whereColumn('application_statuses.id', 'applications.application_status_id'),
                    $direction,
                );
            } else {
                $column = match ($this->sort) {
                    'number' => 'application_number',
                    'occupant' => 'actual_occupant',
                    'area' => 'total_land_area',
                    'rental' => 'annual_rental',
                    'year' => 'source_year',
                    default => 'date_of_application',
                };

                $query->orderByRaw("{$column} IS NULL")
                    ->orderBy($column, $direction);
            }

            $applications = $query->orderBy('id')->paginate(15)->withQueryString();

            $activeFilterCount = (int) ($this->search !== '')
                + (int) ($this->status !== '')
                + (int) ($this->municipality !== '')
                + (int) ($this->cenro !== '')
                + (int) ($this->year !== '')
                + (int) $this->missingOnly
                + (int) $this->missingRentalOnly;

            return [
                'applications' => $applications,
                'activeCount' => Application::query()->count(),
                'archivedCount' => Application::query()->onlyTrashed()->count(),
                'statuses' => ApplicationStatus::query()->orderBy('sort_order')->get(['id', 'name']),
                'municipalities' => Municipality::query()->orderBy('name')->get(['id', 'name']),
                'cenros' => Cenro::query()->orderBy('name')->get(['id', 'name', 'code']),
                'years' => Application::query()
                    ->whereNotNull('source_year')
                    ->distinct()
                    ->orderByDesc('source_year')
                    ->pluck('source_year'),
                'activeFilterCount' => $activeFilterCount,
            ];
        }

        public function confirmDelete(string $applicationId): void
        {
            $application = Application::query()->onlyTrashed()->find($applicationId);

            if (! $application) {
                session()->flash('status', 'Archived application could not be found.');

                return;
            }

            $this->deletingApplicationId = (int) $application->getKey();
            $this->deletingApplicationNumber = $application->application_number;
        }

        public function cancelDelete(): void
        {
            $this->reset('deletingApplicationId', 'deletingApplicationNumber');
        }

        public function deleteArchivedConfirmed(ApplicationWorkflow $workflow): void
        {
            if ($this->deletingApplicationId === null) {
                return;
            }

            $application = Application::query()->onlyTrashed()->find($this->deletingApplicationId);

            if (! $application) {
                $this->cancelDelete();
                session()->flash('status', 'Archived application could not be found.');

                return;
            }

            $workflow->deleteArchived($application, $this->actor());

            session()->flash('application_notice', 'Application "' . $application->application_number . '" was permanently deleted.');

            $this->cancelDelete();
        }

        private function actor(): User
        {
            $actor = auth()->user();

            if (! $actor instanceof User) {
                abort(403);
            }

            return $actor;
        }
    };
?>

<div class="mx-auto max-w-7xl space-y-5">
    @if (session('application_notice'))
    <div class="flex items-start gap-2.5 rounded-xl border border-success-600/20 bg-success-50 px-4 py-3 text-sm text-ink-700" role="status">
        <x-icon name="check-circle" :size="17" class="mt-0.5 text-success-600" />
        <p>{{ session('application_notice') }}</p>
    </div>
    @endif

    <div class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200" aria-label="Application views">
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    wire:click="$set('tab', 'active')"
                    class="inline-flex items-center gap-2 border-b-2 px-1 py-2.5 text-sm font-semibold transition {{ $tab === 'active' ? 'border-penro-900 text-penro-900' : 'border-transparent text-ink-500 hover:text-ink-700' }}">
                    Active
                    <span class="rounded-full px-2 py-0.5 text-[0.68rem] {{ $tab === 'active' ? 'bg-penro-900/10 text-penro-900' : 'bg-parchment-100 text-ink-500 ring-1 ring-inset ring-line-200' }}">{{ number_format($activeCount) }}</span>
                </button>

                <button
                    type="button"
                    wire:click="$set('tab', 'archived')"
                    class="inline-flex items-center gap-2 border-b-2 px-1 py-2.5 text-sm font-semibold transition {{ $tab === 'archived' ? 'border-penro-900 text-penro-900' : 'border-transparent text-ink-500 hover:text-ink-700' }}">
                    <x-icon name="archive" :size="14" />
                    Archived
                    <span class="rounded-full px-2 py-0.5 text-[0.68rem] {{ $tab === 'archived' ? 'bg-warning-50 text-warning-600 ring-1 ring-inset ring-warning-600/20' : 'bg-parchment-100 text-ink-500 ring-1 ring-inset ring-line-200' }}">{{ number_format($archivedCount) }}</span>
                </button>
            </div>

            <a
                href="{{ route('applications.create') }}"
                wire:navigate
                class="mb-1 inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-500 focus-visible:ring-offset-2">
                <x-icon name="plus" :size="16" />
                New application
            </a>
        </div>

        @php
            $activeFilterSummary = collect([
                $search !== '' ? 'Search: "'.$search.'"' : null,
                $status !== '' ? 'Status: '.($statuses->firstWhere('id', (int) $status)?->name ?? 'Selected') : null,
                $municipality !== '' ? 'Municipality: '.($municipalities->firstWhere('id', (int) $municipality)?->name ?? 'Selected') : null,
                $cenro !== '' ? 'CENRO: '.($cenros->firstWhere('id', (int) $cenro)?->name ?? 'Selected') : null,
                $year !== '' ? 'Year: '.$year : null,
                $missingOnly ? 'Incomplete records only' : null,
                $missingRentalOnly ? 'No annual rental only' : null,
            ])->filter()->values()->all();
        @endphp

        <section x-data="{ open: false }" class="rounded-2xl border border-line-200 bg-white shadow-sm" aria-label="Register filters">
            <div class="space-y-3 p-4 sm:p-5">
                <label class="relative block">
                    <span class="sr-only">Search applications</span>
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-ink-500">
                        <x-icon name="search" :size="16" />
                    </span>

                    <input
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search application no., occupant, or use"
                        class="block w-full rounded-xl border border-line-300 bg-parchment-50 py-2.5 pl-10 pr-3 text-sm text-ink-900 shadow-sm outline-none transition placeholder:text-ink-500/70 focus:border-penro-800 focus:bg-white focus:ring-2 focus:ring-penro-800/15" />
                </label>

                <div class="flex items-center justify-between gap-2 md:hidden">
                    <button
                        type="button"
                        x-on:click="open = !open"
                        class="inline-flex min-h-[40px] items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800 hover:text-penro-900"
                        :aria-expanded="open.toString()"
                        aria-controls="register-filters-panel">
                        <x-icon name="sliders-horizontal" :size="14" />
                        <span x-text="open ? 'Hide filters' : 'Filters & sort'">Filters &amp; sort</span>
                        @if ($activeFilterCount > 0)
                            <span class="inline-flex items-center rounded-full bg-penro-900/8 px-2 py-0.5 text-[0.65rem] font-semibold text-penro-900 ring-1 ring-inset ring-penro-900/10">{{ $activeFilterCount }}</span>
                        @endif
                        <x-icon name="chevron-down" :size="14" class="transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
                    </button>

                    @if ($activeFilterCount > 0)
                        <button
                            type="button"
                            wire:click="resetFilters"
                            class="inline-flex min-h-[40px] shrink-0 items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800/30 hover:text-penro-900"
                            title="Clear filters">
                            <x-icon name="x" :size="13" />
                            Clear
                        </button>
                    @endif
                </div>

                <div x-cloak x-show="!open && {{ $activeFilterCount > 0 ? 'true' : 'false' }}" class="md:hidden">
                    <div class="flex flex-wrap gap-2">
                        @foreach ($activeFilterSummary as $item)
                            <span wire:key="register-active-filter-{{ $loop->index }}" class="inline-flex items-center rounded-full bg-parchment-100 px-2.5 py-1 text-[0.68rem] font-medium text-ink-700 ring-1 ring-inset ring-line-200">
                                {{ $item }}
                            </span>
                        @endforeach
                    </div>
                </div>

                <div id="register-filters-panel" x-cloak x-show="open" class="space-y-3 md:hidden">
                    <div class="grid grid-cols-2 gap-3">
                        <label class="block min-w-0">
                            <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Status</span>
                            <select wire:model.live="status" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                                <option value="">All statuses</option>
                                @foreach ($statuses as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="block min-w-0">
                            <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Municipality</span>
                            <select wire:model.live="municipality" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                                <option value="">All municipalities</option>
                                @foreach ($municipalities as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="block min-w-0">
                            <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">CENRO</span>
                            <select wire:model.live="cenro" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                                <option value="">All CENROs</option>
                                @foreach ($cenros as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="block min-w-0">
                            <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Source year</span>
                            <select wire:model.live="year" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                                <option value="">All years</option>
                                @foreach ($years as $option)
                                <option value="{{ $option }}">CY {{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>

                    <div class="grid grid-cols-[minmax(0,1fr)_auto] gap-2">
                        <label class="block min-w-0">
                            <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Sort by</span>
                            <select wire:model.live="sort" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                                <option value="date">Application date</option>
                                <option value="number">Application number</option>
                                <option value="occupant">Occupant</option>
                                <option value="area">Land area</option>
                                <option value="rental">Annual rental</option>
                                <option value="status">Status</option>
                                <option value="year">Source year</option>
                            </select>
                        </label>

                        <button
                            type="button"
                            wire:click="sortBy('{{ $sort }}')"
                            class="mt-[1.15rem] inline-flex h-[38px] items-center gap-1.5 self-end rounded-lg border border-line-300 bg-white px-3 text-xs font-semibold text-ink-600 transition hover:border-penro-800/30 hover:text-penro-900"
                            title="Toggle sort direction">
                            <x-icon :name="$direction === 'asc' ? 'arrow-up' : 'arrow-down'" :size="13" />
                            {{ $direction === 'asc' ? 'Asc' : 'Desc' }}
                        </button>
                    </div>

                    <div class="grid grid-cols-1 gap-2">
                        <label class="flex min-h-[40px] cursor-pointer items-center gap-2.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-medium text-ink-600 shadow-sm transition focus-within:border-penro-800 focus-within:ring-2 focus-within:ring-penro-800/15 has-[:checked]:border-penro-800/40 has-[:checked]:bg-parchment-50">
                            <input
                                type="checkbox"
                                wire:model.live="missingOnly"
                                class="h-4 w-4 shrink-0 cursor-pointer rounded border-line-300 text-penro-900 accent-penro-900 focus:ring-2 focus:ring-gold-500/40 focus:ring-offset-0" />
                            Only incomplete records
                        </label>

                        <label class="flex min-h-[40px] cursor-pointer items-center gap-2.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-medium text-ink-600 shadow-sm transition focus-within:border-penro-800 focus-within:ring-2 focus-within:ring-penro-800/15 has-[:checked]:border-penro-800/40 has-[:checked]:bg-parchment-50">
                            <input
                                type="checkbox"
                                wire:model.live="missingRentalOnly"
                                class="h-4 w-4 shrink-0 cursor-pointer rounded border-line-300 text-penro-900 accent-penro-900 focus:ring-2 focus:ring-gold-500/40 focus:ring-offset-0" />
                            Only records with no annual rental
                        </label>
                    </div>
                </div>

                <div class="hidden space-y-3 md:block">
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <label class="block">
                            <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Status</span>
                            <select wire:model.live="status" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                                <option value="">All statuses</option>
                                @foreach ($statuses as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="block">
                            <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Municipality</span>
                            <select wire:model.live="municipality" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                                <option value="">All municipalities</option>
                                @foreach ($municipalities as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="block">
                            <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">CENRO</span>
                            <select wire:model.live="cenro" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                                <option value="">All CENROs</option>
                                @foreach ($cenros as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </label>

                        <div class="flex items-end gap-2">
                            <label class="block min-w-0 flex-1">
                                <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Source year</span>
                                <select wire:model.live="year" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                                    <option value="">All years</option>
                                    @foreach ($years as $option)
                                    <option value="{{ $option }}">CY {{ $option }}</option>
                                    @endforeach
                                </select>
                            </label>

                            @if ($activeFilterCount > 0)
                            <button
                                type="button"
                                wire:click="resetFilters"
                                class="inline-flex h-[38px] shrink-0 items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-semibold text-ink-600 transition hover:border-penro-800/30 hover:text-penro-900"
                                title="Clear filters">
                                <x-icon name="x" :size="13" />
                                Clear
                            </button>
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <label class="flex min-h-[38px] cursor-pointer items-center gap-2.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-medium text-ink-600 shadow-sm transition focus-within:border-penro-800 focus-within:ring-2 focus-within:ring-penro-800/15 has-[:checked]:border-penro-800/40 has-[:checked]:bg-parchment-50">
                            <input
                                type="checkbox"
                                wire:model.live="missingOnly"
                                class="h-4 w-4 shrink-0 cursor-pointer rounded border-line-300 text-penro-900 accent-penro-900 focus:ring-2 focus:ring-gold-500/40 focus:ring-offset-0" />
                            Only incomplete records
                        </label>

                        <label class="flex min-h-[38px] cursor-pointer items-center gap-2.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-medium text-ink-600 shadow-sm transition focus-within:border-penro-800 focus-within:ring-2 focus-within:ring-penro-800/15 has-[:checked]:border-penro-800/40 has-[:checked]:bg-parchment-50">
                            <input
                                type="checkbox"
                                wire:model.live="missingRentalOnly"
                                class="h-4 w-4 shrink-0 cursor-pointer rounded border-line-300 text-penro-900 accent-penro-900 focus:ring-2 focus:ring-gold-500/40 focus:ring-offset-0" />
                            Only records with no annual rental
                        </label>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <div wire:loading.class="opacity-60" class="transition-opacity">
        <section class="overflow-hidden rounded-2xl border border-line-200 bg-white shadow-sm" aria-label="Application records">
            <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-line-200 px-4 py-3 sm:px-5">
                <p class="text-xs text-ink-500">
                    @if ($applications->total() === 0)
                    No records to show
                    @else
                    Showing
                    <span class="font-semibold text-ink-700">{{ number_format($applications->firstItem()) }}&ndash;{{ number_format($applications->lastItem()) }}</span>
                    of
                    <span class="font-semibold text-ink-700">{{ number_format($applications->total()) }}</span>
                    {{ \Illuminate\Support\Str::plural('record', $applications->total()) }}
                    @endif
                </p>

                @if ($tab === 'archived')
                <span class="inline-flex items-center gap-1.5 rounded-full bg-warning-50 px-2.5 py-1 text-[0.68rem] font-semibold text-warning-600 ring-1 ring-inset ring-warning-600/20">
                    <x-icon name="archive" :size="13" />
                    Archived records only
                </span>
                @endif
            </div>

            @if ($applications->isEmpty())
            <div class="flex flex-col items-center justify-center px-6 py-14 text-center">
                <span class="grid h-12 w-12 place-items-center rounded-full bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                    <x-icon name="file-text" :size="22" />
                </span>

                <h2 class="mt-4 text-sm font-semibold text-penro-900">
                    @if ($activeFilterCount > 0)
                    No records match these filters
                    @elseif ($tab === 'archived')
                    No archived applications
                    @else
                    No applications recorded yet
                    @endif
                </h2>

                <p class="mt-1.5 max-w-md text-sm leading-relaxed text-ink-500">
                    @if ($activeFilterCount > 0)
                    Adjust or clear the filters to see more of the register.
                    @elseif ($tab === 'archived')
                    Applications you archive will appear here. You can restore them from the record page.
                    @else
                    Create the first application, or import the source appraisal workbook.
                    @endif
                </p>

                @if ($activeFilterCount > 0)
                <button
                    type="button"
                    wire:click="resetFilters"
                    class="mt-4 inline-flex items-center gap-2 rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-penro-900 transition hover:border-penro-800/30">
                    <x-icon name="x" :size="14" />
                    Clear filters
                </button>
                @else
                <a
                    href="{{ route('applications.create') }}"
                    wire:navigate
                    class="mt-4 inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-penro-800">
                    <x-icon name="plus" :size="14" />
                    New application
                </a>
                @endif
            </div>
            @else
            <div class="hidden md:block">
                <table class="w-full table-fixed divide-y divide-line-200 text-sm">
                    <thead class="bg-parchment-50 text-left text-[0.62rem] uppercase tracking-[0.12em] text-ink-500">
                        <tr>
                            <th scope="col" class="w-[30%] px-4 py-3 font-semibold sm:px-5 xl:w-[24%]">
                                <button type="button" wire:click="sortBy('number')" class="inline-flex items-center gap-1.5 transition hover:text-penro-900 {{ $sort === 'number' ? 'text-penro-900' : '' }}">
                                    <span>Application</span>
                                    @if ($sort === 'number')
                                    <x-icon :name="$direction === 'asc' ? 'arrow-up' : 'arrow-down'" :size="12" />
                                    @endif
                                </button>
                            </th>
                            <th scope="col" class="w-[12%] px-4 py-3 font-semibold xl:w-[14%]">Location</th>
                            <th scope="col" class="w-[12%] px-4 py-3 text-right font-semibold xl:w-[10%]">
                                <button type="button" wire:click="sortBy('area')" class="inline-flex w-full items-center justify-end gap-1.5 transition hover:text-penro-900 {{ $sort === 'area' ? 'text-penro-900' : '' }}">
                                    <span>Land area</span>
                                    @if ($sort === 'area')
                                    <x-icon :name="$direction === 'asc' ? 'arrow-up' : 'arrow-down'" :size="12" />
                                    @endif
                                </button>
                            </th>
                            <th scope="col" class="w-[13%] px-4 py-3 text-right font-semibold xl:w-[11%]">
                                <button type="button" wire:click="sortBy('rental')" class="inline-flex w-full items-center justify-end gap-1.5 transition hover:text-penro-900 {{ $sort === 'rental' ? 'text-penro-900' : '' }}">
                                    <span>Annual rental</span>
                                    @if ($sort === 'rental')
                                    <x-icon :name="$direction === 'asc' ? 'arrow-up' : 'arrow-down'" :size="12" />
                                    @endif
                                </button>
                            </th>
                            <th scope="col" class="w-[23%] px-4 py-3 font-semibold xl:w-[16%]">
                                <button type="button" wire:click="sortBy('status')" class="inline-flex items-center gap-1.5 transition hover:text-penro-900 {{ $sort === 'status' ? 'text-penro-900' : '' }}">
                                    <span>Status</span>
                                    @if ($sort === 'status')
                                    <x-icon :name="$direction === 'asc' ? 'arrow-up' : 'arrow-down'" :size="12" />
                                    @endif
                                </button>
                            </th>
                            <th scope="col" class="w-[10%] px-4 py-3 font-semibold xl:w-[9%]">
                                <button type="button" wire:click="sortBy('date')" class="inline-flex items-center gap-1.5 transition hover:text-penro-900 {{ $sort === 'date' ? 'text-penro-900' : '' }}">
                                    <span>Applied</span>
                                    @if ($sort === 'date')
                                    <x-icon :name="$direction === 'asc' ? 'arrow-up' : 'arrow-down'" :size="12" />
                                    @endif
                                </button>
                            </th>
                            <th scope="col" class="hidden w-[16%] px-4 py-3 text-right font-semibold sm:px-5 xl:table-cell"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-line-200">
                        @foreach ($applications as $application)
                        <tr wire:key="application-{{ $application->id }}" class="transition hover:bg-parchment-50/70">
                            <td class="min-w-0 overflow-hidden px-4 py-3.5 sm:px-5">
                                <div class="grid min-w-0 max-w-full overflow-hidden">
                                    <a
                                        href="{{ route('applications.show', $application) }}"
                                        wire:navigate
                                        title="{{ $application->application_number }}"
                                        class="block min-w-0 truncate font-semibold text-penro-900 underline-offset-2 transition hover:text-penro-700 hover:underline">
                                        {{ $application->application_number }}
                                    </a>

                                    <div class="mt-0.5 flex min-w-0 max-w-full items-center gap-1.5 overflow-hidden text-xs text-ink-500">
                                        @if ($application->application_type)
                                        <span class="max-w-[7rem] shrink-0 truncate rounded bg-parchment-100 px-1.5 py-0.5 font-semibold text-ink-600 ring-1 ring-inset ring-line-200" title="{{ $application->application_type }}">{{ $application->application_type }}</span>
                                        @endif

                                        <span class="min-w-0 flex-1 truncate" title="{{ $application->actual_occupant ?? 'No occupant recorded' }}">{{ $application->actual_occupant ?? 'No occupant recorded' }}</span>
                                    </div>

                                    @if ($application->trashed())
                                    <div class="mt-1.5 xl:hidden">
                                        <x-icon-button
                                            icon="trash"
                                            label="Delete permanently"
                                            variant="danger"
                                            size="xs"
                                            wire:click="confirmDelete('{{ $application->getKey() }}')" />
                                    </div>
                                    @endif
                                </div>
                            </td>

                            <td class="min-w-0 overflow-hidden px-4 py-3.5 text-ink-600">
                                @if ($application->municipality)
                                <p class="truncate font-medium text-ink-700" title="{{ $application->municipality->name }}">{{ $application->municipality->name }}</p>
                                <p class="mt-0.5 truncate text-xs text-ink-500" title="{{ $application->barangay?->name ?? 'Barangay not recorded' }}">{{ $application->barangay?->name ?? 'Barangay not recorded' }}</p>
                                @else
                                <span class="text-xs italic text-ink-500">Location not recorded</span>
                                @endif
                            </td>

                            <td class="px-2.5 py-3.5 text-right text-xs tabular-nums text-ink-700 whitespace-nowrap xl:px-4 xl:text-sm">
                                {{ $application->total_land_area !== null ? number_format((float) $application->total_land_area, 2).' m²' : '—' }}
                            </td>

                            <td class="px-2.5 py-3.5 text-right text-xs tabular-nums text-ink-700 whitespace-nowrap xl:px-4 xl:text-sm">
                                {{ $application->annual_rental !== null ? '₱'.number_format((float) $application->annual_rental, 2) : '—' }}
                            </td>

                            <td class="min-w-0 px-2.5 py-3.5 xl:px-4">
                                <x-status-badge :status="$application->applicationStatus" size="sm" />
                            </td>

                            <td class="px-2.5 py-3.5 text-xs text-ink-500 whitespace-nowrap xl:px-4">
                                {{ $application->date_of_application?->format('M j, Y') ?? '—' }}
                            </td>

                            <td class="hidden px-4 py-3.5 text-right sm:px-5 xl:table-cell">
                                <div class="flex items-center justify-end gap-2">
                                    <x-icon-button
                                        icon="eye"
                                        label="View"
                                        variant="neutral"
                                        size="sm"
                                        :href="route('applications.show', $application)"
                                        wire:navigate />

                                    @if ($application->trashed())
                                    <x-icon-button
                                        icon="trash"
                                        label="Delete"
                                        variant="danger"
                                        size="sm"
                                        wire:click="confirmDelete('{{ $application->getKey() }}')" />
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="space-y-3 p-4 md:hidden">
                @foreach ($applications as $application)
                <article wire:key="application-card-{{ $application->id }}" class="rounded-xl border border-line-200 bg-parchment-50/60 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a
                                href="{{ route('applications.show', $application) }}"
                                wire:navigate
                                class="block break-words font-semibold leading-tight text-penro-900">
                                {{ $application->application_number }}
                            </a>
                            <p class="mt-0.5 break-words text-xs leading-tight text-ink-500">{{ $application->actual_occupant ?? 'No occupant recorded' }}</p>
                        </div>

                        <x-status-badge :status="$application->applicationStatus" />
                    </div>

                    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-xs">
                        <div>
                            <dt class="text-ink-500">Location</dt>
                            <dd class="mt-0.5 font-medium text-ink-700">
                                {{ $application->municipality?->name ?? 'Not recorded' }}
                                @if ($application->barangay)
                                <span class="block font-normal text-ink-500">{{ $application->barangay->name }}</span>
                                @endif
                            </dd>
                        </div>

                        <div>
                            <dt class="text-ink-500">Applied</dt>
                            <dd class="mt-0.5 font-medium text-ink-700">{{ $application->date_of_application?->format('M j, Y') ?? '—' }}</dd>
                        </div>
                            <dd class="mt-0.5 font-medium text-ink-700">{{ $application->date_of_application?->format('M j, Y') ?? '—' }}</dd>
                        <div>
                            <dt class="text-ink-500">Land area</dt>
                            <dd class="mt-0.5 font-medium tabular-nums text-ink-700">{{ $application->total_land_area !== null ? number_format((float) $application->total_land_area, 2).' m²' : '—' }}</dd>
                        </div>
                            <dd class="mt-0.5 font-medium tabular-nums text-ink-700">{{ $application->total_land_area !== null ? number_format((float) $application->total_land_area, 2).' m²' : '—' }}</dd>
                        <div>
                            <dt class="text-ink-500">Annual rental</dt>
                            <dd class="mt-0.5 font-medium tabular-nums text-ink-700">{{ $application->annual_rental !== null ? '₱'.number_format((float) $application->annual_rental, 2) : '—' }}</dd>
                        </div>
                            <dd class="mt-0.5 font-medium tabular-nums text-ink-700">{{ $application->annual_rental !== null ? '₱'.number_format((float) $application->annual_rental, 2) : '—' }}</dd>

                    <div class="mt-3 flex items-center justify-between gap-3">
                        <a
                            href="{{ route('applications.show', $application) }}"
                            wire:navigate
                            class="inline-flex items-center gap-1 text-xs font-semibold text-penro-800">
                            Open record
                            <x-icon name="arrow-right" :size="12" />
                        </a>

                        @if ($application->trashed())
                        <button
                            type="button"
                            wire:click="confirmDelete('{{ $application->getKey() }}')"
                            class="inline-flex items-center gap-1 rounded-lg border border-danger-600/25 bg-danger-50 px-2.5 py-1.5 text-xs font-semibold text-danger-600 transition hover:border-danger-600 hover:bg-danger-600 hover:text-white">
                            <x-icon name="trash-2" :size="12" />
                            Delete
                        </button>
                        @endif
                    </div>
                </article>
                @endforeach
            </div>


            @if ($applications->hasPages())
            <div class="shrink-0 px-4 py-2 sm:px-5">
                {{ $applications->links() }}
            </div>
            @endif
            @endif
        </section>
    </div>


    @if ($deletingApplicationId !== null)
    <div
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="delete-application-title">
        <button
            type="button"
            wire:click="cancelDelete"
            class="absolute inset-0 bg-ink-900/45"
            aria-label="Close delete confirmation"></button>

        <div class="relative z-10 w-full max-w-md rounded-2xl border border-line-200 bg-white p-5 shadow-xl sm:p-6">
            <div class="flex items-start gap-3">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-danger-50 text-danger-600 ring-1 ring-inset ring-danger-600/20">
                    <x-icon name="alert-circle" :size="20" />
                </span>

                <div class="min-w-0">
                    <h2 id="delete-application-title" class="text-base font-semibold text-penro-900">Permanently delete application?</h2>
                    <p class="mt-1.5 text-sm leading-relaxed text-ink-600">
                        <span class="font-semibold text-ink-800">{{ $deletingApplicationNumber }}</span> will be permanently deleted. This cannot be undone.
                    </p>
                </div>
            </div>

            <div class="mt-5 flex items-center justify-end gap-2">
                <button
                    type="button"
                    wire:click="cancelDelete"
                    class="inline-flex items-center rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-ink-700 transition hover:border-penro-800/30 hover:bg-parchment-50">
                    Cancel
                </button>

                <button
                    type="button"
                    wire:click="deleteArchivedConfirmed"
                    wire:loading.attr="disabled"
                    wire:target="deleteArchivedConfirmed"
                    class="inline-flex items-center gap-2 rounded-xl bg-danger-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-danger-600/90 disabled:cursor-not-allowed disabled:opacity-70">
                    <x-icon name="trash-2" :size="15" />
                    <span wire:loading.remove wire:target="deleteArchivedConfirmed">Delete permanently</span>
                    <span wire:loading wire:target="deleteArchivedConfirmed">Deleting?</span>
                </button>
            </div>
        </div>
    </div>
    @endif
</div>
