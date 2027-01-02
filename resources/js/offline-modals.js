/**
 * Sync/device settings modal and side-by-side conflict review modal.
 */
import {
    allApplications,
    allConflicts,
    allOutbox,
    getLookups,
    getMeta,
} from './offline-db.js';
import {
    discardOutboxEntryById,
    defaultDeviceName,
    defaultPlatform,
    refreshDevice,
    registerDevice,
    renameDevice,
    resolveConflict,
    retryRejectedOperationById,
    revokeDevice,
    sync,
    syncState,
} from './offline-sync.js';
import {
    APPLICATION_FIELDS,
    APPLICATION_FIELD_KEYS,
    esc,
    fmtDateTime,
    fmtText,
    formatFieldValue,
    icon,
    isBlank,
    lookupMaps,
    selectClasses,
    statusBadge,
} from './offline-ui.js';
import {
    computeFormRental,
    readFormValues,
    refreshFormChrome,
    renderApplicationFormFields,
    updateFormErrors,
    validateApplicationValues,
    validateStatusChangeValues,
} from './offline-forms.js';
import {
    closeOfflineModals,
    errorBoxHtml,
    errorMessagesFrom,
    getActiveModal,
    isModalOpen,
    openModalShell,
    setModalBody,
    setModalBusy,
    showToast,
} from './offline-modals-core.js';

let hooks = {
    onAfterMutation: async () => {},
};

export function configureOfflineModals(nextHooks = {}) {
    hooks = { ...hooks, ...nextHooks };
}

function operationLabel(operation) {
    return {
        create: 'Create application',
        update: 'Edit application',
        archive: 'Archive application',
        restore: 'Restore application',
        status_change: 'Change status',
    }[operation] ?? String(operation ?? 'Change');
}

function operationBadge(operation) {
    const tones = {
        create: 'bg-success-50 text-success-600 ring-success-600/20',
        update: 'bg-parchment-100 text-penro-800 ring-line-300',
        archive: 'bg-warning-50 text-warning-600 ring-warning-600/20',
        restore: 'bg-success-50 text-success-600 ring-success-600/20',
        status_change: 'bg-gold-500/15 text-gold-600 ring-gold-600/25',
    };
    const tone = tones[operation] ?? 'bg-parchment-100 text-penro-800 ring-line-300';
    return `<span class="inline-flex items-center rounded-full px-2 py-0.5 text-[0.65rem] font-semibold ring-1 ring-inset ${tone}">${esc(operationLabel(operation))}</span>`;
}

function flattenErrors(error) {
    const messages = [];
    const bag = error?.errors ?? error?.payload?.errors;
    if (bag && typeof bag === 'object') {
        for (const value of Object.values(bag)) {
            if (Array.isArray(value)) messages.push(...value.filter(Boolean));
            else if (value) messages.push(String(value));
        }
    }
    if (messages.length === 0 && error?.message) messages.push(error.message);
    if (messages.length === 0) messages.push('The request could not be completed.');
    return [...new Set(messages.map(String))];
}

function buildNumberIndex(records) {
    const map = new Map();
    for (const row of records ?? []) {
        if (!row?.public_id) continue;
        map.set(row.public_id, row.application_number ?? row.public_id);
    }
    return map;
}

export async function openSyncModal() {
    openModalShell({
        kind: 'sync',
        title: 'Sync & device',
        eyebrow: 'Offline sync',
        maxWidth: 'max-w-4xl',
        bodyHtml: '<p class="text-sm text-ink-500">Loading sync status…</p>',
    });
    await renderSyncModal();
}

export async function renderSyncModal({ busy = false, errorMessages = [], notice = null } = {}) {
    if (!isModalOpen() || getActiveModal()?.kind !== 'sync') return;

    const [conflicts, outbox, allApps, lookups, lastSyncAt] = await Promise.all([
        allConflicts().catch(() => []),
        allOutbox().catch(() => []),
        allApplications().catch(() => []),
        getLookups().catch(() => null),
        getMeta('last_sync_at', null),
    ]);
    const maps = lookupMaps(lookups);
    const appName = buildNumberIndex(allApps);
    const state = syncState();
    const openConflicts = conflicts.filter((row) => row.status !== 'resolved');
    const rejectedOutbox = outbox.filter((row) => row.status === 'rejected');
    const pendingOutbox = outbox.filter((row) => row.status !== 'rejected');

    const device = state.device;
    const defaultName = device?.name ?? await defaultDeviceName().catch(() => 'Field device');

    const summary = state.lastSummary
        ? `Last sync: pushed ${state.lastSummary.pushed ?? 0}, conflicts ${state.lastSummary.conflicts ?? 0}, rejected ${state.lastSummary.rejected ?? 0}, pulled ${state.lastSummary.pulled ?? 0}.`
        : null;

    const statusLine = !state.online
        ? { tone: 'warning', text: 'This device is offline. Local changes are safe and will sync when a connection is available.' }
        : state.serverReachable === false
            ? { tone: 'warning', text: 'The server is currently unreachable. Local changes are safe on this device.' }
            : state.syncing
                ? { tone: 'info', text: 'Syncing now…' }
                : { tone: 'success', text: 'Online. Pending changes will sync automatically and can also be synced manually.' };

    const statusToneClasses = {
        success: 'border-success-600/20 bg-success-50 text-ink-700',
        warning: 'border-warning-600/25 bg-warning-50 text-ink-700',
        info: 'border-penro-800/20 bg-parchment-50 text-ink-700',
        danger: 'border-danger-600/25 bg-danger-50 text-ink-700',
    };

    const deviceSection = device
        ? `<div class="rounded-2xl border border-line-200 bg-white p-4 sm:p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-penro-900">Registered device</h3>
                    <p class="mt-0.5 text-xs text-ink-500">The sync token stays in an HttpOnly cookie and is never stored in browser storage.</p>
                </div>
                <span class="inline-flex items-center rounded-full bg-success-50 px-2.5 py-1 text-[0.68rem] font-semibold text-success-600 ring-1 ring-inset ring-success-600/20">Active</span>
            </div>
            <dl class="mt-4 grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-4">
                <div><dt class="text-ink-500">Device name</dt><dd class="mt-0.5 font-medium text-ink-800">${esc(device.name ?? '—')}</dd></div>
                <div><dt class="text-ink-500">Platform</dt><dd class="mt-0.5 font-medium text-ink-800">${esc(device.platform ?? '—')}</dd></div>
                <div><dt class="text-ink-500">Last sync</dt><dd class="mt-0.5 font-medium text-ink-800">${esc(fmtDateTime(state.lastSyncAt ?? lastSyncAt ?? device.last_sync_at))}</dd></div>
                <div><dt class="text-ink-500">Last seen</dt><dd class="mt-0.5 font-medium text-ink-800">${esc(fmtDateTime(device.last_seen_at))}</dd></div>
            </dl>
            <form data-rename-device-form class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-end">
                <label class="min-w-0 flex-1">
                    <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Rename this device</span>
                    <input type="text" name="device_name" value="${esc(device.name ?? '')}" maxlength="100" class="block w-full rounded-lg border border-line-300 bg-white px-3 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15" ${busy ? 'disabled' : ''} />
                </label>
                <button type="submit" class="inline-flex items-center justify-center rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-penro-900 transition hover:border-penro-800/30 disabled:cursor-not-allowed disabled:opacity-60" ${busy ? 'disabled' : ''}>Save name</button>
            </form>
        </div>`
        : `<div class="rounded-2xl border border-warning-600/25 bg-warning-50/60 p-4 sm:p-5">
            <h3 class="text-sm font-semibold text-penro-900">Register this device</h3>
            <p class="mt-1 text-xs leading-relaxed text-ink-600">Registering creates a device-scoped sync credential in an HttpOnly cookie. You must be signed in and online. Local changes can be created before registration, but they will only push after this device is registered.</p>
            <form data-register-device-form class="mt-4 space-y-3">
                <label class="block">
                    <span class="mb-1 block text-[0.68rem] font-medium uppercase tracking-wide text-ink-500">Device name</span>
                    <input type="text" name="device_name" value="${esc(defaultName)}" maxlength="100" required class="block w-full rounded-lg border border-line-300 bg-white px-3 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15" ${busy || !state.online ? 'disabled' : ''} />
                </label>
                <p class="text-[0.68rem] text-ink-500">Platform: ${esc(defaultPlatform())}</p>
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800 disabled:cursor-not-allowed disabled:opacity-60" ${busy || !state.online ? 'disabled' : ''}>${icon('smartphone', 14)}Register device</button>
                ${!state.online ? '<p class="text-xs text-warning-600">Reconnect to register this device.</p>' : ''}
            </form>
        </div>`;

    const rejectedHtml = rejectedOutbox.length === 0
        ? '<p class="mt-3 text-xs text-ink-500">No rejected changes.</p>'
        : `<ul class="mt-3 space-y-3">${rejectedOutbox.map((entry) => {
            const record = allApps.find((row) => row.public_id === entry.public_id);
            const name = appName.get(entry.public_id) ?? entry.public_id;
            const payloadPreview = Object.entries(entry.payload ?? {}).slice(0, 4).map(([key, value]) => {
                const field = APPLICATION_FIELDS.find((item) => item.key === key);
                const label = field?.label ?? key;
                const formatted = field ? formatFieldValue(field, value, maps) : esc(String(value ?? '—'));
                return `<li><span class="text-ink-500">${esc(label)}:</span> <span class="text-ink-700">${formatted}</span></li>`;
            }).join('');
            const errors = entry.errors && typeof entry.errors === 'object'
                ? Object.values(entry.errors).flatMap((list) => (Array.isArray(list) ? list.map(String) : [String(list)]))
                : (Array.isArray(entry.errors) ? entry.errors : []);

            return `<li class="rounded-xl border border-danger-600/20 bg-danger-50/40 p-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-penro-900">${esc(name)}</p>
                        <p class="mt-0.5 text-[0.68rem] text-ink-500">${esc(operationLabel(entry.operation))} &middot; ${esc(fmtDateTime(entry.created_at))}</p>
                    </div>
                    ${operationBadge(entry.operation)}
                </div>
                <p class="mt-2 text-xs leading-relaxed text-danger-600">${esc(entry.last_error ?? 'The server rejected this change.')}</p>
                ${errors.length > 0 ? `<ul class="mt-1.5 list-disc space-y-0.5 pl-4 text-[0.68rem] text-ink-600">${errors.map((e) => `<li>${esc(e)}</li>`).join('')}</ul>` : ''}
                ${payloadPreview ? `<ul class="mt-2 space-y-0.5 text-[0.68rem]">${payloadPreview}</ul>` : ''}
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button type="button" data-retry-outbox="${esc(entry.id)}" class="inline-flex items-center gap-1 rounded-lg bg-penro-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-penro-800 disabled:opacity-60" ${busy ? 'disabled' : ''}>Retry</button>
                    ${record && !record.deleted_at ? `<a href="/applications/${esc(entry.public_id)}/edit" class="inline-flex items-center gap-1 rounded-lg border border-line-300 bg-white px-3 py-1.5 text-xs font-semibold text-penro-900 transition hover:border-penro-800/30">Edit record</a>` : ''}
                    <button type="button" data-discard-outbox="${esc(entry.id)}" class="inline-flex items-center gap-1 rounded-lg border border-danger-600/25 bg-white px-3 py-1.5 text-xs font-semibold text-danger-600 transition hover:bg-danger-50 disabled:opacity-60" ${busy ? 'disabled' : ''}>Discard</button>
                </div>
            </li>`;
        }).join('')}</ul>`;

    const conflictsHtml = openConflicts.length === 0
        ? '<p class="mt-3 text-xs text-ink-500">No open conflicts on this device.</p>'
        : `<ul class="mt-3 space-y-2">${openConflicts.map((conflict) => {
            const name = conflict.server_payload?.application_number
                ?? conflict.local_payload?.payload?.application_number
                ?? appName.get(conflict.application_public_id)
                ?? conflict.application_public_id
                ?? 'Application';
            const op = conflict.local_payload?.operation ?? 'update';
            return `<li class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line-200 bg-white px-3.5 py-3">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-penro-900">${esc(name)}</p>
                    <p class="mt-0.5 text-[0.68rem] text-ink-500">${esc(operationLabel(op))} &middot; Base v${Number(conflict.base_version) || 0} vs server v${Number(conflict.server_version) || 0} &middot; ${esc(fmtDateTime(conflict.created_at))}</p>
                </div>
                <button type="button" data-review-conflict="${esc(conflict.public_id)}" class="inline-flex items-center gap-1 rounded-lg bg-penro-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-penro-800 disabled:opacity-60" ${busy ? 'disabled' : ''}>Review</button>
            </li>`;
        }).join('')}</ul>`;

    const html = `<div class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-line-200 bg-white p-4 sm:p-5">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="inline-flex items-center rounded-full px-2.5 py-1 font-semibold ${statusToneClasses[statusLine.tone]}">${statusLine.text}</span>
                    ${state.error ? '' : ''}
                </div>
                <dl class="mt-3 grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
                    <div><dt class="text-ink-500">Pending changes</dt><dd class="mt-0.5 text-base font-semibold tabular-nums text-penro-900">${pendingOutbox.length}</dd></div>
                    <div><dt class="text-ink-500">Needs correction</dt><dd class="mt-0.5 text-base font-semibold tabular-nums ${rejectedOutbox.length > 0 ? 'text-danger-600' : 'text-penro-900'}">${rejectedOutbox.length}</dd></div>
                    <div><dt class="text-ink-500">Open conflicts</dt><dd class="mt-0.5 text-base font-semibold tabular-nums ${openConflicts.length > 0 ? 'text-warning-600' : 'text-penro-900'}">${openConflicts.length}</dd></div>
                    <div><dt class="text-ink-500">Last sync</dt><dd class="mt-0.5 font-medium text-ink-800">${esc(fmtDateTime(state.lastSyncAt ?? lastSyncAt))}</dd></div>
                </dl>
                ${summary ? `<p class="mt-2 text-[0.68rem] text-ink-500">${esc(summary)}</p>` : ''}
                ${state.nextRetryAt ? `<p class="mt-1 text-[0.68rem] text-ink-500">Automatic retry scheduled: ${esc(fmtDateTime(state.nextRetryAt))}.</p>` : ''}
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" data-sync-now class="inline-flex items-center gap-1.5 rounded-xl bg-penro-900 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800 disabled:cursor-not-allowed disabled:opacity-60" ${busy || state.syncing || !state.online ? 'disabled' : ''}>${icon('refresh-cw', 14)}${state.syncing ? 'Syncing…' : 'Sync now'}</button>
                <button type="button" data-refresh-device class="inline-flex items-center gap-1.5 rounded-xl border border-line-300 bg-white px-3.5 py-2 text-sm font-semibold text-penro-900 transition hover:border-penro-800/30 disabled:cursor-not-allowed disabled:opacity-60" ${busy || !state.online ? 'disabled' : ''}>Refresh device</button>
            </div>
        </div>

        ${state.error ? `<div class="rounded-xl border border-danger-600/25 bg-danger-50 px-4 py-3 text-sm text-danger-600" role="alert">${esc(state.error)}</div>` : ''}
        ${state.notice ? `<div class="rounded-xl border border-penro-800/15 bg-parchment-50 px-4 py-3 text-sm text-ink-700">${esc(state.notice)}</div>` : ''}
        ${notice ? `<div class="rounded-xl border border-success-600/20 bg-success-50 px-4 py-3 text-sm text-ink-700">${esc(notice)}</div>` : ''}
        ${errorMessages.length > 0 ? errorBoxHtml(errorMessages) : ''}

        ${deviceSection}

        <section class="rounded-2xl border border-line-200 bg-white p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-penro-900">Rejected changes</h3>
                    <p class="mt-0.5 text-xs text-ink-500">Validation-rejected changes stay here until you correct or discard them. They are not retried automatically.</p>
                </div>
            </div>
            ${rejectedHtml}
        </section>

        <section class="rounded-2xl border border-line-200 bg-white p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-penro-900">Open conflicts</h3>
                    <p class="mt-0.5 text-xs text-ink-500">Conflicts never overwrite server data. Compare the server version and your local change, then choose server, local, or a manual merge.</p>
                </div>
            </div>
            ${conflictsHtml}
        </section>

        ${device ? `<section class="rounded-2xl border border-danger-600/20 bg-white p-4 sm:p-5">
            <h3 class="text-sm font-semibold text-danger-600">Revoke this device</h3>
            <p class="mt-1 text-xs leading-relaxed text-ink-600">Revoking removes this device's server access and clears local offline data, cached pages, and unsynced changes on this device. Use this on shared or lost devices.</p>
            <button type="button" data-revoke-device class="mt-3 inline-flex items-center gap-1.5 rounded-xl border border-danger-600/30 bg-white px-4 py-2 text-sm font-semibold text-danger-600 transition hover:bg-danger-50 disabled:cursor-not-allowed disabled:opacity-60" ${busy ? 'disabled' : ''}>${icon('trash', 14)}Revoke device &amp; clear local data</button>
        </section>` : ''}
    </div>`;

    setModalBody(html, { preserveScroll: true });
    bindSyncModalHandlers();
}

function bindSyncModalHandlers() {
    const root = document.getElementById('offline-modal-root');
    if (!root) return;

    root.querySelector('[data-sync-now]')?.addEventListener('click', async () => {
        setModalBusy(true);
        try {
            await sync({ manual: true });
            await renderSyncModal();
            await hooks.onAfterMutation();
        } catch (error) {
            await renderSyncModal({ errorMessages: flattenErrors(error) });
        } finally {
            setModalBusy(false);
        }
    });

    root.querySelector('[data-refresh-device]')?.addEventListener('click', async () => {
        setModalBusy(true);
        try {
            await refreshDevice();
            await renderSyncModal({ notice: 'Device status refreshed.' });
        } catch (error) {
            await renderSyncModal({ errorMessages: flattenErrors(error) });
        } finally {
            setModalBusy(false);
        }
    });

    root.querySelector('[data-register-device-form]')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const name = new FormData(form).get('device_name');
        setModalBusy(true);
        try {
            await registerDevice(name, defaultPlatform());
            await sync({ manual: true });
            await renderSyncModal({ notice: 'Device registered. Sync started.' });
            showToast('Device registered and sync started.', 'success');
            await hooks.onAfterMutation();
        } catch (error) {
            await renderSyncModal({ errorMessages: flattenErrors(error) });
        } finally {
            setModalBusy(false);
        }
    });

    root.querySelector('[data-rename-device-form]')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const name = new FormData(event.currentTarget).get('device_name');
        setModalBusy(true);
        try {
            await renameDevice(name);
            await renderSyncModal({ notice: 'Device name updated.' });
        } catch (error) {
            await renderSyncModal({ errorMessages: flattenErrors(error) });
        } finally {
            setModalBusy(false);
        }
    });

    root.querySelector('[data-revoke-device]')?.addEventListener('click', async () => {
        const state = syncState();
        const pending = state.pending ?? 0;
        const conflicts = state.conflicts ?? 0;
        const confirmed = window.confirm(`Revoke this device and clear local offline data on this device?\n\nThis will remove the device's server access and delete cached records, cached pages, and unsynced changes/conflicts stored here.\n\nPending unsynced changes: ${pending}\nOpen conflicts: ${conflicts}`);
        if (!confirmed) return;
        setModalBusy(true);
        try {
            await revokeDevice();
            closeOfflineModals({ force: true });
            showToast('Device revoked and local offline data cleared.', 'warning', 7000);
            await hooks.onAfterMutation();
        } catch (error) {
            await renderSyncModal({ errorMessages: flattenErrors(error) });
            setModalBusy(false);
        }
    });

    root.querySelectorAll('[data-retry-outbox]').forEach((button) => {
        button.addEventListener('click', async () => {
            const id = button.getAttribute('data-retry-outbox');
            setModalBusy(true);
            try {
                await retryRejectedOperationById(id);
                await renderSyncModal({ notice: 'Change queued for retry.' });
                await hooks.onAfterMutation();
            } catch (error) {
                await renderSyncModal({ errorMessages: flattenErrors(error) });
            } finally {
                setModalBusy(false);
            }
        });
    });

    root.querySelectorAll('[data-discard-outbox]').forEach((button) => {
        button.addEventListener('click', async () => {
            const id = button.getAttribute('data-discard-outbox');
            const confirmed = window.confirm('Discard this rejected local change?\n\nIf this was a never-synced new record, the local record will be removed from this device. This cannot be undone.');
            if (!confirmed) return;
            setModalBusy(true);
            try {
                await discardOutboxEntryById(id);
                await renderSyncModal({ notice: 'Rejected local change discarded.' });
                await hooks.onAfterMutation();
            } catch (error) {
                await renderSyncModal({ errorMessages: flattenErrors(error) });
            } finally {
                setModalBusy(false);
            }
        });
    });

    root.querySelectorAll('[data-review-conflict]').forEach((button) => {
        button.addEventListener('click', async () => {
            const conflictId = button.getAttribute('data-review-conflict');
            if (conflictId) {
                await openConflictModal(conflictId);
            }
        });
    });
}
function normalizeForCompare(field, value) {
    if (value === null || value === undefined || value === '') return null;
    if (field.kind === 'number' || field.kind === 'money' || field.kind === 'year' || field.kind === 'municipality' || field.kind === 'barangay' || field.kind === 'cenro') {
        const n = Number(value);
        return Number.isFinite(n) ? n : String(value);
    }
    return String(value).trim();
}

function renderConflictRows({ op, localPayload, serverPayload, maps }) {
    if (op === 'status_change') {
        const rows = [
            {
                label: 'Status',
                server: statusBadge(maps.statusName(serverPayload?.application_status_id)),
                local: statusBadge(maps.statusName(localPayload?.application_status_id)),
                changed: Number(localPayload?.application_status_id) !== Number(serverPayload?.application_status_id),
            },
            {
                label: 'Status remarks',
                server: esc(isBlank(serverPayload?.remarks) ? '—' : serverPayload.remarks),
                local: esc(isBlank(localPayload?.remarks) ? '—' : localPayload.remarks),
                changed: String(localPayload?.remarks ?? '') !== String(serverPayload?.remarks ?? ''),
            },
        ];
        return rows.map((row) => rowHtml(row)).join('');
    }

    if (op === 'archive' || op === 'restore') {
        const serverState = serverPayload?.deleted_at
            ? `Archived (${esc(fmtDateTime(serverPayload.deleted_at))})`
            : 'Active';
        const localState = op === 'archive' ? 'Archive requested' : 'Restore to active requested';
        return rowHtml({ label: 'Record state', server: serverState, local: esc(localState), changed: true })
            + rowHtml({
                label: 'Application number',
                server: formatFieldValue(APPLICATION_FIELDS.find((item) => item.key === 'application_number'), serverPayload?.application_number, maps),
                local: formatFieldValue(APPLICATION_FIELDS.find((item) => item.key === 'application_number'), serverPayload?.application_number, maps),
                changed: false,
            });
    }

    const keys = APPLICATION_FIELD_KEYS.filter((key) => {
        if (key === 'application_status_id') return false;
        const field = APPLICATION_FIELDS.find((item) => item.key === key);
        if (!field) return false;
        return Object.prototype.hasOwnProperty.call(localPayload ?? {}, key);
    });

    // Also surface status as read-only context if the local op didn't include it but server differs from local payload's implicit value.
    const statusRow = (op === 'update' || op === 'create') && Number(serverPayload?.application_status_id) !== Number(localPayload?.application_status_id) && Object.prototype.hasOwnProperty.call(localPayload ?? {}, 'application_status_id')
        ? rowHtml({
            label: 'Status (read-only context)',
            server: statusBadge(maps.statusName(serverPayload?.application_status_id)),
            local: `${statusBadge(maps.statusName(localPayload?.application_status_id))}<p class="mt-1 text-[0.65rem] text-ink-500">Status changes are not applied by update conflicts. Use a status change conflict or the record page.</p>`,
            changed: true,
        })
        : '';

    const rows = keys.map((key) => {
        const field = APPLICATION_FIELDS.find((item) => item.key === key);
        const changed = normalizeForCompare(field, localPayload?.[key]) !== normalizeForCompare(field, serverPayload?.[key]);
        return rowHtml({
            label: field?.label ?? key,
            server: formatFieldValue(field, serverPayload?.[key], maps),
            local: formatFieldValue(field, localPayload?.[key], maps),
            changed,
        });
    }).join('');

    return statusRow + rows || '<tr><td colspan="3" class="px-3 py-4 text-sm text-ink-500">No differing fields were found in this conflict payload.</td></tr>';
}

function rowHtml({ label, server, local, changed }) {
    const changedBadge = changed ? '<span class="ml-1 inline-flex rounded-full bg-warning-50 px-1.5 py-0.5 text-[0.6rem] font-semibold text-warning-600 ring-1 ring-inset ring-warning-600/20">Different</span>' : '';
    return `<tr class="${changed ? 'bg-warning-50/30' : ''}">
        <th scope="row" class="whitespace-normal px-3 py-2.5 text-left align-top text-xs font-semibold text-ink-700">${esc(label)}${changedBadge}</th>
        <td class="whitespace-normal px-3 py-2.5 align-top text-xs text-ink-700">${server}</td>
        <td class="whitespace-normal px-3 py-2.5 align-top text-xs text-ink-700">${local}</td>
    </tr>`;
}

function renderMergeEditor({ op, localPayload, serverPayload, lookups, maps }) {
    if (op === 'status_change') {
        const statuses = [...(lookups?.statuses ?? [])].sort((a, b) => Number(a.sort_order) - Number(b.sort_order));
        const selected = localPayload?.application_status_id ?? serverPayload?.application_status_id ?? '';
        const remarks = localPayload?.remarks ?? '';
        return `<form data-merge-form class="mt-4 space-y-4 rounded-xl border border-line-200 bg-white p-4">
            <p class="text-sm font-semibold text-penro-900">Manual merge (status change)</p>
            <p class="text-xs text-ink-500">Choose the final status and remarks to record as a resolved status change. Status history remains append-only.</p>
            <div data-form-error-summary hidden class="rounded-xl border border-danger-600/25 bg-danger-50 px-3 py-2.5" role="alert"></div>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-ink-700">Status <span class="text-danger-600">*</span></span>
                <select name="application_status_id" data-field-key="application_status_id" class="${selectClasses}">
                    <option value="">Select a status</option>
                    ${statuses.map((status) => `<option value="${esc(status.id)}"${Number(status.id) === Number(selected) ? ' selected' : ''}>${esc(status.name)}</option>`).join('')}
                </select>
                <p data-field-error="application_status_id" class="mt-1 hidden text-xs font-medium text-danger-600"></p>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-ink-700">Status remarks</span>
                <textarea name="remarks" data-field-key="status_remarks" rows="3" maxlength="2000" class="block w-full rounded-lg border border-line-300 bg-white px-3 py-2 text-sm text-ink-900 shadow-sm outline-none transition focus:border-penro-800 focus:ring-2 focus:ring-penro-800/15">${esc(remarks ?? '')}</textarea>
                <p data-field-error="status_remarks" class="mt-1 hidden text-xs font-medium text-danger-600"></p>
            </label>
            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-penro-800 disabled:opacity-60">Apply merged resolution</button>
            </div>
        </form>`;
    }

    // update/create merge: editable application fields, prefilled from local then server fallback.
    const initial = {};
    for (const field of APPLICATION_FIELDS) {
        const key = field.key;
        const localHas = localPayload && Object.prototype.hasOwnProperty.call(localPayload, key);
        initial[key] = localHas ? localPayload[key] : serverPayload?.[key];
        if (initial[key] === null || initial[key] === undefined) initial[key] = '';
        else initial[key] = String(initial[key]);
    }
    if (initial.application_type === '') initial.application_type = '';

    return `<form data-merge-form class="mt-4 space-y-4 rounded-xl border border-line-200 bg-white p-4">
        <div>
            <p class="text-sm font-semibold text-penro-900">Manual merge</p>
            <p class="mt-0.5 text-xs text-ink-500">Edit the final field values to keep. This sends only application fields (status is not changed by merged updates). The merged values are validated by the same server rules.</p>
        </div>
        <div data-form-error-summary hidden class="rounded-xl border border-danger-600/25 bg-danger-50 px-3 py-2.5" role="alert"></div>
        <div class="space-y-4">${renderApplicationFormFields(initial, { creating: false, lookups, errors: {}, idPrefix: 'merge', compact: true })}</div>
        <div class="flex flex-wrap items-center gap-2 border-t border-line-200 pt-3">
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-penro-800 disabled:opacity-60">Apply merged resolution</button>
            <p class="text-[0.68rem] text-ink-500">Uses the current server version as the base after you review it.</p>
        </div>
    </form>`;
}

export async function openConflictModal(conflictPublicId, { force = false } = {}) {
    if (!force && isModalOpen() && getActiveModal()?.kind === 'conflict' && getActiveModal()?.conflictId === conflictPublicId) {
        return;
    }
    openModalShell({
        kind: 'conflict',
        title: 'Review sync conflict',
        eyebrow: 'Side-by-side conflict resolution',
        maxWidth: 'max-w-6xl',
        bodyHtml: '<p class="text-sm text-ink-500">Loading conflict…</p>',
    });
    const active = getActiveModal();
    if (active) active.conflictId = conflictPublicId;
    await renderConflictModal(conflictPublicId, { allowSyncRetry: true });
}

export async function renderConflictModal(conflictPublicId, { errorMessages = [], staleMessage = null, busy = false, allowSyncRetry = false } = {}) {
    if (!isModalOpen() || getActiveModal()?.kind !== 'conflict') return;
    const active = getActiveModal();
    if (active) active.conflictId = conflictPublicId;

    let [conflicts, lookups] = await Promise.all([
        allConflicts().catch(() => []),
        getLookups().catch(() => null),
    ]);
    let maps = lookupMaps(lookups);
    let conflict = conflicts.find((item) => item.public_id === conflictPublicId);

    if (!conflict && allowSyncRetry) {
        try {
            await sync({ manual: true });
        } catch {
            // Continue with local cache; sync errors are surfaced in sync state/UI.
        }
        conflicts = await allConflicts().catch(() => []);
        conflict = conflicts.find((item) => item.public_id === conflictPublicId);
    }

    if (!conflict) {
        const publicId = String(conflictPublicId ?? '');
        const relatedRecord = (await allApplications().catch(() => [])).find((row) => row.sync_conflict_public_id === publicId || row.public_id === publicId);
        setModalBody(`<div class="space-y-4">
            <div class="rounded-xl border border-line-200 bg-white px-4 py-6 text-center text-sm text-ink-600">
                <p class="font-semibold text-penro-900">This conflict is not available on this device.</p>
                <p class="mt-2 text-xs leading-relaxed text-ink-500">Conflict review is available only on the device that originally pushed the conflicting change. If this link came from the dashboard on another device, open Sync &amp; device on that device to resolve it.</p>
                ${relatedRecord?.public_id ? `<p class="mt-3"><a href="/applications/${esc(relatedRecord.public_id)}" class="font-medium text-penro-800 underline underline-offset-2">Open application record</a></p>` : ''}
            </div>
            <div class="flex justify-end"><button type="button" data-open-sync class="inline-flex items-center rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-penro-900">Open sync settings</button></div>
        </div>`);
        document.getElementById('offline-modal-root')?.querySelector('[data-open-sync]')?.addEventListener('click', () => { void openSyncModal(); });
        return;
    }

    const op = conflict.local_payload?.operation ?? 'update';
    const localPayload = conflict.local_payload?.payload ?? {};
    const serverPayload = conflict.server_payload ?? {};
    const appName = serverPayload.application_number ?? localPayload.application_number ?? conflict.application_public_id ?? 'Application';
    const canMerge = ['update', 'create', 'status_change'].includes(op);
    const showLocal = op !== 'status_change' || localPayload.application_status_id !== null && localPayload.application_status_id !== undefined;
    const mergeEditor = canMerge ? renderMergeEditor({ op, localPayload, serverPayload, lookups, maps }) : '';

    const opDescription = {
        archive: 'Local change requested archiving this record. Keeping the server version leaves the record unchanged on the server. Applying local archive will archive the current server record (or only bump its version if it is already archived).',
        restore: 'Local change requested restoring this archived record. Keeping the server version leaves the record unchanged on the server. Applying local restore will restore the current server record (or only bump its version if it is already active).',
        status_change: 'Local change requested a status change. Status history stays append-only; resolving will record one status change (or only bump version if the server is already at that status).',
        update: 'Local change edited record fields. Keeping the server version discards only this conflicting local change; other non-conflicting queued changes may still sync.',
        create: 'A server record already exists for this public ID with a different version. Keeping server leaves it unchanged; local or merged resolutions apply non-status field values to that existing server record (status is never changed here).',
    }[op] ?? 'Review both versions and choose an explicit resolution.';

    const localButtonLabel = op === 'archive' ? 'Apply local archive'
        : op === 'restore' ? 'Apply local restore'
            : op === 'status_change' ? 'Apply local status change'
                : 'Use local version';

    const staleBanner = staleMessage
        ? `<div class="rounded-xl border border-warning-600/30 bg-warning-50 px-4 py-3 text-sm text-ink-800" role="alert">
            <p class="font-semibold text-warning-700">Server version changed while this conflict was open</p>
            <p class="mt-1 text-xs leading-relaxed">${esc(staleMessage)}</p>
        </div>`
        : '';

    const body = `<div class="space-y-4">
        ${staleBanner}
        ${errorMessages.length > 0 ? errorBoxHtml(errorMessages) : ''}

        <div class="flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-line-200 bg-white p-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-sm font-semibold text-penro-900">${esc(appName)}</p>
                    ${operationBadge(op)}
                </div>
                <p class="mt-1 text-xs text-ink-500">Conflict ID <span class="font-mono">${esc(conflict.public_id)}</span></p>
                <p class="mt-0.5 text-xs text-ink-500">Server v${Number(conflict.server_version) || 0} (current) vs local base v${Number(conflict.base_version ?? conflict.local_payload?.base_version) || 0}</p>
            </div>
            <button type="button" data-open-sync class="inline-flex items-center gap-1 rounded-lg border border-line-300 bg-white px-3 py-1.5 text-xs font-semibold text-penro-900 transition hover:border-penro-800/30">Back to sync settings</button>
        </div>

        <div class="rounded-xl border border-penro-800/15 bg-parchment-50 px-4 py-3 text-xs leading-relaxed text-ink-700">
            <p class="font-semibold text-penro-900">What happened</p>
            <p class="mt-1">${esc(opDescription)}</p>
            ${op === 'status_change' ? `<p class="mt-2"><span class="font-medium">Local requested status:</span> ${esc(maps.statusName(localPayload?.application_status_id) ?? 'Unknown')} ${!isBlank(localPayload?.remarks) ? ` · Remarks: ${esc(localPayload.remarks)}` : '· No remarks'}</p><p class="mt-0.5"><span class="font-medium">Current server status:</span> ${esc(maps.statusName(serverPayload?.application_status_id) ?? 'Unknown')}</p>` : ''}
        </div>

        <div class="overflow-x-auto rounded-2xl border border-line-200 bg-white">
            <table class="min-w-full divide-y divide-line-200 text-sm">
                <thead class="bg-parchment-50 text-left text-[0.68rem] uppercase tracking-[0.12em] text-ink-500">
                    <tr>
                        <th scope="col" class="px-3 py-2.5 font-semibold">Field</th>
                        <th scope="col" class="px-3 py-2.5 font-semibold">Server (current)</th>
                        <th scope="col" class="px-3 py-2.5 font-semibold">Local change</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line-200 bg-white">
                    ${renderConflictRows({ op, localPayload, serverPayload, maps })}
                </tbody>
            </table>
        </div>

        <div class="rounded-2xl border border-line-200 bg-white p-4">
            <p class="text-sm font-semibold text-penro-900">Choose a resolution</p>
            <p class="mt-1 text-xs leading-relaxed text-ink-500">This action is explicit. "Keep server" discards only this conflicting local change and leaves the server record unchanged. "Use local" applies the local change against the currently shown server version. Manual merge lets you choose final values.</p>
            <div class="mt-4 flex flex-wrap items-center gap-2">
                <button type="button" data-resolve-choice="server" class="inline-flex items-center gap-2 rounded-xl border border-line-300 bg-white px-4 py-2 text-sm font-semibold text-penro-900 transition hover:border-penro-800/30 disabled:opacity-60" ${busy ? 'disabled' : ''}>Keep server version</button>
                ${showLocal ? `<button type="button" data-resolve-choice="local" class="inline-flex items-center gap-2 rounded-xl border border-warning-600/30 bg-warning-50 px-4 py-2 text-sm font-semibold text-warning-700 transition hover:bg-warning-100 disabled:opacity-60" ${busy ? 'disabled' : ''}>${esc(localButtonLabel)}</button>` : ''}
                ${canMerge ? `<button type="button" data-toggle-merge class="inline-flex items-center gap-2 rounded-xl bg-penro-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-penro-800 disabled:opacity-60" ${busy ? 'disabled' : ''}>Merge manually</button>` : ''}
            </div>
            <div data-merge-panel class="hidden">${mergeEditor}</div>
        </div>
    </div>`;

    setModalBody(body, { preserveScroll: true });
    bindConflictModalHandlers(conflict, { op, localPayload, serverPayload, lookups, maps });
}

function bindConflictModalHandlers(conflict, context) {
    const root = document.getElementById('offline-modal-root');
    if (!root) return;

    root.querySelector('[data-open-sync]')?.addEventListener('click', () => { void openSyncModal(); });

    root.querySelector('[data-toggle-merge]')?.addEventListener('click', () => {
        const panel = root.querySelector('[data-merge-panel]');
        if (!panel) return;
        panel.classList.toggle('hidden');
    });

    root.querySelectorAll('[data-resolve-choice]').forEach((button) => {
        button.addEventListener('click', async () => {
            const choice = button.getAttribute('data-resolve-choice');
            if (choice !== 'server' && choice !== 'local') return;

            const confirmed = window.confirm(choice === 'server'
                ? 'Keep the server version and discard this local conflicting change? The server record will not be modified.'
                : 'Apply this local change using the current server version as the base?');
            if (!confirmed) return;

            const input = choice === 'server'
                ? { resolution: 'server' }
                : { resolution: 'local', base_version: Number(conflict.server_version) };

            await submitConflictResolution(conflict.public_id, input);
        });
    });

    const mergeForm = root.querySelector('[data-merge-form]');
    if (mergeForm && context.op !== 'status_change') {
        const refreshMergeChrome = () => {
            refreshFormChrome(mergeForm, readFormValues(mergeForm), { lookups: context.lookups });
        };
        mergeForm.addEventListener('input', (event) => {
            if (event.target instanceof Element && event.target.dataset.fieldKey === 'municipality_id') return;
            refreshMergeChrome();
        });
        mergeForm.addEventListener('change', (event) => {
            if (event.target instanceof Element && event.target.dataset.fieldKey === 'municipality_id') {
                refreshMergeChrome();
            }
        });
        mergeForm.querySelectorAll('[data-apply-rental]').forEach((button) => {
            button.addEventListener('click', () => {
                const computed = computeFormRental(readFormValues(mergeForm));
                const annualInput = mergeForm.querySelector('[data-field-key="annual_rental"]');
                if (computed !== null && annualInput) {
                    annualInput.value = computed;
                    refreshMergeChrome();
                }
            });
        });
    }

    mergeForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const values = readFormValues(mergeForm);
        let payload = {};

        if (context.op === 'status_change') {
            const validation = validateStatusChangeValues(values, {
                lookups: context.lookups,
                currentStatusId: null,
                maxRemarks: 2000,
            });
            // Do not block same-as-server status on merge; server-side will bump version if same.
            if (validation.errors.application_status_id === 'The application already has this status.') {
                delete validation.errors.application_status_id;
            }
            if (Object.keys(validation.errors).length > 0) {
                showMergeErrors(mergeForm, validation.errors);
                return;
            }
            payload = {
                application_status_id: Number(validation.payload.application_status_id),
                remarks: validation.payload.remarks,
            };
        } else {
            const validation = validateApplicationValues(values, {
                creating: false,
                lookups: context.lookups,
                includeStatus: false,
                partial: false,
            });
            const errors = { ...validation.errors };
            for (const key of APPLICATION_FIELD_KEYS) {
                if (Object.prototype.hasOwnProperty.call(validation.payload, key)) {
                    payload[key] = validation.payload[key];
                }
            }
            if (Object.keys(errors).length > 0) {
                updateFormErrors(mergeForm, errors);
                return;
            }
            if (Object.keys(payload).length === 0) {
                updateFormErrors(mergeForm, { application_number: 'Provide at least one merged field value before applying.' });
                return;
            }
            updateFormErrors(mergeForm, {});
        }

        const confirmed = window.confirm('Apply this merged resolution against the current server version?');
        if (!confirmed) return;

        await submitConflictResolution(conflict.public_id, {
            resolution: 'merged',
            base_version: Number(conflict.server_version),
            payload,
        });
    });
}

function showMergeErrors(form, errors) {
    const summary = form.querySelector('[data-form-error-summary]');
    const messages = Object.values(errors).filter(Boolean);
    if (summary) {
        summary.hidden = messages.length === 0;
        summary.innerHTML = messages.length === 0 ? '' : `<p class="text-sm font-semibold text-danger-600">Please correct the merge values.</p><ul class="mt-1.5 list-disc space-y-1 pl-4 text-xs text-ink-600">${messages.map((message) => `<li>${esc(message)}</li>`).join('')}</ul>`;
    }

    form.querySelectorAll('[data-field-error]').forEach((el) => {
        const key = el.dataset.fieldError;
        const message = errors[key] || errors[key === 'status_remarks' ? 'status_remarks' : key];
        if (message) {
            el.textContent = message;
            el.classList.remove('hidden');
        } else {
            el.textContent = '';
            el.classList.add('hidden');
        }
    });
}

async function submitConflictResolution(conflictPublicId, input) {
    setModalBusy(true);
    try {
        const result = await resolveConflict(conflictPublicId, input);

        if (result?.status === 'stale') {
            setModalBusy(false);
            await renderConflictModal(conflictPublicId, {
                staleMessage: result.message || 'The server version changed while this conflict was open. Review the refreshed values and choose again.',
            });
            showToast('Conflict is stale. Review the refreshed server version.', 'warning');
            return;
        }

        if (result?.status === 'resolved') {
            closeOfflineModals({ force: true });
            showToast('Conflict resolved.', 'success');
            await hooks.onAfterMutation();
            return;
        }

        setModalBusy(false);
        await renderConflictModal(conflictPublicId, {
            errorMessages: flattenErrors({ message: result?.message || 'The conflict could not be resolved.' }),
        });
    } catch (error) {
        setModalBusy(false);
        await renderConflictModal(conflictPublicId, { errorMessages: flattenErrors(error) });
    }
}

export async function refreshOpenModalIfSafe() {
    if (!isModalOpen()) return;
    const root = document.getElementById('offline-modal-root');
    const activeEl = document.activeElement;
    if (root && activeEl && root.contains(activeEl)) {
        const tag = activeEl.tagName?.toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select') {
            return;
        }
    }
    const active = getActiveModal();
    if (!active) return;
    if (active.kind === 'sync') {
        await renderSyncModal();
    } else if (active.kind === 'conflict' && active.conflictId) {
        await renderConflictModal(active.conflictId);
    }
}
