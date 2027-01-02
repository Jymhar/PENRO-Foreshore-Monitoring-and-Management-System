/**
 * Form state, client-side validation, diffing, and field rendering for the
 * offline workspace and conflict merge editor.
 *
 * Validation mirrors SyncService rules and the online form's messages so valid
 * local input is not rejected later by the server. Status is never part of
 * `update` payloads; it moves only through `create` and `status_change`.
 */
import {
    APPLICATION_FIELDS,
    esc,
    fieldWrap,
    icon,
    inputClasses,
    isBlank,
    selectClasses,
} from './offline-ui.js';
import { computeRental, rentalBreakdown } from './offline-rental.js';

const MONEY_KEYS = new Set(['market_zonal_value', 'improvement_value', 'annual_rental']);
const DATE_KEYS = new Set([
    'date_of_application',
    'date_received_by_penro',
    'date_released_by_penro',
    'date_received_by_ro',
    'date_approved_appraisal',
]);

const NUMERIC_RE = /^[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?$/;

const NUMERIC_MESSAGES = {
    annual_rental: 'Enter the annual rental as a number without a currency symbol.',
    total_land_area: 'Enter the land area as a number without units.',
    market_zonal_value: 'Enter the market or zonal value as a number without a currency symbol.',
    improvement_value: 'Enter the improvement value as a number without a currency symbol.',
};

export function trimOrNull(value) {
    if (value === null || value === undefined) {
        return null;
    }
    const trimmed = String(value).trim();
    return trimmed === '' ? null : trimmed;
}

export function isValidDateString(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value));
    if (!match) {
        return false;
    }
    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    const date = new Date(Date.UTC(year, month - 1, day));
    return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
}

export function formStateFromRecord(record, { creating = false, lookups = null } = {}) {
    const pending = (lookups?.statuses ?? []).find((status) => status.name === 'Pending');
    const state = {};

    for (const field of APPLICATION_FIELDS) {
        const raw = record?.[field.key];
        if (raw !== null && raw !== undefined) {
            state[field.key] = String(raw);
        } else if (field.key === 'application_type') {
            state[field.key] = creating ? 'FLA' : '';
        } else {
            state[field.key] = '';
        }
    }

    state.application_status_id = record?.application_status_id != null
        ? String(record.application_status_id)
        : (pending ? String(pending.id) : '');

    return state;
}

export function readFormValues(formEl) {
    const values = {};
    formEl.querySelectorAll('[data-field-key]').forEach((control) => {
        values[control.dataset.fieldKey] = control.value;
    });
    return values;
}

/**
 * Validates application field values.
 *
 * With `partial: true` (conflict merge editor), `source_year` is optional when
 * blank (omitted from payload), matching `fieldUpdateRules()` `sometimes` rules.
 *
 * @param {Record<string, string>} values
 */
export function validateApplicationValues(values, { creating = false, lookups = null, includeStatus = false, partial = false } = {}) {
    const errors = {};
    const payload = {};
    const idSets = {
        municipality_id: new Set((lookups?.municipalities ?? []).map((row) => Number(row.id))),
        barangay_id: new Set((lookups?.barangays ?? []).map((row) => Number(row.id))),
        cenro_id: new Set((lookups?.cenros ?? []).map((row) => Number(row.id))),
        application_status_id: new Set((lookups?.statuses ?? []).map((row) => Number(row.id))),
    };
    const lookupLabels = {
        municipality_id: 'municipality',
        barangay_id: 'barangay',
        cenro_id: 'CENRO',
        application_status_id: 'status',
    };

    for (const field of APPLICATION_FIELDS) {
        const raw = values[field.key] ?? '';
        const key = field.key;

        if (key === 'application_number') {
            const trimmed = String(raw).trim();
            if (trimmed === '') {
                if (!partial || key in values) {
                    errors[key] = 'An application number is required.';
                }
            } else if (trimmed.length > 100) {
                errors[key] = 'The application number must not be greater than 100 characters.';
            } else {
                payload[key] = trimmed;
            }
            continue;
        }

        if (key === 'application_type') {
            const value = trimOrNull(raw);
            if (value !== null && value !== 'FLA' && value !== 'MLA') {
                errors[key] = 'The selected application type is invalid.';
            } else {
                payload[key] = value;
            }
            continue;
        }

        if (key in lookupLabels) {
            if (isBlank(raw)) {
                payload[key] = null;
            } else if (!/^\d+$/.test(String(raw).trim())) {
                errors[key] = `The selected ${lookupLabels[key]} is invalid.`;
            } else {
                const id = Number(raw);
                if (idSets[key].size > 0 && !idSets[key].has(id)) {
                    errors[key] = `The selected ${lookupLabels[key]} is invalid.`;
                } else {
                    payload[key] = id;
                }
            }
            continue;
        }

        if (key === 'total_land_area' || MONEY_KEYS.has(key)) {
            const trimmed = String(raw).trim();
            if (trimmed === '') {
                payload[key] = null;
                continue;
            }

            if (!NUMERIC_RE.test(trimmed) || !Number.isFinite(Number(trimmed))) {
                errors[key] = NUMERIC_MESSAGES[key];
                continue;
            }

            const num = Number(trimmed);
            const max = key === 'total_land_area' ? 9999999999.99 : 999999999999.99;
            if (num < 0) {
                errors[key] = `The ${field.label.toLowerCase()} must be at least 0.`;
            } else if (num > max) {
                errors[key] = `The ${field.label.toLowerCase()} must not be greater than ${max}.`;
            } else {
                payload[key] = trimmed;
            }
            continue;
        }

        if (DATE_KEYS.has(key)) {
            const trimmed = String(raw).trim();
            if (trimmed === '') {
                payload[key] = null;
            } else if (!isValidDateString(trimmed)) {
                errors[key] = `The ${field.label.toLowerCase()} is not a valid date.`;
            } else {
                payload[key] = trimmed;
            }
            continue;
        }

        if (key === 'source_year') {
            const trimmed = String(raw).trim();
            if (trimmed === '') {
                // fieldUpdateRules uses sometimes|required for source_year: omit when blank.
                if (!partial) {
                    errors[key] = 'Enter the source year for this application.';
                }
            } else if (!/^\d+$/.test(trimmed)) {
                errors[key] = 'Enter the source year as a four-digit number.';
            } else if (Number(trimmed) < 1900) {
                errors[key] = 'The source year must be 1900 or later.';
            } else if (Number(trimmed) > 2100) {
                errors[key] = 'The source year must be 2100 or earlier.';
            } else {
                payload[key] = Number(trimmed);
            }
            continue;
        }

        const trimmed = String(raw).trim();
        if (field.maxLength && trimmed.length > field.maxLength) {
            errors[key] = `The ${field.label.toLowerCase()} must not be greater than ${field.maxLength} characters.`;
        } else {
            payload[key] = trimmed === '' ? null : trimmed;
        }
    }

    if (includeStatus || creating) {
        const rawStatus = values.application_status_id ?? '';
        if (isBlank(rawStatus) || !/^\d+$/.test(String(rawStatus).trim())) {
            errors.application_status_id = 'Select the initial status for this application.';
        } else {
            const statusId = Number(rawStatus);
            if (idSets.application_status_id.size > 0 && !idSets.application_status_id.has(statusId)) {
                errors.application_status_id = 'The selected status is invalid.';
            } else {
                payload.application_status_id = statusId;
            }
        }
    }

    if (!errors.barangay_id && payload.barangay_id !== undefined && payload.barangay_id !== null) {
        const barangay = (lookups?.barangays ?? []).find((row) => Number(row.id) === Number(payload.barangay_id));
        const muniValue = payload.municipality_id !== undefined
            ? payload.municipality_id
            : (values.municipality_id ? Number(values.municipality_id) : null);
        if (barangay && muniValue !== null && Number(barangay.municipality_id) !== Number(muniValue)) {
            errors.barangay_id = 'The selected barangay does not belong to the selected municipality.';
        }
    }

    return { errors, payload };
}

export function validateStatusChangeValues(values, { lookups = null, currentStatusId = null, maxRemarks = 2000 } = {}) {
    const errors = {};
    const statusRaw = values.new_status_id ?? values.application_status_id ?? '';
    const remarksRaw = values.status_remarks ?? values.remarks ?? '';
    const statusIds = new Set((lookups?.statuses ?? []).map((row) => Number(row.id)));
    let statusId = null;

    if (isBlank(statusRaw) || !/^\d+$/.test(String(statusRaw).trim())) {
        errors.application_status_id = 'Select the new status.';
    } else {
        statusId = Number(statusRaw);
        if (statusIds.size > 0 && !statusIds.has(statusId)) {
            errors.application_status_id = 'The selected status is invalid.';
        }
    }

    const trimmedRemarks = String(remarksRaw).trim();
    if (trimmedRemarks.length > maxRemarks) {
        errors.status_remarks = `The status remarks must not be greater than ${maxRemarks} characters.`;
    }

    if (currentStatusId !== null && currentStatusId !== undefined && statusId !== null && Number(currentStatusId) === statusId) {
        errors.application_status_id = 'The application already has this status.';
    }

    return {
        errors,
        payload: {
            application_status_id: statusId,
            remarks: trimmedRemarks === '' ? null : trimmedRemarks,
        },
    };
}

function comparable(field, value) {
    if (value === null || value === undefined || value === '') {
        return null;
    }
    if (field.kind === 'number' || field.kind === 'money' || field.kind === 'municipality' || field.kind === 'barangay' || field.kind === 'cenro' || field.kind === 'year') {
        return Number(value);
    }
    return String(value).trim();
}

/**
 * Extracts only fields whose normalized values differ from `originalRecord`
 * (the working record the user edited), excluding `application_status_id`.
 */
export function diffUpdatePayload(payload, originalRecord) {
    const diff = {};
    for (const field of APPLICATION_FIELDS) {
        if (!(field.key in payload)) {
            continue;
        }
        if (comparable(field, payload[field.key]) !== comparable(field, originalRecord?.[field.key])) {
            diff[field.key] = payload[field.key];
        }
    }
    return diff;
}

function optionsHtml(items, selected, { placeholder = 'Not recorded', labelFor } = {}) {
    const selectedStr = selected === null || selected === undefined ? '' : String(selected);
    let html = `<option value="">${esc(placeholder)}</option>`;
    for (const item of items ?? []) {
        const value = String(item.id);
        const label = labelFor ? labelFor(item) : item.name;
        html += `<option value="${esc(value)}"${value === selectedStr ? ' selected' : ''}>${esc(label)}</option>`;
    }
    return html;
}

function sortedByName(items) {
    return [...(items ?? [])].sort((a, b) => String(a.name ?? '').localeCompare(String(b.name ?? '')));
}

export function renderBarangayOptions(lookups, municipalityId, selectedBarangayId = '') {
    const muniNum = municipalityId ? Number(municipalityId) : null;
    const rows = muniNum
        ? sortedByName((lookups?.barangays ?? []).filter((row) => Number(row.municipality_id) === muniNum))
        : [];
    return optionsHtml(rows, selectedBarangayId, { placeholder: muniNum ? 'Not recorded' : 'Select municipality first' });
}

function withWrapKey(html, key) {
    return html.replace('<div data-field-wrap="', `<div data-field-wrap-key="${esc(key)}" data-field-wrap="`);
}

export function renderFieldControl(field, value, { idPrefix = 'off', lookups = null, errors = {}, municipalityId = '' } = {}) {
    const id = `${idPrefix}-${field.key}`;
    const val = value === null || value === undefined ? '' : String(value);
    const error = errors[field.key] ?? null;
    let controlHtml = '';

    if (field.kind === 'textarea') {
        controlHtml = `<textarea id="${esc(id)}" name="${esc(field.key)}" data-field-key="${esc(field.key)}" rows="4"${field.maxLength ? ` maxlength="${field.maxLength}"` : ''} class="${inputClasses}" placeholder="${esc(field.placeholder ?? '')}">${esc(val)}</textarea>`;
    } else if (field.kind === 'type') {
        controlHtml = `<select id="${esc(id)}" name="${esc(field.key)}" data-field-key="${esc(field.key)}" class="${selectClasses}">
            <option value=""${val === '' ? ' selected' : ''}>Not recorded</option>
            <option value="FLA"${val === 'FLA' ? ' selected' : ''}>FLA — Foreshore Lease Application</option>
            <option value="MLA"${val === 'MLA' ? ' selected' : ''}>MLA — Miscellaneous Lease Application</option>
        </select>`;
    } else if (field.kind === 'municipality') {
        controlHtml = `<select id="${esc(id)}" name="${esc(field.key)}" data-field-key="${esc(field.key)}" data-municipality-select class="${selectClasses}">${optionsHtml(sortedByName(lookups?.municipalities), val)}</select>`;
    } else if (field.kind === 'barangay') {
        const disabled = municipalityId === '';
        controlHtml = `<select id="${esc(id)}" name="${esc(field.key)}" data-field-key="${esc(field.key)}" data-barangay-select data-current-municipality="${esc(municipalityId)}" class="${selectClasses}"${disabled ? ' disabled' : ''}>${renderBarangayOptions(lookups, municipalityId, val)}</select>`;
    } else if (field.kind === 'cenro') {
        controlHtml = `<select id="${esc(id)}" name="${esc(field.key)}" data-field-key="${esc(field.key)}" class="${selectClasses}">${optionsHtml(sortedByName(lookups?.cenros), val, {
            labelFor: (item) => (item.code ? `${item.name} (${item.code})` : item.name),
        })}</select>`;
    } else if (field.kind === 'number' || field.kind === 'money') {
        const inputHtml = `<input
            id="${esc(id)}"
            name="${esc(field.key)}"
            data-field-key="${esc(field.key)}"
            type="number"
            step="0.01"
            min="0"
            value="${esc(val)}"
            class="${inputClasses}${field.prefix ? ' pl-7' : ''}"
            placeholder="${esc(field.placeholder ?? '0.00')}" />`;
        const inputBlock = field.prefix
            ? `<div class="relative"><span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-ink-500">${esc(field.prefix)}</span>${inputHtml}</div>`
            : inputHtml;

        if (field.key === 'annual_rental') {
            controlHtml = `<div class="flex gap-2"><div class="min-w-0 flex-1">${inputBlock}</div><button type="button" data-apply-rental class="inline-flex shrink-0 items-center rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800/30 hover:text-penro-900" title="Apply the computed annual rental">Apply</button></div>`;
        } else {
            controlHtml = inputBlock;
        }
    } else if (field.kind === 'date') {
        controlHtml = `<input id="${esc(id)}" name="${esc(field.key)}" data-field-key="${esc(field.key)}" type="date" value="${esc(val)}" class="${inputClasses}" />`;
    } else if (field.kind === 'year') {
        controlHtml = `<input id="${esc(id)}" name="${esc(field.key)}" data-field-key="${esc(field.key)}" type="number" min="1900" max="2100" step="1" value="${esc(val)}" class="${inputClasses}" placeholder="${esc(field.placeholder ?? 'e.g. 2022')}" />`;
    } else {
        controlHtml = `<input id="${esc(id)}" name="${esc(field.key)}" data-field-key="${esc(field.key)}" type="text" value="${esc(val)}"${field.maxLength ? ` maxlength="${field.maxLength}"` : ''} class="${inputClasses}" placeholder="${esc(field.placeholder ?? '')}" />`;
    }

    const wrapped = fieldWrap({
        id,
        label: field.label,
        hint: field.hint ?? null,
        required: Boolean(field.required),
        error,
        controlHtml,
    });

    return withWrapKey(wrapped, field.key);
}

/**
 * Renders the standard sections for create/edit forms. Status select is shown
 * only on create; status changes happen on the record page via status_change.
 */
export function renderApplicationFormFields(values, { creating, lookups, errors = {}, idPrefix = 'off', compact = false } = {}) {
    const opts = { idPrefix, lookups, errors };
    const byKey = (key) => APPLICATION_FIELDS.find((field) => field.key === key);
    const field = (key) => renderFieldControl(byKey(key), values[key], {
        ...opts,
        municipalityId: key === 'barangay_id' ? (values.municipality_id ?? '') : '',
    });

    const statusSelectHtml = creating ? withWrapKey(fieldWrap({
        id: `${idPrefix}-application_status_id`,
        label: 'Initial status',
        hint: 'A status history entry is created with this first status. Later status changes are recorded from the record page.',
        required: true,
        error: errors.application_status_id ?? null,
        controlHtml: `<select id="${esc(idPrefix)}-application_status_id" name="application_status_id" data-field-key="application_status_id" class="${selectClasses}">${optionsHtml([...(lookups?.statuses ?? [])].sort((a, b) => Number(a.sort_order) - Number(b.sort_order)), values.application_status_id, { placeholder: 'Select a status' })}</select>`,
    }), 'application_status_id') : '';

    const group = (title, subtitle, iconName, innerHtml, gridClass = 'sm:grid-cols-2') => {
        if (compact) {
            return `<section class="rounded-xl border border-line-200 bg-white p-4">
                <h3 class="text-sm font-semibold text-penro-900">${esc(title)}</h3>
                ${subtitle ? `<p class="mt-0.5 text-xs text-ink-500">${esc(subtitle)}</p>` : ''}
                <div class="mt-3 grid gap-3 ${gridClass}">${innerHtml}</div>
            </section>`;
        }
        return `
        <section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">${esc(title)}</h2>
                    <p class="mt-1 text-sm text-ink-500">${esc(subtitle)}</p>
                </div>
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">${icon(iconName, 18)}</span>
            </div>
            <div class="mt-5 grid gap-4 ${gridClass}">${innerHtml}</div>
        </section>`;
    };

    const rentalBoxInner = `<div class="mt-3 rounded-xl border border-line-200 bg-parchment-50 px-4 py-3">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-ink-500">Computation</p>
                <p class="mt-1 text-[0.72rem] leading-relaxed text-ink-500">Land appraisal = land area &times; market/zonal value &times; 3%. Improvement appraisal = improvement value &times; 1%.</p>
            </div>
            <div data-rental-breakdown class="min-w-0 flex-1 sm:flex-initial">${renderRentalBreakdownHtml(values)}</div>
        </div>
        <div data-rental-mismatch>${renderRentalMismatchHtml(values)}</div>
    </div>`;

    const appraisalGridClass = compact ? 'sm:grid-cols-2' : 'sm:grid-cols-3';
    const appraisalInner = compact
        ? `${field('market_zonal_value')}${field('improvement_value')}${field('annual_rental')}
            <div class="sm:col-span-2"><div data-rental-box>${rentalBoxInner}</div></div>
            ${field('provisional_permit_number')}`
        : `<div class="sm:col-span-3 grid gap-4 sm:grid-cols-3">
                ${field('market_zonal_value')}${field('improvement_value')}${field('annual_rental')}
            </div>
            <div class="sm:col-span-3" data-rental-box>${rentalBoxInner}</div>
            <div class="sm:col-span-2">${field('provisional_permit_number')}</div>`;

    const remarksSection = compact
        ? `<div class="rounded-xl border border-line-200 bg-white p-4">${field('remarks')}</div>`
        : `<section class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-penro-900">Remarks</h2>
                    <p class="mt-1 text-sm text-ink-500">Preserve source wording exactly. Notes added over time appear on the record page when online.</p>
                </div>
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">${icon('message-square', 18)}</span>
            </div>
            <div class="mt-5">${field('remarks')}</div>
        </section>`;

    return [
        group('Application', 'Identity of the lease application and its occupant.', 'file-text', [
            field('application_number'),
            field('application_type'),
            field('source_year'),
            field('actual_occupant'),
            field('actual_use'),
            ...(statusSelectHtml ? [statusSelectHtml] : []),
        ].join(''), 'sm:grid-cols-2'),
        group('Location and area', compact ? '' : 'Offline barangay choices are limited to cached barangays of the selected municipality. New barangays can be added when online.', 'map-pin', [
            field('municipality_id'),
            field('barangay_id'),
            field('cenro_id'),
            field('total_land_area'),
        ].join(''), compact ? 'sm:grid-cols-2' : 'sm:grid-cols-2 lg:grid-cols-4'),
        group('Appraisal and annual rental', compact ? '' : 'Enter the appraisal inputs to compute the annual rental. You can still adjust the annual rental manually before saving.', 'banknote', appraisalInner, `sm:col-span-1 ${appraisalGridClass}`),
        group('Processing dates', compact ? '' : 'Leave any stage blank when its date is not recorded.', 'calendar', [
            field('date_of_application'),
            field('date_received_by_penro'),
            field('date_released_by_penro'),
            field('date_received_by_ro'),
            field('date_approved_appraisal'),
            field('approved_provisional_permit'),
        ].join(''), compact ? 'sm:grid-cols-2' : 'sm:grid-cols-2 lg:grid-cols-3'),
        remarksSection,
    ].join('');
}

function pesoAmount(value) {
    return `₱${Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export function renderRentalBreakdownHtml(values) {
    const breakdown = rentalBreakdown(values.total_land_area, values.market_zonal_value, values.improvement_value);
    if (!breakdown) {
        return `<p class="text-xs text-ink-500">Enter land area, market/zonal value, and improvement value to see the computed annual rental.</p>`;
    }

    return `<dl class="grid gap-x-6 gap-y-2 text-xs sm:grid-cols-3">
        <div>
            <dt class="text-ink-500">Land appraisal</dt>
            <dd class="mt-0.5 font-semibold tabular-nums text-ink-700">${esc(pesoAmount(breakdown.land_appraisal))}</dd>
        </div>
        <div>
            <dt class="text-ink-500">Improvement appraisal</dt>
            <dd class="mt-0.5 font-semibold tabular-nums text-ink-700">${esc(pesoAmount(breakdown.improvement_appraisal))}</dd>
        </div>
        <div>
            <dt class="text-ink-500">Computed annual rental</dt>
            <dd class="mt-0.5 font-semibold tabular-nums text-penro-900">${esc(pesoAmount(breakdown.annual_rental))}</dd>
        </div>
    </dl>`;
}

export function renderRentalMismatchHtml(values) {
    const breakdown = rentalBreakdown(values.total_land_area, values.market_zonal_value, values.improvement_value);
    if (!breakdown) {
        return '';
    }

    const entered = String(values.annual_rental ?? '').trim();
    if (entered === '' || !NUMERIC_RE.test(entered) || !Number.isFinite(Number(entered))) {
        return '';
    }

    const mismatch = Number(entered).toFixed(2) !== breakdown.annual_rental;
    if (!mismatch) {
        return '';
    }

    return `<p class="mt-2 flex items-start gap-1.5 rounded-lg bg-warning-50 px-2.5 py-2 text-[0.68rem] leading-relaxed text-warning-600">${icon('alert-circle', 13, 'mt-px')}<span>Entered annual rental differs from the computed value (${esc(pesoAmount(breakdown.annual_rental))}). This will be saved as entered.</span></p>`;
}

export function renderDuplicateWarning(message) {
    if (!message) {
        return '';
    }
    return `<p class="mt-1.5 flex items-start gap-1.5 rounded-lg bg-warning-50 px-2.5 py-2 text-[0.68rem] leading-relaxed text-warning-600">${icon('alert-circle', 13, 'mt-px')}<span>${esc(message)}</span></p>`;
}

/**
 * Updates barangay options, duplicate number warning, rental computation box,
 * and inline field errors without re-rendering inputs (preserves focus/caret).
 */
export function refreshFormChrome(formEl, values, { lookups, records = [], excludePublicId = null, errors = null } = {}) {
    const barangaySelect = formEl.querySelector('[data-barangay-select]');
    if (barangaySelect) {
        const currentMuni = barangaySelect.dataset.currentMunicipality ?? '';
        const nextMuni = values.municipality_id ?? '';
        if (currentMuni !== nextMuni) {
            barangaySelect.dataset.currentMunicipality = nextMuni;
            barangaySelect.innerHTML = renderBarangayOptions(lookups, nextMuni, '');
            barangaySelect.value = '';
            barangaySelect.disabled = nextMuni === '';
            values.barangay_id = '';
        }
    }

    const numberFieldWrap = formEl.querySelector('[data-field-wrap-key="application_number"]');
    if (numberFieldWrap) {
        let dupBox = numberFieldWrap.querySelector('[data-duplicate-warning]');
        if (!dupBox) {
            dupBox = document.createElement('div');
            dupBox.dataset.duplicateWarning = '';
            numberFieldWrap.appendChild(dupBox);
        }
        const candidate = String(values.application_number ?? '').trim();
        const hasDuplicate = candidate !== '' && records.some((row) =>
            String(row.application_number ?? '').trim() === candidate
            && (!excludePublicId || row.public_id !== excludePublicId),
        );
        const message = hasDuplicate
            ? 'Another record already uses this number. Application numbers are not globally unique, so this is allowed, but confirm it is not a duplicate.'
            : null;
        if (dupBox.dataset.message !== (message ?? '')) {
            dupBox.dataset.message = message ?? '';
            dupBox.innerHTML = renderDuplicateWarning(message);
        }
    }

    const breakdownEl = formEl.querySelector('[data-rental-breakdown]');
    if (breakdownEl) {
        const nextHtml = renderRentalBreakdownHtml(values);
        if (breakdownEl.dataset.rendered !== nextHtml) {
            breakdownEl.dataset.rendered = nextHtml;
            breakdownEl.innerHTML = nextHtml;
        }
    }

    const mismatchEl = formEl.querySelector('[data-rental-mismatch]');
    if (mismatchEl) {
        const nextHtml = renderRentalMismatchHtml(values);
        if (mismatchEl.dataset.rendered !== nextHtml) {
            mismatchEl.dataset.rendered = nextHtml;
            mismatchEl.innerHTML = nextHtml;
        }
    }

    if (errors !== null) {
        updateFormErrors(formEl, errors);
    }
}

export function updateFormErrors(formEl, errors = {}) {
    formEl.querySelectorAll('[data-field-wrap-key]').forEach((wrap) => {
        const key = wrap.dataset.fieldWrapKey;
        const message = errors[key] ?? null;
        let errorEl = wrap.querySelector('[data-field-error]');
        if (message) {
            if (!errorEl) {
                errorEl = document.createElement('p');
                errorEl.dataset.fieldError = key;
                errorEl.className = 'mt-1 text-xs font-medium text-danger-600';
                wrap.appendChild(errorEl);
            }
            errorEl.textContent = message;
        } else if (errorEl) {
            errorEl.remove();
        }
    });

    const summary = formEl.querySelector('[data-form-error-summary]');
    if (summary) {
        const messages = Object.values(errors).filter(Boolean);
        if (messages.length > 0) {
            summary.hidden = false;
            summary.innerHTML = `<p class="flex items-center gap-2 text-sm font-semibold text-danger-600">${icon('alert-circle', 16)}Please correct ${messages.length} ${messages.length === 1 ? 'field' : 'fields'} before saving.</p>
                <ul class="mt-2 list-disc space-y-1 pl-6 text-xs text-ink-600">${messages.map((m) => `<li>${esc(m)}</li>`).join('')}</ul>`;
        } else {
            summary.hidden = true;
            summary.innerHTML = '';
        }
    }
}

export function computeFormRental(values) {
    return computeRental(values.total_land_area, values.market_zonal_value, values.improvement_value);
}
