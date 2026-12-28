<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Services\Monitoring\RentalMonitoringService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new
    #[Layout('layouts::app')]
    #[Title('Rental monitoring')]
    class extends Component
    {
        #[Url(except: '')]
        public string $status = '';

        #[Url(except: '')]
        public string $municipality = '';

        #[Url(except: '')]
        public string $cenro = '';

        #[Url(except: '')]
        public string $year = '';

        #[Url(as: 'missing-rental', except: false)]
        public bool $missingRentalOnly = false;

        public function resetFilters(): void
        {
            $this->reset([
                'status',
                'municipality',
                'cenro',
                'year',
                'missingRentalOnly',
            ]);
        }

        /**
         * @return array<string, mixed>
         */
        public function with(): array
        {
            $snapshot = (new RentalMonitoringService)->snapshot([
                'status' => $this->status,
                'municipality' => $this->municipality,
                'cenro' => $this->cenro,
                'year' => $this->year,
                'missing_rental' => $this->missingRentalOnly,
            ]);

            $rows = array_map(function (array $row): array {
                $row['register_url'] = $this->registerUrl($row['id'] !== null ? (int) $row['id'] : null);

                return $row;
            }, $snapshot['rows']);

            $applicationCount = (int) $snapshot['application_count'];
            $rentalTotal = $snapshot['rental_total'];

            $cenroRows = array_map(function (array $row) use ($rentalTotal): array {
                $row['register_url'] = $this->registerUrl(null, $row['id'] !== null ? (int) $row['id'] : null);
                $row['rental_share_percent'] = (
                    $rentalTotal !== null
                    && (float) $rentalTotal > 0
                    && $row['rental_total'] !== null
                )
                    ? (int) round(((float) $row['rental_total'] / (float) $rentalTotal) * 100)
                    : null;

                return $row;
            }, $snapshot['cenro_rows']);

            $activeFilterCount = (int) ($this->status !== '')
                + (int) ($this->municipality !== '')
                + (int) ($this->cenro !== '')
                + (int) ($this->year !== '')
                + (int) $this->missingRentalOnly;

            return [
                'rows' => $rows,
                'cenroRows' => $cenroRows,
                'applicationCount' => $applicationCount,
                'withRentalCount' => (int) $snapshot['with_rental_count'],
                'missingRentalCount' => (int) $snapshot['missing_rental_count'],
                'representedCount' => (int) $snapshot['represented_count'],
                'rentalTotal' => $rentalTotal,
                'municipalityTotal' => Municipality::query()->count(),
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

        private function registerUrl(?int $municipalityId = null, ?int $cenroId = null): string
        {
            $parameters = ['tab' => 'active'];

            $selectedMunicipality = $municipalityId !== null
                ? (string) $municipalityId
                : ($this->municipality !== '' ? $this->municipality : null);

            if ($selectedMunicipality !== null) {
                $parameters['municipality'] = $selectedMunicipality;
            }

            $selectedCenro = $cenroId !== null
                ? (string) $cenroId
                : ($this->cenro !== '' ? $this->cenro : null);

            if ($selectedCenro !== null) {
                $parameters['cenro'] = $selectedCenro;
            }

            if ($this->status !== '') {
                $parameters['status'] = $this->status;
            }

            if ($this->year !== '') {
                $parameters['year'] = $this->year;
            }

            if ($this->missingRentalOnly) {
                $parameters['missing-rental'] = '1';
            }

            return route('applications.index', $parameters);
        }
    };
?>

<div class="mx-auto min-w-0 max-w-7xl space-y-6">
    <section class="relative overflow-hidden rounded-2xl bg-penro-900 px-6 py-7 text-parchment-100 shadow-[0_24px_60px_-45px_rgba(24,61,50,0.8)] sm:px-8 sm:py-8">
        <svg class="pointer-events-none absolute -right-16 -top-24 h-80 w-80 text-gold-500/15" viewBox="0 0 320 320" fill="none" aria-hidden="true">
            <circle cx="160" cy="160" r="150" stroke="currentColor" stroke-width="1.5" />
            <circle cx="160" cy="160" r="110" stroke="currentColor" stroke-width="1.5" />
            <circle cx="160" cy="160" r="70" stroke="currentColor" stroke-width="1.5" />
        </svg>

        <div class="relative">
            <p class="text-[0.62rem] font-semibold uppercase tracking-[0.22em] text-gold-400">Phase 6 &middot; Rental monitoring</p>

            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-white sm:text-3xl">
                Annual Rental Monitoring
            </h1>

            <p class="mt-2 max-w-3xl text-sm leading-relaxed text-parchment-100/70">
                Municipality and CENRO rental totals come from active application records only. Missing rental values stay
                blank instead of being counted as zero.
            </p>

            <div class="mt-5 flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[0.68rem] font-medium text-parchment-100/80">
                    <x-icon name="banknote" :size="13" class="text-gold-400" />
                    Annual rental totals
                </span>

                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[0.68rem] font-medium text-parchment-100/80">
                    <x-icon name="shield-check" :size="13" class="text-gold-400" />
                    Archived records excluded
                </span>
            </div>
        </div>
    </section>

    @php
        $activeFilterSummary = collect([
            $status !== '' ? 'Status: '.($statuses->firstWhere('id', (int) $status)?->name ?? 'Selected') : null,
            $municipality !== '' ? 'Municipality: '.($municipalities->firstWhere('id', (int) $municipality)?->name ?? 'Selected') : null,
            $cenro !== '' ? 'CENRO: '.($cenros->firstWhere('id', (int) $cenro)?->name ?? 'Selected') : null,
            $year !== '' ? 'Year: '.$year : null,
            $missingRentalOnly ? 'Missing rental only' : null,
        ])->filter()->values()->all();
    @endphp

    <section x-data="{ open: false }" class="min-w-0 rounded-2xl border border-line-200 bg-white shadow-sm" aria-label="Rental filters">
        <div class="flex items-start justify-between gap-3 px-4 py-4 sm:px-6 sm:py-5">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-semibold text-penro-900">Filters</h2>

                    @if ($activeFilterCount > 0)
                        <span class="inline-flex items-center rounded-full bg-penro-900/8 px-2.5 py-1 text-[0.68rem] font-semibold text-penro-900 ring-1 ring-inset ring-penro-900/10">
                            {{ $activeFilterCount }} active
                        </span>
                    @endif
                </div>

                <p class="mt-1 text-sm text-ink-500">Every total and table row below follows these filters.</p>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <button
                    type="button"
                    wire:click="resetFilters"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800 hover:text-penro-900 disabled:cursor-not-allowed disabled:opacity-50"
                    @disabled($activeFilterCount === 0)
                >
                    <x-icon name="rotate-ccw" :size="14" />
                    <span class="hidden sm:inline">Clear filters</span>
                    <span class="sm:hidden">Clear</span>
                    @if ($activeFilterCount > 0)
                        <span class="sm:hidden">({{ $activeFilterCount }})</span>
                    @endif
                </button>

                <button
                    type="button"
                    x-on:click="open = !open"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800 hover:text-penro-900 md:hidden"
                    :aria-expanded="open.toString()"
                    aria-controls="rental-filters-panel"
                >
                    <x-icon name="sliders-horizontal" :size="14" />
                    <span x-text="open ? 'Hide' : 'Filters'">Filters</span>
                    <x-icon name="chevron-down" :size="14" class="transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
                </button>
            </div>
        </div>

        <div x-cloak x-show="!open && {{ $activeFilterCount > 0 ? 'true' : 'false' }}" class="border-t border-line-200 px-4 py-3 md:hidden">
            <div class="flex flex-wrap gap-2">
                @foreach ($activeFilterSummary as $item)
                    <span wire:key="rental-active-filter-{{ $loop->index }}" class="inline-flex items-center rounded-full bg-parchment-100 px-2.5 py-1 text-[0.68rem] font-medium text-ink-700 ring-1 ring-inset ring-line-200">
                        {{ $item }}
                    </span>
                @endforeach
            </div>
        </div>

        <div id="rental-filters-panel" x-cloak x-show="open" class="border-t border-line-200 px-4 py-4 md:hidden">
            <div class="grid grid-cols-2 gap-3">
                <label class="block min-w-0">
                    <span class="mb-1.5 block text-xs font-semibold text-ink-600">Status</span>
                    <select wire:model.live="status" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                        <option value="">All statuses</option>
                        @foreach ($statuses as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block min-w-0">
                    <span class="mb-1.5 block text-xs font-semibold text-ink-600">Municipality</span>
                    <select wire:model.live="municipality" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                        <option value="">All municipalities</option>
                        @foreach ($municipalities as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block min-w-0">
                    <span class="mb-1.5 block text-xs font-semibold text-ink-600">CENRO</span>
                    <select wire:model.live="cenro" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                        <option value="">All CENROs</option>
                        @foreach ($cenros as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block min-w-0">
                    <span class="mb-1.5 block text-xs font-semibold text-ink-600">Source year</span>
                    <select wire:model.live="year" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                        <option value="">All years</option>
                        @foreach ($years as $item)
                            <option value="{{ $item }}">{{ $item }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="col-span-2 flex min-h-[40px] min-w-0 cursor-pointer items-center gap-2.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-medium text-ink-600 shadow-sm transition focus-within:border-penro-800 focus-within:ring-2 focus-within:ring-penro-800/15 has-[:checked]:border-penro-800/40 has-[:checked]:bg-parchment-50">
                    <input wire:model.live="missingRentalOnly" type="checkbox" class="h-4 w-4 shrink-0 cursor-pointer rounded border-line-300 text-penro-900 accent-penro-900 focus:ring-2 focus:ring-gold-500/40 focus:ring-offset-0">
                    Missing rental only
                </label>
            </div>
        </div>

        <div class="hidden border-t border-line-200 px-5 py-5 md:block sm:px-6">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                <label class="block min-w-0">
                    <span class="mb-1.5 block text-xs font-semibold text-ink-600">Status</span>
                    <select wire:model.live="status" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                        <option value="">All statuses</option>
                        @foreach ($statuses as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block min-w-0">
                    <span class="mb-1.5 block text-xs font-semibold text-ink-600">Municipality</span>
                    <select wire:model.live="municipality" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                        <option value="">All municipalities</option>
                        @foreach ($municipalities as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block min-w-0">
                    <span class="mb-1.5 block text-xs font-semibold text-ink-600">CENRO</span>
                    <select wire:model.live="cenro" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                        <option value="">All CENROs</option>
                        @foreach ($cenros as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block min-w-0">
                    <span class="mb-1.5 block text-xs font-semibold text-ink-600">Source year</span>
                    <select wire:model.live="year" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                        <option value="">All years</option>
                        @foreach ($years as $item)
                            <option value="{{ $item }}">{{ $item }}</option>
                        @endforeach
                    </select>
                </label>

                <div class="flex min-w-0 flex-col">
                    <span class="mb-1.5 block text-xs font-semibold text-ink-600" aria-hidden="true">&nbsp;</span>
                    <label class="flex min-h-[38px] min-w-0 cursor-pointer items-center gap-2.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-medium text-ink-600 shadow-sm transition focus-within:border-penro-800 focus-within:ring-2 focus-within:ring-penro-800/15 has-[:checked]:border-penro-800/40 has-[:checked]:bg-parchment-50 sm:whitespace-nowrap">
                        <input wire:model.live="missingRentalOnly" type="checkbox" class="h-4 w-4 shrink-0 cursor-pointer rounded border-line-300 text-penro-900 accent-penro-900 focus:ring-2 focus:ring-gold-500/40 focus:ring-offset-0">
                        Missing rental only
                    </label>
                </div>
            </div>
        </div>
    </section>

    <section aria-label="Rental summary" class="grid min-w-0 grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat-card
            label="Applications in view"
            :value="number_format($applicationCount)"
            icon="file-text"
            :hint="$applicationCount === 0 ? 'No active records match' : 'Active records matching the filters'"
        />

        <x-stat-card
            label="Total annual rental"
            :value="$rentalTotal === null ? '—' : '₱'.number_format($rentalTotal, 2)"
            icon="banknote"
            :hint="$withRentalCount === 0 ? 'No rental recorded' : 'From '.number_format($withRentalCount).' '.Str::plural('record', $withRentalCount).' with rental'"
        />

        <x-stat-card
            label="With rental recorded"
            :value="number_format($withRentalCount)"
            icon="check-circle"
            :hint="$applicationCount === 0 ? 'No records to review' : 'Records with annual rental'"
        />

        <x-stat-card
            label="Missing rental"
            :value="number_format($missingRentalCount)"
            icon="alert-circle"
            :hint="$missingRentalCount === 0 ? 'Every record has rental' : 'Records with no annual rental recorded'"
        />

        <x-stat-card
            label="Municipalities represented"
            :value="number_format($representedCount)"
            icon="building-2"
            :hint="'Out of '.number_format($municipalityTotal).' Southern Leyte municipalities'"
        />
    </section>

    <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
        <section class="min-w-0 overflow-hidden rounded-2xl border border-line-200 bg-white shadow-sm xl:col-span-2" aria-label="Municipality rental breakdown">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-line-200 px-5 py-4 sm:px-6">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">Municipality rental breakdown</h2>
                    <p class="mt-1 text-sm text-ink-500">
                        All Southern Leyte municipalities are listed, including those with no active applications.
                    </p>
                </div>
            </div>

            <div class="hidden md:block">
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-[640px] divide-y divide-line-200 text-sm">
                        <thead class="bg-parchment-50 text-left text-[0.62rem] uppercase tracking-[0.12em] text-ink-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-semibold">Municipality</th>
                                <th scope="col" class="px-3 py-3 text-right font-semibold">Applications</th>
                                <th scope="col" class="px-3 py-3 text-right font-semibold">Annual rental</th>
                                <th scope="col" class="px-3 py-3 text-right font-semibold">Missing rental</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Register</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line-200">
                            @foreach ($rows as $row)
                                <tr wire:key="rental-row-{{ $row['id'] ?? 'unassigned' }}" class="transition hover:bg-parchment-50/70">
                                    <td class="px-5 py-3.5">
                                        <p class="font-medium text-penro-900">{{ $row['name'] }}</p>
                                        @if ($row['id'] === null)
                                            <p class="mt-0.5 text-xs text-ink-500">Active records with no municipality recorded.</p>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3.5 text-right font-semibold tabular-nums text-penro-900">{{ number_format($row['application_count']) }}</td>
                                    <td class="px-3 py-3.5 text-right tabular-nums text-ink-700">
                                        {{ $row['rental_total'] === null ? '—' : '₱'.number_format($row['rental_total'], 2) }}
                                    </td>
                                    <td class="px-3 py-3.5 text-right tabular-nums text-ink-600">{{ number_format($row['missing_rental_count']) }}</td>
                                    <td class="px-5 py-3.5 text-right">
                                        <x-icon-button
                                            icon="eye"
                                            label="View"
                                            variant="neutral"
                                            size="sm"
                                            :href="$row['register_url']"
                                            wire:navigate />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="space-y-3 p-4 md:hidden">
                @foreach ($rows as $row)
                    <article wire:key="rental-card-{{ $row['id'] ?? 'unassigned' }}" class="rounded-xl border border-line-200 bg-parchment-50/60 p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-medium text-penro-900">{{ $row['name'] }}</p>
                                @if ($row['id'] === null)
                                    <p class="mt-0.5 text-xs text-ink-500">Active records with no municipality recorded.</p>
                                @endif
                            </div>

                            <x-icon-button
                                icon="eye"
                                label="View"
                                variant="neutral"
                                size="sm"
                                :href="$row['register_url']"
                                wire:navigate />
                        </div>

                        <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-xs">
                            <div>
                                <dt class="text-ink-500">Applications</dt>
                                <dd class="mt-0.5 font-semibold tabular-nums text-penro-900">{{ number_format($row['application_count']) }}</dd>
                            </div>
                            <div>
                                <dt class="text-ink-500">Annual rental</dt>
                                <dd class="mt-0.5 font-medium tabular-nums text-ink-700">{{ $row['rental_total'] === null ? '—' : '₱'.number_format($row['rental_total'], 2) }}</dd>
                            </div>
                            <div>
                                <dt class="text-ink-500">Missing rental</dt>
                                <dd class="mt-0.5 font-medium tabular-nums text-ink-700">{{ number_format($row['missing_rental_count']) }}</dd>
                            </div>
                        </dl>
                    </article>
                @endforeach
            </div>
        </section>

        <section class="min-w-0 rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6 xl:sticky xl:top-24" aria-label="CENRO rental breakdown">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">CENRO breakdown</h2>
                    <p class="mt-1 text-sm text-ink-500">Rental totals grouped by CENRO assignment.</p>
                </div>

                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                    <x-icon name="chart-bar" :size="18" />
                </span>
            </div>

            <div class="mt-5 space-y-3">
                @foreach ($cenroRows as $row)
                    @php
                        $sharePercent = $row['rental_share_percent'];
                    @endphp
                    <a
                        wire:key="rental-cenro-{{ $row['id'] ?? 'unassigned' }}"
                        :href="$row['register_url']"
                        wire:navigate
                        class="block rounded-xl border border-line-200 px-3 py-3 transition hover:border-penro-800/30 hover:bg-parchment-50">
                        <div class="flex items-start justify-between gap-3">
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-ink-900">{{ $row['name'] }}</span>
                                <span class="mt-0.5 block text-[0.68rem] text-ink-500">
                                    @if ($row['code'])
                                        {{ $row['code'] }}
                                        <span class="mx-1 text-line-300" aria-hidden="true">&middot;</span>
                                    @endif
                                    @if ($row['rental_total'] === null)
                                        No rental recorded
                                    @else
                                        {{ $sharePercent === null ? '—' : $sharePercent.'% of total rental' }}
                                    @endif
                                </span>
                            </span>

                            <span class="shrink-0 text-right text-sm font-semibold tabular-nums text-penro-900">
                                {{ $row['rental_total'] === null ? '—' : '₱'.number_format($row['rental_total'], 2) }}
                            </span>
                        </div>

                        <x-share-bar :value="$row['rental_total']" :total="$rentalTotal" tone="gold" class="mt-2.5" />

                        <p class="mt-2 text-xs text-ink-500">
                            {{ number_format($row['application_count']) }} {{ Str::plural('application', $row['application_count']) }}
                            @if ($row['missing_rental_count'] > 0)
                                <span class="text-gold-700">· {{ number_format($row['missing_rental_count']) }} missing rental</span>
                            @endif
                        </p>
                    </a>
                @endforeach
            </div>
        </section>
    </div>
</div>
