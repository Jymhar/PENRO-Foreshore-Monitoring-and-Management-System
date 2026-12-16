<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Services\Monitoring\LocationMonitoringService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Illuminate\Support\Str;

new
    #[Layout('layouts::app')]
    #[Title('Location monitoring')]
    class extends Component
    {
        private const MIN_LATITUDE = 9.65;
        private const MAX_LATITUDE = 10.85;
        private const MIN_LONGITUDE = 124.60;
        private const MAX_LONGITUDE = 125.50;

        #[Url(except: '')]
        public string $status = '';

        #[Url(except: '')]
        public string $municipality = '';

        #[Url(except: '')]
        public string $cenro = '';

        #[Url(except: '')]
        public string $year = '';

        #[Url(as: 'missing-area', except: false)]
        public bool $missingAreaOnly = false;

        #[Url(as: 'missing-location', except: false)]
        public bool $missingLocationOnly = false;

        public string $coordinateInput = '';

        public ?array $locatedPoint = null;

        public function locateCoordinate(): void
        {
            $this->resetErrorBag('coordinateInput');

            $input = trim($this->coordinateInput);

            if (! preg_match('/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/', $input, $matches)) {
                $this->addError('coordinateInput', 'Enter coordinates as latitude, longitude.');

                return;
            }

            $latitude = (float) $matches[1];
            $longitude = (float) $matches[2];

            if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                $this->addError('coordinateInput', 'Enter a latitude between -90 and 90 and a longitude between -180 and 180.');

                return;
            }

            if ($latitude < self::MIN_LATITUDE
                || $latitude > self::MAX_LATITUDE
                || $longitude < self::MIN_LONGITUDE
                || $longitude > self::MAX_LONGITUDE) {
                $this->addError('coordinateInput', 'Coordinates must be within Southern Leyte.');

                return;
            }

            $this->locatedPoint = [
                'lat' => $latitude,
                'lng' => $longitude,
            ];

            $this->dispatch('locate-coordinate', lat: $latitude, lng: $longitude);
        }

        public function resetFilters(): void
        {
            $this->reset([
                'status',
                'municipality',
                'cenro',
                'year',
                'missingAreaOnly',
                'missingLocationOnly',
            ]);
        }

        /**
         * @return array<string, mixed>
         */
        public function with(): array
        {
            $snapshot = (new LocationMonitoringService())->snapshot([
                'status' => $this->status,
                'municipality' => $this->municipality,
                'cenro' => $this->cenro,
                'year' => $this->year,
                'missing_area' => $this->missingAreaOnly,
                'missing_location' => $this->missingLocationOnly,
            ]);

            $rows = array_map(function (array $row): array {
                $row['register_url'] = $this->registerUrl($row['id'] !== null ? (int) $row['id'] : null);

                return $row;
            }, $snapshot['rows']);

            $cenroRows = array_map(function (array $row): array {
                $row['register_url'] = $this->registerUrl(null, (int) $row['id']);

                return $row;
            }, $snapshot['cenro_rows']);

            $mapMarkers = array_values(array_filter(array_map(function (array $row): ?array {
                if ($row['id'] === null || $row['latitude'] === null || $row['longitude'] === null) {
                    return null;
                }

                return [
                    'id' => (int) $row['id'],
                    'name' => $row['name'],
                    'lat' => (float) $row['latitude'],
                    'lng' => (float) $row['longitude'],
                    'count' => (int) $row['application_count'],
                    'areaTotal' => $row['area_total'],
                    'registerUrl' => $row['register_url'],
                    'selected' => $this->municipality !== '' && $this->municipality === (string) $row['id'],
                ];
            }, $rows)));

            $activeFilterCount = (int) ($this->status !== '')
                + (int) ($this->municipality !== '')
                + (int) ($this->cenro !== '')
                + (int) ($this->year !== '')
                + (int) $this->missingAreaOnly
                + (int) $this->missingLocationOnly;

            return [
                'rows' => $rows,
                'cenroRows' => $cenroRows,
                'mapMarkers' => $mapMarkers,
                'locatedPoint' => $this->locatedPoint,
                'applicationCount' => (int) $snapshot['application_count'],
                'withLocationCount' => (int) $snapshot['with_location_count'],
                'missingLocationCount' => (int) $snapshot['missing_location_count'],
                'representedCount' => (int) $snapshot['represented_count'],
                'areaTotal' => $snapshot['area_total'],
                'areaRecordCount' => count(array_filter(
                    $rows,
                    fn (array $row): bool => $row['area_total'] !== null,
                )),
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

            if ($this->missingAreaOnly || ($this->missingLocationOnly && $municipalityId === null)) {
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
            <p class="text-[0.62rem] font-semibold uppercase tracking-[0.22em] text-gold-400">Phase 6 &middot; Location monitoring</p>

            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-white sm:text-3xl">
                Southern Leyte Location Map
            </h1>

            <p class="mt-2 max-w-3xl text-sm leading-relaxed text-parchment-100/70">
                Municipality-level monitoring for all 19 Southern Leyte LGUs. Counts and land areas come from active
                application records only. LGU reference points come from OpenStreetMap Nominatim; no parcel coordinates
                or boundaries are stored or estimated.
            </p>

            <div class="mt-5 flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[0.68rem] font-medium text-parchment-100/80">
                    <x-icon name="map-pin" :size="13" class="text-gold-400" />
                    19 municipality reference points
                </span>

                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[0.68rem] font-medium text-parchment-100/80">
                    <x-icon name="shield-check" :size="13" class="text-gold-400" />
                    Archived records excluded
                </span>

                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[0.68rem] font-medium text-parchment-100/80">
                    <x-icon name="database" :size="13" class="text-gold-400" />
                    OpenStreetMap basemap
                </span>
            </div>
        </div>
    </section>

    <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6" aria-label="Location filters">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-penro-900">Filters</h2>
                <p class="mt-1 text-sm text-ink-500">Every total, marker, and table row below follows these filters.</p>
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

        <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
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
                <input wire:model.live="missingAreaOnly" type="checkbox" class="h-4 w-4 rounded border-line-300 text-penro-800 focus:ring-penro-800/30">
                Missing area only
            </label>

            <label class="flex items-end gap-2.5 rounded-lg border border-line-200 bg-parchment-50 px-3 py-2 text-xs font-medium text-ink-600">
                <input wire:model.live="missingLocationOnly" type="checkbox" class="h-4 w-4 rounded border-line-300 text-penro-800 focus:ring-penro-800/30">
                Missing location only
            </label>
        </div>
    </section>

    <section aria-label="Location summary" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat-card
            label="Applications in view"
            :value="number_format($applicationCount)"
            icon="file-text"
            :hint="$applicationCount === 0 ? 'No active records match' : 'Active records matching the filters'"
        />

        <x-stat-card
            label="With municipality"
            :value="number_format($withLocationCount)"
            icon="map-pin"
            :hint="$applicationCount === 0 ? 'No records to map' : 'Records linked to a municipality'"
        />

        <x-stat-card
            label="Location not recorded"
            :value="number_format($missingLocationCount)"
            icon="alert-circle"
            :hint="$missingLocationCount === 0 ? 'Every record has a municipality' : 'Records with no municipality recorded'"
        />

        <x-stat-card
            label="Municipalities represented"
            :value="number_format($representedCount)"
            icon="building-2"
            hint="Out of 19 Southern Leyte municipalities"
        />

        <x-stat-card
            label="Mapped land area"
            :value="$areaTotal === null ? '—' : number_format($areaTotal, 2)"
            :unit="$areaTotal === null ? null : 'm²'"
            icon="ruler"
            :hint="$areaRecordCount === 0 ? 'No land areas recorded' : 'From '.number_format($areaRecordCount).' '.Str::plural('record', $areaRecordCount)"
        />
    </section>

    <div class="grid gap-6 xl:grid-cols-3">
        <section class="overflow-hidden rounded-2xl border border-line-200 bg-white shadow-sm xl:col-span-2" aria-label="Southern Leyte map">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-line-200 px-5 py-4 sm:px-6">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">Southern Leyte municipality map</h2>
                    <p class="mt-1 text-sm text-ink-500">
                        Markers are municipality reference points only. Select a municipality or CENRO above to update the figures.
                    </p>
                </div>

                <span class="inline-flex items-center gap-1.5 rounded-full bg-parchment-100 px-3 py-1 text-[0.68rem] font-medium text-ink-600 ring-1 ring-inset ring-line-200">
                    <x-icon name="map-pin" :size="13" class="text-penro-800" />
                    Bounded to Southern Leyte
                </span>
            </div>

            @if ($mapMarkers === [])
                <div class="px-5 py-10 text-center sm:px-6">
                    <p class="text-sm text-ink-500">No municipality reference points are available for the current filters.</p>
                </div>
            @else
                <div class="border-b border-line-200 bg-parchment-50 px-5 py-3 sm:px-6">
                    <form wire:submit="locateCoordinate" class="flex flex-wrap items-end gap-3">
                        <label class="block min-w-[16rem] flex-1">
                            <span class="mb-1 block text-xs font-semibold text-ink-600">Locate coordinates</span>
                            <input
                                wire:model="coordinateInput"
                                type="text"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="10.3150, 125.1500"
                                class="block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15" />
                        </label>

                        <button
                            type="submit"
                            class="inline-flex h-[2.375rem] items-center gap-1.5 rounded-lg bg-penro-800 px-3 text-xs font-semibold text-white transition hover:bg-penro-900">
                            <x-icon name="map-pin" :size="14" />
                            Locate
                        </button>
                    </form>

                    <p class="mt-1.5 text-xs text-ink-500">Within Southern Leyte only: 9.65&ndash;10.85&deg;N, 124.60&ndash;125.50&deg;E.</p>

                    @error('coordinateInput')
                    <p class="mt-1 text-xs font-medium text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div wire:key="location-map-{{ md5((string) json_encode($mapMarkers)) }}">
                    <div
                        wire:ignore
                        x-data="{
                            map: null,
                            markers: @js($mapMarkers),
                            locatedPoint: @js($locatedPoint),
                            locatedPin: null,
                            locate(point, shouldFly = true) {
                                if (! this.map || ! point) {
                                    return;
                                }

                                const latitude = Number(point.lat);
                                const longitude = Number(point.lng);

                                if (this.locatedPin) {
                                    this.map.removeLayer(this.locatedPin);
                                }

                                const popup = document.createElement('div');
                                popup.className = 'space-y-1 text-sm';

                                const heading = document.createElement('p');
                                heading.className = 'font-semibold text-penro-900';
                                heading.textContent = 'Located coordinate';

                                const details = document.createElement('p');
                                details.className = 'text-xs tabular-nums text-ink-600';
                                details.textContent = latitude.toFixed(6) + ', ' + longitude.toFixed(6);

                                popup.append(heading, details);

                                this.locatedPin = L.circleMarker([latitude, longitude], {
                                    radius: 7,
                                    color: '#ffffff',
                                    weight: 2,
                                    fillColor: '#d4a72c',
                                    fillOpacity: 1,
                                })
                                    .bindPopup(popup)
                                    .bindTooltip('Located coordinate')
                                    .addTo(this.map);

                                if (shouldFly) {
                                    this.map.flyTo([latitude, longitude], 13, { duration: 1 });
                                    this.locatedPin.openPopup();
                                } else {
                                    this.map.setView([latitude, longitude], 13);
                                }
                            },
                            init() {
                                if (! window.L || ! this.$refs.mapCanvas) {
                                    return;
                                }

                                const bounds = L.latLngBounds([9.65, 124.60], [10.85, 125.50]);

                                this.map = L.map(this.$refs.mapCanvas, {
                                    center: [10.25, 125.05],
                                    zoom: 9,
                                    minZoom: 8,
                                    maxBounds: bounds,
                                    maxBoundsViscosity: 1,
                                    zoomControl: true,
                                });

                                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                    attribution: '&copy; <a href=\'https://www.openstreetmap.org/copyright\'>OpenStreetMap</a> contributors',
                                    maxZoom: 18,
                                }).addTo(this.map);

                                this.map.fitBounds(bounds, { padding: [18, 18] });

                                this.markers.forEach((marker) => {
                                    const popup = document.createElement('div');
                                    popup.className = 'space-y-1 text-sm';

                                    const name = document.createElement('p');
                                    name.className = 'font-semibold text-penro-900';
                                    name.textContent = marker.name;

                                    const details = document.createElement('p');
                                    details.className = 'text-xs text-ink-600';
                                    details.textContent = marker.count + ' active application' + (marker.count === 1 ? '' : 's') + ' · ' + (marker.areaTotal === null ? 'No area recorded' : Number(marker.areaTotal).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' m²');

                                    const link = document.createElement('button');
                                    link.type = 'button';
                                    link.className = 'mt-1 inline-flex items-center rounded-lg bg-penro-800 px-2.5 py-1.5 text-xs font-semibold text-white transition hover:bg-penro-900';
                                    link.textContent = 'View in register';
                                    link.addEventListener('click', () => {
                                        window.location.href = marker.registerUrl;
                                    });

                                    popup.append(name, details, link);

                                    const circle = L.circleMarker([marker.lat, marker.lng], {
                                        radius: marker.selected ? 11 : 8,
                                        color: '#ffffff',
                                        weight: 2,
                                        fillColor: marker.count > 0 ? '#315c49' : '#9ca3af',
                                        fillOpacity: marker.selected ? 1 : 0.85,
                                    })
                                        .bindPopup(popup)
                                        .bindTooltip(marker.name)
                                        .addTo(this.map);

                                    if (marker.selected) {
                                        circle.openPopup();
                                    }
                                });

                                this.map.on('click', () => {
                                    this.$wire.set('municipality', '');
                                });

                                if (this.locatedPoint) {
                                    this.locate(this.locatedPoint, false);
                                }

                                this.$nextTick(() => {
                                    this.map.invalidateSize();
                                });
                            },
                        }"
                        x-on:locate-coordinate.window="locate($event.detail)"
                        x-init="init()"
                    >
                        <div x-ref="mapCanvas" class="h-[26rem] w-full bg-parchment-100"></div>
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-line-200 bg-parchment-50 px-5 py-3 text-[0.68rem] text-ink-500 sm:px-6">
                <span class="inline-flex items-center gap-1.5">
                    <span class="h-2.5 w-2.5 rounded-full bg-penro-800 ring-2 ring-white"></span>
                    Municipality with active records
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="h-2.5 w-2.5 rounded-full bg-gray-400 ring-2 ring-white"></span>
                    Municipality with no active records
                </span>
                <span>
                    Reference points: OpenStreetMap Nominatim &middot; Basemap: OpenStreetMap contributors
                </span>
            </div>
        </section>

        <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6" aria-label="CENRO breakdown">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">CENRO breakdown</h2>
                    <p class="mt-1 text-sm text-ink-500">Active applications in view, grouped by CENRO.</p>
                </div>

                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                    <x-icon name="chart-bar" :size="18" />
                </span>
            </div>

            @if ($cenroRows === [])
                <p class="mt-5 rounded-xl border border-dashed border-line-300 bg-parchment-50 px-4 py-6 text-center text-sm text-ink-500">
                    No CENRO records are configured.
                </p>
            @else
                <ul class="mt-5 space-y-2.5">
                    @foreach ($cenroRows as $item)
                        <li wire:key="cenro-{{ $item['id'] }}">
                            <a
                                href="{{ $item['register_url'] }}"
                                wire:navigate
                                class="flex items-center justify-between gap-3 rounded-xl border border-line-200 px-3 py-2.5 transition hover:border-penro-800 hover:bg-parchment-50"
                            >
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-medium text-ink-900">{{ $item['name'] }}</span>
                                    @if ($item['code'])
                                        <span class="block text-[0.68rem] text-ink-500">{{ $item['code'] }}</span>
                                    @endif
                                </span>

                                <span class="shrink-0 text-sm font-semibold tabular-nums text-penro-900">{{ number_format($item['application_count']) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif

            <p class="mt-4 text-xs leading-relaxed text-ink-500">
                Selecting a CENRO opens the register with the same CENRO and status/year filters applied.
            </p>
        </section>
    </div>

    <section class="overflow-hidden rounded-2xl border border-line-200 bg-white shadow-sm" aria-label="Municipality location breakdown">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-line-200 px-5 py-4 sm:px-6">
            <div>
                <h2 class="text-base font-semibold text-penro-900">Municipality breakdown</h2>
                <p class="mt-1 text-sm text-ink-500">
                    All 19 Southern Leyte municipalities are listed, including those with no active applications.
                </p>
            </div>

            <span class="inline-flex items-center gap-1.5 rounded-full bg-parchment-100 px-3 py-1 text-[0.68rem] font-medium text-ink-600 ring-1 ring-inset ring-line-200">
                <x-icon name="filter" :size="13" class="text-penro-800" />
                Missing values stay blank, never zero
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-parchment-50 text-[0.66rem] font-semibold uppercase tracking-[0.12em] text-ink-500">
                    <tr>
                        <th scope="col" class="px-5 py-3 sm:px-6">Municipality / City</th>
                        <th scope="col" class="px-3 py-3 text-right">Applications</th>
                        <th scope="col" class="px-3 py-3 text-right">Total land area</th>
                        <th scope="col" class="px-3 py-3 text-right">Missing area</th>
                        <th scope="col" class="px-5 py-3 text-right sm:px-6">Register</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-line-200">
                    @foreach ($rows as $row)
                        <tr wire:key="location-row-{{ $row['id'] ?? 'unassigned' }}" class="transition hover:bg-parchment-50">
                            <td class="px-5 py-3.5 sm:px-6">
                                <span class="font-medium text-ink-900">{{ $row['name'] }}</span>
                            </td>
                            <td class="px-3 py-3.5 text-right font-semibold tabular-nums text-penro-900">{{ number_format($row['application_count']) }}</td>
                            <td class="px-3 py-3.5 text-right tabular-nums text-ink-700">
                                {{ $row['area_total'] === null ? '—' : number_format($row['area_total'], 2).' m²' }}
                            </td>
                            <td class="px-3 py-3.5 text-right tabular-nums text-ink-700">{{ number_format($row['missing_area_count']) }}</td>
                            <td class="px-5 py-3.5 text-right sm:px-6">
                                <a href="{{ $row['register_url'] }}" wire:navigate class="inline-flex items-center gap-1 text-xs font-semibold text-penro-800 transition hover:text-penro-950">
                                    View records
                                    <x-icon name="arrow-right" :size="13" />
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p class="border-t border-line-200 bg-parchment-50 px-5 py-3 text-xs leading-relaxed text-ink-500 sm:px-6">
            Land area totals sum only recorded values. A blank total means every matching application is missing its land area.
            Archived applications are excluded from every figure on this page.
        </p>
    </section>
</div>
