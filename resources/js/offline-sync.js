/**
 * Device-authenticated synchronization engine.
 *
 * The device credential lives only in the HttpOnly `penro_sync_device` cookie;
 * this module never reads, stores, or transmits a token in browser storage.
 */
import {
    allApplications,
    allConflicts,
    allOutbox,
    applyPull,
    clearLocalData,
    deleteMeta,
    deleteOutboxEntry,
    discardOutboxOperation,
    getApplication,
    getMeta,
    markOutboxAttempt,
    markOutboxRejected,
    outboxFor,
    reconcileApplicationFromServer,
    removeConflict,
    replaceConflicts,
    retryRejectedOperation,
    saveApplicationRecord,
    saveLookups,
    setMeta,
    upsertConflicts,
} from './offline-db.js';

const FOCUS_COOLDOWN_MS = 30_000;
const PERIODIC_INTERVAL_MS = 60_000;
const MAX_BACKOFF_MS = 60_000;

const listeners = new Set();
let syncPromise = null;
let reachabilityPromise = null;
let lastReachabilityCheck = 0;
let lastFocusSync = 0;
let backoffAttempts = 0;
let nextRetryAt = 0;
let retryTimer = null;
let timersStarted = false;

let state = {
    online: typeof navigator !== 'undefined' ? navigator.onLine : true,
    serverReachable: null,
    syncing: false,
    error: null,
    notice: null,
    revoked: false,
    device: null,
    lastSyncAt: null,
    pending: 0,
    rejected: 0,
    conflicts: 0,
    nextRetryAt: 0,
    lastSummary: null,
};

export function onSyncStatus(listener) {
    listeners.add(listener);
    listener(state);
    return () => listeners.delete(listener);
}

export function syncState() {
    return state;
}

async function emit() {
    const [outbox, conflicts, lastSyncAt, cachedDevice, cachedDeviceId] = await Promise.all([
        allOutbox().catch(() => []),
        allConflicts().catch(() => []),
        getMeta('last_sync_at', null),
        getMeta('device_info', null),
        getMeta('device_public_id', null),
    ]);

    state = {
        ...state,
        online: typeof navigator !== 'undefined' ? navigator.onLine : true,
        device: state.device ?? cachedDevice ?? (cachedDeviceId ? { public_id: cachedDeviceId } : null),
        lastSyncAt: state.lastSyncAt ?? lastSyncAt,
        pending: outbox.filter((entry) => entry.status !== 'rejected').length,
        rejected: outbox.filter((entry) => entry.status === 'rejected').length,
        conflicts: conflicts.length,
        nextRetryAt,
    };

    for (const listener of listeners) {
        try {
            listener(state);
        } catch (error) {
            console.error('Sync listener failed', error);
        }
    }

    if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent('penro:sync-status', { detail: state }));
    }

    return state;
}

async function api(path, { method = 'GET', body = null, timeoutMs = 20_000 } = {}) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (method !== 'GET' && method !== 'HEAD') {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        if (csrf) {
            headers['X-CSRF-TOKEN'] = csrf;
        }
    }

    if (body !== null && body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), timeoutMs);

    let response;
    try {
        response = await fetch(path, {
            method,
            credentials: 'same-origin',
            cache: 'no-store',
            headers,
            body: body !== null && body !== undefined ? JSON.stringify(body) : undefined,
            signal: controller.signal,
        });
    } catch (cause) {
        const error = new Error(
            cause?.name === 'AbortError'
                ? 'The server took too long to respond. Check your connection.'
                : 'Network request failed. Check your connection to the PENRO server.',
        );
        error.status = 0;
        error.cause = cause;
        throw error;
    } finally {
        clearTimeout(timeout);
    }

    const text = await response.text();
    let payload = null;
    if (text) {
        try {
            payload = JSON.parse(text);
        } catch {
            payload = null;
        }
    }

    if (!response.ok) {
        const fallback = response.status === 419
            ? 'Your login session expired. Sign in online to continue.'
            : `Server responded with status ${response.status}.`;
        const error = new Error(payload?.message ?? fallback);
        error.status = response.status;
        error.code = payload?.code ?? null;
        error.payload = payload;
        error.errors = payload?.errors ?? null;
        const retryAfter = Number(response.headers.get('Retry-After'));
        error.retryAfter = Number.isFinite(retryAfter) && retryAfter > 0 ? retryAfter * 1000 : null;
        throw error;
    }

    return payload;
}

export async function clearCachedPages() {
    if (typeof window !== 'undefined' && 'serviceWorker' in navigator) {
        try {
            const registration = await navigator.serviceWorker.getRegistration();
            registration?.active?.postMessage({ type: 'CLEAR_PAGE_CACHES' });
            const controller = navigator.serviceWorker.controller;
            if (controller && controller !== registration?.active) {
                controller.postMessage({ type: 'CLEAR_PAGE_CACHES' });
            }
        } catch {
            // Ignore service worker messaging errors.
        }
    }

    if (typeof caches !== 'undefined') {
        try {
            const names = await caches.keys();
            await Promise.all(
                names
                    .filter((name) => name.startsWith('penro-pages'))
                    .map((name) => caches.delete(name)),
            );
        } catch {
            // Cache storage may be unavailable in private browsing.
        }
    }
}

export function isServerOnline() {
    return Boolean(state.online && state.serverReachable !== false);
}

/**
 * Explicit reachability check: navigator.onLine alone is not proof the server is reachable.
 */
export async function checkServerReachable(force = false) {
    if (!navigator.onLine) {
        state.serverReachable = false;
        await emit();
        return false;
    }

    if (!force && Date.now() - lastReachabilityCheck < 10_000 && state.serverReachable !== null) {
        return Boolean(state.serverReachable);
    }

    if (!force && reachabilityPromise) {
        return reachabilityPromise;
    }

    reachabilityPromise = (async () => {
        try {
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 4_500);
            let ok = false;
            try {
                const response = await fetch('/up', {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    signal: controller.signal,
                });
                ok = response.ok;
            } finally {
                clearTimeout(timer);
            }

            state.serverReachable = ok;
        } catch {
            state.serverReachable = false;
        } finally {
            lastReachabilityCheck = Date.now();
        }

        await emit();
        return Boolean(state.serverReachable);
    })();

    try {
        return await reachabilityPromise;
    } finally {
        reachabilityPromise = null;
    }
}

export async function registerDevice(deviceName, platform = null) {
    const cleanName = String(deviceName ?? '').trim();
    if (cleanName === '') {
        throw new Error('Enter a name for this device.');
    }

    const payload = await api('/api/v1/sync/device/register', {
        method: 'POST',
        body: {
            device_name: cleanName,
            platform: platform ?? defaultPlatform(),
        },
    });

    state.revoked = false;
    state.device = payload.device;
    await setMeta('device_public_id', payload.device.public_id);
    await setMeta('device_info', payload.device);
    await emit();
    return payload.device;
}

export function defaultPlatform() {
    const ua = navigator.userAgent || '';
    if (/Android/i.test(ua)) {
        return 'Android';
    }
    if (/iPhone|iPad|iPod/i.test(ua)) {
        return 'iOS';
    }
    if (/Windows/i.test(ua)) {
        return 'Windows';
    }
    if (/Macintosh|Mac OS/i.test(ua)) {
        return 'macOS';
    }
    if (/Linux/i.test(ua)) {
        return 'Linux';
    }
    return navigator.onLine !== undefined && /Mobile/i.test(ua) ? 'Mobile' : 'Desktop';
}

export async function defaultDeviceName() {
    const platform = defaultPlatform();
    return `Field ${platform.toLowerCase()}`;
}

export async function refreshDevice() {
    if (!navigator.onLine || state.serverReachable === false) {
        await emit();
        return state.device;
    }

    try {
        const payload = await api('/api/v1/sync/device', { timeoutMs: 10_000 });
        state.device = payload.device;
        state.revoked = false;
        state.serverReachable = true;
        await setMeta('device_public_id', payload.device.public_id);
        await setMeta('device_info', payload.device);
    } catch (error) {
        if (error.code === 'device_revoked') {
            await handleRevokedDevice();
            return null;
        }
        if (error.status === 401) {
            state.device = null;
            await deleteMeta('device_public_id');
            await setMeta('device_info', null);
        } else if (error.status === 0) {
            state.serverReachable = false;
        }
    }

    await emit();
    return state.device;
}

export async function renameDevice(deviceName) {
    const payload = await api('/api/v1/sync/device', {
        method: 'PATCH',
        body: { device_name: String(deviceName ?? '').trim() },
    });

    state.device = payload.device;
    await setMeta('device_info', payload.device);
    await emit();
    return payload.device;
}

export async function revokeDevice() {
    await api('/api/v1/sync/device', { method: 'DELETE', timeoutMs: 15_000 });
    await handleRevokedDevice('This device was revoked. Local offline data and cached pages were cleared.');
}

async function handleRevokedDevice(message = 'This device was revoked on the server. Local offline data and cached pages were cleared.') {
    await clearLocalData();
    await clearCachedPages();
    clearRetryTimer();
    backoffAttempts = 0;
    nextRetryAt = 0;
    state.device = null;
    state.revoked = true;
    state.syncing = false;
    state.error = message;
    await emit();
    window.dispatchEvent(new CustomEvent('penro:local-data-cleared', { detail: { reason: 'revoked' } }));
}

async function pushPending() {
    const summary = { pushed: 0, conflicts: 0, rejected: 0 };
    const blockedPids = new Set();

    for (const conflict of await allConflicts()) {
        if (conflict.application_public_id) {
            blockedPids.add(conflict.application_public_id);
        }
    }

    for (let round = 0; round < 25; round += 1) {
        const outbox = (await allOutbox()).filter((entry) => entry.status !== 'rejected');
        if (outbox.length === 0) {
            break;
        }

        // At most one operation per record per round guarantees per-record ordering
        // without fragile arithmetic on base_version chains.
        const seenPids = new Set();
        const batch = [];

        for (const entry of outbox) {
            if (blockedPids.has(entry.public_id) || seenPids.has(entry.public_id)) {
                continue;
            }
            seenPids.add(entry.public_id);
            batch.push(entry);
            if (batch.length >= 50) {
                break;
            }
        }

        if (batch.length === 0) {
            break;
        }

        const operations = [];
        for (const entry of batch) {
            let baseVersion = null;
            if (entry.operation !== 'create') {
                const record = await getApplication(entry.public_id);
                baseVersion = Number(record?.version) || Number(entry.base_version) || 1;
            }

            operations.push({
                operation_id: entry.operation_id,
                entity: 'application',
                operation: entry.operation,
                public_id: entry.public_id,
                base_version: baseVersion,
                payload: entry.payload ?? {},
            });
        }

        let response;
        try {
            response = await api('/api/v1/sync/push', {
                method: 'POST',
                body: { operations },
            });
        } catch (error) {
            for (const entry of batch) {
                await markOutboxAttempt(entry, error.message);
            }
            throw error;
        }

        const results = response.results ?? [];

        for (let index = 0; index < batch.length; index += 1) {
            const entry = batch[index];
            const result = results[index];

            if (!result) {
                await markOutboxAttempt(entry, 'Server did not return a result; will retry.');
                blockedPids.add(entry.public_id);
                continue;
            }

            if (result.status === 'applied' || result.status === 'duplicate') {
                await deleteOutboxEntry(entry.id);
                if (result.application) {
                    await reconcileApplicationFromServer(result.application);
                }
                summary.pushed += 1;
            } else if (result.status === 'conflict') {
                await deleteOutboxEntry(entry.id);
                const conflictId = result.conflict?.public_id ?? result.conflict_public_id ?? null;
                if (result.conflict) {
                    await upsertConflicts([result.conflict]);
                }
                if (conflictId) {
                    blockedPids.add(result.conflict?.application_public_id ?? entry.public_id);
                } else {
                    blockedPids.add(entry.public_id);
                }
                // Keep optimistic working values for context; base version stays until reviewed.
                const local = await getApplication(entry.public_id);
                if (local && conflictId) {
                    const remainingOps = await outboxFor(entry.public_id);
                    await saveApplicationRecord({
                        ...local,
                        has_conflict: true,
                        sync_conflict_public_id: conflictId,
                        has_pending: remainingOps.some((op) => op.status !== 'rejected'),
                    });
                }
                summary.conflicts += 1;
            } else if (result.status === 'rejected') {
                await markOutboxRejected(entry, result);
                blockedPids.add(entry.public_id);
                summary.rejected += 1;
            } else {
                await markOutboxAttempt(entry, result.message || 'Server asked to retry this operation later.');
                blockedPids.add(entry.public_id);
            }
        }
    }

    return summary;
}

async function pullAll() {
    let cursor = await getMeta('cursor', null);
    let pages = 0;
    let pulled = 0;
    let lookupsSaved = false;

    while (pages < 100) {
        const params = new URLSearchParams({ limit: '500' });
        if (cursor) {
            params.set('cursor', cursor);
        }

        const response = await api(`/api/v1/sync/pull?${params.toString()}`);
        await applyPull({ applications: response.applications ?? [], cursor: response.cursor });

        if (response.lookups && !lookupsSaved) {
            await saveLookups(response.lookups);
            lookupsSaved = true;
        }

        pulled += (response.applications ?? []).length;
        pages += 1;

        if (!response.has_more || !response.cursor) {
            break;
        }

        cursor = response.cursor;
    }

    return { pulled };
}

async function refreshConflicts() {
    const response = await api('/api/v1/sync/conflicts', { timeoutMs: 15_000 });
    await replaceConflicts(response.conflicts ?? []);
}

function clearRetryTimer() {
    if (retryTimer) {
        clearTimeout(retryTimer);
        retryTimer = null;
    }
}

function backoffDelay(attempts) {
    const base = Math.min(MAX_BACKOFF_MS, 1_000 * 2 ** Math.max(0, attempts - 1));
    const jitter = Math.floor(Math.random() * 1_000);
    return base + jitter;
}

function scheduleBackoff(error) {
    if (error?.code === 'device_revoked' || error?.status === 401) {
        return;
    }

    backoffAttempts += 1;
    const delay = error?.retryAfter ? Math.max(error.retryAfter, 2_000) : backoffDelay(backoffAttempts);
    nextRetryAt = Date.now() + delay;

    clearRetryTimer();
    retryTimer = setTimeout(() => {
        retryTimer = null;
        nextRetryAt = 0;
        if (navigator.onLine) {
            sync();
        }
    }, delay);
}

export function sync(options = {}) {
    const manual = Boolean(options.manual);

    if (syncPromise) {
        return syncPromise;
    }

    syncPromise = (async () => {
        if (!navigator.onLine) {
            state.serverReachable = false;
            state.error = null;
            state.notice = 'You are offline. Changes are saved on this device and sync when you reconnect.';
            await emit();
            return state;
        }

        const reachable = await checkServerReachable(true);
        if (!reachable) {
            state.error = null;
            state.notice = 'Server is unreachable right now. Your offline changes are kept safely on this device.';
            scheduleBackoff(null);
            await emit();
            return state;
        }

        if (!manual && nextRetryAt && Date.now() < nextRetryAt) {
            await emit();
            return state;
        }

        state.syncing = true;
        state.error = null;
        state.notice = null;
        await emit();

        try {
            await refreshConflicts();

            const pushSummary = await pushPending();
            const pullSummary = await pullAll();
            await refreshConflicts();

            await setMeta('last_sync_at', new Date().toISOString());
            state.lastSyncAt = new Date().toISOString();
            state.lastSummary = { ...pushSummary, ...pullSummary };

            clearRetryTimer();
            nextRetryAt = 0;
            backoffAttempts = 0;
            state.error = null;

            if (pushSummary.rejected > 0) {
                state.notice = `Sync completed. ${pushSummary.rejected} change(s) need correction before they can sync.`;
            } else if (pushSummary.conflicts > 0 || state.conflicts > 0) {
                state.notice = null;
            }

            const remaining = (await allOutbox()).filter((entry) => entry.status !== 'rejected');
            if (remaining.length > 0) {
                registerBackgroundSync();
            }
        } catch (error) {
            if (error.code === 'device_revoked') {
                await handleRevokedDevice();
                return state;
            }

            if (error.status === 401) {
                state.device = null;
                await deleteMeta('device_public_id');
                await setMeta('device_info', null);
                state.error = 'Device authorization is required. Register this device to resume syncing (local changes are kept).';
            } else if (error.status === 422 || (error.status >= 400 && error.status < 500 && error.status !== 408 && error.status !== 429)) {
                state.error = error.message;
                scheduleBackoff(error);
            } else {
                state.error = error.status === 429
                    ? 'Sync rate limit reached. Sync will retry automatically in a moment.'
                    : `Sync could not finish: ${error.message} Retrying automatically; no changes were discarded.`;
                scheduleBackoff(error);
            }
        } finally {
            state.syncing = false;
            syncPromise = null;
            await emit();
        }

        return state;
    })();

    return syncPromise;
}

/**
 * Resolve an open conflict by its CONFLICT public_id (not the application id).
 * input: { resolution: 'server'|'local'|'merged', base_version?, payload? }
 */
export async function resolveConflict(conflictPublicId, input) {
    try {
        const response = await api(`/api/v1/sync/conflicts/${encodeURIComponent(conflictPublicId)}`, {
            method: 'POST',
            body: input,
        });

        if (response.status === 'resolved' && response.application) {
            await removeConflict(conflictPublicId);
            await reconcileApplicationFromServer(response.application);
            await refreshConflicts().catch(() => {});
            await emit();
            await sync({ manual: true });
            return response;
        }

        return response;
    } catch (error) {
        if (error.status === 409 && error.payload?.status === 'stale') {
            const freshApplication = error.payload.application;
            const conflicts = await allConflicts();
            const existing = conflicts.find((item) => item.public_id === conflictPublicId);

            if (existing && freshApplication) {
                const updated = {
                    ...existing,
                    server_payload: freshApplication,
                    server_version: Number(freshApplication.version ?? error.payload.server_version),
                };
                await upsertConflicts([updated]);
                await emit();
            }

            return {
                status: 'stale',
                message: error.payload.message || 'The server version changed while the conflict was open. Review the refreshed server values and choose again.',
                server_version: error.payload.server_version,
                application: freshApplication ?? null,
            };
        }

        throw error;
    }
}

export async function retryRejectedOperationById(id) {
    const updated = await retryRejectedOperation(id);
    await emit();
    if (updated && navigator.onLine) {
        await sync({ manual: true });
    }
    return updated;
}

export async function discardOutboxEntryById(id) {
    await discardOutboxOperation(id);
    await emit();
}

export async function refreshOutboxSnapshot() {
    const outbox = await allOutbox();
    const conflicts = await allConflicts();
    const records = await allApplications();
    await emit();
    return { outbox, conflicts, records };
}

export function registerBackgroundSync() {
    if (!('serviceWorker' in navigator) || !('SyncManager' in window)) {
        return Promise.resolve(false);
    }

    return navigator.serviceWorker.ready
        .then((registration) => registration.sync.register('penro-sync-outbox'))
        .then(() => true)
        .catch(() => false);
}

export function setupSyncTriggers() {
    if (timersStarted || typeof window === 'undefined') {
        return;
    }
    timersStarted = true;

    window.addEventListener('online', async () => {
        nextRetryAt = 0;
        clearRetryTimer();
        await checkServerReachable(true);
        sync();
    });

    window.addEventListener('offline', async () => {
        state.serverReachable = false;
        await emit();
    });

    const focusSync = () => {
        if (document.visibilityState && document.visibilityState !== 'visible') {
            return;
        }
        const now = Date.now();
        if (now - lastFocusSync > FOCUS_COOLDOWN_MS && navigator.onLine) {
            lastFocusSync = now;
            sync();
        }
    };

    window.addEventListener('focus', focusSync);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            focusSync();
        }
    });

    window.setInterval(() => {
        if (navigator.onLine && !state.syncing) {
            sync();
        }
    }, PERIODIC_INTERVAL_MS);

    window.setInterval(() => {
        if (nextRetryAt && Date.now() >= nextRetryAt - 500 && !retryTimer && navigator.onLine) {
            nextRetryAt = 0;
            sync();
        }
    }, 2_000);

    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', (event) => {
            if (event.data?.type === 'RUN_SYNC') {
                sync();
            }
        });
    }

    emit();
}
