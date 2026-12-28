# Offline Synchronization Design

> **Status: Phase 8a implemented (server sync API & device auth); 8b–8d pending.** This document defines the full contract; the server-side protocol in "Implemented Phase 8a endpoints" is live.

## Implemented Phase 8a endpoints

Installed `laravel/sanctum` v4.5.0. Device credentials are `PersonalAccessToken` records whose `tokenable` is a `RegisteredDevice` with the single `sync` ability. Registration (`POST /api/v1/sync/device/register`, session-authenticated) returns the plain token once in an HttpOnly, SameSite=Lax cookie `penro_sync_device` (Secure on HTTPS); the token is never written to `localStorage`. Subsequent `/api/v1/sync/*` requests authenticate with that cookie (same-origin CSRF check on unsafe methods) or an `Authorization: Bearer` header. All sync routes are throttled (`throttle:sync`, 60 requests/minute per credential or IP) and every payload is validated server-side.

| Method | Path | Purpose |
|---|---|---|
| `POST` | `/api/v1/sync/device/register` | Register the signed-in administrator's device and issue the HttpOnly credential |
| `GET` | `/api/v1/sync/device` | Current device, open conflict count, last sync log |
| `PATCH` | `/api/v1/sync/device` | Rename the device |
| `DELETE` | `/api/v1/sync/device` | Revoke the device, delete its tokens, forget the cookie |
| `GET` | `/api/v1/sync/pull` | Pull changed applications and fresh lookups with a cursor |
| `POST` | `/api/v1/sync/push` | Push an ordered batch of up to 50 operations |
| `GET` | `/api/v1/sync/conflicts` | List open conflicts for the device |
| `POST` | `/api/v1/sync/conflicts/{conflict}` | Resolve a conflict (`server`, `local`, or `merged`) |

Pull uses a monotonic `sync_changes` change log, not `updated_at`: every server write through `ApplicationWriter`, `ApplicationWorkflow`, or the sync push services appends a row with `(application_id, version, deleted_at)`. The cursor is base64-encoded `{"id": <last change id>}`; a pull returns changes with `id > cursor`, including archived (`deleted_at`) markers, deduplicated to the latest version per application, together with `has_more`, the next `cursor`, lookups, and `server_time`. The log is backfilled once from existing applications on first pull.

Push operations are `create`, `update`, `archive`, `restore`, and `status_change`. Each has an `operation_id` (ULID) recorded in `sync_operations`; replaying the same `operation_id` returns the original response with `replayed: true`, and creating with an existing `public_id` returns `duplicate` with the server copy. Version-matched writes increment `version` and append a `sync_changes` row; stale `base_version` writes create a `sync_conflicts` row and never overwrite the server record. Conflict resolution with `local` or `merged` requires `base_version` to equal the current server version (otherwise HTTP 409 `stale`); resolution increments the version and writes `sync.conflict_resolved`. Every pull and push writes a `sync_logs` audit row.

## Goals

1. Install the system as a PWA on desktop, laptop, tablet, and smartphone.
2. Load the application shell and essential assets without a network.
3. View previously synchronized records while offline.
4. Create and edit application records offline.
5. Queue every local change durably and retry until acknowledged.
6. Synchronize automatically when connectivity returns, with a manual fallback.
7. Show online/offline state, pending count, last sync time, failures, and conflicts.
8. Prevent duplicates when a queued operation is retried.
9. Never silently discard or overwrite conflicting work.

## Non-goals

- Offline access to records that were never synchronized to the device.
- Peer-to-peer device synchronization.
- Replacing the central database with a distributed multi-master system.
- Guaranteeing Background Sync in browsers that do not support it.

## Authority and identity

- MySQL is authoritative.
- Every syncable record has a server-generated bigint `id` and a client-visible `public_id` (ULID).
- Offline-created records receive their `public_id` on the device before the first push.
- `public_id` is unique and is the idempotency key. Replaying a create with the same `public_id` returns the existing record instead of inserting a duplicate.
- Every record has an integer `version`, incremented by the server on each accepted write.

## Local storage model (IndexedDB)

Suggested object stores:

| Store | Key | Contents |
|---|---|---|
| `applications` | `public_id` | Last synchronized/working copy of each record |
| `statuses` | `id` | Status lookup cached for offline forms |
| `municipalities` | `id` | Lookup cache |
| `barangays` | `id` | Lookup cache, indexed by `municipality_id` |
| `cenros` | `id` | Lookup cache |
| `outbox` | auto-increment | Ordered local mutations awaiting sync |
| `meta` | key | Device ID, last pull cursor, last sync time, schema version |
| `conflicts` | `public_id` | Local copies of conflicts awaiting review |

Outbox entry shape:

```json
{
  "operation_id": "ulid",
  "entity": "application",
  "public_id": "01J...",
  "operation": "create|update|delete|restore|status_change",
  "base_version": 3,
  "payload": {},
  "created_at": "2026-12-14T09:00:00+08:00",
  "attempts": 0,
  "last_error": null
}
```

The outbox is written in the same IndexedDB transaction as the local record change so a crash cannot leave one without the other.

## Sync protocol

### Pull

1. Client sends its last successful cursor (`{"id": <sync_changes.id>}`) and known schema version.
2. Server returns records changed after the cursor from `sync_changes`, including deleted/archived markers, plus the next cursor and `has_more`.
3. Client applies changes only if the server version is newer than its local synchronized version.
4. Lookups and statuses are returned with each pull and may be refreshed on a slower cadence.

### Push

1. Client sends an ordered batch of outbox operations.
2. Server authenticates the device, validates each payload, and processes operations in a transaction.
3. For each operation:
   - **Create:** if `public_id` already exists, return the existing record (idempotent success). Otherwise insert, set version 1, write a status log if applicable, and write an activity log.
   - **Update:** compare `base_version` with the server version. Equal → apply, increment version, log. Stale → create a conflict record and return the server copy. Never overwrite.
   - **Delete/archive:** apply with the same version comparison; soft delete on the server.
   - **Status change:** append a status log and update the current status in the same transaction, with version checking.
4. Server returns per-operation results: `applied`, `duplicate`, `conflict`, `rejected`, or `retry`.
5. Client removes acknowledged operations, keeps retryable ones, and stores conflicts for review.
6. Sync log records counts, duration, and errors.

### Ordering

Operations are processed in the order queued. Dependent operations on the same record are coalesced where safe; otherwise they remain ordered by the outbox sequence.

## Conflict detection and resolution

- Detection is version-based, not timestamp-based.
- A conflict stores both payloads, the base version, and the server version.
- The UI presents a side-by-side comparison and requires the administrator to choose the server version, the local version, or a merged edit.
- Resolution itself is a normal versioned update, so it cannot silently clobber a newer change.
- Conflicts remain open until explicitly resolved and are visible on the dashboard.

## Device registration and revocation

1. The administrator signs in and registers a device with a human-readable name and platform.
2. The server issues a device-scoped credential through Sanctum. The credential is stored in a secure, HttpOnly context where possible; it is never written to `localStorage`.
3. Each sync request verifies that the device exists, belongs to the authenticated user, and is not revoked.
4. Revoking a device blocks future sync. The device clears its local dataset the next time it can reach the server. The limitations of remote wiping an offline device are documented for administrators.
5. `registered_devices.last_seen_at` and `last_sync_at` support device management.

## PWA and caching

- A web app manifest defines name, icons, theme color, display mode, and start URL.
- The service worker precaches the application shell, compiled CSS/JS, fonts, and icons.
- Navigations use a network-first strategy with a cached shell fallback.
- Static assets use cache-first with versioned cache names.
- API responses are not cached blindly; record data is synchronized into IndexedDB.
- A new service worker activates only after the user confirms or after a safe update point, to avoid mixing asset versions.
- Offline fallback pages explain what is available and link to the local records view.

## Connectivity and triggers

- `navigator.onLine` and explicit reachability checks drive the indicator. `onLine` alone is not proof that the server is reachable.
- Sync attempts run:
  1. on manual button press,
  2. when the browser fires `online`,
  3. when the application regains focus, subject to a cooldown,
  4. on a periodic timer while the app is open and online.
- Background Sync is used only when supported and feature-detected. The manual and foreground mechanisms remain the reliable fallback.
- Failed attempts use bounded exponential backoff with jitter and preserve the outbox.

## Security and local data protection

- Offline data may contain applicant names, locations, and financial values. Treat the device as sensitive.
- IndexedDB is not encrypted by the browser. Mitigations: device passcode/biometric lock, screen lock policy, device revocation, and cache purge on sign-out or revocation.
- Do not store plaintext passwords or raw API tokens in IndexedDB or `localStorage`.
- CSRF protection applies to cookie-based web requests. API requests use device-authenticated tokens with scoped abilities.
- Sync endpoints are rate limited and validate every payload server-side.
- Local caches must be cleared on administrator sign-out when the device is shared, with a clear warning about unsynced changes.

## Failure handling

| Failure | Behavior |
|---|---|
| Network unavailable | Keep outbox, show offline state, retry later |
| Server 5xx | Retry with backoff; do not discard data |
| Validation rejection | Mark operation as rejected, surface the error for correction |
| Version conflict | Store conflict, block that record's further pushes until resolved |
| Revoked device | Stop sync, require re-registration, purge local data after acknowledgment |
| Duplicate create | Treat as success and reconcile with the returned record |
| Partial batch failure | Apply per-operation results; retry only retryable entries |

## Test plan (Phase 8)

- Offline create, update, archive, and restore, then sync online.
- Retry of an already-applied create does not duplicate.
- Stale update produces a conflict and does not overwrite the server record.
- Conflict resolution increments the version and logs activity.
- Pull applies server changes without clobbering pending local edits.
- Revoked device is rejected.
- Outbox survives a page reload and a browser restart.
- Service worker serves the shell offline.
- Manual sync works when Background Sync is unavailable.

## Open questions

1. Which records may be created offline? All application records, or only drafts?
2. Should the administrator be allowed to force-resolve a conflict without reviewing both payloads? (Current design: no.)
3. What is the retention policy for sync logs and conflict payloads?
4. Which device credential storage mechanism will be used on shared PENRO computers?
