/**
 * Offline workspace router and event orchestration for /applications*.
 *
 * Renders exclusively into #offline-workspace (outside <main>) and never mutates
 * Livewire-owned DOM. Activated by offline.js when offline/server unreachable.
 */
import {
    allApplications,
    allConflicts,
    allOutbox,
    getLookups,
    queueOperation,
    ulid,
} from './offline-db.js';
import { refreshOutboxSnapshot, registerBackgroundSync } from './offline-sync.js';
import { lookupMaps } from './offline-ui.js';
import {
    computeFormRental,
    diffUpdatePayload,
    formStateFromRecord,
    readFormValues,
    refreshFormChrome,
    updateFormErrors,
    validateApplicationValues,
    validateStatusChangeValues,
} from './offline-forms.js';
import {
    buildIndexUrl,
    filterAndSortRecords,
    parseIndexParams,
    PER_PAGE,
    renderIndexDynamic,
    renderIndexFilterChrome,
    renderIndexShell,
    sortDirectionFor,
} from './offline-index.js';
import {
    renderFormView,
    renderNotFoundView,
    renderShowView,
} from './offline-record.js';
import {
    closeOfflineModals,
    configureModalCore,
    isModalOpen,
    showToast,
    updateDashboardConflictSection,
} from './offline-modals-core.js';
import {
    configureOfflineModals,
    openConflictModal,
    openSyncModal,
    refreshOpenModalIfSafe,
} from './offline-modals.js';

let hooks = {
    onNavigate: (href) => window.history.pushState({ offlineWorkspace: true }, '', href),
    onUrlChange: (href, { replace = true } = {}) => {
        if (replace) {
            window.history.replaceState(window.history.state ?? {}, '', href);
        } else {
            window.history.pushState({ offlineWorkspace: true }, '', href);
        }
    },
    onRequestOnlineReload: () => window.location.reload(),
};

let workspaceActive = false;
let currentPath = '/applications';
let currentSearch = '';
let renderSeq = 0;
let formDirty = false;
let currentNotice = null;
let indexRuntime = null;
let lastDeepLinkKey = null;

export function configureWorkspace(nextHooks = {}) {
    hooks = { ...hooks, ...nextHooks };
    configureModalCore({
        onNavigate: (href) => {
            closeOfflineModals({ force: true });
            const url = new URL(href, window.location.origin);
            if (workspaceActive && isApplicationPathname(url.pathname)) {
                navigateToHref(`${url.pathname}${url.search}`);
            } else {
                window.location.assign(`${url.pathname}${url.search}`);
            }
        },
    });
    configureOfflineModals({
        onAfterMutation: async () => {
            await refreshOutboxSnapshot().catch(() => {});
            await updateDashboardConflictSection();
            if (workspaceActive) {
                await refreshWorkspace({ force: true, preserveNotice: true });
            }
        },
    });
}

export function isWorkspaceActive() {
    return workspaceActive;
}

export function isWorkspaceFormDirty() {
    return workspaceActive && formDirty;
}

export function getWorkspacePath() {
    return `${currentPath}${currentSearch}`;
}

function navigateToHref(href, { replace = false, notice = null } = {}) {
    const url = new URL(href, window.location.origin);
    const target = `${url.pathname}${url.search}`;
    if (replace) {
        window.history.replaceState({ offlineWorkspace: true }, '', target);
    } else {
        window.history.pushState({ offlineWorkspace: true }, '', target);
    }
    void renderWorkspaceRoute(url.pathname, url.search, { notice });
}

function workspaceRoot() {
    return document.getElementById('offline-workspace');
}

function mainRoot() {
    return document.getElementById('main-content');
}

function parsePath(pathname, search = '') {
    const cleanPath = pathname.replace(/\/+$/, '') || '/applications';
    const segments = cleanPath.split('/').filter(Boolean);

    if (segments[0] !== 'applications') {
        return { name: 'unavailable', publicId: null, search };
    }
    if (segments.length === 1) {
        return { name: 'index', publicId: null, search };
    }
    if (segments.length === 2 && segments[1] === 'create') {
        return { name: 'create', publicId: null, search: '' };
    }
    if (segments.length === 3 && segments[2] === 'edit') {
        return { name: 'edit', publicId: decodeURIComponent(segments[1]), search: '' };
    }
    if (segments.length === 2) {
        return { name: 'show', publicId: decodeURIComponent(segments[1]), search: '' };
    }

    return { name: 'unavailable', publicId: null, search };
}

function isApplicationPathname(pathname) {
    return pathname === '/applications' || pathname.startsWith('/applications/');
}

export function isWorkspacePath(pathname) {
    return isApplicationPathname(pathname);
}

async function loadContext() {
    const [applications, lookups, outbox, conflicts] = await Promise.all([
        allApplications(),
        getLookups(),
        allOutbox(),
        allConflicts(),
    ]);
    return {
        applications: applications ?? [],
        lookups: lookups ?? null,
        outbox: outbox ?? [],
        conflicts: (conflicts ?? []).filter((conflict) => conflict.status !== 'resolved'),
        maps: lookupMaps(lookups),
    };
}

function setHeaderTitle(text) {
    const el = document.querySelector('[data-header-title]');
    if (el) el.textContent = text;
}

export function activateWorkspace(pathname = window.location.pathname, search = window.location.search) {
    const main = mainRoot();
    const root = workspaceRoot();
    if (!root) return;

    workspaceActive = true;
    currentPath = pathname;
    currentSearch = search;
    if (main) main.hidden = true;
    root.hidden = false;
}

export function deactivateWorkspace() {
    const main = mainRoot();
    const root = workspaceRoot();
    workspaceActive = false;
    formDirty = false;
    indexRuntime = null;
    if (root) {
        root.hidden = true;
        root.innerHTML = '';
    }
    if (main) main.hidden = false;
}

export async function renderWorkspaceRoute(pathname, search = '', options = {}) {
    const root = workspaceRoot();
    if (!root) return;

    const seq = ++renderSeq;
    currentPath = pathname;
    currentSearch = search;

    if (options.notice !== undefined) {
        currentNotice = options.notice;
    } else if (!options.preserveNotice) {
        currentNotice = null;
    }

    const route = parsePath(pathname, search);
    activateWorkspace(pathname, search);

    const context = await loadContext();
    if (seq !== renderSeq || !workspaceActive) return;

    if (route.name === 'index') {
        formDirty = false;
        setHeaderTitle('Application register');
        renderIndexRoute(root, route, context);
        await handleIndexDeepLinks(route, context);
        return;
    }

    if (route.name === 'create') {
        formDirty = false;
        setHeaderTitle('New application');
        renderFormRoute(root, { creating: true, record: null }, context);
        return;
    }

    if (route.name === 'show') {
        formDirty = false;
        setHeaderTitle('Application record');
        renderShowRoute(root, route, context);
        return;
    }

    if (route.name === 'edit') {
        setHeaderTitle('Edit application');
        renderFormRoute(root, { creating: false, publicId: route.publicId }, context);
        return;
    }

    formDirty = false;
    setHeaderTitle('Offline workspace');
    root.innerHTML = `<div class="rounded-2xl border border-line-200 bg-white p-6 text-center shadow-sm sm:p-8">
        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-ink-500">Offline workspace</p>
        <h2 class="mt-2 font-display text-xl font-semibold text-penro-900">Page not available offline</h2>
        <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-ink-600">Only the application register is available while offline. Cached records, local edits, and sync tools are accessible from the offline register.</p>
        <div class="mt-5 flex flex-wrap items-center justify-center gap-2">
            <a href="/applications" class="inline-flex items-center rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-penro-800">Open offline register</a>
            <button type="button" data-open-sync class="inline-flex items-center rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-penro-900 transition hover:border-penro-800/30">Sync &amp; device</button>
        </div>
    </div>`;
}

export async function rerenderWorkspace(options = {}) {
    if (!workspaceActive) return;
    await renderWorkspaceRoute(currentPath, currentSearch, { preserveNotice: true, ...options });
}

export async function refreshWorkspace({ force = false, preserveNotice = true } = {}) {
    if (!workspaceActive) return;
    const route = parsePath(currentPath, currentSearch);
    const active = document.activeElement;
    const root = workspaceRoot();
    const inField = Boolean(root && active && root.contains(active) && ['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName));

    if (!force && (route.name === 'create' || route.name === 'edit') && (formDirty || inField)) {
        return;
    }
    if (!force && inField) return;

    await renderWorkspaceRoute(currentPath, currentSearch, { preserveNotice });
}

async function handleIndexDeepLinks(route, context) {
    const params = new URLSearchParams(route.search || '');
    const conflictId = params.get('conflict');
    const shouldOpenConflicts = params.get('conflicts') === 'open';
    if (!conflictId && !shouldOpenConflicts) return;

    const deepLinkKey = `${currentPath}?${params.toString()}`;
    if (lastDeepLinkKey === deepLinkKey) return;
    lastDeepLinkKey = deepLinkKey;

    params.delete('conflict');
    params.delete('conflicts');
    const cleanUrl = buildIndexUrl(parseIndexParams(params.toString() ? `?${params.toString()}` : ''));
    window.history.replaceState(window.history.state ?? {}, '', cleanUrl);
    currentSearch = cleanUrl.includes('?') ? cleanUrl.slice(cleanUrl.indexOf('?')) : '';

    if (conflictId) {
        await openConflictModal(conflictId);
    } else if (shouldOpenConflicts) {
        await openSyncModal();
        void context;
    }
}

function renderIndexRoute(root, route, context) {
    const state = parseIndexParams(route.search);
    const all = context.applications ?? [];
    const activeCountAll = all.filter((row) => !row.deleted_at).length;
    const archivedCountAll = all.filter((row) => Boolean(row.deleted_at)).length;

    root.innerHTML = renderIndexShell(state, {
        activeCountAll,
        archivedCountAll,
        maps: context.maps,
        lookups: context.lookups,
    });

    indexRuntime = {
        state,
        lookups: context.lookups,
        maps: context.maps,
        applications: all,
        conflicts: context.conflicts,
        timer: null,
    };

    bindIndexShell(root);
    refreshIndexDynamic(root);
}

function bindIndexShell(root) {
    const search = root.querySelector('[data-filter-q]');
    search?.addEventListener('input', () => {
        if (!indexRuntime) return;
        indexRuntime.state.q = search.value;
        indexRuntime.state.page = 1;
        scheduleIndexRefresh({ delay: 300, replace: true });
    });

    root.querySelector('[data-filter-toggle]')?.addEventListener('click', (event) => {
        const button = event.currentTarget;
        const panel = root.querySelector('[data-filter-panel]');
        if (!panel) return;
        const expanded = button.getAttribute('aria-expanded') === 'true';
        button.setAttribute('aria-expanded', expanded ? 'false' : 'true');
        if (expanded) {
            panel.classList.add('hidden');
            panel.classList.remove('block');
        } else {
            panel.classList.remove('hidden');
            panel.classList.add('block');
        }
        const label = button.querySelector('[data-filter-toggle-label]');
        if (label) label.textContent = expanded ? 'Filters & sort' : 'Hide filters';
        button.querySelector('[data-filter-chevron]')?.classList.toggle('rotate-180', !expanded);
    });

    root.querySelectorAll('[data-filter-field]').forEach((input) => {
        const isYear = input.dataset.filterField === 'year';
        const eventName = input.tagName === 'SELECT' || input.type === 'checkbox' ? 'change' : 'input';
        input.addEventListener(eventName, () => {
            if (!indexRuntime) return;
            const field = input.dataset.filterField;
            if (field === 'missing' || field === 'missingRental') {
                indexRuntime.state[field] = Boolean(input.checked);
            } else {
                indexRuntime.state[field] = String(input.value ?? '');
            }
            indexRuntime.state.page = 1;
            scheduleIndexRefresh({ delay: isYear ? 300 : 0, replace: isYear });
        });
    });

    root.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        if (target.closest('[data-reset-filters]')) {
            event.preventDefault();
            event.stopPropagation();
            if (!indexRuntime) return;
            indexRuntime.state = {
                ...indexRuntime.state,
                q: '',
                status: '',
                municipality: '',
                cenro: '',
                year: '',
                missing: false,
                missingRental: false,
                tab: 'active',
                sort: 'date',
                direction: 'desc',
                page: 1,
            };
            syncIndexControls(workspaceRoot());
            applyIndexUrl({ replace: false });
            scheduleIndexRefresh({ delay: 0 });
            return;
        }

        const sortButton = target.closest('[data-sort-column]');
        if (sortButton) {
            event.preventDefault();
            if (!indexRuntime) return;
            const column = sortButton.getAttribute('data-sort-column');
            indexRuntime.state.direction = sortDirectionFor(column, indexRuntime.state.sort, indexRuntime.state.direction);
            indexRuntime.state.sort = column;
            indexRuntime.state.page = 1;
            applyIndexUrl({ replace: false });
            scheduleIndexRefresh({ delay: 0 });
        }
    });
}

function syncIndexControls(root) {
    if (!root || !indexRuntime) return;
    const state = indexRuntime.state;
    const q = root.querySelector('[data-filter-q]');
    if (q && q.value !== state.q) q.value = state.q;

    root.querySelectorAll('[data-filter-field]').forEach((input) => {
        const field = input.dataset.filterField;
        if (input.type === 'checkbox') {
            if (input.checked !== Boolean(state[field])) input.checked = Boolean(state[field]);
        } else if (input.value !== String(state[field] ?? '')) {
            input.value = String(state[field] ?? '');
        }
    });

    const chrome = renderIndexFilterChrome(state, indexRuntime.maps);
    const badgeSlot = root.querySelector('[data-filter-badge-slot]');
    if (badgeSlot) badgeSlot.innerHTML = chrome.countBadge;
    const chipsSlot = root.querySelector('[data-filter-chips-slot]');
    if (chipsSlot) chipsSlot.innerHTML = chrome.chips;
    const resetSlot = root.querySelector('[data-reset-mobile-slot]');
    if (resetSlot) resetSlot.innerHTML = chrome.mobileClear;
    const desktopSlot = root.querySelector('[data-reset-desktop-slot]');
    if (desktopSlot) desktopSlot.innerHTML = chrome.desktopClear;
}

function applyIndexUrl({ replace = true } = {}) {
    if (!indexRuntime) return;
    const url = buildIndexUrl(indexRuntime.state);
    currentSearch = url.includes('?') ? url.slice(url.indexOf('?')) : '';
    hooks.onUrlChange(url, { replace });
}

function scheduleIndexRefresh({ delay = 250, replace = true } = {}) {
    if (!indexRuntime) return;
    window.clearTimeout(indexRuntime.timer);
    indexRuntime.timer = window.setTimeout(() => {
        if (!indexRuntime || !workspaceActive) return;
        applyIndexUrl({ replace });
        refreshIndexDynamic(workspaceRoot());
    }, delay);
}

function refreshIndexDynamic(root) {
    if (!root || !indexRuntime) return;

    const state = indexRuntime.state;
    const filtered = filterAndSortRecords(indexRuntime.applications, state, indexRuntime.maps);
    const totalFiltered = filtered.length;
    const totalPages = Math.max(1, Math.ceil(totalFiltered / PER_PAGE));
    const page = Math.min(Math.max(1, Number(state.page) || 1), totalPages);
    indexRuntime.state.page = page;

    const start = (page - 1) * PER_PAGE;
    const rows = filtered.slice(start, start + PER_PAGE);

    const target = root.querySelector('[data-index-dynamic]');
    if (target) {
        target.innerHTML = renderIndexDynamic({
            rows,
            totalFiltered,
            page,
            totalPages,
            state,
            maps: indexRuntime.maps,
            conflicts: indexRuntime.conflicts,
            recordsCount: (indexRuntime.applications ?? []).length,
        });
    }

    syncIndexControls(root);
}

function renderShowRoute(root, route, context) {
    const record = context.applications.find((row) => row.public_id === route.publicId);
    if (!record) {
        formDirty = false;
        root.innerHTML = renderNotFoundView({ publicId: route.publicId });
        return;
    }

    root.innerHTML = renderShowView({
        record,
        lookups: context.lookups,
        maps: context.maps,
        conflicts: context.conflicts,
        outbox: context.outbox.filter((entry) => entry.public_id === record.public_id),
        notice: currentNotice,
    });

    wireShowActions(root, record);
}

function wireShowActions(root, record) {
    root.querySelectorAll('[data-offline-action="archive"]').forEach((button) => {
        button.addEventListener('click', async () => {
            if (record.deleted_at) return;
            if (!window.confirm('Archive this application? It will be hidden from the register but can be restored later.')) return;

            button.disabled = true;
            try {
                await queueOperation({ operation: 'archive', publicId: record.public_id, payload: {} });
                await refreshOutboxSnapshot().catch(() => {});
                registerBackgroundSync();
                await updateDashboardConflictSection();
                showToast('Application archived locally and queued for sync.', 'success');
                navigateToHref('/applications', { notice: 'Application archived locally and queued for sync.' });
            } catch (error) {
                button.disabled = false;
                showToast(error?.message ?? 'Could not archive this record locally.', 'danger');
            }
        });
    });

    root.querySelectorAll('[data-offline-action="restore"]').forEach((button) => {
        button.addEventListener('click', async () => {
            button.disabled = true;
            try {
                await queueOperation({ operation: 'restore', publicId: record.public_id, payload: {} });
                await refreshOutboxSnapshot().catch(() => {});
                registerBackgroundSync();
                await updateDashboardConflictSection();
                currentNotice = 'Application restored locally and queued for sync.';
                showToast('Application restored locally.', 'success');
                await rerenderWorkspace({ preserveNotice: true });
            } catch (error) {
                button.disabled = false;
                showToast(error?.message ?? 'Could not restore this record locally.', 'danger');
            }
        });
    });

    const statusForm = root.querySelector('form[data-status-form]');
    statusForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const submitButton = statusForm.querySelector('button[type="submit"]');
        const lookups = await getLookups().catch(() => null);
        const values = readFormValues(statusForm);
        const validation = validateStatusChangeValues(values, {
            lookups,
            currentStatusId: record.application_status_id,
            maxRemarks: 2000,
        });

        updateFormErrors(statusForm, validation.errors);
        if (Object.keys(validation.errors).length > 0) {
            statusForm.querySelector('[data-form-error-summary]')?.scrollIntoView?.({ block: 'nearest' });
            return;
        }

        if (submitButton) submitButton.disabled = true;
        try {
            await queueOperation({
                operation: 'status_change',
                publicId: record.public_id,
                payload: {
                    application_status_id: Number(validation.payload.application_status_id),
                    remarks: validation.payload.remarks ?? null,
                },
            });
            await refreshOutboxSnapshot().catch(() => {});
            registerBackgroundSync();
            currentNotice = 'Status change saved locally and queued for sync.';
            showToast('Status change saved locally and queued for sync.', 'success');
            await rerenderWorkspace({ preserveNotice: true });
        } catch (error) {
            if (submitButton) submitButton.disabled = false;
            showToast(error?.message ?? 'Could not save the status change locally.', 'danger');
        }
    });
}

function renderFormRoute(root, { creating, record = null, publicId = null }, context) {
    const resolved = record ?? (publicId ? context.applications.find((row) => row.public_id === publicId) : null);
    if (!creating && !resolved) {
        formDirty = false;
        root.innerHTML = renderNotFoundView({ publicId });
        return;
    }
    if (!creating && resolved.deleted_at) {
        formDirty = false;
        root.innerHTML = `<div class="space-y-4">
            <div class="rounded-xl border border-warning-600/25 bg-warning-50 px-4 py-3 text-sm text-ink-700">Archived applications are read-only offline. Restore the record first to edit it or change its status.</div>
            ${renderNotFoundView({ publicId: resolved.public_id, heading: 'Archived record cannot be edited offline', message: 'Open the record page to restore it before making field edits.' })}
        </div>`;
        return;
    }

    formDirty = false;
    const values = formStateFromRecord(resolved, { creating, lookups: context.lookups });
    root.innerHTML = renderFormView({
        creating,
        record: resolved,
        lookups: context.lookups,
        maps: context.maps,
        conflicts: context.conflicts.filter((item) => item.application_public_id === resolved?.public_id),
        values,
        errors: {},
    });

    wireForm(root, { creating, record: resolved, lookups: context.lookups, applications: context.applications });
}

function wireForm(root, { creating, record, lookups, applications }) {
    const form = root.querySelector('form[data-offline-form]');
    if (!form) return;

    const state = {
        values: readFormValues(form),
        saving: false,
    };
    let autoFillRental = true;
    let attemptedSubmit = false;

    const syncValuesFromDom = () => {
        state.values = { ...state.values, ...readFormValues(form) };
    };

    const refreshChrome = (errors = null) => {
        const activeErrors = errors ?? (attemptedSubmit
            ? validateApplicationValues(state.values, {
                creating,
                lookups,
                includeStatus: creating,
                partial: false,
            }).errors
            : null);
        refreshFormChrome(form, state.values, {
            lookups,
            records: applications ?? [],
            excludePublicId: creating ? null : record?.public_id,
            errors: activeErrors,
        });
    };

    refreshChrome(null);

    form.addEventListener('input', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLElement) || !target.dataset.fieldKey) return;
        formDirty = true;
        syncValuesFromDom();

        if (['total_land_area', 'market_zonal_value', 'improvement_value'].includes(target.dataset.fieldKey)) {
            autoFillRental = true;
        }
        if (target.dataset.fieldKey === 'annual_rental') {
            autoFillRental = false;
        }

        if (autoFillRental && ['total_land_area', 'market_zonal_value', 'improvement_value'].includes(target.dataset.fieldKey)) {
            const computed = computeFormRental(state.values);
            if (computed !== null) {
                state.values.annual_rental = computed;
                const annual = form.querySelector('[data-field-key="annual_rental"]');
                if (annual) annual.value = computed;
            }
        }

        refreshChrome(null);
    });

    form.addEventListener('change', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLElement) || !target.dataset.fieldKey) return;
        formDirty = true;
        syncValuesFromDom();
        refreshChrome(null);
    });

    form.querySelectorAll('[data-apply-rental]').forEach((button) => {
        button.addEventListener('click', () => {
            syncValuesFromDom();
            const computed = computeFormRental(state.values);
            if (computed === null) return;
            autoFillRental = true;
            state.values.annual_rental = computed;
            const annual = form.querySelector('[data-field-key="annual_rental"]');
            if (annual) annual.value = computed;
            formDirty = true;
            refreshChrome(null);
        });
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (state.saving) return;

        attemptedSubmit = true;
        syncValuesFromDom();
        const validation = validateApplicationValues(state.values, {
            creating,
            lookups,
            includeStatus: creating,
            partial: false,
        });
        updateFormErrors(form, validation.errors);

        if (Object.keys(validation.errors).length > 0) {
            const summary = form.querySelector('[data-form-error-summary]');
            summary?.scrollIntoView?.({ block: 'nearest' });
            return;
        }

        let payload = { ...validation.payload };
        if (!creating) {
            payload = diffUpdatePayload(payload, record);
            if (Object.keys(payload).length === 0) {
                const notice = form.querySelector('[data-form-notice]');
                if (notice) {
                    notice.hidden = false;
                    notice.textContent = 'No changes to save.';
                }
                showToast('No changes to save.', 'info');
                return;
            }
        } else if ((payload.annual_rental === undefined || payload.annual_rental === null || payload.annual_rental === '') && computeFormRental(state.values) !== null) {
            payload.annual_rental = computeFormRental(state.values);
        }

        const submitButton = form.querySelector('button[type="submit"]');
        const defaultLabel = submitButton?.textContent ?? (creating ? 'Create application' : 'Save changes');
        state.saving = true;
        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = 'Saving…';
        }

        const targetPublicId = creating ? ulid() : record.public_id;
        try {
            await queueOperation({
                operation: creating ? 'create' : 'update',
                publicId: targetPublicId,
                payload,
            });
            formDirty = false;
            await refreshOutboxSnapshot().catch(() => {});
            registerBackgroundSync();
            await updateDashboardConflictSection();
            const savedNotice = creating
                ? 'Application saved on this device and queued for sync.'
                : 'Changes saved on this device and queued for sync.';
            showToast(savedNotice, 'success');
            navigateToHref(`/applications/${targetPublicId}`, { notice: savedNotice });
        } catch (error) {
            state.saving = false;
            formDirty = true;
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.textContent = defaultLabel;
            }
            const notice = form.querySelector('[data-form-notice]');
            if (notice) {
                notice.hidden = false;
                notice.textContent = error?.message ?? 'Could not save this record locally.';
            }
            showToast(error?.message ?? 'Could not save this record locally.', 'danger');
        }
    });
}

export {
    openSyncModal,
    openConflictModal,
    closeOfflineModals,
    isModalOpen,
    refreshOpenModalIfSafe,
    updateDashboardConflictSection,
    showToast,
};
