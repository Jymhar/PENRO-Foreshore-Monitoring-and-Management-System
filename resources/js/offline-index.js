/**
 * Offline application register index: mirrors the online Livewire index URL
 * contract (filters, tabs, sort, direction, 15-per-page pagination) against
 * cached IndexedDB records.
 */
import {
    esc,
    fmtArea,
    fmtDate,
    fmtMoney,
    fmtNumber,
    icon,
    isBlank,
    statusBadge,
} from './offline-ui.js';

export const PER_PAGE = 15;
const SORT_COLUMNS = new Set(['date', 'number', 'occupant', 'area', 'rental', 'status', 'year']);
const DEFAULT_DESC = new Set(['date', 'area', 'rental', 'year']);

export function parseIndexParams(search = '') {
    const params = new URLSearchParams(search || '');
    const sortParam = params.get('sort') ?? 'date';
    const sort = SORT_COLUMNS.has(sortParam) ? sortParam : 'date';
    const directionParam = params.get('direction');
    const pageNum = Number.parseInt(params.get('page') ?? '1', 10);
    const flag = (key) => {
        const value = params.get(key);
        return value !== null && value !== '' && value !== '0' && value !== 'false';
    };

    return {
        q: params.get('q') ?? '',
        status: params.get('status') ?? '',
        municipality: params.get('municipality') ?? '',
        cenro: params.get('cenro') ?? '',
        year: params.get('year') ?? '',
        missing: flag('missing'),
        missingRental: flag('missing-rental'),
        tab: params.get('tab') === 'archived' ? 'archived' : 'active',
        sort,
        direction: directionParam === 'asc' || directionParam === 'desc' ? directionParam : 'desc',
        page: Number.isFinite(pageNum) && pageNum > 0 ? pageNum : 1,
    };
}

export function buildIndexUrl(state, overrides = {}) {
    const next = { ...state, ...overrides };
    const params = new URLSearchParams();

    if (next.q !== '') params.set('q', next.q);
    if (next.status !== '') params.set('status', next.status);
    if (next.municipality !== '') params.set('municipality', next.municipality);
    if (next.cenro !== '') params.set('cenro', next.cenro);
    if (next.year !== '') params.set('year', next.year);
    if (next.missing) params.set('missing', '1');
    if (next.missingRental) params.set('missing-rental', '1');
    if (next.tab === 'archived') params.set('tab', 'archived');
    if (next.sort !== 'date') params.set('sort', next.sort);
    if (next.direction !== 'desc') params.set('direction', next.direction);
    if (Number(next.page) > 1) params.set('page', String(next.page));

    const qs = params.toString();
    return qs ? `/applications?${qs}` : '/applications';
}

export function activeFilterCount(state) {
    return [
        state.q !== '',
        state.status !== '',
        state.municipality !== '',
        state.cenro !== '',
        state.year !== '',
        state.missing,
        state.missingRental,
    ].reduce((sum, active) => sum + (active ? 1 : 0), 0);
}

function activeFilterSummary(state, maps) {
    const items = [];
    if (state.q.trim() !== '') items.push(`Search: "${state.q.trim()}"`);
    if (state.status !== '') items.push(`Status: ${maps.statusName(Number(state.status)) ?? 'Selected'}`);
    if (state.municipality !== '') items.push(`Municipality: ${maps.muniName(Number(state.municipality)) ?? 'Selected'}`);
    if (state.cenro !== '') items.push(`CENRO: ${maps.cenroName(Number(state.cenro)) ?? 'Selected'}`);
    if (state.year !== '') items.push(`Year: ${state.year}`);
    if (state.missing) items.push('Incomplete records only');
    if (state.missingRental) items.push('No annual rental only');
    return items;
}

function isNullValue(value) {
    return value === null || value === undefined || value === '';
}

export function filterAndSortRecords(records, state, maps) {
    const term = state.q.trim().toLowerCase();
    const digits = (value) => /^\d+$/.test(String(value));

    const filtered = (records ?? []).filter((row) => {
        if (state.tab === 'archived' ? !row.deleted_at : Boolean(row.deleted_at)) {
            return false;
        }
        if (term !== '') {
            const haystack = [row.application_number, row.actual_occupant, row.actual_use]
                .filter((value) => !isBlank(value))
                .join(' ')
                .toLowerCase();
            if (!haystack.includes(term)) {
                return false;
            }
        }
        if (state.status !== '' && digits(state.status) && Number(row.application_status_id) !== Number(state.status)) {
            return false;
        }
        if (state.municipality !== '' && digits(state.municipality) && Number(row.municipality_id) !== Number(state.municipality)) {
            return false;
        }
        if (state.cenro !== '' && digits(state.cenro) && Number(row.cenro_id) !== Number(state.cenro)) {
            return false;
        }
        if (state.year !== '' && digits(state.year) && Number(row.source_year) !== Number(state.year)) {
            return false;
        }
        if (state.missing && !(isNullValue(row.total_land_area) || isNullValue(row.annual_rental) || isNullValue(row.municipality_id) || isNullValue(row.date_of_application))) {
            return false;
        }
        if (state.missingRental && !isNullValue(row.annual_rental)) {
            return false;
        }
        return true;
    });

    const columnKey = {
        number: 'application_number',
        occupant: 'actual_occupant',
        area: 'total_land_area',
        rental: 'annual_rental',
        year: 'source_year',
        date: 'date_of_application',
    }[state.sort] ?? 'date_of_application';
    const dir = state.direction === 'asc' ? 1 : -1;

    const compareValues = (a, b) => {
        if (state.sort === 'status') {
            const sa = maps.statusSortOrder(a.application_status_id);
            const sb = maps.statusSortOrder(b.application_status_id);
            if (sa !== sb) return (sa - sb) * dir;
        } else {
            const va = a[columnKey];
            const vb = b[columnKey];
            const na = isNullValue(va);
            const nb = isNullValue(vb);
            if (na && nb) {
                // tie-break below
            } else if (na) {
                return 1; // nulls last regardless of direction
            } else if (nb) {
                return -1;
            } else {
                let cmp = 0;
                if (state.sort === 'area' || state.sort === 'rental' || state.sort === 'year') {
                    cmp = Number(va) - Number(vb);
                } else {
                    cmp = String(va).localeCompare(String(vb), undefined, { numeric: state.sort === 'number', sensitivity: 'base' });
                }
                if (cmp !== 0) return cmp * dir;
            }
        }

        const ia = Number(a.id);
        const ib = Number(b.id);
        if (Number.isFinite(ia) && Number.isFinite(ib) && ia !== ib) {
            return ia - ib;
        }
        return String(a.public_id ?? '').localeCompare(String(b.public_id ?? ''));
    };

    return filtered.sort(compareValues);
}

export function sortDirectionFor(column, currentSort, currentDirection) {
    if (currentSort === column) {
        return currentDirection === 'asc' ? 'desc' : 'asc';
    }
    return DEFAULT_DESC.has(column) ? 'desc' : 'asc';
}

export function openConflictForRecord(row, conflicts) {
    const list = (conflicts ?? []).filter((conflict) => conflict.status !== 'resolved');
    const match = list.find((conflict) => conflict.application_public_id === row.public_id);
    if (match) return match;
    if (row.has_conflict && row.sync_conflict_public_id) {
        return { public_id: row.sync_conflict_public_id, application_public_id: row.public_id, synthetic: true };
    }
    return null;
}

export function recordSyncBadges(row, conflicts) {
    const badges = [];
    const pill = 'inline-flex items-center rounded-full px-2 py-0.5 text-[0.65rem] font-semibold ring-1 ring-inset';

    if (row.local_only) {
        badges.push(`<span class="${pill} bg-gold-500/15 text-gold-600 ring-gold-600/25">Not yet synced</span>`);
    } else if (row.has_pending) {
        badges.push(`<span class="${pill} bg-parchment-100 text-ink-600 ring-line-300">Pending sync</span>`);
    }

    if (row.has_rejected) {
        badges.push(`<span class="${pill} bg-danger-50 text-danger-600 ring-danger-600/20">Needs correction</span>`);
    }

    const conflict = openConflictForRecord(row, conflicts);
    if (conflict || row.has_conflict) {
        if (conflict?.public_id) {
            badges.push(`<button type="button" data-review-conflict="${esc(conflict.public_id)}" class="${pill} bg-warning-50 text-warning-600 ring-warning-600/25 transition hover:bg-warning-100">Review conflict</button>`);
        } else {
            badges.push(`<button type="button" data-open-sync class="${pill} bg-warning-50 text-warning-600 ring-warning-600/25 transition hover:bg-warning-100">Sync conflict</button>`);
        }
    }

    return badges.length ? `<div class="mt-1.5 flex flex-wrap items-center gap-1.5">${badges.join('')}</div>` : '';
}

function typePill(type) {
    if (isBlank(type)) return '';
    return `<span class="rounded-md bg-parchment-100 px-1.5 py-0.5 text-[0.65rem] font-semibold text-ink-600 ring-1 ring-inset ring-line-200">${esc(type)}</span>`;
}

function sortButton(column, label, state, thClass) {
    const active = state.sort === column;
    const arrow = active ? icon(state.direction === 'asc' ? 'arrow-up' : 'arrow-down', 12) : '';
    return `<th scope="col" class="${thClass}" aria-sort="${active ? (state.direction === 'asc' ? 'ascending' : 'descending') : 'none'}">
        <button type="button" data-sort-column="${esc(column)}" class="inline-flex items-center gap-1.5 text-left transition hover:text-penro-900 ${active ? 'text-penro-900' : ''}">
            <span>${esc(label)}</span>${arrow}
        </button>
    </th>`;
}

function buildFilterOptions(items, selected, placeholder, labelFor = null) {
    let html = `<option value="">${esc(placeholder)}</option>`;
    for (const item of items) {
        const value = String(item.id);
        const label = labelFor ? labelFor(item) : item.name;
        html += `<option value="${esc(value)}"${value === String(selected) ? ' selected' : ''}>${esc(label)}</option>`;
    }
    return html;
}

function renderFilterChips(state, maps) {
    const summary = activeFilterSummary(state, maps);
    const count = activeFilterCount(state);
    const countBadge = count > 0
        ? `<span data-filter-count-badge class="inline-flex items-center rounded-full bg-penro-900/8 px-2 py-0.5 text-[0.65rem] font-semibold text-penro-900 ring-1 ring-inset ring-penro-900/10">${count}</span>`
        : '<span data-filter-count-badge class="hidden"></span>';

    const chips = summary.length > 0
        ? `<div data-filter-chips class="flex flex-wrap gap-1.5 md:hidden">${summary.map((item) => `<span class="inline-flex items-center rounded-full bg-parchment-100 px-2.5 py-1 text-[0.68rem] font-medium text-ink-700 ring-1 ring-inset ring-line-200">${esc(item)}</span>`).join('')}</div>`
        : '<div data-filter-chips class="hidden"></div>';

    return { count, countBadge, chips };
}

function renderResults({ rows, totalFiltered, page, totalPages, activeCount, state, maps, conflicts, recordsCount }) {
    const offset = totalFiltered === 0 ? 0 : (page - 1) * PER_PAGE + 1;
    const end = Math.min(totalFiltered, page * PER_PAGE);

    let listHtml = '';
    if (rows.length === 0) {
        const title = activeCount > 0
            ? 'No records match these filters'
            : state.tab === 'archived'
                ? 'No archived applications'
                : (recordsCount === 0 ? 'Offline cache is empty' : 'No applications recorded yet');
        const description = activeCount > 0
            ? 'Adjust or clear the filters to see more of the register.'
            : state.tab === 'archived'
                ? 'Applications you archive will appear here. You can restore them from the record page.'
                : recordsCount === 0
                    ? 'This device has not cached application records yet. Reconnect and sync once (or visit this page online) to download the register to this device. You can still create new applications offline now.'
                    : 'Create an application offline; it will sync to the server when you reconnect.';

        listHtml = `<div class="px-5 py-12 text-center">
            <span class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">${icon('file-text', 22)}</span>
            <h2 class="mt-4 text-sm font-semibold text-penro-900">${esc(title)}</h2>
            <p class="mx-auto mt-1.5 max-w-md text-sm leading-relaxed text-ink-500">${esc(description)}</p>
            <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
                ${activeCount > 0
                    ? `<a href="/applications" class="inline-flex items-center gap-2 rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-penro-900 transition hover:border-penro-800/30">${icon('x', 14)}Clear filters</a>`
                    : `<a href="/applications/create" class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-penro-800">${icon('plus', 14)}New application</a>`}
                ${recordsCount === 0 ? `<button type="button" data-open-sync class="inline-flex items-center gap-2 rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-penro-900 transition hover:border-penro-800/30">${icon('refresh-cw', 14)}Sync &amp; device settings</button>` : ''}
            </div>
        </div>`;
    } else {
        const mobileCards = rows.map((row) => {
            const statusName = maps.statusName(row.application_status_id);
            const location = maps.muniName(row.municipality_id);
            const barangay = maps.brgyName(row.barangay_id);
            return `<article class="px-4 py-4 ${row.deleted_at ? 'bg-parchment-50/70' : 'bg-white'}">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <a href="/applications/${esc(row.public_id)}" class="break-words text-sm font-semibold text-penro-900 hover:underline">${esc(row.application_number)}</a>
                        <div class="mt-1 flex flex-wrap items-center gap-1.5">${typePill(row.application_type)}</div>
                    </div>
                    ${statusBadge(statusName, 'sm')}
                </div>
                ${recordSyncBadges(row, conflicts)}
                <p class="mt-2 truncate text-xs text-ink-600">${esc(isBlank(row.actual_occupant) ? 'No occupant recorded' : row.actual_occupant)}</p>
                <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-xs">
                    <div class="min-w-0">
                        <dt class="text-ink-500">Location</dt>
                        <dd class="mt-0.5 font-medium text-ink-700">
                            <span class="block break-words">${esc(location ?? 'Not recorded')}</span>
                            ${barangay ? `<span class="block break-words font-normal text-ink-500">${esc(barangay)}</span>` : ''}
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-ink-500">Applied</dt>
                        <dd class="mt-0.5 font-medium text-ink-700">${esc(fmtDate(row.date_of_application))}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-ink-500">Land area</dt>
                        <dd class="mt-0.5 font-medium tabular-nums text-ink-700">${esc(fmtArea(row.total_land_area))}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-ink-500">Annual rental</dt>
                        <dd class="mt-0.5 font-medium tabular-nums text-ink-700">${esc(fmtMoney(row.annual_rental))}</dd>
                    </div>
                </dl>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <a href="/applications/${esc(row.public_id)}" class="inline-flex items-center gap-1 text-xs font-semibold text-penro-800">Open record${icon('arrow-right', 12)}</a>
                    ${row.deleted_at ? `<span class="text-[0.65rem] text-ink-500">Restore to edit</span>` : `<a href="/applications/${esc(row.public_id)}/edit" class="inline-flex items-center gap-1 text-xs font-semibold text-ink-600 hover:text-penro-900">${icon('pencil', 12)}Edit</a>`}
                </div>
            </article>`;
        }).join('');

        const desktopRows = rows.map((row) => `<tr class="${row.deleted_at ? 'bg-parchment-50/60' : ''} border-t border-line-200 align-top">
            <td class="min-w-0 px-3 py-3.5 xl:px-4">
                <a href="/applications/${esc(row.public_id)}" class="block break-words font-semibold text-penro-900 hover:underline">${esc(row.application_number)}</a>
                <div class="mt-1 flex flex-wrap items-center gap-1">${typePill(row.application_type)}</div>
                ${recordSyncBadges(row, conflicts)}
            </td>
            <td class="min-w-0 px-3 py-3.5 xl:px-4">
                <p class="break-words text-xs font-medium text-ink-800 xl:text-sm">${esc(isBlank(row.actual_occupant) ? '—' : row.actual_occupant)}</p>
                ${!isBlank(row.actual_use) ? `<p class="mt-0.5 break-words text-[0.68rem] text-ink-500">${esc(row.actual_use)}</p>` : ''}
            </td>
            <td class="hidden px-3 py-3.5 text-xs tabular-nums text-ink-700 lg:table-cell xl:px-4 xl:text-sm">${esc(fmtNumber(row.total_land_area))}</td>
            <td class="hidden px-3 py-3.5 text-right text-xs tabular-nums text-ink-700 xl:table-cell xl:px-4">${esc(fmtMoney(row.annual_rental))}</td>
            <td class="min-w-0 px-2.5 py-3.5 xl:px-4">${statusBadge(maps.statusName(row.application_status_id), 'sm')}</td>
            <td class="px-2.5 py-3.5 text-xs text-ink-500 xl:px-4">${esc(fmtDate(row.date_of_application))}</td>
            <td class="px-3 py-3.5 text-right xl:px-4">
                <div class="flex flex-wrap items-center justify-end gap-1.5">
                    <a href="/applications/${esc(row.public_id)}" class="inline-flex items-center rounded-lg border border-line-300 bg-white px-2 py-1 text-[0.68rem] font-semibold text-penro-900 transition hover:bg-parchment-50" title="View record">View</a>
                    ${row.deleted_at
                        ? `<span class="text-[0.65rem] text-ink-500" title="Permanent delete is available online only">Online only</span>`
                        : `<a href="/applications/${esc(row.public_id)}/edit" class="inline-flex items-center rounded-lg border border-line-300 bg-white px-2 py-1 text-[0.68rem] font-semibold text-ink-600 transition hover:text-penro-900">Edit</a>`}
                </div>
            </td>
        </tr>`).join('');

        listHtml = `
            <div class="divide-y divide-line-200 md:hidden">${mobileCards}</div>
            <div class="hidden overflow-x-hidden md:block">
                <table class="w-full table-fixed divide-y divide-line-200 text-sm">
                    <thead class="bg-parchment-50 text-left text-[0.62rem] uppercase tracking-[0.1em] text-ink-500">
                        <tr>
                            ${sortButton('number', 'Application', state, 'w-[23%] px-3 py-3 font-semibold xl:w-[22%] xl:px-4')}
                            ${sortButton('occupant', 'Occupant / use', state, 'w-[22%] px-3 py-3 font-semibold xl:w-[20%] xl:px-4')}
                            ${sortButton('area', 'Area', state, 'hidden w-[10%] px-3 py-3 font-semibold lg:table-cell xl:w-[11%] xl:px-4')}
                            ${sortButton('rental', 'Rental', state, 'hidden w-[13%] px-3 py-3 text-right font-semibold xl:w-[12%] xl:px-4')}
                            ${sortButton('status', 'Status', state, 'w-[19%] px-2.5 py-3 font-semibold xl:w-[19%] xl:px-4')}
                            ${sortButton('date', 'Applied', state, 'w-[14%] px-2.5 py-3 font-semibold xl:w-[9%] xl:px-4')}
                            <th scope="col" class="w-[12%] px-3 py-3 text-right font-semibold xl:w-[8%] xl:px-4"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line-200 bg-white">${desktopRows}</tbody>
                </table>
            </div>`;
    }

    const pagesHtml = totalPages > 1 ? renderPagination(page, totalPages, state) : '';

    return `
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-200 bg-parchment-50/60 px-4 py-2.5 text-xs text-ink-500 sm:px-5">
            <p>${totalFiltered > 0 ? `Showing <span class="font-semibold text-ink-700">${offset}–${end}</span> of <span class="font-semibold text-ink-700">${totalFiltered.toLocaleString()}</span>` : '0 records'}${state.tab === 'archived' ? ' archived' : ' active'}</p>
            <p class="text-[0.68rem]">Showing cached records on this device</p>
        </div>
        ${listHtml}
        ${pagesHtml}`;
}

function renderPagination(page, totalPages, state) {
    const linkClass = 'inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-lg border px-2.5 text-xs font-semibold transition';
    const normal = `${linkClass} border-line-300 bg-white text-ink-600 hover:border-penro-800/40 hover:text-penro-900`;
    const current = `${linkClass} border-penro-900 bg-penro-900 text-white`;
    const disabled = `${linkClass} cursor-not-allowed border-line-200 bg-parchment-50 text-ink-400`;

    const pageUrl = (target) => esc(buildIndexUrl(state, { page: target }));

    const pageButtons = [];
    const windowPages = new Set([1, totalPages]);
    for (let p = Math.max(1, page - 2); p <= Math.min(totalPages, page + 2); p += 1) {
        windowPages.add(p);
    }
    const sorted = [...windowPages].sort((a, b) => a - b);
    let last = 0;
    for (const p of sorted) {
        if (p - last > 1) {
            pageButtons.push('<span class="px-1 text-xs text-ink-500">&hellip;</span>');
        }
        pageButtons.push(p === page
            ? `<span class="${current}" aria-current="page">${p}</span>`
            : `<a href="${pageUrl(p)}" class="${normal}">${p}</a>`);
        last = p;
    }

    return `<nav class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 sm:px-5" aria-label="Pagination">
        <div class="flex items-center gap-1.5">
            ${page > 1 ? `<a href="${pageUrl(page - 1)}" class="${normal}">${icon('chevron-left', 13)}<span class="hidden sm:inline">Previous</span></a>` : `<span class="${disabled}">${icon('chevron-left', 13)}</span>`}
            <span class="px-2 text-xs text-ink-500 md:hidden">Page ${page} of ${totalPages}</span>
        </div>
        <div class="hidden items-center gap-1 md:flex">${pageButtons.join('')}</div>
        <div class="flex items-center gap-1.5">
            ${page < totalPages
                ? `<a href="${pageUrl(page + 1)}" class="${normal}"><span class="hidden sm:inline">Next</span>${icon('chevron-right', 13)}</a>`
                : `<span class="${disabled}">${icon('chevron-right', 13)}</span>`}
        </div>
    </nav>`;
}

/**
 * Renders the full index shell once per route visit. Filter edits afterwards
 * update only `[data-index-dynamic]` regions so input focus is never lost.
 */
export function renderIndexShell(state, { activeCountAll, archivedCountAll, maps, lookups }) {
    const statuses = [...(lookups?.statuses ?? [])].sort((a, b) => Number(a.sort_order) - Number(b.sort_order));
    const municipalities = [...(lookups?.municipalities ?? [])].sort((a, b) => String(a.name).localeCompare(String(b.name)));
    const cenros = [...(lookups?.cenros ?? [])].sort((a, b) => String(a.name).localeCompare(String(b.name)));

    const inputSm = 'block w-full rounded-lg border border-line-300 bg-white px-2.5 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15';
    const count = activeFilterCount(state);

    return `
    <div class="mx-auto max-w-7xl space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-penro-900 sm:text-2xl">Application register</h1>
                <p class="mt-1 text-sm text-ink-500">Offline mode is active. Records and changes on this page come from this device's local cache and sync queue.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" data-open-sync class="inline-flex items-center gap-1.5 rounded-xl border border-line-300 bg-white px-3.5 py-2 text-xs font-semibold text-penro-900 shadow-sm transition hover:border-penro-800/30">
                    ${icon('refresh-cw', 14)}Sync &amp; conflicts
                </button>
            </div>
        </div>

        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200" aria-label="Application views">
                <div class="flex items-center gap-2">
                    <a href="${esc(buildIndexUrl(state, { tab: 'active', page: 1 }))}" class="inline-flex items-center gap-2 border-b-2 px-1 py-2.5 text-sm font-semibold transition ${state.tab === 'active' ? 'border-penro-900 text-penro-900' : 'border-transparent text-ink-500 hover:text-ink-700'}">
                        Active
                        <span class="rounded-full px-2 py-0.5 text-[0.68rem] ${state.tab === 'active' ? 'bg-penro-900/10 text-penro-900' : 'bg-parchment-100 text-ink-500 ring-1 ring-inset ring-line-200'}">${activeCountAll.toLocaleString()}</span>
                    </a>
                    <a href="${esc(buildIndexUrl(state, { tab: 'archived', page: 1 }))}" class="inline-flex items-center gap-2 border-b-2 px-1 py-2.5 text-sm font-semibold transition ${state.tab === 'archived' ? 'border-penro-900 text-penro-900' : 'border-transparent text-ink-500 hover:text-ink-700'}">
                        ${icon('archive', 14)}
                        Archived
                        <span class="rounded-full px-2 py-0.5 text-[0.68rem] ${state.tab === 'archived' ? 'bg-warning-50 text-warning-600 ring-1 ring-inset ring-warning-600/20' : 'bg-parchment-100 text-ink-500 ring-1 ring-inset ring-line-200'}">${archivedCountAll.toLocaleString()}</span>
                    </a>
                </div>
                <a href="/applications/create" class="mb-1 inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800">
                    ${icon('plus', 16)}New application
                </a>
            </div>

            <section class="rounded-2xl border border-line-200 bg-white shadow-sm" aria-label="Register filters">
                <div data-index-filters class="space-y-3 p-4 sm:p-5">
                    <label class="relative block">
                        <span class="sr-only">Search applications</span>
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-ink-500">${icon('search', 16)}</span>
                        <input type="search" data-filter-q value="${esc(state.q)}" placeholder="Search application no., occupant, or use" class="block w-full rounded-xl border border-line-300 bg-parchment-50 py-2.5 pl-10 pr-3 text-sm text-ink-900 shadow-sm outline-none transition placeholder:text-ink-500/70 focus:border-penro-800 focus:bg-white focus:ring-2 focus:ring-penro-800/15" />
                    </label>

                    <div class="flex items-center justify-between gap-2 md:hidden">
                        <button type="button" data-filter-toggle aria-expanded="false" aria-controls="offline-filter-panel" class="inline-flex min-h-[40px] items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800 hover:text-penro-900">
                            ${icon('sliders-horizontal', 14)}
                            <span data-filter-toggle-label>Filters &amp; sort</span>
                            <span data-filter-badge-slot>${renderFilterChips(state, maps).countBadge}</span>
                            <span data-filter-chevron class="transition-transform">${icon('chevron-down', 14)}</span>
                        </button>
                        <span data-reset-mobile-slot>${renderMobileClearButton(count)}</span>
                    </div>

                    <div data-filter-chips-slot>${renderFilterChips(state, maps).chips}</div>

                    <div id="offline-filter-panel" data-filter-panel class="hidden space-y-3 md:block">
                        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            <label class="block min-w-0">
                                <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Status</span>
                                <select data-filter-field="status" class="${inputSm}">${buildFilterOptions(statuses, state.status, 'All statuses')}</select>
                            </label>
                            <label class="block min-w-0">
                                <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Municipality</span>
                                <select data-filter-field="municipality" class="${inputSm}">${buildFilterOptions(municipalities, state.municipality, 'All municipalities')}</select>
                            </label>
                            <label class="block min-w-0">
                                <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">CENRO</span>
                                <select data-filter-field="cenro" class="${inputSm}">${buildFilterOptions(cenros, state.cenro, 'All CENROs', (item) => item.code ? `${item.name} (${item.code})` : item.name)}</select>
                            </label>
                            <label class="block min-w-0">
                                <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Source year</span>
                                <input type="number" data-filter-field="year" value="${esc(state.year)}" min="1900" max="2100" placeholder="All years" class="${inputSm}" />
                            </label>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex flex-wrap gap-3">
                                <label class="flex min-h-[38px] cursor-pointer items-center gap-2.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-medium text-ink-600 shadow-sm transition has-[:checked]:border-penro-800/40 has-[:checked]:bg-parchment-50">
                                    <input type="checkbox" data-filter-field="missing" ${state.missing ? 'checked' : ''} class="h-4 w-4 shrink-0 cursor-pointer rounded border-line-300 accent-penro-900" />
                                    Only incomplete records
                                </label>
                                <label class="flex min-h-[38px] cursor-pointer items-center gap-2.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-medium text-ink-600 shadow-sm transition has-[:checked]:border-penro-800/40 has-[:checked]:bg-parchment-50">
                                    <input type="checkbox" data-filter-field="missingRental" ${state.missingRental ? 'checked' : ''} class="h-4 w-4 shrink-0 cursor-pointer rounded border-line-300 accent-penro-900" />
                                    Missing annual rental only
                                </label>
                            </div>

                            <div data-reset-desktop-slot class="hidden flex-wrap items-center gap-2 md:flex">
                                ${renderIndexFilterChrome(state, maps).desktopClear}
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <div data-index-dynamic></div>
        </div>
    </div>`;
}

export function renderMobileClearButton(count) {
    return count > 0
        ? `<button type="button" data-reset-filters class="inline-flex min-h-[40px] shrink-0 items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 py-2 text-xs font-semibold text-ink-600 transition hover:border-penro-800/30 hover:text-penro-900">${icon('x', 13)}Clear</button>`
        : '';
}

export function renderIndexFilterChrome(state, maps) {
    const chips = renderFilterChips(state, maps);
    return {
        countBadge: chips.countBadge,
        chips: chips.chips,
        mobileClear: renderMobileClearButton(chips.count),
        desktopClear: chips.count > 0
            ? `<button type="button" data-reset-filters class="inline-flex min-h-[38px] items-center gap-1.5 rounded-lg border border-line-300 bg-white px-3 text-xs font-semibold text-ink-600 transition hover:border-penro-800/30 hover:text-penro-900">${icon('x', 13)}Clear filters</button>`
            : '',
    };
}

export function renderIndexDynamic(view) {
    const { rows, totalFiltered, page, totalPages, state, maps, conflicts, recordsCount } = view;
    return `<section class="overflow-hidden rounded-2xl border border-line-200 bg-white shadow-sm" aria-label="Applications">${renderResults({ rows, totalFiltered, page, totalPages, activeCount: activeFilterCount(state), state, maps, conflicts, recordsCount })}</section>`;
}
