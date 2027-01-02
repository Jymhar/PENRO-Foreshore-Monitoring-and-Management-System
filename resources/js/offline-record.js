/**
 * Offline record detail (show) and create/edit form views, including the
 * online-mirrored data-quality review and status_change workflow.
 */
import { rentalBreakdown } from './offline-rental.js';
import {
    APPLICATION_FIELDS,
    esc,
    fieldWrap,
    fmtArea,
    fmtDate,
    fmtDateTime,
    fmtMoney,
    fmtNumber,
    icon,
    isBlank,
    inputClasses,
    selectClasses,
    statCard,
    statusBadge,
    formatFieldValue,
} from './offline-ui.js';
import { renderApplicationFormFields } from './offline-forms.js';
import { openConflictForRecord, recordSyncBadges } from './offline-index.js';

const DATE_STAGE_FIELDS = [
    ['date_of_application', 'Application'],
    ['date_received_by_penro', 'Received by PENRO'],
    ['date_released_by_penro', 'Released from PENRO'],
    ['date_received_by_ro', 'Received by RO'],
    ['date_approved_appraisal', 'Approved appraisal'],
];

export function chronologyIssues(record) {
    const issues = [];
    let previousLabel = null;
    let previousDate = null;

    for (const [key, label] of DATE_STAGE_FIELDS) {
        const raw = record?.[key];
        if (isBlank(raw)) continue;
        const day = String(raw).slice(0, 10);
        if (previousDate !== null && day < previousDate) {
            issues.push(`${label} (${fmtDate(day)}) is earlier than ${previousLabel} (${fmtDate(previousDate)}).`);
        }
        previousLabel = label;
        previousDate = day;
    }

    return issues;
}

export function returnFlags(record) {
    const flags = [];
    if (!isBlank(record?.remarks) && /\breturn(ed|s)?\b/i.test(String(record.remarks))) {
        flags.push({ source: 'Remarks on record', body: String(record.remarks) });
    }
    return flags;
}

export function missingFields(record) {
    const checks = [
        ['Land area', record?.total_land_area === null || record?.total_land_area === undefined],
        ['Annual rental', record?.annual_rental === null || record?.annual_rental === undefined],
        ['Municipality', record?.municipality_id === null || record?.municipality_id === undefined],
        ['Barangay', record?.barangay_id === null || record?.barangay_id === undefined],
        ['CENRO', record?.cenro_id === null || record?.cenro_id === undefined],
        ['Date of application', isBlank(record?.date_of_application)],
    ];
    return checks.filter(([, missing]) => missing).map(([label]) => label);
}

export function noticeBanner(message, tone = 'success') {
    if (!message) return '';
    const tones = {
        success: 'border-success-600/20 bg-success-50 text-ink-700',
        info: 'border-penro-800/20 bg-parchment-50 text-ink-700',
        warning: 'border-warning-600/25 bg-warning-50 text-ink-700',
        danger: 'border-danger-600/25 bg-danger-50 text-ink-700',
    };
    const iconName = tone === 'danger' || tone === 'warning' ? 'alert-circle' : 'check-circle';
    return `<div class="flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm ${tones[tone] ?? tones.info}" role="status">
        ${icon(iconName, 17, 'mt-0.5')}
        <p class="min-w-0 flex-1">${esc(message)}</p>
    </div>`;
}

function sectionCard(title, subtitle, iconName, bodyHtml, extraClass = '') {
    return `<section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6 ${extraClass}">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 class="text-base font-semibold text-penro-900">${esc(title)}</h2>
                ${subtitle ? `<p class="mt-1 text-sm text-ink-500">${esc(subtitle)}</p>` : ''}
            </div>
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">${icon(iconName, 18)}</span>
        </div>
        ${bodyHtml}
    </section>`;
}

function conflictBannerHtml(record, conflicts) {
    const conflict = openConflictForRecord(record, conflicts);
    if (!conflict && !record.has_conflict) return '';

    const reviewButton = conflict?.public_id
        ? `<button type="button" data-review-conflict="${esc(conflict.public_id)}" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-penro-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-penro-800">Review side by side</button>`
        : `<button type="button" data-open-sync class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-penro-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-penro-800">Open sync dialog</button>`;

    return `<div class="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-warning-600/30 bg-warning-50 px-4 py-3" role="alert">
        <div class="flex min-w-0 items-start gap-2.5 text-sm text-ink-800">
            <span class="mt-0.5 text-warning-600">${icon('alert-circle', 18)}</span>
            <div class="min-w-0">
                <p class="font-semibold text-penro-900">Open sync conflict on this record</p>
                <p class="mt-0.5 text-xs leading-relaxed text-ink-600">The server has a different version from the base this device edited. Further pushes for this record are paused and nothing was overwritten. Compare both versions and choose server, local, or merged values explicitly.</p>
            </div>
        </div>
        ${reviewButton}
    </div>`;
}

export function renderNotFoundView({ publicId, heading = 'Record not available offline', message = null } = {}) {
    return `<div class="mx-auto max-w-3xl space-y-5">
        <a href="/applications" class="inline-flex items-center gap-1 text-xs font-semibold text-ink-500 transition hover:text-penro-900">${icon('chevron-left', 14)}Back to register</a>
        <div class="rounded-2xl border border-line-200 bg-white px-6 py-12 text-center shadow-sm">
            <span class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">${icon('search', 22)}</span>
            <h1 class="mt-4 text-lg font-semibold text-penro-900">${esc(heading)}</h1>
            <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-ink-500">${esc(message ?? 'This record is not in this device\'s offline cache yet. It may not have been downloaded, or it was removed on the server.')}</p>
            ${publicId ? `<p class="mt-2 break-all font-mono text-[0.68rem] text-ink-400">${esc(publicId)}</p>` : ''}
            <div class="mt-6 flex flex-wrap items-center justify-center gap-2">
                <a href="/applications" class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-penro-800">Open offline register</a>
                <button type="button" data-open-sync class="inline-flex items-center gap-2 rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-penro-900 transition hover:border-penro-800/30">${icon('refresh-cw', 14)}Sync settings</button>
            </div>
        </div>
    </div>`;
}

function needsReviewHtml(record) {
    const chronology = chronologyIssues(record);
    const returns = returnFlags(record);
    const missing = missingFields(record);

    if (chronology.length === 0 && returns.length === 0 && missing.length === 0) {
        return '';
    }

    return `<section class="rounded-2xl border border-warning-600/25 bg-warning-50/60 p-5 sm:p-6" aria-label="Data quality review">
        <div class="flex items-start gap-3">
            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-white text-warning-600 ring-1 ring-inset ring-warning-600/20">${icon('alert-circle', 17)}</span>
            <div class="min-w-0 flex-1">
                <h2 class="text-sm font-semibold text-penro-900">Needs review</h2>
                <p class="mt-0.5 text-xs text-ink-600">These findings come from the stored values. They are preserved, not corrected automatically.</p>
                ${chronology.length > 0 ? `<div class="mt-3">
                    <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-warning-600">Date order</p>
                    <ul class="mt-1.5 list-disc space-y-1 pl-5 text-xs text-ink-700">${chronology.map((issue) => `<li>${esc(issue)}</li>`).join('')}</ul>
                </div>` : ''}
                ${returns.length > 0 ? `<div class="mt-3">
                    <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-warning-600">Mentions a return</p>
                    <ul class="mt-1.5 space-y-1.5">${returns.map((flag) => `<li class="rounded-lg bg-white/80 px-3 py-2 text-xs text-ink-700 ring-1 ring-inset ring-warning-600/15"><span class="font-semibold">${esc(flag.source)}:</span> ${esc(flag.body)}</li>`).join('')}</ul>
                </div>` : ''}
                ${missing.length > 0 ? `<p class="mt-3 text-xs text-ink-600"><span class="font-semibold text-ink-700">Missing values:</span> ${esc(missing.join(', '))}.</p>` : ''}
            </div>
        </div>
    </section>`;
}

function rentalComputationHtml(record) {
    const breakdown = rentalBreakdown(record.total_land_area, record.market_zonal_value, record.improvement_value);
    if (!breakdown) return '';
    const peso = (v) => `₱${Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

    return `<div class="mt-5 rounded-xl border border-line-200 bg-parchment-50 px-4 py-3">
        <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-ink-500">Rental computation</p>
        <dl class="mt-2 grid gap-x-6 gap-y-2 text-xs sm:grid-cols-3">
            <div>
                <dt class="text-ink-500">Land appraisal (area &times; market/zonal &times; 3%)</dt>
                <dd class="mt-0.5 font-semibold tabular-nums text-ink-700">${esc(peso(breakdown.land_appraisal))}</dd>
            </div>
            <div>
                <dt class="text-ink-500">Improvement appraisal (improvement &times; 1%)</dt>
                <dd class="mt-0.5 font-semibold tabular-nums text-ink-700">${esc(peso(breakdown.improvement_appraisal))}</dd>
            </div>
            <div>
                <dt class="text-ink-500">Computed annual rental</dt>
                <dd class="mt-0.5 font-semibold tabular-nums text-penro-900">${esc(peso(breakdown.annual_rental))}</dd>
            </div>
        </dl>
    </div>`;
}

function localStatusQueueHtml(publicId, outbox, maps) {
    const entries = (outbox ?? []).filter((entry) => entry.public_id === publicId && entry.operation === 'status_change');
    const pending = entries.filter((entry) => entry.status !== 'rejected');
    const rejected = entries.filter((entry) => entry.status === 'rejected');

    return `<div class="mt-5 space-y-2.5">
        ${pending.length === 0 && rejected.length === 0
            ? `<p class="rounded-xl border border-dashed border-line-300 bg-parchment-50 px-4 py-4 text-xs leading-relaxed text-ink-500">Full status history is stored on the server and is available online. Local status changes made on this device appear below until synced.</p>`
            : ''}
        ${pending.map((entry) => `<div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-parchment-50 px-3.5 py-2.5 text-xs ring-1 ring-inset ring-line-200">
            <div class="min-w-0">
                <p class="font-semibold text-penro-900">Queued status change &rarr; ${esc(maps.statusName(entry.payload?.application_status_id) ?? 'Unknown status')}</p>
                ${entry.payload?.remarks ? `<p class="mt-0.5 text-ink-500">${esc(entry.payload.remarks)}</p>` : ''}
            </div>
            <span class="inline-flex items-center rounded-full bg-gold-500/15 px-2 py-0.5 text-[0.65rem] font-semibold text-gold-600 ring-1 ring-inset ring-gold-600/25">Pending sync</span>
        </div>`).join('')}
        ${rejected.map((entry) => `<div class="rounded-xl border border-danger-600/20 bg-danger-50 px-3.5 py-2.5 text-xs text-ink-700">
            <p class="font-semibold text-danger-600">Rejected status change &rarr; ${esc(maps.statusName(entry.payload?.application_status_id) ?? 'Unknown status')}</p>
            <p class="mt-0.5">${esc(entry.last_error ?? 'The server rejected this change. Open sync settings to retry or discard.')}</p>
            <button type="button" data-open-sync class="mt-2 font-semibold text-penro-900 underline">Open sync settings</button>
        </div>`).join('')}
    </div>`;
}

export function renderShowView({ record, lookups, maps, conflicts = [], outbox = [], notice = null }) {
    const archived = Boolean(record.deleted_at);
    const statusName = maps.statusName(record.application_status_id);
    const muniName = maps.muniName(record.municipality_id);
    const brgyName = maps.brgyName(record.barangay_id);
    const missing = missingFields(record);
    const areaBlank = record.total_land_area === null || record.total_land_area === undefined;

    const statuses = [...(lookups?.statuses ?? [])]
        .filter((status) => Number(status.id) !== Number(record.application_status_id))
        .sort((a, b) => Number(a.sort_order) - Number(b.sort_order));

    const detailFields = APPLICATION_FIELDS.filter((field) =>
        !field.key.startsWith('date_') && field.key !== 'remarks' && field.key !== 'total_land_area',
    );

    const detailDl = detailFields.map((field) => `<div class="min-w-0">
        <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">${esc(field.label)}</dt>
        <dd class="mt-1 break-words text-ink-900">${formatFieldValue(field, record[field.key], maps)}</dd>
    </div>`).join('');

    const datesDl = DATE_STAGE_FIELDS.map(([key, label]) => `<div>
        <dt class="text-xs text-ink-500">${esc(label)}</dt>
        <dd class="mt-0.5 font-medium text-ink-900">${esc(fmtDate(record[key]))}</dd>
    </div>`).join('');

    const actionsHtml = archived
        ? `<div class="flex flex-wrap items-center gap-2">
            <button type="button" data-offline-action="restore" data-public-id="${esc(record.public_id)}" class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800">${icon('rotate-ccw', 15)}Restore record</button>
            <button type="button" disabled title="Permanent delete is available online only" class="inline-flex cursor-not-allowed items-center gap-2 rounded-xl border border-line-200 bg-parchment-50 px-3.5 py-2 text-sm font-semibold text-ink-400">${icon('trash', 15)}Delete permanently</button>
        </div>
        <p class="mt-2 text-right text-[0.68rem] text-ink-500">Restore this record to edit or change its status. Permanent delete is available online only.</p>`
        : `<div class="flex flex-wrap items-center gap-2">
            <a href="/applications/${esc(record.public_id)}/edit" class="inline-flex items-center gap-2 rounded-xl border border-line-300 bg-white px-3.5 py-2 text-sm font-semibold text-penro-900 shadow-sm transition hover:border-penro-800/30 hover:bg-parchment-50">${icon('pencil', 15)}Edit</a>
            <button type="button" data-offline-action="archive" data-public-id="${esc(record.public_id)}" class="inline-flex items-center gap-2 rounded-xl border border-danger-600/25 bg-white px-3.5 py-2 text-sm font-semibold text-danger-600 shadow-sm transition hover:bg-danger-50">${icon('archive', 15)}Archive</button>
        </div>`;

    const statusFormHtml = archived
        ? `<div class="mt-4 rounded-xl bg-parchment-50 px-4 py-3 text-xs leading-relaxed text-ink-600 ring-1 ring-inset ring-line-200">This record is archived. Restore it to change its status.</div>`
        : `<div class="mt-4 rounded-xl bg-parchment-50 px-3.5 py-3 ring-1 ring-inset ring-line-200">
                <p class="text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Current status</p>
                <div class="mt-1.5">${statusBadge(statusName)}</div>
            </div>
            <form data-status-form data-public-id="${esc(record.public_id)}" novalidate class="mt-4 space-y-3">
                <div data-form-error-summary hidden class="rounded-xl border border-danger-600/25 bg-danger-50 px-3 py-2.5" role="alert"></div>
                ${fieldWrap({
                    id: 'status-new_status_id',
                    label: 'New status',
                    required: true,
                    controlHtml: `<select id="status-new_status_id" name="new_status_id" data-field-key="new_status_id" class="${selectClasses} bg-white">
                        <option value="">Select a status</option>
                        ${statuses.map((status) => `<option value="${esc(status.id)}">${esc(status.name)}</option>`).join('')}
                    </select>`,
                }).replace('<div data-field-wrap="status-new_status_id">', '<div data-field-wrap="status-new_status_id" data-field-wrap-key="application_status_id">')}
                ${fieldWrap({
                    id: 'status-status_remarks',
                    label: 'Status remarks',
                    hint: 'Optional. Stored with this change only.',
                    controlHtml: `<textarea id="status-status_remarks" name="status_remarks" data-field-key="status_remarks" rows="2" maxlength="2000" class="${inputClasses} bg-white" placeholder="Reason or reference for the change"></textarea>`,
                }).replace('<div data-field-wrap="status-status_remarks">', '<div data-field-wrap="status-status_remarks" data-field-wrap-key="status_remarks">')}
                <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-penro-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800 disabled:cursor-not-allowed disabled:opacity-70">${icon('check', 15)}Record status change</button>
                <p class="text-[0.68rem] leading-relaxed text-ink-500">Saved to this device's outbox immediately and recorded as an append-only status history entry on the server when synced.</p>
            </form>`;

    return `<div class="mx-auto max-w-7xl space-y-5" data-record-public-id="${esc(record.public_id)}">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <a href="/applications" class="inline-flex items-center gap-1 text-xs font-semibold text-ink-500 transition hover:text-penro-900">${icon('chevron-left', 14)}Back to register</a>
                <div class="mt-1 flex flex-wrap items-center gap-2">
                    <h1 class="break-words text-xl font-semibold tracking-tight text-penro-900 sm:text-2xl">${esc(record.application_number)}</h1>
                    ${!isBlank(record.application_type) ? `<span class="rounded-md bg-parchment-100 px-2 py-0.5 text-xs font-semibold text-ink-600 ring-1 ring-inset ring-line-200">${esc(record.application_type)}</span>` : ''}
                    ${statusBadge(statusName)}
                    ${archived ? `<span class="rounded-full bg-warning-50 px-2.5 py-1 text-[0.68rem] font-semibold text-warning-600 ring-1 ring-inset ring-warning-600/20">Archived</span>` : ''}
                </div>
                <p class="mt-1 text-sm text-ink-500">
                    ${esc(isBlank(record.actual_occupant) ? 'No occupant recorded' : record.actual_occupant)}
                    ${muniName ? ` &middot; ${esc(muniName)}` : ''}
                </p>
                ${recordSyncBadges(record, conflicts)}
            </div>
            <div class="max-w-full">
                ${actionsHtml}
            </div>
        </div>

        ${notice ? noticeBanner(notice, 'success') : ''}
        ${conflictBannerHtml(record, conflicts)}

        <section class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4" aria-label="Record summary">
            ${statCard({ label: 'Total land area', value: areaBlank ? '—' : fmtNumber(record.total_land_area), unit: areaBlank ? null : 'm²', iconName: 'ruler' })}
            ${statCard({ label: 'Annual rental', value: fmtMoney(record.annual_rental), iconName: 'banknote' })}
            ${statCard({ label: 'Location', value: muniName ?? '—', hint: brgyName ?? 'Barangay not recorded', iconName: 'map-pin' })}
            ${statCard({ label: 'Date of application', value: fmtDate(record.date_of_application), hint: record.source_year ? `CY ${record.source_year}` : 'Source year not recorded', iconName: 'calendar' })}
        </section>

        ${needsReviewHtml(record)}

        <div class="grid gap-5 lg:grid-cols-3">
            <div class="min-w-0 space-y-5 lg:col-span-2">
                ${sectionCard('Record details', 'Stored values for this application.', 'file-text', `
                    <dl class="mt-5 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-ink-500">Total land area</dt>
                            <dd class="mt-1 tabular-nums text-ink-900">${esc(fmtArea(record.total_land_area))}</dd>
                        </div>
                        ${detailDl}
                    </dl>
                    ${rentalComputationHtml(record)}
                    <div class="mt-6 border-t border-line-200 pt-5">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-500">Processing dates</h3>
                        <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">${datesDl}</dl>
                    </div>
                    ${!isBlank(record.remarks) ? `<div class="mt-6 border-t border-line-200 pt-5">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-500">Remarks on record</h3>
                        <p class="mt-2 whitespace-pre-line rounded-xl bg-parchment-50 px-4 py-3 text-sm leading-relaxed text-ink-700 ring-1 ring-inset ring-line-200">${esc(record.remarks)}</p>
                    </div>` : ''}
                    <div class="mt-6 rounded-xl border border-line-200 bg-parchment-50 px-4 py-3 text-xs text-ink-600">
                        <p class="font-semibold uppercase tracking-wide text-ink-500">Source trace</p>
                        <p class="mt-1.5">Source sheet: <span class="font-medium text-ink-800">${esc(record.source_sheet ?? '—')}</span> &middot; Row: <span class="font-medium text-ink-800">${record.source_row ?? '—'}</span> &middot; Source year: <span class="font-medium text-ink-800">${record.source_year ? `CY ${esc(record.source_year)}` : '—'}</span></p>
                        <p class="mt-1 text-[0.68rem] text-ink-500">Server version ${Number(record.version) || 1} &middot; ID <span class="font-mono">${esc(record.public_id)}</span>${record.local_updated_at ? ` &middot; Local edit ${esc(fmtDateTime(record.local_updated_at))}` : ''}</p>
                    </div>
                `)}

                ${sectionCard('Status history', 'Append-only record of every status change.', 'history', localStatusQueueHtml(record.public_id, outbox, maps))}
            </div>

            <div class="min-w-0 space-y-5">
                ${sectionCard('Update status', 'Status is changed manually and kept in history.', 'refresh-cw', statusFormHtml)}

                ${sectionCard('Data quality', 'What is recorded and what is missing.', 'shield-check', `
                    ${missing.length === 0
                        ? `<p class="mt-4 flex items-start gap-2 rounded-xl bg-success-50 px-3.5 py-3 text-xs leading-relaxed text-ink-600 ring-1 ring-inset ring-success-600/20">${icon('check-circle', 15, 'mt-px')}All key fields (land area, annual rental, municipality, barangay, CENRO, and application date) are recorded.</p>`
                        : `<ul class="mt-4 space-y-1.5">${missing.map((label) => `<li class="flex items-center gap-2 rounded-lg bg-parchment-50 px-3 py-2 text-xs font-medium text-ink-700 ring-1 ring-inset ring-line-200"><span class="h-1.5 w-1.5 rounded-full bg-warning-600"></span>${esc(label)} missing</li>`).join('')}</ul>`}
                `)}

                <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-semibold text-penro-900">Online-only tools</h2>
                    <p class="mt-1 text-xs leading-relaxed text-ink-500">Available when this page is loaded online with a reachable server:</p>
                    <ul class="mt-3 list-disc space-y-1 pl-4 text-xs leading-relaxed text-ink-600">
                        <li>Timestamped notes and full status change history</li>
                        <li>Adding a new barangay by name (offline uses cached barangays)</li>
                        <li>Permanent deletion of archived records</li>
                        <li>Editing fields or status of archived records without restoring</li>
                        <li>Resolving conflicts owned by other devices</li>
                    </ul>
                </section>
            </div>
        </div>
    </div>`;
}

export function renderFormView({ creating, record, lookups, maps, conflicts = [], values, errors = {} }) {
    const title = creating ? 'New application' : `Edit ${record.application_number}`;
    const backHref = creating ? '/applications' : `/applications/${esc(record.public_id)}`;
    const showConflict = !creating ? conflictBannerHtml(record, conflicts) : '';

    const statusRow = !creating ? `<div class="mt-2 flex flex-wrap items-center gap-2">
        ${statusBadge(maps.statusName(record.application_status_id))}
        ${recordSyncBadges(record, conflicts)}
    </div>` : '';

    const sourceTrace = !creating ? `<section class="rounded-2xl border border-line-200 bg-white p-4 shadow-sm sm:p-5">
        <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-500">Source trace &amp; status</h2>
        <dl class="mt-2 grid gap-3 text-xs text-ink-600 sm:grid-cols-3">
            <div><dt class="text-ink-500">Source sheet</dt><dd class="mt-0.5 font-medium text-ink-800">${esc(record.source_sheet ?? '—')}</dd></div>
            <div><dt class="text-ink-500">Source row</dt><dd class="mt-0.5 font-medium text-ink-800">${record.source_row ?? '—'}</dd></div>
            <div><dt class="text-ink-500">Current status</dt><dd class="mt-0.5 font-medium text-ink-800">${esc(maps.statusName(record.application_status_id) ?? 'Unknown status')}</dd></div>
        </dl>
        <p class="mt-2.5 text-[0.68rem] leading-relaxed text-ink-500">Status is not edited here so history stays append-only. Use "Update status" on the record page instead. Timestamped notes and adding new barangays by name require being online.</p>
    </section>` : '';

    return `<div class="mx-auto max-w-5xl space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <a href="${backHref}" class="inline-flex items-center gap-1 text-xs font-semibold text-ink-500 transition hover:text-penro-900">${icon('chevron-left', 14)}${creating ? 'Back to register' : 'Back to record'}</a>
                <h1 class="mt-1 break-words text-xl font-semibold tracking-tight text-penro-900 sm:text-2xl">${esc(title)}</h1>
                <p class="mt-1 text-sm text-ink-500">${creating
                    ? 'Create a foreshore lease application offline. It is stored on this device and pushed when online.'
                    : 'Save field changes offline. They are queued to sync when a connection is available.'}</p>
                ${statusRow}
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-gold-500/15 px-3 py-1 text-xs font-semibold text-gold-600 ring-1 ring-inset ring-gold-600/25">${icon('wifi-off', 13)}Offline workspace</span>
        </div>

        ${showConflict}
        ${sourceTrace}

        <form data-offline-form data-editing="${creating ? 'false' : 'true'}" data-public-id="${creating ? '' : esc(record.public_id)}" novalidate class="space-y-5">
            <div data-form-error-summary hidden class="rounded-xl border border-danger-600/25 bg-danger-50/70 px-4 py-3" role="alert" tabindex="-1"></div>
            <div data-form-notice hidden class="rounded-xl border border-penro-800/20 bg-parchment-50 px-4 py-3 text-sm text-ink-700" role="status"></div>

            ${renderApplicationFormFields(values, { creating, lookups, errors, idPrefix: 'off' })}

            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line-200 bg-white p-4 shadow-sm sm:px-6">
                <p class="text-xs text-ink-500">Saved to this device first. Syncs automatically when online; review status in the Sync dialog.</p>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="${backHref}" class="inline-flex items-center rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-ink-700 transition hover:border-penro-800/30 hover:bg-parchment-50">Cancel</a>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800">${icon('save', 15)}${creating ? 'Create application' : 'Save changes'}</button>
                </div>
            </div>
        </form>
    </div>`;
}
