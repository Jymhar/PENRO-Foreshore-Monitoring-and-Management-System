<?php

use App\Models\Municipality;
use App\Models\SyncConflict;
use App\Services\Monitoring\DashboardService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts::app')]
#[Title('Dashboard')]
class extends Component
{
    public int $trendYear = 0;

    public function mount(): void
    {
        $this->trendYear = (int) now()->year;
    }

    public function setTrendYear(int $year): void
    {
        $this->trendYear = $year;
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $snapshot = (new DashboardService)->snapshot($this->trendYear > 0 ? $this->trendYear : null);

        $hour = (int) now()->format('G');
        $name = trim((string) auth()->user()->name);
        $municipalityCount = Municipality::query()->count();

        return [
            ...$snapshot,
            'municipalityCount' => $municipalityCount,
            'greeting' => match (true) {
                $hour < 12 => 'Good morning',
                $hour < 18 => 'Good afternoon',
                default => 'Good evening',
            },
            'firstName' => Str::of($name)->explode(' ')->first() ?: 'Administrator',
            'today' => now()->translatedFormat('l, F j, Y'),
            'openSyncConflictCount' => SyncConflict::query()->where('status', 'open')->count(),
            'openSyncConflicts' => SyncConflict::query()
                ->with(['application', 'device'])
                ->where('status', 'open')
                ->latest()
                ->limit(5)
                ->get(),
            'readiness' => [
                [
                    'label' => 'Administrator account',
                    'description' => 'A single administrator account is configured.',
                    'complete' => true,
                ],
                [
                    'label' => 'Workflow statuses',
                    'description' => $snapshot['statusCount'].' reference statuses available.',
                    'complete' => $snapshot['statusCount'] >= 8,
                ],
                [
                    'label' => 'Location reference data',
                    'description' => $municipalityCount > 0
                        ? $municipalityCount.' '.Str::plural('municipality', $municipalityCount).' configured.'
                        : 'No municipality, barangay, or CENRO records have been added yet.',
                    'complete' => $municipalityCount > 0,
                ],
                [
                    'label' => 'Application records',
                    'description' => $snapshot['applicationCount'] > 0
                        ? $snapshot['applicationCount'].' '.Str::plural('application', $snapshot['applicationCount']).' on record.'
                        : 'No foreshore applications have been recorded yet.',
                    'complete' => $snapshot['applicationCount'] > 0,
                ],
            ],
        ];
    }
};
?>

@php
    $pesoCompact = function (?float $value): string {
        if ($value === null) {
            return '—';
        }

        $absolute = abs($value);
        $sign = $value < 0 ? '-' : '';

        if ($absolute >= 1000000) {
            return $sign.'₱'.rtrim(rtrim(number_format($absolute / 1000000, 1), '0'), '.').'M';
        }

        if ($absolute >= 1000) {
            $formatted = $absolute >= 10000
                ? number_format($absolute / 1000, 1)
                : rtrim(rtrim(number_format($absolute / 1000, 1), '0'), '.');

            return $sign.'₱'.$formatted.'K';
        }

        return $sign.'₱'.number_format($absolute, 2);
    };

    $pesoFull = function (?float $value): string {
        return $value === null ? '—' : '₱'.number_format($value, 2);
    };
@endphp

<div class="mx-auto max-w-7xl space-y-6">
    <section class="relative overflow-clip rounded-2xl bg-penro-900 px-6 py-7 text-parchment-100 shadow-[0_24px_60px_-45px_rgba(24,61,50,0.8)] sm:px-8 sm:py-8">
        <svg class="pointer-events-none absolute -right-16 -top-24 h-80 w-80 text-gold-500/15" viewBox="0 0 320 320" fill="none" aria-hidden="true">
            <circle cx="160" cy="160" r="150" stroke="currentColor" stroke-width="1.5" />
            <circle cx="160" cy="160" r="110" stroke="currentColor" stroke-width="1.5" />
            <circle cx="160" cy="160" r="70" stroke="currentColor" stroke-width="1.5" />
        </svg>

        <div class="relative">
            <p class="text-[0.62rem] font-semibold uppercase tracking-[0.22em] text-gold-400">Workspace overview</p>

            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-white sm:text-3xl">
                {{ $greeting }}, {{ $firstName }}.
            </h1>

            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-parchment-100/70">
                This workspace reads directly from the authoritative MySQL register. Status distribution, land area,
                and rental totals below are computed from stored records &mdash; nothing is pre-filled or estimated.
            </p>

            <div class="mt-5 flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[0.68rem] font-medium text-parchment-100/80">
                    <x-icon name="calendar" :size="13" class="text-gold-400" />
                    {{ $today }}
                </span>

                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[0.68rem] font-medium text-parchment-100/80">
                    <x-icon name="user" :size="13" class="text-gold-400" />
                    Single administrator
                </span>

                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[0.68rem] font-medium text-parchment-100/80">
                    <x-icon name="building-2" :size="13" class="text-gold-400" />
                    Provincial monitoring
                </span>
            </div>
        </div>
    </section>

    <section aria-label="Register totals" class="grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card
            label="Applications on record"
            :value="number_format($applicationCount)"
            icon="file-text"
            :hint="$applicationCount > 0 ? 'Across all workflow statuses' : 'No records yet'"
        />

        <x-stat-card
            label="Total land area"
            :value="$applicationCount === 0 ? '—' : number_format($areaTotal, 2)"
            :unit="$applicationCount === 0 ? null : 'm²'"
            icon="ruler"
            :hint="$applicationCount === 0
                ? 'No records yet'
                : ($areaRecords === 0 ? 'No land areas recorded' : 'From '.number_format($areaRecords).' '.Str::plural('record', $areaRecords))"
        />

        <x-stat-card
            label="Total annual rental"
            :value="$applicationCount === 0 ? '—' : '₱'.number_format($rentalTotal, 2)"
            icon="banknote"
            :hint="$applicationCount === 0
                ? 'No records yet'
                : ($rentalRecords === 0 ? 'No rentals recorded' : 'From '.number_format($rentalRecords).' '.Str::plural('record', $rentalRecords))"
        />

        <x-stat-card
            label="Records with missing data"
            :value="number_format($incompleteCount)"
            icon="alert-circle"
            :hint="$applicationCount === 0
                ? 'No records yet'
                : ($incompleteCount === 0 ? 'All records have area, rental, location, and a date' : 'Missing area, rental, location, or date')"
        />
    </section>

    <section
        aria-label="Offline sync conflicts"
        data-offline-sync-conflicts-section
        class="rounded-2xl border {{ $openSyncConflictCount > 0 ? 'border-warning-600/30 bg-warning-50/50' : 'border-line-200 bg-white' }} p-5 shadow-sm sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-semibold text-penro-900">Offline sync conflicts</h2>
                    <span
                        data-offline-conflict-count
                        class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $openSyncConflictCount > 0 ? 'bg-warning-50 text-warning-600 ring-1 ring-inset ring-warning-600/20' : 'bg-parchment-100 text-ink-600 ring-1 ring-inset ring-line-200' }}">{{ number_format($openSyncConflictCount) }}</span>
                </div>
                <p class="mt-1 text-sm text-ink-500">
                    @if ($openSyncConflictCount > 0)
                        Conflicts never overwrite server data until reviewed. Offline pushes for conflicted records stay paused until resolved.
                    @else
                        No open offline sync conflicts. Server records are never overwritten by stale offline edits.
                    @endif
                </p>
            </div>

            <a
                href="{{ route('applications.index', ['conflicts' => 'open']) }}"
                data-offline-open-conflicts
                class="inline-flex items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 py-1.5 text-xs font-semibold text-penro-900 transition hover:border-penro-800/40">
                Review conflicts
            </a>
        </div>

        <div data-offline-conflicts>
            @if ($openSyncConflictCount > 0)
                <ul class="mt-4 divide-y divide-line-200 rounded-xl border border-line-200 bg-white">
                    @foreach ($openSyncConflicts as $conflict)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                            <div class="min-w-0">
                                @if ($conflict->application)
                                    <a
                                        href="{{ route('applications.show', $conflict->application) }}"
                                        wire:navigate
                                        class="font-semibold text-penro-900 hover:underline">
                                        {{ $conflict->application->application_number }}
                                    </a>
                                @else
                                    <span class="font-semibold text-ink-700">Removed application</span>
                                @endif
                                <p class="mt-0.5 text-xs text-ink-500">
                                    {{ $conflict->device?->device_name ?? 'Unknown device' }}
                                    &middot; Base v{{ $conflict->base_version }} vs server v{{ $conflict->server_version }}
                                    &middot; {{ $conflict->created_at?->diffForHumans() }}
                                </p>
                            </div>

                            <a
                                href="{{ route('applications.index', ['conflicts' => 'open', 'conflict' => $conflict->public_id]) }}"
                                data-offline-open-conflicts
                                class="inline-flex items-center gap-1 rounded-lg bg-penro-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-penro-800">
                                Compare &amp; resolve
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($openSyncConflictCount > $openSyncConflicts->count())
                    <p class="mt-2 text-xs text-ink-500">Showing {{ $openSyncConflicts->count() }} of {{ $openSyncConflictCount }} open conflicts.</p>
                @endif
            @endif
        </div>
    </section>

    @if ($applicationCount === 0)
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="min-w-0 rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6 lg:col-span-2">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Application register</h2>
                        <p class="mt-1 text-sm text-ink-500">The authoritative list of foreshore applications for this installation.</p>
                    </div>

                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                        <x-icon name="file-text" :size="18" />
                    </span>
                </div>

                <div class="mt-6 flex flex-col items-center justify-center rounded-xl border border-dashed border-line-300 bg-parchment-50 px-6 py-10 text-center">
                    <span class="grid h-12 w-12 place-items-center rounded-full bg-white text-penro-800 shadow-sm ring-1 ring-inset ring-line-200">
                        <x-icon name="file-text" :size="22" />
                    </span>

                    <h3 class="mt-4 text-sm font-semibold text-penro-900">The register is empty</h3>

                    <p class="mt-1.5 max-w-md text-sm leading-relaxed text-ink-500">
                        No application records have been added to this installation. Records will appear here
                        once verified source data is imported or an application is entered.
                    </p>

                    <p class="mt-4 inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-[0.68rem] font-medium text-ink-500 ring-1 ring-inset ring-line-200">
                        <x-icon name="shield-check" :size="13" class="text-success-600" />
                        No sample or placeholder records are generated
                    </p>
                </div>
            </section>

            <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Getting started</h2>
                        <p class="mt-1 text-sm text-ink-500">Installation readiness, computed from stored data.</p>
                    </div>

                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                        <x-icon name="check-circle" :size="18" />
                    </span>
                </div>

                <ul class="mt-5 space-y-4">
                    @foreach ($readiness as $item)
                        <li class="flex items-start gap-3">
                            <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full {{ $item['complete'] ? 'bg-success-50 text-success-600' : 'bg-warning-50 text-warning-600' }}">
                                @if ($item['complete'])
                                    <x-icon name="check" :size="13" />
                                @else
                                    <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
                                @endif
                            </span>

                            <div class="min-w-0">
                                <p class="text-sm font-medium text-ink-900">{{ $item['label'] }}</p>
                                <p class="mt-0.5 text-xs leading-relaxed text-ink-500">{{ $item['description'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    @else
        <div class="grid gap-6 xl:grid-cols-3">
            <section class="min-w-0 rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6 xl:col-span-2" aria-label="Application processing trend">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Application processing trend</h2>
                        <p class="mt-1 text-sm text-ink-500">Received by PENRO vs. approved appraisal by month.</p>
                    </div>

                    <label class="block">
                        <span class="sr-only">Trend year</span>
                        <select wire:model.live="trendYear" class="rounded-lg border border-line-300 bg-white px-3 py-2 text-sm text-ink-700 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">
                            @foreach ($trend['years'] as $year)
                                <option value="{{ $year }}">{{ $year }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-ink-500">
                    <span class="inline-flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-full bg-penro-800"></span>Received by PENRO</span>
                    <span class="inline-flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-full bg-gold-500"></span>Approved appraisal</span>
                    @if ($trend['currentMonth'] !== null)
                        <span class="inline-flex items-center gap-2"><span class="h-0 w-4 border-t border-dashed border-gold-500"></span>Current month</span>
                    @endif
                </div>

                <div class="mt-5">
                    <x-dashboard.trend-chart :months="$trend['months']" :max="$trend['max']" :current-month="$trend['currentMonth']" />
                </div>
            </section>

            <section class="min-w-0 rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6" aria-label="Application status distribution">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold text-penro-900">Application status distribution</h2>
                        <p class="mt-1 text-sm text-ink-500">All active applications by current status.</p>
                    </div>

                    <span class="shrink-0 self-start whitespace-nowrap rounded-full bg-parchment-100 px-2.5 py-1 text-[0.68rem] font-semibold text-ink-600 ring-1 ring-inset ring-line-200">n = {{ number_format($applicationCount) }}</span>
                </div>

                <div class="mt-5">
                    <x-dashboard.donut-chart :items="$statusBreakdown" :total="$applicationCount" />
                </div>

                <ul class="mt-5 space-y-1">
                    @foreach ($statusBreakdown as $status)
                        <li>
                            <a
                                href="{{ $status['url'] }}"
                                wire:navigate
                                class="-mx-2 flex items-center justify-between gap-3 rounded-lg px-2 py-1.5 text-sm transition hover:bg-parchment-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-penro-800/20"
                                title="View {{ Str::lower($status['name']) }} applications"
                            >
                                <span class="flex min-w-0 items-center gap-2 text-ink-600">
                                    <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $status['color'] }}"></span>
                                    <span class="truncate">{{ $status['name'] }}</span>
                                </span>
                                <span class="shrink-0 font-semibold tabular-nums text-penro-900">{{ number_format($status['count']) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
        <div class="grid gap-6 xl:grid-cols-3">
            <section class="min-w-0 rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6 xl:col-span-2" aria-label="Recent application activity">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Recent application activity</h2>
                        <p class="mt-1 text-sm text-ink-500">Latest applications updated in the register.</p>
                    </div>

                    <a href="{{ route('applications.index') }}" wire:navigate class="inline-flex items-center gap-1.5 text-sm font-medium text-penro-800 transition hover:text-penro-900">
                        View all records
                        <x-icon name="arrow-right" :size="14" />
                    </a>
                </div>

                <div class="mt-5 hidden md:block">
                    <div class="relative overflow-x-auto">
                        <table class="w-full min-w-[640px] text-left text-sm">
                            <thead class="text-[0.66rem] font-semibold uppercase tracking-[0.12em] text-ink-500">
                                <tr class="border-b border-line-200">
                                    <th scope="col" class="pb-3 pr-3">Application No.</th>
                                    <th scope="col" class="pb-3 pr-3">Applicant / Lessee</th>
                                    <th scope="col" class="hidden pb-3 pr-3 md:table-cell">Municipality</th>
                                    <th scope="col" class="pb-3 pr-3">Current Status</th>
                                    <th scope="col" class="hidden pb-3 sm:table-cell">Last Updated</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line-200">
                                @forelse ($recentApplications as $application)
                                    <tr wire:key="recent-application-{{ $application->id }}" class="align-top">
                                        <td class="py-3 pr-3">
                                            <a href="{{ route('applications.show', $application) }}" wire:navigate class="font-medium text-penro-900 underline decoration-line-300 underline-offset-3 transition hover:decoration-penro-800">
                                                {{ $application->application_number ?: 'No number recorded' }}
                                            </a>
                                        </td>
                                        <td class="py-3 pr-3 text-ink-700">
                                            <span class="block max-w-[16rem] truncate" title="{{ $application->actual_occupant ?: '-' }}">{{ $application->actual_occupant ?: '-' }}</span>
                                        </td>
                                        <td class="hidden py-3 pr-3 text-ink-600 md:table-cell">{{ $application->municipality?->name ?? '-' }}</td>
                                        <td class="py-3 pr-3">
                                            @if ($application->applicationStatus)
                                                <x-status-badge :status="$application->applicationStatus" size="sm" />
                                            @else
                                                <span class="text-ink-500">-</span>
                                            @endif
                                        </td>
                                        <td class="hidden whitespace-nowrap py-3 text-ink-500 sm:table-cell">{{ $application->updated_at?->translatedFormat('M j, Y') ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-8 text-center text-sm text-ink-500">No application activity yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mt-4 space-y-3 md:hidden">
                    @forelse ($recentApplications as $application)
                        <article wire:key="recent-application-card-{{ $application->id }}" class="rounded-xl border border-line-200 bg-parchment-50/60 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('applications.show', $application) }}" wire:navigate class="block break-words font-semibold leading-tight text-penro-900 underline-offset-2 hover:underline">
                                        {{ $application->application_number ?: 'No number recorded' }}
                                    </a>
                                    <p class="mt-0.5 break-words text-xs leading-snug text-ink-500">{{ $application->actual_occupant ?: 'No occupant recorded' }}</p>
                                </div>

                                @if ($application->applicationStatus)
                                    <x-status-badge :status="$application->applicationStatus" size="sm" class="shrink-0" />
                                @endif
                            </div>

                            <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-xs">
                                <div>
                                    <dt class="text-ink-500">Municipality</dt>
                                    <dd class="mt-0.5 font-medium text-ink-700">{{ $application->municipality?->name ?? '-' }}</dd>
                                </div>

                                <div>
                                    <dt class="text-ink-500">Last updated</dt>
                                    <dd class="mt-0.5 font-medium text-ink-700">{{ $application->updated_at?->translatedFormat('M j, Y') ?? '-' }}</dd>
                                </div>
                            </dl>
                        </article>
                    @empty
                        <p class="rounded-xl border border-dashed border-line-300 bg-parchment-50 px-4 py-6 text-center text-sm text-ink-500">No application activity yet.</p>
                    @endforelse
                </div>
            </section>

            <section class="min-w-0 rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6" aria-label="Records needing attention">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Records needing attention</h2>
                        <p class="mt-1 text-sm text-ink-500">Workflow and data issues that need follow-up.</p>
                    </div>

                    <span class="inline-flex h-7 min-w-7 items-center justify-center rounded-full px-2 text-xs font-semibold {{ $attentionCount > 0 ? 'bg-danger-50 text-danger-600 ring-1 ring-inset ring-danger-600/20' : 'bg-success-50 text-success-600 ring-1 ring-inset ring-success-600/20' }}">
                        {{ $attentionCount }}
                    </span>
                </div>

                @if ($attentionCount === 0)
                    <div class="mt-5 flex items-start gap-3 rounded-xl border border-success-600/20 bg-success-50 px-4 py-3.5">
                        <x-icon name="check-circle" :size="18" class="text-success-600" />
                        <p class="text-xs leading-relaxed text-ink-600">
                            No records currently need attention.
                        </p>
                    </div>
                @else
                    <ul class="mt-5 space-y-4">
                        @foreach (array_slice($attention, 0, 5) as $item)
                            <li wire:key="attention-{{ $item['id'] }}-{{ Str::slug($item['title']) }}" class="flex items-start gap-3">
                                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $item['tone'] === 'danger' ? 'bg-danger-600' : 'bg-warning-600' }}"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-medium text-ink-900">{{ $item['title'] }}</p>
                                    <p class="mt-0.5 text-xs leading-relaxed text-ink-500">{{ $item['detail'] }}</p>
                                    <a href="{{ $item['url'] }}" wire:navigate class="mt-1 flex w-full min-w-0 items-center gap-1 text-xs font-medium text-penro-800 hover:text-penro-900">
                                        <span class="truncate">{{ $item['application_number'] ?: 'View record' }}</span>
                                        <span class="shrink-0 text-ink-400">·</span>
                                        <span class="truncate text-ink-500">{{ $item['occupant'] ?: 'No occupant recorded' }}</span>
                                    </a>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <p class="mt-5 rounded-lg bg-warning-50 px-3 py-2 text-xs font-medium text-warning-600">
                        {{ number_format($attentionCount).' '.Str::plural('record', $attentionCount).' '.($attentionCount === 1 ? 'needs' : 'need').' attention.' }}
                    </p>
                @endif
            </section>
        </div>

        <div class="grid gap-6 xl:grid-cols-3">
            <section class="min-w-0 rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6" aria-label="Applications by municipality">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Applications by municipality</h2>
                        <p class="mt-1 text-sm text-ink-500">Top 8 municipalities by active application count.</p>
                    </div>
                </div>

                @if ($municipalityBreakdown['rows'] === [])
                    <p class="mt-5 rounded-xl border border-dashed border-line-300 bg-parchment-50 px-4 py-6 text-center text-sm text-ink-500">No municipality data recorded.</p>
                @else
                    <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 text-[0.68rem] text-ink-500">
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-penro-800"></span>CENRO Maasin</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-gold-500"></span>CENRO San Juan</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-line-300"></span>Unassigned</span>
                    </div>

                    <ul class="mt-5 space-y-3">
                        @foreach ($municipalityBreakdown['rows'] as $row)
                            @php
                                $cmPct = ($row['cm'] / $municipalityBreakdown['max']) * 100;
                                $csjPct = ($row['csj'] / $municipalityBreakdown['max']) * 100;
                                $unassignedPct = ($row['unassigned'] / $municipalityBreakdown['max']) * 100;
                            @endphp
                            <li wire:key="municipality-breakdown-{{ $row['id'] ?? 'none' }}">
                                <a href="{{ $row['url'] }}" wire:navigate class="group block rounded-lg px-1 py-1 transition hover:bg-parchment-50">
                                    <div class="flex items-center justify-between gap-3 text-sm">
                                        <span class="truncate text-ink-700 group-hover:text-penro-900">{{ $row['name'] }}</span>
                                        <span class="shrink-0 font-semibold tabular-nums text-penro-900">{{ $row['total'] }}</span>
                                    </div>
                                    <div class="mt-1.5 flex h-2 overflow-hidden rounded-full bg-parchment-200/90 ring-1 ring-inset ring-line-200/70" aria-hidden="true">
                                        @if ($row['cm'] > 0)
                                            <div class="h-full bg-penro-800 transition-[width] duration-300 ease-out" style="width: {{ $cmPct }}%"></div>
                                        @endif
                                        @if ($row['csj'] > 0)
                                            <div class="h-full bg-gold-500 transition-[width] duration-300 ease-out" style="width: {{ $csjPct }}%"></div>
                                        @endif
                                        @if ($row['unassigned'] > 0)
                                            <div class="h-full bg-line-300 transition-[width] duration-300 ease-out" style="width: {{ $unassignedPct }}%"></div>
                                        @endif
                                    </div>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="min-w-0 rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6 xl:col-span-2" aria-label="Annual rental overview">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Annual rental overview</h2>
                        <p class="mt-1 text-sm text-ink-500">Recorded annual rental by source year.</p>
                    </div>
                </div>

                @if ($rentalOverview['years'] === [])
                    <p class="mt-5 rounded-xl border border-dashed border-line-300 bg-parchment-50 px-4 py-6 text-center text-sm text-ink-500">No source years recorded yet.</p>
                @else
                    <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_16rem]">
                        <div>
                            <div class="rounded-xl border border-line-200 bg-parchment-50/50 px-3 py-4 sm:px-5">
                                <div class="flex h-52 items-end gap-2 border-b border-line-200 pb-3 sm:h-56 sm:gap-5">
                                    @foreach ($rentalOverview['years'] as $yearRow)
                                        @php
                                            $isLatest = $rentalOverview['latest'] && $yearRow['year'] === $rentalOverview['latest']['year'];
                                            $hasValue = $yearRow['rental_total'] !== null;
                                            $height = $hasValue ? max(8, ($yearRow['rental_total'] / $rentalOverview['max']) * 100) : 0;
                                        @endphp
                                        <div class="flex min-w-0 flex-1 flex-col items-center gap-2">
                                            <span class="max-w-full truncate text-[0.62rem] font-medium tabular-nums text-ink-500 sm:text-[0.68rem]" title="{{ $pesoFull($yearRow['rental_total']) }}">
                                                {{ $pesoCompact($yearRow['rental_total']) }}
                                            </span>
                                            <div class="flex h-40 w-full max-w-[4.5rem] items-end justify-center sm:h-44 sm:max-w-20">
                                                @if ($hasValue)
                                                    <div
                                                        class="w-full rounded-t-md {{ $isLatest ? 'bg-gold-500 shadow-[0_8px_20px_-12px_rgba(197,166,106,0.9)]' : 'bg-penro-800/75' }}"
                                                        style="height: {{ $height }}%"
                                                        title="{{ $yearRow['year'] }}: {{ $pesoFull($yearRow['rental_total']) }}">
                                                    </div>
                                                @else
                                                    <div class="w-full rounded-t-md bg-line-200/80" style="height: 6%" title="{{ $yearRow['year'] }}: No rental recorded"></div>
                                                @endif
                                            </div>
                                            <span class="text-[0.68rem] font-semibold {{ $isLatest ? 'text-penro-900' : 'text-ink-500' }} sm:text-xs">{{ $yearRow['year'] }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            @if ($rentalOverview['no_source_year_count'] > 0)
                                <p class="mt-3 text-xs text-ink-500">{{ number_format($rentalOverview['no_source_year_count']) }} active {{ Str::plural('record', $rentalOverview['no_source_year_count']) }} have no source year and are not shown in this chart.</p>
                            @endif
                        </div>

                        <dl class="space-y-4 border-line-200 lg:border-l lg:pl-6">
                            <div>
                                <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.12em] text-ink-500">Recorded annual rental</dt>
                                <dd class="mt-1 text-xl font-semibold tabular-nums text-penro-900">{{ $pesoFull($rentalOverview['latest']['rental_total'] ?? null) }}</dd>
                                <dd class="mt-0.5 text-xs text-ink-500">{{ $rentalOverview['latest'] ? 'Source year '.$rentalOverview['latest']['year'] : '—' }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-600">Foreshore lease (FLA)</dt>
                                <dd class="text-sm font-semibold tabular-nums text-penro-900">{{ number_format($rentalOverview['latest']['fla_count'] ?? 0) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-600">Miscellaneous lease (MLA)</dt>
                                <dd class="text-sm font-semibold tabular-nums text-penro-900">{{ number_format($rentalOverview['latest']['mla_count'] ?? 0) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-600">Approved w/o rental</dt>
                                <dd class="text-sm font-semibold tabular-nums text-penro-900">{{ number_format($rentalOverview['approved_without_rental']) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-600">Change vs. previous year</dt>
                                <dd class="text-sm font-semibold tabular-nums {{ $rentalOverview['change_percent'] !== null && $rentalOverview['change_percent'] < 0 ? 'text-danger-600' : 'text-success-600' }}">
                                    @if ($rentalOverview['change_percent'] === null)
                                        —
                                    @else
                                        {{ $rentalOverview['change_percent'] > 0 ? '+' : '' }}{{ number_format($rentalOverview['change_percent'], 1) }}%
                                    @endif
                                </dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-600">Last appraisal recorded</dt>
                                <dd class="text-sm font-semibold text-penro-900">{{ $rentalOverview['last_appraisal'] ?? '—' }}</dd>
                            </div>
                        </dl>
                    </div>
                @endif
            </section>
        </div>
    @endif
</div>
