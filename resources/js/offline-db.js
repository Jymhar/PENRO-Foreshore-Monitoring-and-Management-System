/**
 * IndexedDB storage for the offline applications workspace.
 *
 * Every local record mutation and its outbox entry are written in the same
 * IndexedDB transaction so a crash cannot persist one without the other.
 *
 * `version` on a stored application is always the last known SERVER version.
 * It is never incremented locally; the server increments it on accepted writes.
 */
const DB_NAME = 'penro_foreshore_offline';
const DB_VERSION = 1;
const SCHEMA_VERSION = 1;
const STORE_NAMES = ['applications', 'outbox', 'lookups', 'meta', 'conflicts'];

let dbPromise = null;

export function openDatabase() {
    if (dbPromise) {
        return dbPromise;
    }

    dbPromise = new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);

        request.onupgradeneeded = () => {
            const db = request.result;

            if (!db.objectStoreNames.contains('applications')) {
                const store = db.createObjectStore('applications', { keyPath: 'public_id' });
                store.createIndex('deleted_at', 'deleted_at');
                store.createIndex('updated_at', 'updated_at');
            }

            if (!db.objectStoreNames.contains('outbox')) {
                const store = db.createObjectStore('outbox', { keyPath: 'id', autoIncrement: true });
                store.createIndex('public_id', 'public_id');
                store.createIndex('created_at', 'created_at');
            }

            if (!db.objectStoreNames.contains('lookups')) {
                db.createObjectStore('lookups', { keyPath: 'key' });
            }

            if (!db.objectStoreNames.contains('meta')) {
                db.createObjectStore('meta', { keyPath: 'key' });
            }

            if (!db.objectStoreNames.contains('conflicts')) {
                const store = db.createObjectStore('conflicts', { keyPath: 'public_id' });
                store.createIndex('application_public_id', 'application_public_id');
            }
        };

        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    }).catch((error) => {
        dbPromise = null;
        throw error;
    });

    return dbPromise;
}

function requestToPromise(request) {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

function transactionDone(transaction) {
    return new Promise((resolve, reject) => {
        transaction.oncomplete = () => resolve();
        transaction.onerror = () => reject(transaction.error);
        transaction.onabort = () => reject(transaction.error ?? new Error('Transaction aborted.'));
    });
}

export async function getMeta(key, fallback = null) {
    const db = await openDatabase();
    const transaction = db.transaction('meta', 'readonly');
    const done = transactionDone(transaction);
    const row = await requestToPromise(transaction.objectStore('meta').get(key));
    await done;
    return row ? row.value : fallback;
}

export async function setMeta(key, value) {
    const db = await openDatabase();
    const transaction = db.transaction('meta', 'readwrite');
    const done = transactionDone(transaction);
    transaction.objectStore('meta').put({ key, value });
    await done;
}

export async function deleteMeta(key) {
    const db = await openDatabase();
    const transaction = db.transaction('meta', 'readwrite');
    const done = transactionDone(transaction);
    transaction.objectStore('meta').delete(key);
    await done;
}

export async function getLookups() {
    const empty = { statuses: [], municipalities: [], barangays: [], cenros: [], hash: null };
    const db = await openDatabase();
    const transaction = db.transaction('lookups', 'readonly');
    const done = transactionDone(transaction);
    const row = await requestToPromise(transaction.objectStore('lookups').get('all'));
    await done;
    return row ? { ...empty, ...row.data } : empty;
}

export async function saveLookups(data) {
    if (!data || typeof data !== 'object') {
        return;
    }

    const db = await openDatabase();
    const transaction = db.transaction('lookups', 'readwrite');
    const done = transactionDone(transaction);
    transaction.objectStore('lookups').put({
        key: 'all',
        data: {
            statuses: data.statuses ?? [],
            municipalities: data.municipalities ?? [],
            barangays: data.barangays ?? [],
            cenros: data.cenros ?? [],
            hash: data.hash ?? null,
        },
    });
    await done;
}

export async function allApplications() {
    const db = await openDatabase();
    const transaction = db.transaction('applications', 'readonly');
    const done = transactionDone(transaction);
    const rows = await requestToPromise(transaction.objectStore('applications').getAll());
    await done;
    return rows ?? [];
}

export async function getApplication(publicId) {
    const db = await openDatabase();
    const transaction = db.transaction('applications', 'readonly');
    const done = transactionDone(transaction);
    const row = await requestToPromise(transaction.objectStore('applications').get(publicId));
    await done;
    return row ?? null;
}

export async function allOutbox() {
    const db = await openDatabase();
    const transaction = db.transaction('outbox', 'readonly');
    const done = transactionDone(transaction);
    const rows = await requestToPromise(transaction.objectStore('outbox').getAll());
    await done;
    return (rows ?? []).sort((a, b) => Number(a.id) - Number(b.id));
}

export async function outboxFor(publicId) {
    const rows = await allOutbox();
    return rows.filter((entry) => entry.public_id === publicId);
}

export async function allConflicts() {
    const db = await openDatabase();
    const transaction = db.transaction('conflicts', 'readonly');
    const done = transactionDone(transaction);
    const rows = await requestToPromise(transaction.objectStore('conflicts').getAll());
    await done;
    return (rows ?? []).sort((a, b) => String(b.created_at ?? '').localeCompare(String(a.created_at ?? '')));
}

/**
 * Replaces the cached conflicts with the server's authoritative open-conflict list.
 */
export async function replaceConflicts(conflicts) {
    const db = await openDatabase();
    const transaction = db.transaction(['conflicts', 'applications'], 'readwrite');
    const done = transactionDone(transaction);
    const store = transaction.objectStore('conflicts');
    store.clear();

    const byApplication = new Map();
    for (const conflict of conflicts ?? []) {
        if (conflict && conflict.public_id) {
            store.put({ ...conflict, cached_at: new Date().toISOString() });
            if (conflict.application_public_id && !byApplication.has(conflict.application_public_id)) {
                byApplication.set(conflict.application_public_id, conflict.public_id);
            }
        }
    }

    const applications = transaction.objectStore('applications');
    const records = await requestToPromise(applications.getAll());
    for (const record of records ?? []) {
        const conflictId = byApplication.get(record.public_id) ?? null;
        if ((record.sync_conflict_public_id ?? null) !== conflictId || Boolean(record.has_conflict) !== Boolean(conflictId)) {
            applications.put({
                ...record,
                has_conflict: Boolean(conflictId),
                sync_conflict_public_id: conflictId,
            });
        }
    }

    await done;
}

/**
 * Adds or updates conflicts without removing other open conflicts.
 */
export async function upsertConflicts(conflicts) {
    const list = (conflicts ?? []).filter((conflict) => conflict && conflict.public_id);
    if (list.length === 0) {
        return;
    }

    const db = await openDatabase();
    const transaction = db.transaction('conflicts', 'readwrite');
    const done = transactionDone(transaction);
    const store = transaction.objectStore('conflicts');

    for (const conflict of list) {
        store.put({ ...conflict, cached_at: new Date().toISOString() });
    }

    await done;
}

export async function removeConflict(conflictPublicId) {
    const db = await openDatabase();
    const transaction = db.transaction('conflicts', 'readwrite');
    const done = transactionDone(transaction);
    transaction.objectStore('conflicts').delete(conflictPublicId);
    await done;
}

const LOCAL_META_KEYS = [
    '_serverSnapshot',
    'local_only',
    'has_pending',
    'has_rejected',
    'local_updated_at',
    'needs_server_refresh',
    'has_conflict',
    'sync_conflict_public_id',
];

/**
 * Extracts only server-shaped application columns from a cached record.
 */
function snapshotFromRecord(record) {
    const clean = { ...record };
    for (const key of LOCAL_META_KEYS) {
        delete clean[key];
    }
    return clean;
}

function sortById(ops) {
    return [...(ops ?? [])].sort((a, b) => Number(a.id) - Number(b.id));
}

/**
 * Overlays non-rejected local operations onto a server snapshot to derive the
 * optimistic working view. Never mutates `version` from operation payloads.
 */
function overlayOps(serverApp, pendingOps) {
    const working = { ...serverApp };

    for (const op of pendingOps) {
        if (op.operation === 'create' || op.operation === 'update') {
            Object.assign(working, op.payload);
        } else if (op.operation === 'archive') {
            working.deleted_at = op.created_at;
        } else if (op.operation === 'restore') {
            working.deleted_at = null;
        } else if (op.operation === 'status_change' && op.payload && op.payload.application_status_id !== undefined) {
            working.application_status_id = Number(op.payload.application_status_id);
        }
    }

    return working;
}

function composeWorkingRecord({ snapshot, pendingOps, allOps, version, localOnly, current = null }) {
    const fields = overlayOps(snapshot, pendingOps);

    return {
        ...fields,
        version,
        _serverSnapshot: snapshot ? { ...snapshot } : null,
        local_only: Boolean(localOnly),
        has_pending: pendingOps.length > 0,
        has_rejected: allOps.some((op) => op.status === 'rejected'),
        local_updated_at: allOps.length > 0 ? sortById(allOps)[allOps.length - 1].created_at : null,
        needs_server_refresh: false,
        has_conflict: Boolean(current?.has_conflict),
        sync_conflict_public_id: current?.sync_conflict_public_id ?? null,
    };
}

/**
 * Saves an authoritative server application (push ack, duplicate, or conflict
 * resolution) and overlays remaining pending local operations. Because the ack
 * is the new server baseline for later queued ops, `version` advances to it.
 */
export async function reconcileApplicationFromServer(serverApp) {
    if (!serverApp || !serverApp.public_id) {
        return;
    }

    const db = await openDatabase();
    const transaction = db.transaction(['applications', 'outbox', 'conflicts'], 'readwrite');
    const done = transactionDone(transaction);
    const applications = transaction.objectStore('applications');
    const outbox = transaction.objectStore('outbox');
    const conflicts = transaction.objectStore('conflicts');

    const allOps = sortById(await requestToPromise(outbox.index('public_id').getAll(serverApp.public_id)));
    const pendingOps = allOps.filter((entry) => entry.status !== 'rejected');
    const current = await requestToPromise(applications.get(serverApp.public_id));
    const openForApp = await requestToPromise(conflicts.index('application_public_id').getAll(serverApp.public_id));
    const openConflict = (openForApp ?? []).find((row) => row.status !== 'resolved') ?? null;

    const snapshot = { ...serverApp };
    const record = composeWorkingRecord({
        snapshot,
        pendingOps,
        allOps,
        version: Number(serverApp.version) || 1,
        localOnly: false,
        current,
    });
    if (openConflict) {
        record.has_conflict = true;
        record.sync_conflict_public_id = openConflict.public_id;
    }

    applications.put(record);
    await done;
}

/**
 * Applies a local mutation and its outbox entry in a single IndexedDB transaction.
 * The outer `version` always stays at the last known server base version.
 */
export async function queueOperation({ operation, publicId, payload = {} }) {
    const db = await openDatabase();
    const transaction = db.transaction(['applications', 'outbox'], 'readwrite');
    const done = transactionDone(transaction);
    const applications = transaction.objectStore('applications');
    const outbox = transaction.objectStore('outbox');

    const now = new Date().toISOString();
    const existingEntries = (await requestToPromise(outbox.index('public_id').getAll(publicId)))
        .filter((entry) => entry.status !== 'rejected')
        .sort((a, b) => Number(a.id) - Number(b.id));
    const current = await requestToPromise(applications.get(publicId));
    const lastPending = existingEntries.length > 0 ? existingEntries[existingEntries.length - 1] : null;

    if (current && !current.local_only && !current._serverSnapshot) {
        current._serverSnapshot = snapshotFromRecord(current);
    }

    const putLocal = (changes) => {
        if (!current) {
            return;
        }
        applications.put({
            ...current,
            ...changes,
            version: Number(current.version) || 1,
            local_updated_at: now,
            has_pending: true,
            needs_server_refresh: false,
        });
    };

    // Coalesce safe consecutive edits on the same record while offline.
    if (lastPending) {
        if (operation === 'update' && lastPending.operation === 'create') {
            const merged = { ...lastPending, payload: { ...lastPending.payload, ...payload } };
            outbox.put(merged);
            if (current) {
                applications.put({
                    ...current,
                    ...payload,
                    version: Number(current.version) || 1,
                    local_updated_at: now,
                    local_only: true,
                    has_pending: true,
                    needs_server_refresh: false,
                });
            }
            await done;
            return merged;
        }

        if (operation === 'status_change' && lastPending.operation === 'create') {
            const merged = {
                ...lastPending,
                payload: { ...lastPending.payload, application_status_id: Number(payload.application_status_id) },
            };
            outbox.put(merged);
            putLocal({ application_status_id: Number(payload.application_status_id), local_only: true });
            await done;
            return merged;
        }

        if (operation === 'update' && lastPending.operation === 'update') {
            const merged = { ...lastPending, payload: { ...lastPending.payload, ...payload } };
            outbox.put(merged);
            putLocal(payload);
            await done;
            return merged;
        }

        if (operation === 'status_change' && lastPending.operation === 'status_change') {
            const merged = { ...lastPending, payload: { ...lastPending.payload, ...payload } };
            outbox.put(merged);
            putLocal({ application_status_id: Number(payload.application_status_id) });
            await done;
            return merged;
        }

        if (operation === 'archive' && current && current.deleted_at) {
            await done;
            return lastPending;
        }

        if (operation === 'restore' && current && !current.deleted_at) {
            await done;
            return lastPending;
        }
    }

    const baseVersion = operation !== 'create' ? (Number(current?.version) || Number(lastPending?.base_version) || 1) : null;

    const entry = {
        operation_id: ulid(),
        entity: 'application',
        operation,
        public_id: publicId,
        base_version: baseVersion,
        payload,
        created_at: now,
        attempts: 0,
        last_error: null,
        errors: null,
        status: 'pending',
    };

    const insertedId = await requestToPromise(outbox.add(entry));
    entry.id = insertedId;

    if (operation === 'create') {
        applications.put({
            ...payload,
            public_id: publicId,
            version: 1,
            deleted_at: null,
            created_at: now,
            updated_at: now,
            _serverSnapshot: null,
            local_updated_at: now,
            local_only: true,
            has_pending: true,
            has_rejected: false,
            has_conflict: false,
            sync_conflict_public_id: null,
            needs_server_refresh: false,
        });
    } else if (current) {
        putLocal(overlayOps({ ...current }, [entry]));
    }

    await done;
    return entry;
}

export async function deleteOutboxEntry(id) {
    const db = await openDatabase();
    const transaction = db.transaction('outbox', 'readwrite');
    const done = transactionDone(transaction);
    transaction.objectStore('outbox').delete(Number(id));
    await done;
}

export const removeOperation = deleteOutboxEntry;

export async function updateOutboxEntry(entry) {
    if (!entry || entry.id === undefined) {
        return;
    }

    const db = await openDatabase();
    const transaction = db.transaction('outbox', 'readwrite');
    const done = transactionDone(transaction);
    transaction.objectStore('outbox').put(entry);
    await done;
}

export async function markOutboxAttempt(entry, errorMessage) {
    const updated = {
        ...entry,
        attempts: (Number(entry.attempts) || 0) + 1,
        last_error: errorMessage,
    };
    await updateOutboxEntry(updated);
    return updated;
}

export async function markOutboxRejected(entry, result) {
    const fieldMessages = Object.entries(result.errors ?? {}).map(([field, messages]) => {
        const list = Array.isArray(messages) ? messages : [String(messages)];
        return `${field}: ${list.join(', ')}`;
    });
    const message = result.message || fieldMessages.join('; ') || 'Operation rejected by the server.';

    const updated = {
        ...entry,
        status: 'rejected',
        attempts: (Number(entry.attempts) || 0) + 1,
        last_error: message,
        errors: result.errors ?? null,
    };
    await updateOutboxEntry(updated);
    return updated;
}

export async function retryRejectedOperation(id) {
    const db = await openDatabase();
    const transaction = db.transaction('outbox', 'readwrite');
    const done = transactionDone(transaction);
    const store = transaction.objectStore('outbox');
    const entry = await requestToPromise(store.get(Number(id)));

    if (!entry) {
        await done;
        return null;
    }

    const updated = {
        ...entry,
        // Server stores rejection responses by operation_id, so a retry needs a fresh id.
        operation_id: ulid(),
        status: 'pending',
        attempts: 0,
        last_error: null,
        errors: null,
    };
    store.put(updated);
    await done;
    return updated;
}

/**
 * Discards an outbox entry and rebuilds the working record from the last known
 * server snapshot (or remaining create payload for never-synced records).
 */
export async function discardOutboxOperation(id) {
    const db = await openDatabase();
    const transaction = db.transaction(['applications', 'outbox'], 'readwrite');
    const done = transactionDone(transaction);
    const outbox = transaction.objectStore('outbox');
    const applications = transaction.objectStore('applications');

    const entry = await requestToPromise(outbox.get(Number(id)));
    if (!entry) {
        await done;
        return null;
    }

    outbox.delete(Number(id));
    const allRemaining = (await requestToPromise(outbox.index('public_id').getAll(entry.public_id)))
        .filter((row) => Number(row.id) !== Number(id));
    const remaining = sortById(allRemaining);
    const pending = remaining.filter((row) => row.status !== 'rejected');
    const current = await requestToPromise(applications.get(entry.public_id));

    const snapshot = current?._serverSnapshot ?? (current && !current.local_only ? snapshotFromRecord(current) : null);

    if (snapshot) {
        const version = Number(current.version) || Number(snapshot.version) || 1;
        applications.put(composeWorkingRecord({
            snapshot,
            pendingOps: pending,
            allOps: remaining,
            version,
            localOnly: false,
            current,
        }));
    } else {
        const createOp = remaining.find((row) => row.operation === 'create');

        if (!createOp) {
            // A never-synced local record cannot exist on the server without its create.
            applications.delete(entry.public_id);
            for (const row of remaining) {
                outbox.delete(Number(row.id));
            }
        } else {
            const base = {
                ...createOp.payload,
                public_id: entry.public_id,
                version: 1,
                deleted_at: null,
                created_at: createOp.created_at,
                updated_at: createOp.created_at,
            };
            applications.put(composeWorkingRecord({
                snapshot: base,
                pendingOps: pending,
                allOps: remaining,
                version: 1,
                localOnly: true,
                current,
            }));
        }
    }

    await done;
    return entry;
}

/**
 * Updates a cached application record (local flag tweaks only).
 */
export async function saveApplicationRecord(record) {
    const db = await openDatabase();
    const transaction = db.transaction('applications', 'readwrite');
    const done = transactionDone(transaction);
    transaction.objectStore('applications').put(record);
    await done;
}

export async function replaceApplication(application) {
    if (!application || !application.public_id) {
        return;
    }

    await reconcileApplicationFromServer(application);
}

/**
 * Applies pulled server changes atomically with cursor persistence.
 * Records with pending/rejected outbox work or open conflicts keep their local
 * base `version` and working overlay so external edits still cause conflicts.
 */
export async function applyPull(payload) {
    const db = await openDatabase();
    const transaction = db.transaction(['applications', 'outbox', 'conflicts', 'meta'], 'readwrite');
    const done = transactionDone(transaction);

    const applications = transaction.objectStore('applications');
    const outbox = transaction.objectStore('outbox');
    const conflicts = transaction.objectStore('conflicts');
    const meta = transaction.objectStore('meta');

    const outboxEntries = await requestToPromise(outbox.getAll());
    const openConflicts = await requestToPromise(conflicts.getAll());
    const opsByPublicId = new Map();

    for (const row of outboxEntries ?? []) {
        if (!opsByPublicId.has(row.public_id)) {
            opsByPublicId.set(row.public_id, []);
        }
        opsByPublicId.get(row.public_id).push(row);
    }

    for (const [publicId, list] of opsByPublicId) {
        opsByPublicId.set(publicId, sortById(list));
    }

    const conflictedAppIds = new Set((openConflicts ?? []).map((row) => row.application_public_id));

    for (const application of payload.applications ?? []) {
        if (!application || !application.public_id) {
            continue;
        }

        const publicId = application.public_id;
        if (conflictedAppIds.has(publicId)) {
            continue;
        }

        const existing = await requestToPromise(applications.get(publicId));
        const allOps = opsByPublicId.get(publicId) ?? [];
        const pendingOps = allOps.filter((row) => row.status !== 'rejected');
        const incomingVersion = Number(application.version) || 1;

        if (!existing || allOps.length === 0) {
            const clean = snapshotFromRecord(application);
            applications.put({
                ...clean,
                version: incomingVersion,
                local_only: false,
                has_pending: false,
                has_rejected: false,
                local_updated_at: null,
                needs_server_refresh: false,
                has_conflict: Boolean(existing?.has_conflict),
                sync_conflict_public_id: existing?.sync_conflict_public_id ?? null,
                _serverSnapshot: { ...clean },
            });
            continue;
        }

        const existingSnapshot = existing._serverSnapshot ?? null;
        const existingSnapshotVersion = Number(existingSnapshot?.version ?? 0);
        const snapshot = !existingSnapshot || incomingVersion >= existingSnapshotVersion
            ? { ...application }
            : existingSnapshot;

        const baseVersion = Number(existing.version) || Number(snapshot.version) || 1;
        const working = composeWorkingRecord({
            snapshot,
            pendingOps,
            allOps,
            version: baseVersion,
            localOnly: false,
            current: existing,
        });

        applications.put(working);
    }

    if (payload.cursor !== undefined && payload.cursor !== null) {
        meta.put({ key: 'cursor', value: payload.cursor });
    }

    await done;
}

export async function clearLocalData() {
    const db = await openDatabase();
    const transaction = db.transaction(STORE_NAMES, 'readwrite');
    const done = transactionDone(transaction);

    for (const name of STORE_NAMES) {
        transaction.objectStore(name).clear();
    }

    await done;
}

export async function schemaVersion() {
    return getMeta('schema_version', SCHEMA_VERSION);
}

/**
 * Generates a 26-character Crockford base32 ULID (48-bit ms time + 80-bit randomness).
 */
export function ulid() {
    const alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    const bytes = new Uint8Array(10);

    if (globalThis.crypto?.getRandomValues) {
        globalThis.crypto.getRandomValues(bytes);
    } else {
        for (let index = 0; index < bytes.length; index += 1) {
            bytes[index] = Math.floor(Math.random() * 256);
        }
    }

    let randomBits = 0n;
    for (const byte of bytes) {
        randomBits = (randomBits << 8n) | BigInt(byte);
    }

    let value = (BigInt(Date.now()) << 80n) | randomBits;
    let encoded = '';

    for (let index = 0; index < 26; index += 1) {
        encoded = alphabet[Number(value & 31n)] + encoded;
        value >>= 5n;
    }

    return encoded;
}
