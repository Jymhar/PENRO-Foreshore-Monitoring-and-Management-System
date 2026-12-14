<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\Municipality;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts::app')]
#[Title('Dashboard')]
class extends Component
{
    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $hour = (int) now()->format('G');
        $name = trim((string) auth()->user()->name);

        $applicationCount = Application::query()->count();
        $municipalityCount = Municipality::query()->count();

        $statuses = ApplicationStatus::query()
            ->orderBy('sort_order')
            ->withCount('applications')
            ->get();

        $statusBreakdown = $statuses
            ->map(function (ApplicationStatus $status) use ($applicationCount): array {
                $count = (int) $status->applications_count;
                $percent = $applicationCount > 0 && $count > 0
                    ? max(1, (int) round($count / $applicationCount * 100))
                    : 0;

                return [
                    'name' => $status->name,
                    'count' => $count,
                    'percent' => $percent,
                    'tone' => match ($status->name) {
                        'Completed' => 'bg-success-600',
                        'On Hold' => 'bg-warning-600',
                        'Returned / For Compliance' => 'bg-danger-600',
                        'Pending' => 'bg-gold-500',
                        default => 'bg-penro-800',
                    },
                ];
            })
            ->all();

        $attentionNames = ['Pending', 'On Hold', 'Returned / For Compliance'];

        $attention = array_values(array_filter(
            $statusBreakdown,
            fn (array $status): bool => in_array($status['name'], $attentionNames, true),
        ));

        $attentionCount = (int) array_sum(array_column($attention, 'count'));

        $areaTotal = (float) Application::query()->sum('total_land_area');
        $rentalTotal = (float) Application::query()->sum('annual_rental');

        $areaRecords = Application::query()->whereNotNull('total_land_area')->count();
        $rentalRecords = Application::query()->whereNotNull('annual_rental')->count();

        $missingArea = $applicationCount - $areaRecords;
        $missingRental = $applicationCount - $rentalRecords;
        $missingMunicipality = Application::query()->whereNull('municipality_id')->count();
        $missingApplicationDate = Application::query()->whereNull('date_of_application')->count();

        $incompleteCount = Application::query()
            ->where(function ($query): void {
                $query->whereNull('total_land_area')
                    ->orWhereNull('annual_rental')
                    ->orWhereNull('municipality_id')
                    ->orWhereNull('date_of_application');
            })
            ->count();

        $recentChanges = ApplicationStatusLog::query()
            ->with([
                'application' => fn ($query) => $query->select('id', 'application_number'),
                'fromStatus:id,name',
                'toStatus:id,name',
                'changedBy:id,name',
            ])
            ->latest('changed_at')
            ->limit(6)
            ->get();

        return [
            'applicationCount' => $applicationCount,
            'municipalityCount' => $municipalityCount,
            'statusCount' => $statuses->count(),
            'statusBreakdown' => $statusBreakdown,
            'attention' => $attention,
            'attentionCount' => $attentionCount,
            'areaTotal' => $areaTotal,
            'rentalTotal' => $rentalTotal,
            'areaRecords' => $areaRecords,
            'rentalRecords' => $rentalRecords,
            'missingArea' => $missingArea,
            'missingRental' => $missingRental,
            'missingMunicipality' => $missingMunicipality,
            'missingApplicationDate' => $missingApplicationDate,
            'incompleteCount' => $incompleteCount,
            'recentChanges' => $recentChanges,
            'greeting' => match (true) {
                $hour < 12 => 'Good morning',
                $hour < 18 => 'Good afternoon',
                default => 'Good evening',
            },
            'firstName' => Str::of($name)->explode(' ')->first() ?: 'Administrator',
            'today' => now()->translatedFormat('l, F j, Y'),
            'readiness' => [
                [
                    'label' => 'Administrator account',
                    'description' => 'A single administrator account is configured.',
                    'complete' => true,
                ],
                [
                    'label' => 'Workflow statuses',
                    'description' => $statuses->count().' reference statuses available.',
                    'complete' => $statuses->count() >= 8,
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
                    'description' => $applicationCount > 0
                        ? $applicationCount.' '.Str::plural('application', $applicationCount).' on record.'
                        : 'No foreshore applications have been recorded yet.',
                    'complete' => $applicationCount > 0,
                ],
            ],
        ];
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

    <section aria-label="Register totals" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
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

    @if ($applicationCount === 0)
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6 lg:col-span-2">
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
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6 lg:col-span-2">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Status distribution</h2>
                        <p class="mt-1 text-sm text-ink-500">Current status of every application on record.</p>
                    </div>

                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                        <x-icon name="chart-bar" :size="18" />
                    </span>
                </div>

                <div class="mt-5 space-y-3.5">
                    @foreach ($statusBreakdown as $status)
                        <div>
                            <div class="flex items-baseline justify-between gap-3">
                                <span class="text-sm text-ink-600">{{ $status['name'] }}</span>
                                <span class="text-sm font-semibold tabular-nums text-penro-900">{{ number_format($status['count']) }}</span>
                            </div>

                            <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-parchment-200" aria-hidden="true">
                                <div class="h-full rounded-full {{ $status['tone'] }}" style="width: {{ $status['percent'] }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <p class="mt-4 text-xs text-ink-500">
                    Relative to {{ number_format($applicationCount) }} {{ Str::plural('record', $applicationCount) }}.
                    Statuses are changed manually; no date moves a record automatically.
                </p>
            </section>

            <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Needs attention</h2>
                        <p class="mt-1 text-sm text-ink-500">Records awaiting action or held in review.</p>
                    </div>

                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-warning-50 text-warning-600 ring-1 ring-inset ring-warning-600/20">
                        <x-icon name="alert-circle" :size="18" />
                    </span>
                </div>

                @if ($attentionCount === 0)
                    <div class="mt-5 flex items-start gap-3 rounded-xl border border-success-600/20 bg-success-50 px-4 py-3.5">
                        <x-icon name="check-circle" :size="18" class="text-success-600" />
                        <p class="text-xs leading-relaxed text-ink-600">
                            No records are pending, on hold, or returned for compliance.
                        </p>
                    </div>
                @else
                    <ul class="mt-5 space-y-3">
                        @foreach ($attention as $status)
                            <li class="flex items-center justify-between gap-3">
                                <span class="flex items-center gap-2 text-sm text-ink-600">
                                    <span class="h-2 w-2 shrink-0 rounded-full {{ $status['tone'] }}"></span>
                                    {{ $status['name'] }}
                                </span>

                                <span class="text-sm font-semibold tabular-nums text-penro-900">{{ number_format($status['count']) }}</span>
                            </li>
                        @endforeach
                    </ul>

                    <p class="mt-4 rounded-lg bg-warning-50 px-3 py-2 text-xs font-medium text-warning-600">
                        {{ number_format($attentionCount).' '.Str::plural('record', $attentionCount).' '.($attentionCount === 1 ? 'needs' : 'need').' attention.' }}
                    </p>
                @endif
            </section>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6 lg:col-span-2">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Recent status changes</h2>
                        <p class="mt-1 text-sm text-ink-500">The latest entries in the append-only status history.</p>
                    </div>

                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                        <x-icon name="clock" :size="18" />
                    </span>
                </div>

                @if ($recentChanges->isEmpty())
                    <p class="mt-5 rounded-xl border border-dashed border-line-300 bg-parchment-50 px-4 py-6 text-center text-sm text-ink-500">
                        No status changes have been recorded yet.
                    </p>
                @else
                    <ul class="mt-5 space-y-4">
                        @foreach ($recentChanges as $change)
                            <li class="flex items-start gap-3">
                                <span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                                    <x-icon name="clock" :size="15" />
                                </span>

                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-ink-900">
                                        {{ $change->application?->application_number ?? 'Application removed' }}
                                    </p>

                                    <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-ink-500">
                                        <span>{{ $change->fromStatus?->name ?? 'Initial status' }}</span>
                                        <x-icon name="arrow-right" :size="12" />
                                        <span class="font-medium text-penro-800">{{ $change->toStatus?->name ?? 'Unknown status' }}</span>
                                    </p>

                                    <p class="mt-1 text-[0.68rem] text-ink-500">
                                        {{ $change->changed_at->translatedFormat('M j, Y · g:i A') }}
                                        @if ($change->changedBy)
                                            &middot; {{ $change->changedBy->name }}
                                        @endif
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-penro-900">Data completeness</h2>
                        <p class="mt-1 text-sm text-ink-500">Missing values stay blank rather than being guessed.</p>
                    </div>

                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                        <x-icon name="shield-check" :size="18" />
                    </span>
                </div>

                <dl class="mt-5 space-y-3">
                    @foreach ([
                        ['label' => 'Land area', 'missing' => $missingArea],
                        ['label' => 'Annual rental', 'missing' => $missingRental],
                        ['label' => 'Municipality', 'missing' => $missingMunicipality],
                        ['label' => 'Date of application', 'missing' => $missingApplicationDate],
                    ] as $row)
                        <div class="flex items-center justify-between gap-3 rounded-lg border border-line-200 bg-parchment-50 px-3 py-2.5">
                            <dt class="text-sm text-ink-600">{{ $row['label'] }}</dt>

                            <dd>
                                @if ($row['missing'] === 0)
                                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-success-600">
                                        <x-icon name="check" :size="13" />
                                        Complete
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-warning-50 px-2 py-0.5 text-xs font-semibold tabular-nums text-warning-600">
                                        {{ number_format($row['missing']) }} missing
                                    </span>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        </div>
    @endif
</div>
