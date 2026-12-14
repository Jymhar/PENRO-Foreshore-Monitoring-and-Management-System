<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Cenro;
use App\Models\Municipality;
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

    #[Url(except: 'active')]
    public string $archived = 'active';

    #[Url(except: 'date')]
    public string $sort = 'date';

    #[Url(except: 'desc')]
    public string $direction = 'desc';

    public function updated(string $property): void
    {
        if (in_array($property, [
            'search', 'status', 'municipality', 'cenro', 'year',
            'missingOnly', 'archived', 'sort', 'direction',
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
        $this->archived = 'active';
        $this->sort = 'date';
        $this->direction = 'desc';

        $this->resetPage();
    }

    public function toggleDirection(): void
    {
        $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        $this->resetPage();
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $query = Application::query()
            ->with(['applicationStatus', 'municipality', 'barangay', 'cenro']);

        match ($this->archived) {
            'include' => $query->withTrashed(),
            'only' => $query->onlyTrashed(),
            default => null,
        };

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
            + (int) ($this->archived !== 'active');

        return [
            'applications' => $applications,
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
};
?>

<div class="mx-auto max-w-7xl space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-[0.62rem] font-semibold uppercase tracking-[0.2em] text-gold-600">Register</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-penro-900">Application register</h1>
            <p class="mt-1 max-w-2xl text-sm leading-relaxed text-ink-500">
                Search, filter, and open every foreshore and miscellaneous lease application on record.
            </p>
        </div>

        <a
            href="{{ route('applications.create') }}"
            wire:navigate
            class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-500 focus-visible:ring-offset-2"
        >
            <x-icon name="plus" :size="16" />
            New application
        </a>
    </div>

    @if (session('application_notice'))
        <div class="flex items-start gap-2.5 rounded-xl border border-success-600/20 bg-success-50 px-4 py-3 text-sm text-ink-700" role="status">
            <x-icon name="check-circle" :size="17" class="mt-0.5 text-success-600" />
            <p>{{ session('application_notice') }}</p>
        </div>
    @endif

    <section class="rounded-2xl border border-line-200 bg-white p-4 shadow-sm sm:p-5" aria-label="Register filters">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <label class="relative block w-full sm:max-w-md">
                <span class="sr-only">Search applications</span>
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-ink-500">
                    <x-icon name="search" :size="17" />
                </span>

                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search application number, occupant, or use"
                    class="block w-full rounded-xl border border-line-300 bg-parchment-50 py-2.5 pl-10 pr-3 text-sm text-ink-900 shadow-sm outline-none transition placeholder:text-ink-500/70 focus:border-penro-800 focus:bg-white focus:ring-2 focus:ring-penro-800/15"
                />
            </label>

            @if ($activeFilterCount > 0)
                <button
                    type="button"
                    wire:click="resetFilters"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800/30 hover:text-penro-900"
                >
                    <x-icon name="x" :size="13" />
                    Clear filters ({{ $activeFilterCount }})
                </button>
            @endif
        </div>

        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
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

            <label class="block">
                <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Source year</span>
                <select wire:model.live="year" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                    <option value="">All years</option>
                    @foreach ($years as $option)
                        <option value="{{ $option }}">CY {{ $option }}</option>
                    @endforeach
                </select>
            </label>

            <label class="block">
                <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Archived</span>
                <select wire:model.live="archived" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                    <option value="active">Active only</option>
                    <option value="include">Include archived</option>
                    <option value="only">Archived only</option>
                </select>
            </label>

            <label class="block">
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

            <div class="flex items-end gap-2">
                <button
                    type="button"
                    wire:click="toggleDirection"
                    class="inline-flex h-[38px] w-full items-center justify-center gap-2 rounded-lg border border-line-300 bg-white px-3 text-sm font-medium text-ink-600 shadow-sm transition hover:border-penro-800/30 hover:text-penro-900"
                    title="Toggle sort direction"
                >
                    <x-icon :name="$direction === 'asc' ? 'arrow-up' : 'arrow-down'" :size="15" />
                    {{ $direction === 'asc' ? 'Ascending' : 'Descending' }}
                </button>
            </div>
        </div>

        <label class="mt-3 flex w-fit cursor-pointer items-center gap-2 text-xs font-medium text-ink-600">
            <input
                type="checkbox"
                wire:model.live="missingOnly"
                class="h-4 w-4 rounded border-line-300 text-penro-900 accent-penro-900 focus:ring-gold-500"
            />
            Only records with missing area, rental, municipality, or application date
        </label>
    </section>

    <div wire:loading.class="opacity-60" class="transition-opacity">
        <section class="overflow-hidden rounded-2xl border border-line-200 bg-white shadow-sm" aria-label="Application records">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-200 px-4 py-3 sm:px-5">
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

                @if ($archived !== 'active')
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-warning-50 px-2.5 py-1 text-[0.68rem] font-semibold text-warning-600 ring-1 ring-inset ring-warning-600/20">
                        <x-icon name="archive" :size="13" />
                        Archived records are {{ $archived === 'only' ? 'shown' : 'included' }}
                    </span>
                @endif
            </div>

            @if ($applications->isEmpty())
                <div class="flex flex-col items-center justify-center px-6 py-14 text-center">
                    <span class="grid h-12 w-12 place-items-center rounded-full bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                        <x-icon name="file-text" :size="22" />
                    </span>

                    <h2 class="mt-4 text-sm font-semibold text-penro-900">
                        {{ $activeFilterCount > 0 ? 'No records match these filters' : 'No applications recorded yet' }}
                    </h2>

                    <p class="mt-1.5 max-w-md text-sm leading-relaxed text-ink-500">
                        {{ $activeFilterCount > 0
                            ? 'Adjust or clear the filters to see more of the register.'
                            : 'Create the first application, or import the source appraisal workbook.' }}
                    </p>

                    @if ($activeFilterCount > 0)
                        <button
                            type="button"
                            wire:click="resetFilters"
                            class="mt-4 inline-flex items-center gap-2 rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-penro-900 transition hover:border-penro-800/30"
                        >
                            <x-icon name="x" :size="14" />
                            Clear filters
                        </button>
                    @else
                        <a
                            href="{{ route('applications.create') }}"
                            wire:navigate
                            class="mt-4 inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-penro-800"
                        >
                            <x-icon name="plus" :size="14" />
                            New application
                        </a>
                    @endif
                </div>
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="min-w-full divide-y divide-line-200 text-sm">
                        <thead class="bg-parchment-50 text-left text-[0.62rem] uppercase tracking-[0.12em] text-ink-500">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold sm:px-5">Application</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Location</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Land area</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Annual rental</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Applied</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold sm:px-5"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-line-200">
                            @foreach ($applications as $application)
                                <tr wire:key="application-{{ $application->id }}" class="transition hover:bg-parchment-50/70 {{ $application->trashed() ? 'bg-warning-50/40' : '' }}">
                                    <td class="px-4 py-3.5 sm:px-5">
                                        <a
                                            href="{{ route('applications.show', $application) }}"
                                            wire:navigate
                                            class="font-semibold text-penro-900 underline-offset-2 transition hover:text-penro-700 hover:underline"
                                        >
                                            {{ $application->application_number }}
                                        </a>

                                        <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-ink-500">
                                            @if ($application->application_type)
                                                <span class="rounded bg-parchment-100 px-1.5 py-0.5 font-semibold text-ink-600 ring-1 ring-inset ring-line-200">{{ $application->application_type }}</span>
                                            @endif

                                            <span>{{ $application->actual_occupant ?? 'No occupant recorded' }}</span>
                                        </p>
                                    </td>

                                    <td class="px-4 py-3.5 text-ink-600">
                                        @if ($application->municipality)
                                            <p class="font-medium text-ink-700">{{ $application->municipality->name }}</p>
                                            <p class="mt-0.5 text-xs text-ink-500">{{ $application->barangay?->name ?? 'Barangay not recorded' }}</p>
                                        @else
                                            <span class="text-xs italic text-ink-500">Location not recorded</span>
                                        @endif
                                    </td>

                                    <td class="px-4 py-3.5 text-right tabular-nums text-ink-700">
                                        {{ $application->total_land_area !== null ? number_format((float) $application->total_land_area, 2) : '—' }}
                                    </td>

                                    <td class="px-4 py-3.5 text-right tabular-nums text-ink-700">
                                        {{ $application->annual_rental !== null ? '₱'.number_format((float) $application->annual_rental, 2) : '—' }}
                                    </td>

                                    <td class="px-4 py-3.5">
                                        <x-status-badge :status="$application->applicationStatus" />
                                    </td>

                                    <td class="px-4 py-3.5 text-xs text-ink-500">
                                        {{ $application->date_of_application?->format('M j, Y') ?? '—' }}
                                    </td>

                                    <td class="px-4 py-3.5 text-right sm:px-5">
                                        <a
                                            href="{{ route('applications.show', $application) }}"
                                            wire:navigate
                                            class="inline-flex items-center gap-1 rounded-lg border border-line-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-penro-900 transition hover:border-penro-800/30 hover:bg-parchment-50"
                                        >
                                            View
                                            <x-icon name="arrow-right" :size="12" />
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <ul class="divide-y divide-line-200 md:hidden">
                    @foreach ($applications as $application)
                        <li wire:key="application-card-{{ $application->id }}" class="p-4 {{ $application->trashed() ? 'bg-warning-50/40' : '' }}">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <a
                                        href="{{ route('applications.show', $application) }}"
                                        wire:navigate
                                        class="block truncate font-semibold text-penro-900"
                                    >
                                        {{ $application->application_number }}
                                    </a>
                                    <p class="mt-0.5 truncate text-xs text-ink-500">{{ $application->actual_occupant ?? 'No occupant recorded' }}</p>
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

                                <div>
                                    <dt class="text-ink-500">Land area</dt>
                                    <dd class="mt-0.5 font-medium tabular-nums text-ink-700">{{ $application->total_land_area !== null ? number_format((float) $application->total_land_area, 2).' m²' : '—' }}</dd>
                                </div>

                                <div>
                                    <dt class="text-ink-500">Annual rental</dt>
                                    <dd class="mt-0.5 font-medium tabular-nums text-ink-700">{{ $application->annual_rental !== null ? '₱'.number_format((float) $application->annual_rental, 2) : '—' }}</dd>
                                </div>
                            </dl>

                            <a
                                href="{{ route('applications.show', $application) }}"
                                wire:navigate
                                class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-penro-800"
                            >
                                Open record
                                <x-icon name="arrow-right" :size="12" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($applications->hasPages())
            <div class="mt-4">
                {{ $applications->links() }}
            </div>
        @endif
    </div>
</div>
