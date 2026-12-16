<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Services\Monitoring\RentalMonitoringService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Illuminate\Support\Str;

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
            $snapshot = (new RentalMonitoringService())->snapshot([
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

            $cenroRows = array_map(function (array $row): array {
                $row['register_url'] = $this->registerUrl(null, (int) $row['id']);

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
                'applicationCount' => (int) $snapshot['application_count'],
                'withRentalCount' => (int) $snapshot['with_rental_count'],
                'missingRentalCount' => (int) $snapshot['missing_rental_count'],
                'representedCount' => (int) $snapshot['represented_count'],
                'rentalTotal' => $snapshot['rental_total'],
                'rentalRecordCount' => count(array_filter(
                    $rows,
                    fn (array $row): bool => $row['rental_total'] !== null,
                )),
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
                $parameters['missing'] = '1';
            }

            return route('applications.index', $parameters);
        }
    };
    ?>

<div class="mx-auto max-w-7xl space-y-6">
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

    <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6" aria-label="Rental filters">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-base font-semibold text-penro-900">Filters</h2>
                <p class="mt-1 text-sm text-ink-500">Every total and table row below follows these filters.</p>
            </div>

            <button
                type="button"
                wire:click="resetFilters"
                class="inline-flex items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800 hover:text-penro-900 disabled:cursor-not-allowed disabled:opacity-50"
                @disabled($activeFilterCount === 0)
            >
                <x-icon name="rotate-ccw" :size="14" />
                Clear filters @if ($activeFilterCount > 0)({{ $activeFilterCount }})@endif
            </button>
        </div>

        <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
            <label class="block">
                <span class="mb-1.5 block text-xs font-semibold text-ink-600">Status</span>
                <select wire:model.live="status" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $item)
                        <option value="{{ $item->id }}">{{ $item->name }}</option>
                    @endforeach
                </select>
            </label>

            <label class="block">
                <span class="mb-1.5 block text-xs font-semibold text-ink-600">Municipality</span>
                <select wire:model.live="municipality" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                    <option value="">All municipalities</option>
                    @foreach ($municipalities as $item)
                        <option value="{{ $item->id }}">{{ $item->name }}</option>
                    @endforeach
                </select>
            </label>

            <label class="block">
                <span class="mb-1.5 block text-xs font-semibold text-ink-600">CENRO</span>
                <select wire:model.live="cenro" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                    <option value="">All CENROs</option>
                    @foreach ($cenros as $item)
                        <option value="{{ $item->id }}">{{ $item->name }}</option>
                    @endforeach
                </select>
            </label>

            <label class="block">
                <span class="mb-1.5 block text-xs font-semibold text-ink-600">Source year</span>
                <select wire:model.live="year" class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                    <option value="">All years</option>
                    @foreach ($years as $item)
                        <option value="{{ $item }}">{{ $item }}</option>
                    @endforeach
                </select>
            </label>

            <label class="flex items-end gap-2.5 rounded-lg border border-line-200 bg-parchment-50 px-3 py-2 text-xs font-medium text-ink-600">
                <input wire:model.live="missingRentalOnly" type="checkbox" class="h-4 w-4 rounded border-line-300 text-penro-800 focus:ring-penro-800/30">
                Missing rental only
            </label>
        </div>
    </section>

    <section aria-label="Rental summary" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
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
            :hint="$rentalRecordCount === 0 ? 'No rental recorded' : 'From '.number_format($rentalRecordCount).' '.Str::plural('row', $rentalRecordCount).' with rental'"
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

    <div class="grid gap-6 xl:grid-cols-3">
        <section class="overflow-hidden rounded-2xl border border-line-200 bg-white shadow-sm xl:col-span-2" aria-label="Municipality rental breakdown">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-line-200 px-5 py-4 sm:px-6">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">Municipality rental breakdown</h2>
                    <p class="mt-1 text-sm text-ink-500">
                        All Southern Leyte municipalities are listed, including those with no active applications.
                    </p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-line-200 text-sm">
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
                                    <a
                                        href="{{ $row['register_url'] }}"
                                        wire:navigate
                                        class="inline-flex items-center gap-1 rounded-lg border border-line-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-penro-900 transition hover:border-penro-800/30 hover:bg-parchment-50">
                                        View
                                        <x-icon name="arrow-right" :size="12" />
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6" aria-label="CENRO rental breakdown">
            <div>
                <h2 class="text-base font-semibold text-penro-900">CENRO breakdown</h2>
                <p class="mt-1 text-sm text-ink-500">Rental totals grouped by CENRO assignment.</p>
            </div>

            <div class="mt-4 space-y-3">
                @foreach ($cenroRows as $row)
                    <a
                        wire:key="rental-cenro-{{ $row['id'] }}"
                        href="{{ $row['register_url'] }}"
                        wire:navigate
                        class="flex items-center gap-3 rounded-xl border border-line-200 bg-parchment-50 px-3 py-3 transition hover:border-penro-800/25 hover:bg-white">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-white text-penro-800 ring-1 ring-inset ring-line-200">
                            <x-icon name="building-2" :size="18" />
                        </span>

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-penro-900">{{ $row['name'] }}</p>
                            <p class="text-xs text-ink-500">{{ $row['rental_total'] === null ? 'No rental recorded' : '₱'.number_format($row['rental_total'], 2) }}</p>
                        </div>

                        <span class="shrink-0 text-sm font-semibold tabular-nums text-penro-900">{{ number_format($row['application_count']) }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    </div>
</div>
