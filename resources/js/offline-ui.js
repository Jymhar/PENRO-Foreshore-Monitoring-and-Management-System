/**
 * Shared formatting, icons, and field metadata for the offline workspace,
 * sync modals, and conflict review screens.
 */

const ESCAPE_MAP = {
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
};

export function esc(value) {
    return String(value ?? '').replace(/[&<>"']/g, (char) => ESCAPE_MAP[char]);
}

export function isBlank(value) {
    return value === null || value === undefined || String(value).trim() === '';
}

export function fmtText(value, fallback = '—') {
    return isBlank(value) ? esc(fallback) : esc(value);
}

export function fmtNumber(value) {
    if (isBlank(value) || !Number.isFinite(Number(value))) {
        return '—';
    }
    return Number(value).toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

export function fmtMoney(value) {
    const formatted = fmtNumber(value);
    return formatted === '—' ? '—' : `₱${formatted}`;
}

export function fmtArea(value) {
    const formatted = fmtNumber(value);
    return formatted === '—' ? '—' : `${formatted} m²`;
}

const MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

export function fmtDate(value) {
    if (isBlank(value)) {
        return '—';
    }

    const text = String(value);
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(text);
    if (match) {
        const year = Number(match[1]);
        const monthIndex = Number(match[2]) - 1;
        const day = Number(match[3]);
        if (monthIndex >= 0 && monthIndex < 12 && day >= 1 && day <= 31) {
            return `${MONTHS_SHORT[monthIndex]} ${day}, ${year}`;
        }
    }

    const parsed = new Date(text);
    if (Number.isNaN(parsed.getTime())) {
        return esc(text);
    }

    return `${MONTHS_SHORT[parsed.getMonth()]} ${parsed.getDate()}, ${parsed.getFullYear()}`;
}

export function fmtDateTime(value) {
    if (isBlank(value)) {
        return '—';
    }

    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) {
        return fmtDate(value);
    }

    const hours24 = parsed.getHours();
    const meridiem = hours24 >= 12 ? 'PM' : 'AM';
    const hours12 = hours24 % 12 || 12;
    const minutes = String(parsed.getMinutes()).padStart(2, '0');

    return `${MONTHS_SHORT[parsed.getMonth()]} ${parsed.getDate()}, ${parsed.getFullYear()} · ${hours12}:${minutes} ${meridiem}`;
}

export function statusBadge(name, size = 'md') {
    const label = isBlank(name) ? 'Unknown status' : String(name);
    const tones = {
        Completed: 'bg-success-50 text-success-600 ring-success-600/20',
        'On Hold': 'bg-warning-50 text-warning-600 ring-warning-600/20',
        'Returned / For Compliance': 'bg-danger-50 text-danger-600 ring-danger-600/20',
        Pending: 'bg-gold-500/15 text-gold-600 ring-gold-600/25',
    };
    const tone = tones[label] ?? 'bg-parchment-100 text-penro-800 ring-line-300';
    const padding = size === 'sm' ? 'px-2 py-0.5 text-[0.65rem]' : 'px-2.5 py-1 text-[0.68rem]';

    return `<span class="inline-flex max-w-full items-center gap-1.5 rounded-full font-semibold ring-1 ring-inset ${padding} ${tone}"><span class="h-1.5 w-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span><span class="truncate">${esc(label)}</span></span>`;
}

const ICONS = {
    'alert-circle': '<circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/>',
    archive: '<rect width="20" height="5" x="2" y="3" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/>',
    'arrow-down': '<path d="M12 5v14"/><path d="m19 12-7 7-7-7"/>',
    'arrow-right': '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
    'arrow-up': '<path d="m5 12 7-7 7 7"/><path d="M12 19V5"/>',
    banknote: '<rect width="20" height="12" x="2" y="6" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
    calendar: '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/>',
    check: '<path d="M20 6 9 17l-5-5"/>',
    'check-circle': '<path d="M21.801 10A10 10 0 1 1 17 3.335"/><path d="m9 11 3 3L22 4"/>',
    'chevron-down': '<path d="m6 9 6 6 6-6"/>',
    'chevron-left': '<path d="m15 18-6-6 6-6"/>',
    'chevron-right': '<path d="m9 18 6-6-6-6"/>',
    clock: '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
    database: '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5V19A9 3 0 0 0 21 19V5"/><path d="M3 12A9 3 0 0 0 21 12"/>',
    'external-link': '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
    eye: '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>',
    'file-text': '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
    history: '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
    laptop: '<rect width="18" height="12" x="3" y="4" rx="2" ry="2"/><line x1="2" x2="22" y1="20" y2="20"/>',
    lock: '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
    'map-pin': '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
    'message-square': '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    pencil: '<path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"/><path d="m15 5 4 4"/>',
    plus: '<path d="M5 12h14"/><path d="M12 5v14"/>',
    'refresh-cw': '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M3 21v-5h5"/>',
    'rotate-ccw': '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/>',
    ruler: '<path d="M21.3 15.3a2.4 2.4 0 0 1 0 3.4l-2.6 2.6a2.4 2.4 0 0 1-3.4 0L2.7 8.7a2.41 2.41 0 0 1 0-3.4l2.6-2.6a2.41 2.41 0 0 1 3.4 0Z"/><path d="m14.5 12.5 2-2"/><path d="m11.5 9.5 2-2"/><path d="m8.5 6.5 2-2"/><path d="m17.5 15.5 2-2"/>',
    save: '<path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M17 21v-7a1 1 0 0 0-1-1H8a1 1 0 0 0-1 1v7"/><path d="M7 3v4a1 1 0 0 0 1 1h7"/>',
    search: '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
    'shield-check': '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
    'sliders-horizontal': '<line x1="21" x2="14" y1="4" y2="4"/><line x1="10" x2="3" y1="4" y2="4"/><line x1="21" x2="12" y1="12" y2="12"/><line x1="8" x2="3" y1="12" y2="12"/><line x1="21" x2="16" y1="20" y2="20"/><line x1="12" x2="3" y1="20" y2="20"/><line x1="14" x2="14" y1="2" y2="6"/><line x1="8" x2="8" y1="10" y2="14"/><line x1="16" x2="16" y1="18" y2="22"/>',
    smartphone: '<rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/>',
    trash: '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/>',
    'wifi-off': '<line x1="2" x2="22" y1="2" y2="22"/><path d="M8.5 16.5a5 5 0 0 1 7 0"/><path d="M2 8.82a15 15 0 0 1 4.17-2.65"/><path d="M10.66 5c4.01-.36 8.14.9 11.34 3.76"/><path d="M16.85 11.25a10 10 0 0 1 2.22 1.68"/><path d="M5 13a10 10 0 0 1 5.24-2.76"/><line x1="12" x2="12.01" y1="20" y2="20"/>',
    x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
};

export function icon(name, size = 16, classes = '') {
    const body = ICONS[name] ?? '<circle cx="12" cy="12" r="10"/>';
    const cls = `shrink-0 ${classes}`.trim();
    return `<svg class="${esc(cls)}" xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${body}</svg>`;
}

export function statCard({ label, value, unit = null, hint = null, iconName = 'file-text' }) {
    return `
        <div class="min-w-0 rounded-2xl border border-line-200 bg-white p-3.5 shadow-sm sm:p-5">
            <div class="flex items-start justify-between gap-2 sm:gap-3">
                <p class="text-[0.6rem] font-semibold uppercase tracking-[0.12em] text-ink-500 sm:text-[0.66rem] sm:tracking-[0.16em]">${esc(label)}</p>
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200 sm:h-9 sm:w-9">${icon(iconName, 17)}</span>
            </div>
            <p class="mt-2.5 flex min-w-0 flex-wrap items-baseline gap-x-1 text-lg font-semibold leading-tight tabular-nums tracking-tight text-penro-900 sm:mt-3 sm:text-2xl xl:text-3xl">
                <span class="min-w-0 break-words">${esc(value)}</span>
                ${unit ? `<span class="text-sm font-medium text-ink-500">${esc(unit)}</span>` : ''}
            </p>
            ${hint ? `<p class="mt-1 text-[0.68rem] leading-snug text-ink-500 sm:text-xs">${esc(hint)}</p>` : ''}
        </div>`;
}

export const inputClasses = 'block w-full rounded-lg border border-line-300 bg-parchment-50 px-3 py-2 text-sm text-ink-900 shadow-sm outline-none transition placeholder:text-ink-500/60 focus:border-penro-800 focus:bg-white focus:ring-2 focus:ring-penro-800/15 disabled:cursor-not-allowed disabled:opacity-60';
export const selectClasses = `${inputClasses} pr-8`;

/**
 * Canonical application fields (excludes application_status_id, which is managed
 * only through status_change operations so status history stays append-only).
 */
export const APPLICATION_FIELDS = [
    { key: 'application_number', label: 'Application number', group: 'application', kind: 'text', required: true, maxLength: 100, placeholder: 'FLA/MLA No. 086400-01', hint: 'Stored exactly as written, including prefixes and punctuation.' },
    { key: 'application_type', label: 'Application type', group: 'application', kind: 'type' },
    { key: 'source_year', label: 'Source year', group: 'application', kind: 'year', required: true, placeholder: 'e.g. 2022', hint: 'Calendar year of the source appraisal sheet, e.g. 2022.' },
    { key: 'actual_occupant', label: 'Actual occupant / lessee / permittee', group: 'application', kind: 'text', maxLength: 255, placeholder: 'Name or organization' },
    { key: 'actual_use', label: 'Actual use', group: 'application', kind: 'text', maxLength: 255, placeholder: 'e.g. Commercial beach resort' },

    { key: 'municipality_id', label: 'Municipality', group: 'location', kind: 'municipality' },
    { key: 'barangay_id', label: 'Barangay', group: 'location', kind: 'barangay', hint: 'Choose from the cached barangays of the selected municipality. New barangays can be added when online.' },
    { key: 'cenro_id', label: 'CENRO', group: 'location', kind: 'cenro' },
    { key: 'total_land_area', label: 'Total land area', group: 'location', kind: 'number', min: 0, max: 9999999999.99, placeholder: '0.00', hint: 'Square metres. Used in the annual rental computation.' },

    { key: 'market_zonal_value', label: 'Market / zonal value', group: 'appraisal', kind: 'money', min: 0, max: 999999999999.99, prefix: '₱', placeholder: '0.00', hint: 'Value per square metre used for land appraisal.' },
    { key: 'improvement_value', label: 'Value of improvement', group: 'appraisal', kind: 'money', min: 0, max: 999999999999.99, prefix: '₱', placeholder: '0.00', hint: 'Total improvement value (not per square metre).' },
    { key: 'annual_rental', label: 'Annual rental', group: 'appraisal', kind: 'money', min: 0, max: 999999999999.99, prefix: '₱', placeholder: '0.00', hint: 'Auto-computed when appraisal inputs are complete and left blank. You may edit this value.' },
    { key: 'provisional_permit_number', label: 'Provisional permit number', group: 'appraisal', kind: 'text', maxLength: 100, placeholder: 'e.g. R8-028-2023 (PSL)' },

    { key: 'date_of_application', label: 'Date of application', group: 'dates', kind: 'date', shortLabel: 'Application' },
    { key: 'date_received_by_penro', label: 'Received by PENRO', group: 'dates', kind: 'date', shortLabel: 'Received by PENRO' },
    { key: 'date_released_by_penro', label: 'Released from PENRO', group: 'dates', kind: 'date', shortLabel: 'Released from PENRO' },
    { key: 'date_received_by_ro', label: 'Received by RO', group: 'dates', kind: 'date', shortLabel: 'Received by RO' },
    { key: 'date_approved_appraisal', label: 'Approved appraisal', group: 'dates', kind: 'date', shortLabel: 'Approved appraisal' },
    { key: 'approved_provisional_permit', label: 'Approved provisional permit', group: 'dates', kind: 'text', maxLength: 255, placeholder: 'Date or permit reference', hint: 'The source records either a date or a permit reference here.' },

    { key: 'remarks', label: 'Remarks on record', group: 'remarks', kind: 'textarea', maxLength: 65535, placeholder: 'Optional' },
];

export const FIELD_BY_KEY = Object.fromEntries(APPLICATION_FIELDS.map((field) => [field.key, field]));
export const APPLICATION_FIELD_KEYS = APPLICATION_FIELDS.map((field) => field.key);

/**
 * Fields whose values belong to applicationRules() (all form fields plus
 * source_sheet / source_row and application_status_id on create).
 */
export const SERVER_UPDATE_RULE_KEYS = new Set([
    ...APPLICATION_FIELD_KEYS,
    'source_sheet',
    'source_row',
    'application_status_id',
]);

export function lookupMaps(lookups) {
    const data = lookups ?? {};
    const statuses = data.statuses ?? [];
    const municipalities = data.municipalities ?? [];
    const barangays = data.barangays ?? [];
    const cenros = data.cenros ?? [];

    const byId = (items) => new Map((items ?? []).map((item) => [Number(item.id), item]));
    const statusMap = byId(statuses);
    const muniMap = byId(municipalities);
    const brgyMap = byId(barangays);
    const cenroMap = byId(cenros);

    return {
        statuses,
        municipalities,
        barangays,
        cenros,
        statusById: statusMap,
        muniById: muniMap,
        brgyById: brgyMap,
        cenroById: cenroMap,
        statusName: (id) => (id === null || id === undefined || id === '' ? null : statusMap.get(Number(id))?.name ?? null),
        muniName: (id) => (id === null || id === undefined || id === '' ? null : muniMap.get(Number(id))?.name ?? null),
        brgyName: (id) => (id === null || id === undefined || id === '' ? null : brgyMap.get(Number(id))?.name ?? null),
        cenroName: (id) => (id === null || id === undefined || id === '' ? null : cenroMap.get(Number(id))?.name ?? null),
        statusSortOrder: (id) => {
            const sortOrder = statusMap.get(Number(id))?.sort_order;
            return Number.isFinite(Number(sortOrder)) ? Number(sortOrder) : 999999;
        },
    };
}

export function formatFieldValue(field, value, maps) {
    if (!field) {
        return fmtText(value);
    }

    if (field.kind === 'municipality') {
        return fmtText(maps.muniName(value));
    }
    if (field.kind === 'barangay') {
        return fmtText(maps.brgyName(value));
    }
    if (field.kind === 'cenro') {
        const name = maps.cenroName(value);
        const record = value !== null && value !== undefined ? maps.cenroById.get(Number(value)) : null;
        if (!name) {
            return '—';
        }
        return record?.code ? `${esc(name)} <span class="text-xs text-ink-500">(${esc(record.code)})</span>` : esc(name);
    }
    if (field.key === 'application_type') {
        return fmtText(value, '—');
    }
    if (field.kind === 'money') {
        return esc(fmtMoney(value));
    }
    if (field.kind === 'number') {
        return esc(fmtArea(value));
    }
    if (field.kind === 'year') {
        return isBlank(value) ? '—' : `CY ${esc(value)}`;
    }
    if (field.kind === 'date') {
        return esc(fmtDate(value));
    }

    return fmtText(value);
}

export function fieldWrap({ id, label, hint = null, required = false, error = null, controlHtml }) {
    return `
        <div data-field-wrap="${esc(id)}">
            <label for="${esc(id)}" class="block text-sm font-medium text-ink-700">
                ${esc(label)}
                ${required ? '<span class="text-danger-600" aria-hidden="true">*</span>' : ''}
            </label>
            <div class="mt-1.5">${controlHtml}</div>
            ${hint ? `<p class="mt-1 text-[0.68rem] leading-relaxed text-ink-500">${esc(hint)}</p>` : ''}
            ${error ? `<p class="mt-1 text-xs font-medium text-danger-600" data-field-error="${esc(id)}">${esc(error)}</p>` : ''}
        </div>`;
}
