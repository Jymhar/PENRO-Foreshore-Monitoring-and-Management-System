<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Services\Reports\ReportService;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new
    #[Layout('layouts::app')]
    #[Title('Reports')]
    class extends Component
    {
        use WithPagination;

        private const PER_PAGE = 15;

        #[Url(as: 'report', except: 'master-list')]
        public string $report = 'master-list';

        #[Url(except: '')]
        public string $status = '';

        #[Url(except: '')]
        public string $municipality = '';

        #[Url(except: '')]
        public string $cenro = '';

        #[Url(except: '')]
        public string $year = '';

        #[Url(as: 'date_from', except: '')]
        public string $dateFrom = '';

        #[Url(as: 'date_to', except: '')]
        public string $dateTo = '';

        #[Url(as: 'missing_only', except: false)]
        public bool $missingOnly = false;

        #[Url(as: 'split', except: true)]
        public bool $splitByYear = true;

        public function setReport(string $report): void
        {
            $this->report = in_array($report, ReportService::TABS, true) ? $report : 'master-list';
            $this->resetPage();
        }

        public function resetFilters(): void
        {
            $this->reset(['status', 'municipality', 'cenro', 'year', 'dateFrom', 'dateTo', 'missingOnly']);
            $this->resetPage();
        }

        public function updatedStatus(): void
        {
            $this->resetPage();
        }

        public function updatedMunicipality(): void
        {
            $this->resetPage();
        }

        public function updatedCenro(): void
        {
            $this->resetPage();
        }

        public function updatedYear(): void
        {
            $this->resetPage();
        }

        public function updatedDateFrom(): void
        {
            $this->resetPage();
        }

        public function updatedDateTo(): void
        {
            $this->resetPage();
        }

        public function updatedMissingOnly(): void
        {
            $this->resetPage();
        }

        public function updatedSplitByYear(): void
        {
            $this->resetPage();
        }

        /**
         * @return array<string, mixed>
         */
        public function with(ReportService $service): array
        {
            $filters = [
                'status' => $this->status,
                'municipality' => $this->municipality,
                'cenro' => $this->cenro,
                'year' => $this->year,
                'date_from' => $this->dateFrom,
                'date_to' => $this->dateTo,
                'missing_only' => $this->missingOnly,
            ];

            $report = $service->build($this->report, $filters, true);
            $this->report = $report['key'];

            $rows = collect($report['rows']);
            $totalRows = $rows->count();
            $page = $this->getPage();
            $lastPage = max((int) ceil($totalRows / self::PER_PAGE), 1);

            if ($page > $lastPage) {
                $this->setPage($lastPage);
                $page = $lastPage;
            }

            $items = $rows->forPage($page, self::PER_PAGE)->values();
            $paginator = new LengthAwarePaginator($items, $totalRows, self::PER_PAGE, $page, [
                'path' => request()->url(),
                'pageName' => 'page',
            ]);

            $reportRows = $paginator->items();

            $statuses = ApplicationStatus::query()->orderBy('sort_order')->get(['id', 'name']);
            $municipalities = Municipality::query()->orderBy('name')->get(['id', 'name']);
            $cenros = Cenro::query()->orderBy('name')->get(['id', 'name', 'code']);
            $years = Application::query()->whereNotNull('source_year')->distinct()->orderByDesc('source_year')->pluck('source_year');

            $activeFilterCount = (int) ($this->status !== '')
                + (int) ($this->municipality !== '')
                + (int) ($this->cenro !== '')
                + (int) ($this->year !== '')
                + (int) ($this->dateFrom !== '')
                + (int) ($this->dateTo !== '')
                + (int) $this->missingOnly;

            $exportQuery = array_filter([
                'report' => $report['key'],
                'status' => $this->status,
                'municipality' => $this->municipality,
                'cenro' => $this->cenro,
                'year' => $this->year,
                'date_from' => $this->dateFrom,
                'date_to' => $this->dateTo,
                'missing_only' => $this->missingOnly ? '1' : null,
                'split' => $report['key'] === 'appraisal' ? ($this->splitByYear ? '1' : '0') : null,
            ], fn ($value): bool => $value !== null && $value !== '');

            $tabs = [
                ['key' => 'master-list', 'label' => 'Master list', 'icon' => 'file-text'],
                ['key' => 'appraisal', 'label' => 'Appraisal', 'icon' => 'calendar'],
                ['key' => 'pending', 'label' => 'Pending', 'icon' => 'clock'],
                ['key' => 'status', 'label' => 'Status', 'icon' => 'chart-bar'],
                ['key' => 'municipality', 'label' => 'Municipality', 'icon' => 'map-pin'],
                ['key' => 'cenro', 'label' => 'CENRO', 'icon' => 'building-2'],
                ['key' => 'rental', 'label' => 'Rental', 'icon' => 'banknote'],
                ['key' => 'processing', 'label' => 'Processing', 'icon' => 'chevrons-right'],
            ];

            $activeFilterSummary = collect([
                $this->status !== '' ? 'Status: '.($statuses->firstWhere('id', (int) $this->status)?->name ?? 'Selected') : null,
                $this->municipality !== '' ? 'Municipality: '.($municipalities->firstWhere('id', (int) $this->municipality)?->name ?? 'Selected') : null,
                $this->cenro !== '' ? 'CENRO: '.($cenros->firstWhere('id', (int) $this->cenro)?->name ?? 'Selected') : null,
                $this->year !== '' ? 'Year: '.$this->year : null,
                $this->dateFrom !== '' ? 'From: '.$this->dateFrom : null,
                $this->dateTo !== '' ? 'To: '.$this->dateTo : null,
                $this->missingOnly ? 'Incomplete records only' : null,
            ])->filter()->values()->all();

            return [
                'reportData' => $report,
                'reportRows' => $reportRows,
                'paginator' => $paginator,
                'tabs' => $tabs,
                'statuses' => $statuses,
                'municipalities' => $municipalities,
                'cenros' => $cenros,
                'years' => $years,
                'activeFilterCount' => $activeFilterCount,
                'activeFilterSummary' => $activeFilterSummary,
                'exportQuery' => $exportQuery,
            ];
        }
    };
?>

<div class="mx-auto flex max-w-[90rem] flex-col gap-6">
    <section class="rounded-2xl border border-line-200 bg-white p-6 shadow-sm">
        <div class="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
            <div class="max-w-3xl">
                <p class="text-[0.68rem] font-semibold uppercase tracking-[0.22em] text-ink-500">Administrative reporting</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-penro-900">Reports and analytics</h1>
                <p class="mt-2 text-sm leading-6 text-ink-600">
                    Generate master lists, summaries, and processing reports from live foreshore records. Missing values stay blank and exports follow the same filters.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($report === 'appraisal')
                    <label class="inline-flex min-h-[40px] cursor-pointer items-center gap-2.5 rounded-lg border border-line-300 bg-parchment-50 px-3 py-2 text-xs font-medium text-ink-700 shadow-sm transition has-[:checked]:border-penro-800/40 has-[:checked]:bg-white">
                        <input type="checkbox" wire:model.live="splitByYear" class="h-4 w-4 shrink-0 cursor-pointer rounded border-line-300 text-penro-900 accent-penro-900 focus:ring-2 focus:ring-gold-500/40 focus:ring-offset-0" />
                        Separate sheets per CY
                    </label>
                @endif
                <a href="{{ route('reports.export.excel', $exportQuery) }}" class="inline-flex min-h-[40px] items-center gap-2 rounded-lg border border-line-300 bg-white px-3 py-2 text-sm font-semibold text-ink-700 transition hover:border-penro-800 hover:text-penro-900">
                    <x-icon name="file-text" :size="16" />
                    Export Excel
                </a>
                <a href="{{ route('reports.export.pdf', $exportQuery) }}" class="inline-flex min-h-[40px] items-center gap-2 rounded-lg border border-line-300 bg-white px-3 py-2 text-sm font-semibold text-ink-700 transition hover:border-penro-800 hover:text-penro-900">
                    <x-icon name="archive" :size="16" />
                    Export PDF
                </a>
                <a href="{{ route('reports.export.print', $exportQuery) }}" target="_blank" rel="noopener" class="inline-flex min-h-[40px] items-center gap-2 rounded-lg bg-penro-900 px-3 py-2 text-sm font-semibold text-white transition hover:bg-penro-800">
                    Print view
                </a>
            </div>
        </div>

        <div class="mt-6 overflow-x-auto pb-1">
            <div class="flex min-w-max gap-2" role="tablist" aria-label="Report type">
                @foreach ($tabs as $tab)
                    <button
                        type="button"
                        wire:click="setReport('{{ $tab['key'] }}')"
                        role="tab"
                        aria-selected="{{ $report === $tab['key'] ? 'true' : 'false' }}"
                        class="inline-flex min-h-[40px] items-center gap-2 rounded-xl border px-3 py-2 text-sm font-medium transition {{ $report === $tab['key'] ? 'border-penro-900 bg-penro-900 text-white shadow-sm' : 'border-line-200 bg-parchment-50 text-ink-600 hover:border-line-300 hover:text-penro-900' }}">
                        <x-icon :name="$tab['icon']" :size="15" class="{{ $report === $tab['key'] ? 'text-gold-400' : 'text-ink-500' }}" />
                        {{ $tab['label'] }}
                    </button>
                @endforeach
            </div>
        </div>
    </section>

    <section x-data="{ open: false }" class="min-w-0 rounded-2xl border border-line-200 bg-white shadow-sm" aria-label="Report filters">
        <div class="flex items-start justify-between gap-3 px-4 py-4 sm:px-6 sm:py-5">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-semibold text-penro-900">Filters</h2>
                    @if ($activeFilterCount > 0)
                        <span class="inline-flex items-center rounded-full bg-penro-900/8 px-2.5 py-1 text-[0.68rem] font-semibold text-penro-900 ring-1 ring-inset ring-penro-900/10">{{ $activeFilterCount }} active</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-ink-500">Filters apply to the table, summary cards, and all exports.</p>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <button type="button" wire:click="resetFilters" class="inline-flex min-h-[40px] items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800 hover:text-penro-900 disabled:cursor-not-allowed disabled:opacity-50" @disabled($activeFilterCount === 0)>
                    <x-icon name="rotate-ccw" :size="14" />
                    <span class="hidden sm:inline">Clear filters</span><span class="sm:hidden">Clear</span>
                </button>
                <button type="button" x-on:click="open = !open" class="inline-flex min-h-[40px] items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800 hover:text-penro-900 md:hidden" :aria-expanded="open.toString()" aria-controls="report-filters-panel">
                    <x-icon name="sliders-horizontal" :size="14" />
                    <span x-text="open ? 'Hide' : 'Filters'">Filters</span>
                    <x-icon name="chevron-down" :size="14" class="transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
                </button>
            </div>
        </div>

        <div x-cloak x-show="!open && {{ $activeFilterCount > 0 ? 'true' : 'false' }}" class="border-t border-line-200 px-4 py-3 md:hidden">
            <div class="flex flex-wrap gap-2">
                @foreach ($activeFilterSummary as $item)
                    <span wire:key="report-filter-{{ $loop->index }}" class="inline-flex items-center rounded-full bg-parchment-100 px-2.5 py-1 text-[0.68rem] font-medium text-ink-700 ring-1 ring-inset ring-line-200">{{ $item }}</span>
                @endforeach
            </div>
        </div>

        <div id="report-filters-panel" x-cloak x-show="open" class="border-t border-line-200 px-4 py-4 md:hidden">
            <div class="grid grid-cols-2 gap-3">
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">Status</span><select wire:model.live="status" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15"><option value="">All statuses</option>@foreach ($statuses as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">Municipality</span><select wire:model.live="municipality" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15"><option value="">All municipalities</option>@foreach ($municipalities as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">CENRO</span><select wire:model.live="cenro" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15"><option value="">All CENROs</option>@foreach ($cenros as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">Source year</span><select wire:model.live="year" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15"><option value="">All years</option>@foreach ($years as $item)<option value="{{ $item }}">{{ $item }}</option>@endforeach</select></label>
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">Date from</span><input type="date" wire:model.live="dateFrom" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15" /></label>
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">Date to</span><input type="date" wire:model.live="dateTo" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15" /></label>
                <label class="col-span-2 flex min-h-[40px] cursor-pointer items-center gap-2.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-medium text-ink-600 shadow-sm transition focus-within:border-penro-800 focus-within:ring-2 focus-within:ring-penro-800/15 has-[:checked]:border-penro-800/40 has-[:checked]:bg-parchment-50"><input type="checkbox" wire:model.live="missingOnly" class="h-4 w-4 shrink-0 cursor-pointer rounded border-line-300 text-penro-900 accent-penro-900 focus:ring-2 focus:ring-gold-500/40 focus:ring-offset-0" />Only incomplete records</label>
            </div>
        </div>

        <div class="hidden border-t border-line-200 px-5 py-5 md:block sm:px-6">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">Status</span><select wire:model.live="status" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15"><option value="">All statuses</option>@foreach ($statuses as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">Municipality</span><select wire:model.live="municipality" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15"><option value="">All municipalities</option>@foreach ($municipalities as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">CENRO</span><select wire:model.live="cenro" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15"><option value="">All CENROs</option>@foreach ($cenros as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">Source year</span><select wire:model.live="year" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15"><option value="">All years</option>@foreach ($years as $item)<option value="{{ $item }}">{{ $item }}</option>@endforeach</select></label>
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">Date from</span><input type="date" wire:model.live="dateFrom" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15" /></label>
                <label class="block min-w-0"><span class="mb-1.5 block text-xs font-semibold text-ink-600">Date to</span><input type="date" wire:model.live="dateTo" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15" /></label>
                <div class="flex min-w-0 flex-col"><span class="mb-1.5 block text-xs font-semibold text-ink-600" aria-hidden="true">&nbsp;</span><label class="flex min-h-[38px] cursor-pointer items-center gap-2.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-medium text-ink-600 shadow-sm transition focus-within:border-penro-800 focus-within:ring-2 focus-within:ring-penro-800/15 has-[:checked]:border-penro-800/40 has-[:checked]:bg-parchment-50"><input type="checkbox" wire:model.live="missingOnly" class="h-4 w-4 shrink-0 cursor-pointer rounded border-line-300 text-penro-900 accent-penro-900 focus:ring-2 focus:ring-gold-500/40 focus:ring-offset-0" />Incomplete only</label></div>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4" aria-label="Report summary">
        @foreach ($reportData['summary'] as $card)
            <x-stat-card :label="$card['label']" :value="$card['value']" :icon="$card['icon']" :unit="$card['unit'] ?? null" :hint="$card['hint'] ?? null" wire:key="report-summary-{{ $reportData['key'] }}-{{ $loop->index }}" />
        @endforeach
    </section>

    <section class="min-w-0 overflow-hidden rounded-2xl border border-line-200 bg-white shadow-sm">
        <div class="border-b border-line-200 px-4 py-4 sm:px-6">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-[0.62rem] font-semibold uppercase tracking-[0.2em] text-ink-500">Selected report</p>
                    <h2 class="mt-1 text-lg font-semibold text-penro-900">{{ $reportData['label'] }}</h2>
                    <p class="mt-1 text-sm text-ink-500">{{ $reportData['description'] }}</p>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs text-ink-500">
                    @if ($paginator->total() === 0)
                        No records to show
                    @else
                        Showing
                        <span class="font-semibold text-ink-700">{{ number_format($paginator->firstItem() ?? 0) }}&ndash;{{ number_format($paginator->lastItem() ?? 0) }}</span>
                        of
                        <span class="font-semibold text-ink-700">{{ number_format($paginator->total()) }}</span>
                        {{ \Illuminate\Support\Str::plural('record', $paginator->total()) }}
                    @endif
                </p>
            </div>
        </div>

        @if ($paginator->total() === 0)
            <div class="px-6 py-14 text-center">
                <div class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-parchment-100 text-ink-500 ring-1 ring-inset ring-line-200"><x-icon name="file-text" :size="22" /></div>
                <p class="mt-4 text-sm font-semibold text-penro-900">No records to report</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-ink-500">{{ $reportData['empty'] }}</p>
            </div>
        @else
            <div class="space-y-3 p-4 md:hidden">
                @foreach ($reportRows as $row)
                    <article wire:key="report-card-{{ $reportData['key'] }}-{{ $paginator->firstItem() + $loop->index }}" class="rounded-xl border border-line-200 bg-parchment-50/50 p-4">
                        <dl class="space-y-2">
                            @foreach ($reportData['headings'] as $heading)
                                <div class="flex items-start justify-between gap-3">
                                    <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.08em] text-ink-500">{{ $heading }}</dt>
                                    <dd class="max-w-[60%] text-right text-sm text-ink-900">{{ $row[$heading] ?? '—' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </article>
                @endforeach
            </div>

            <div class="hidden md:block">
                <div
                    x-data="{
                        col1Width: 176,
                        measure() {
                            const cell = this.$refs.reportTable?.querySelector('thead th[data-report-sticky=&quot;1&quot;]');
                            if (cell) this.col1Width = Math.ceil(cell.getBoundingClientRect().width);
                        },
                    }"
                    x-init="
                        measure();
                        const rerun = () => { $nextTick(() => measure()); };
                        window.addEventListener('resize', rerun);
                        const observer = new ResizeObserver(() => measure());
                        $nextTick(() => { if ($refs.reportTable) observer.observe($refs.reportTable); });
                        if (window.Livewire?.hook) { Livewire.hook('commit', ({ succeed }) => { succeed(() => rerun()); }); }
                    "
                    class="relative overflow-x-auto"
                    :style="`--report-col-1-width:${col1Width}px`">
                    <table x-ref="reportTable" class="min-w-full border-separate border-spacing-0 text-left text-sm">
                        <thead class="bg-parchment-50 text-[0.68rem] font-semibold uppercase tracking-[0.12em] text-ink-600">
                            <tr>
                                @foreach ($reportData['headings'] as $heading)
                                    @php
                                        $isFirst = $loop->index === 0;
                                        $isSecond = $loop->index === 1;
                                        $sticky = $isFirst
                                            ? 'sticky left-0 z-30 bg-parchment-50 after:pointer-events-none after:absolute after:inset-y-0 after:right-0 after:w-px after:bg-line-200'
                                            : ($isSecond
                                                ? 'sticky z-20 bg-parchment-50 shadow-[6px_0_8px_-8px_rgba(48,59,56,0.35)]'
                                                : '');
                                        $stickyStyle = $isSecond ? 'left:var(--report-col-1-width,11rem);' : '';
                                    @endphp
                                    <th
                                        scope="col"
                                        @if ($isFirst) data-report-sticky="1" @endif
                                        @if ($stickyStyle !== '') style="{{ $stickyStyle }}" @endif
                                        class="whitespace-nowrap border-b border-line-200 px-4 py-3 {{ $sticky }}">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line-200">
                            @foreach ($reportRows as $row)
                                <tr wire:key="report-row-{{ $reportData['key'] }}-{{ $paginator->firstItem() + $loop->index }}" class="group hover:bg-parchment-50/60">
                                    @foreach ($reportData['headings'] as $heading)
                                        @php
                                            $isFirst = $loop->index === 0;
                                            $isSecond = $loop->index === 1;
                                            $sticky = $isFirst
                                                ? 'sticky left-0 z-20 bg-white group-hover:bg-parchment-50 after:pointer-events-none after:absolute after:inset-y-0 after:right-0 after:w-px after:bg-line-200'
                                                : ($isSecond
                                                    ? 'sticky z-10 bg-white group-hover:bg-parchment-50 shadow-[6px_0_8px_-8px_rgba(48,59,56,0.35)]'
                                                    : '');
                                            $stickyStyle = $isSecond ? 'left:var(--report-col-1-width,11rem);' : '';
                                        @endphp
                                        <td
                                            @if ($stickyStyle !== '') style="{{ $stickyStyle }}" @endif
                                            class="whitespace-nowrap border-b border-line-200 px-4 py-3 text-ink-700 {{ $sticky }}">{{ $row[$heading] ?? '—' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($paginator->hasPages())
                <div class="shrink-0 border-t border-line-200 px-4 py-2 sm:px-5">
                    {{ $paginator->links() }}
                </div>
            @endif
        @endif
    </section>
</div>
