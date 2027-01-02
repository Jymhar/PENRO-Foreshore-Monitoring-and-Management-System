# Offline Synchronization and PWA Contract

> **Status: Phase 8 complete (8a server sync API & device auth; 8b–8d PWA shell, IndexedDB store/outbox, offline `/applications` workspace, client sync engine, and conflict review).** Last updated: 2027-01-02.

This document is the implemented contract for offline operation, device-authenticated synchronization, conflict review, and the PWA shell. Server endpoints live in `app/Http/Controllers/SyncController.php`, `app/Services/Sync/*`, `routes/api.php`, and `routes/web.php`. Browser code lives in `resources/js/offline*.js` and `public/sw.js`.

## Goals

1. Install the system as a PWA on desktop, laptop, tablet, and smartphone.
2. Load the application shell and essential assets without a network.
3. View previously synchronized records while offline.
4. Create and edit application records offline on the existing `/applications` routes.
5. Queue every local change durably and retry until acknowledged.
6. Synchronize automatically when connectivity returns, with a manual fallback.
7. Show online/offline state, pending count, last sync time, failures, and conflicts.
8. Prevent duplicates when a queued operation is retried.
9. Never silently discard or overwrite conflicting work.

## Non-goals and offline scope boundaries

- Offline access to records that were never synchronized to the device.
- Peer-to-peer device synchronization or a distributed multi-master database. MySQL is always authoritative.
- Guaranteeing Background Sync in browsers that do not support `SyncManager` (foreground/manual sync remain the primary mechanisms).
- Offline support for features that are intentionally **online-only** on `/applications`:
  - Administrative notes (`ApplicationRemark` records and the `application.remark_added` workflow). Offline forms edit the scalar `remarks` column on `applications`, not `application_remarks` notes.
  - Full server `statusLogs` history. Offline record detail shows cached status fields plus queued local `status_change` operations; full history loads when online.
  - Creating new barangays from the barangay picker. Offline forms select from cached barangays only (barangay creation stays on the online form/server flow).
  - Permanent deletion of archived records (`ApplicationWorkflow::deleteArchived()` is disabled offline). Permanent delete cascades `sync_changes` rows and writes no tombstone, so archive (`deleted_at`) is the only deletion marker propagated to offline clients.
  - Editing fields, changing status, or archiving an already-archived record without restoring it first (restore is supported offline).
  - Resolving conflicts created by another device. `GET /conflicts` and conflict resolution are scoped to the authenticated `RegisteredDevice`; opening another device's conflict from the dashboard shows an explanation modal naming that conflict resolution belongs on the device that created it.

## System invariants preserved by sync

- Live database queries online: Livewire `/applications` pages are untouched while the server is reachable; IndexedDB is populated in the background for offline use.
- Active records by default; archived records live on the `tab=archived` tab. Archived records are excluded from dashboard/register active counts and exports.
- Missing values render as `—` in the UI (including offline UI) and blank in exports — never fabricated `0` or `0%`.
- `application_number` is **not** globally unique (reused across years); both online and offline forms warn on duplicates without blocking save.
- Status is append-only: `update` operations and non-status conflict resolutions never change `application_status_id`. Status changes happen only through `create` (initial status) or `status_change` operations (and their conflict resolutions), which write `application_status_logs`.

## Authority and identity

- **MySQL is authoritative.** `public_id` (26-character Crockford base32 ULID) is the client-visible, globally unique idempotency key; bigint `id` stays server-internal (sync payloads reference lookups by integer FK `id` and records by `public_id`).
- Offline-created records mint `public_id` and `operation_id` on the device via `ulid()` in `resources/js/offline-db.js` (48-bit millisecond timestamp + 80-bit randomness from `crypto.getRandomValues`, encoded to 26 Crockford characters). Server-side `HasPublicId` generates ULIDs for online-created rows.
- `version` is an integer incremented **only by the server** on each accepted write (`ApplicationWriter::create` sets `1`; `update`, `archive`, `restore`, `status_change` and non-`server` conflict resolutions increment it by 1). IndexedDB `applications.version` is always the last known **server** version, never incremented locally.
- Replaying an already-processed `operation_id` returns the stored response from `sync_operations` with `replayed: true` instead of executing twice. Pushing `create` with an existing `public_id` (including soft-deleted) returns `duplicate` with the server record instead of inserting.

## Device registration, credentials, and revocation

### Token model

- `laravel/sanctum` **v4.5.0** is installed. A device is a `registered_devices` row (`RegisteredDevice` model with `HasApiTokens`), owned by a `users` row (`user_id` — the single administrator).
- Each registration mints a Sanctum `PersonalAccessToken` named `sync-<device.public_id>` with the single ability `['sync']`. The token's `tokenable` is the `RegisteredDevice`, not `User`.
- Device registration lives on the **web** route stack (`routes/web.php`, route name `sync.device.register`) with middleware `['auth', 'throttle:sync']`, so it requires an authenticated administrator session plus Laravel CSRF protection (`X-CSRF-TOKEN` header from the page meta tag).
- Registration validates `device_name` (required, string, max 100) and `platform` (nullable, string, max 50). It creates the `RegisteredDevice` (`last_seen_at = now()`), creates its token, writes a `device.registered` activity log, and returns `201` with `{device: {public_id, name, platform, last_seen_at, last_sync_at, revoked_at}}` plus cookie `penro_sync_device`.

### Cookie storage and promotion (never in JS storage)

- Cookie `penro_sync_device` (`ResolveDeviceToken::COOKIE_NAME`) attributes:
  - value: raw Sanctum `plainTextToken` (`<id>|<secret>`);
  - lifetime: `60 * 24 * 365` minutes (1 year); path `/`; domain `null` (host-only);
  - `HttpOnly: true` (JavaScript cannot read it); `SameSite: Lax`;
  - `Secure: $request->isSecure()` — `true` behind the trusted HTTPS proxy because `X-Forwarded-Proto: https` is trusted from loopback (`trustProxies(at: ['127.0.0.1', '::1'])` in `bootstrap/app.php`); `false` over plain HTTP;
  - excluded from Laravel cookie encryption (`encryptCookies(except: [ResolveDeviceToken::COOKIE_NAME])`), because Sanctum already hashes/stores token secrets and expects the raw plain token.
- The token is **never** written to `localStorage`, `sessionStorage`, or IndexedDB, and client JS never reads the cookie value.
- On `/api/v1/sync/*` requests, `ResolveDeviceToken` runs before `AuthenticatesRequests` in Laravel's middleware priority list (`prependToPriorityList` in `bootstrap/app.php`) and:
  1. If there is no `Authorization: Bearer` header and `penro_sync_device` is present, sets `Authorization: Bearer <cookie value>` and request attribute `syncTokenFromCookie = true`.
  2. Sets `config(['sanctum.guard' => []])` so Sanctum authenticates **only** the device bearer token — a web session cookie alone never satisfies `auth:sanctum` on sync endpoints.
- Explicit `Authorization: Bearer <token>` requests (API clients) are also supported and take precedence over the cookie; explicit bearer requests are not subject to cookie-origin checks (`syncTokenFromCookie` false).

### `/api/v1/sync` middleware stack and checks

Routes in `routes/api.php` use `['throttle:sync', ResolveDeviceToken::class, 'auth:sanctum', EnsureActiveDevice::class]` in that order:

1. `throttle:sync` — `RateLimiter::for('sync')` in `AppServiceProvider`: `Limit::perMinute(60)->by($request->user() !== null ? $request->user()::class.':'.$request->user()->getKey() : $request->ip())` (`429` with `Retry-After` when exceeded). Because `throttle:sync` is listed **before** `ResolveDeviceToken` and `auth:sanctum` in this group, device bearer/cookie tokens are not yet authenticated when the limiter runs, so sync API requests are normally keyed by **client IP (60/min per IP)**. Registration (`web` route `['auth', 'throttle:sync']`) runs `auth` first, so it is keyed by `App\Models\User:<id>` (**60/min per user**).
2. `ResolveDeviceToken` — cookie-to-Bearer promotion and `sanctum.guard = []` (above).
3. `auth:sanctum` — authenticates the `PersonalAccessToken`; resolves `tokenable` (`RegisteredDevice`). Failure → `401` JSON `{"message": "..."}`.
4. `EnsureActiveDevice`:
   - Rejects if authenticated model is not a `RegisteredDevice` (`401`, "A registered device token is required.") or `currentAccessToken()` is not a `PersonalAccessToken` / lacks `can('sync')` (`401`, "The device token is missing the sync ability.").
   - On **unsafe methods** (`!$request->isMethodSafe()`) that came from the cookie (or have no Bearer header): rejects `403` `"Cross-site sync requests are not allowed."` when:
     - `Sec-Fetch-Site` header is `cross-site` or `none`, or
     - `Origin` is absent/`null` while `syncTokenFromCookie` is true and `Sec-Fetch-Site` is not `same-origin`, or
     - `Origin` host (case-insensitive), effective port (explicit port, else 443 for `https` / 80 for `http`), or scheme (case-insensitive) differs from the request's host, port, or scheme (default ports normalized so `https://host` and `https://host:443` match).
   - Revocation check: if `$device->isRevoked()` (`revoked_at !== null`) or owning `$device->user` is missing, deletes the presented token and returns **`403`** with body `{"message": "This device has been revoked. Clear local data and register again.", "code": "device_revoked"}` and a `Set-Cookie` forgetting `penro_sync_device`.
   - On success: updates `registered_devices.last_seen_at`, and sets request attributes `syncDevice` (`RegisteredDevice`) and `syncUser` (owning `User`, used as the actor/author for `ApplicationWriter`, `ApplicationWorkflow`, and activity logs).
- `last_seen_at` is refreshed on every authenticated sync request; `last_sync_at` is refreshed on every successful `pull` or non-throwing `push` (also on pulls/pushes that complete with per-item conflicts or rejections).

### Revocation and sign-out (server side)

- `SyncDeviceService::revoke` (`DELETE /api/v1/sync/device`) deletes **all** Sanctum tokens of that `RegisteredDevice`, sets `revoked_at = now()`, and writes a `device.revoked` activity log. The `registered_devices` row itself is retained so `sync_logs`, `sync_conflicts`, and activity history keep their foreign key. Self-revoke response is `200 {message: "Device revoked."}` and forgets the cookie. A revoked device row that still presents a non-deleted token gets `403 device_revoked` and token deletion.
- `SyncDeviceService::rename` (`PATCH /api/v1/sync/device`) updates `device_name` (`required`, string, max 100) and writes `device.renamed`.
- `LogoutController` (`POST /logout`) also revokes the current browser's sync credential before invalidating the session: it reads the raw `penro_sync_device` cookie (rawurldecoded if needed), calls `PersonalAccessToken::findToken`, deletes **all tokens of that `RegisteredDevice`** if its `user_id` matches the signed-in user, forgets the cookie on the redirect, logs `auth.logout`, calls `Auth::logout()`, invalidates the session, and regenerates the CSRF token. Thus signing out on a shared computer invalidates that browser's device token on the server even if someone later recovers the cookie.

## Endpoint reference

### Summary table

| Method | Path | Middleware / auth | Success response |
|---|---|---|---|
| `POST` | `/api/v1/sync/device/register` | `web` stack, `auth` (session), `throttle:sync`, CSRF token | `201` `{device}` + `Set-Cookie: penro_sync_device=...` |
| `GET` | `/api/v1/sync/device` | `throttle:sync`, `ResolveDeviceToken`, `auth:sanctum`, `EnsureActiveDevice` | `200` `{device, open_conflicts, last_sync}` |
| `PATCH` | `/api/v1/sync/device` | same sync group (+ same-origin check) | `200` `{device}` |
| `DELETE` | `/api/v1/sync/device` | same sync group (+ same-origin check) | `200` `{message}` + forgets cookie |
| `GET` | `/api/v1/sync/pull` | same sync group | `200` `{applications, cursor, has_more, lookups, server_time}` |
| `POST` | `/api/v1/sync/push` | same sync group (+ same-origin check) | `200` `{results, summary, server_time}` |
| `GET` | `/api/v1/sync/conflicts` | same sync group | `200` `{conflicts}` (open conflicts for **this device only**) |
| `POST` | `/api/v1/sync/conflicts/{conflict}` | same sync group (+ same-origin check) | `200` `{status: 'resolved', resolution, application, conflict}` or `409` `{status: 'stale', ...}` |

`{device}` shape (`SyncController::serializeDevice`):
`{"public_id": "01J...", "name": "Field phone", "platform": "Android", "last_seen_at": "ISO-8601|null", "last_sync_at": "ISO-8601|null", "revoked_at": null}`.

### Endpoint details

- **`POST /api/v1/sync/device/register`** (web middleware group also applies `ValidateCsrfToken`): body `{device_name: "Field phone", platform: "Android"}`. `422` on validation failure; `401`/redirect to `/login` for guests without JSON accept (client always sends `Accept: application/json`, receiving `401` JSON).
- **`GET /api/v1/sync/device`**:
  - `open_conflicts` is an **integer count of open conflicts for this device only** (`device_id = current device`). This differs from the dashboard's "Offline sync conflicts" panel, which counts **all** open `sync_conflicts` rows globally.
  - `last_sync` is the device's most recent `sync_logs` row by `finished_at` projected to `{direction, status, records_pushed, records_pulled, conflicts, finished_at}`, or `null`.
- **`GET /api/v1/sync/pull`**: query `cursor` (nullable string, max 255) and `limit` (nullable integer, 1..1000, default 500). See [Pull](#pull).
- **`POST /api/v1/sync/push`**: JSON body `{operations: [ ... ]}` where `operations` must be an array with **1..50** items and each item an array/object (`operations.*` `required|array`). An invalid outer batch fails with HTTP `422` (`{message, errors}`) and processes nothing. Each item is then validated individually inside `processOperation` (item failures return per-item results, not HTTP `422`). See [Push](#push).
- **`GET /api/v1/sync/conflicts`**: returns `{conflicts: [...]}` for `device_id = current device` and `status = 'open'`, newest first. Serialized conflict shape (`serializeConflict`):
  ```json
  {
    "public_id": "<conflict ULID>",
    "application_public_id": "<application ULID or null>",
    "base_version": 3,
    "server_version": 5,
    "local_payload": {"operation_id": "...", "entity": "application", "operation": "update", "public_id": "...", "base_version": 3, "payload": {}},
    "server_payload": {"id": 12, "public_id": "...", "version": 5, "application_status_id": 1, "deleted_at": null},
    "status": "open",
    "resolution": null,
    "created_at": "ISO-8601|null",
    "resolved_at": null
  }
  ```
  Note the two different ULIDs: `{conflict}` in the route and `conflicts.public_id` in IndexedDB are the **conflict's** `public_id` (`SyncConflict::getRouteKeyName()` = `public_id`), while `application_public_id` identifies the application record. Unknown conflict ULIDs return `404`. Passing a conflict ULID owned by another device or already resolved returns `422` with `errors.conflict = ["This conflict is not open for this device."]`.
- **`POST /api/v1/sync/conflicts/{conflict}`**: JSON body:
  - `resolution`: required, `in:server,local,merged`.
  - `base_version`: `required_if:resolution,local,merged`, integer, `min:1` (`server` ignores/does not require it).
  - `payload`: `required_if:resolution,merged`, array; `payload.*` has only `nullable` at the outer request-validation layer — concrete field types/lengths are enforced by `fieldUpdateRules()` or the status-change validator inside the resolution branch (see [Conflict resolution](#conflict-resolution)).

### HTTP status codes on sync endpoints

| Status | Meaning | Client (`offline-sync.js` `api()`) reaction |
|---|---|---|
| `200` / `201` | Success (including per-item `conflict`/`rejected` entries inside a `200` push body) | Handled by per-operation result logic |
| `401` | Missing/invalid device token, non-device tokenable, missing `sync` ability, or unauthenticated registration | Clears `device_public_id` and `device_info` meta (in-memory `state.device = null`); **keeps all local records and outbox**, shows re-registration prompt; **no backoff scheduled** |
| `403` with `code: "device_revoked"` | Device revoked on server | `handleRevokedDevice()`: stops sync, purges IndexedDB (`clearLocalData()`) and `penro-pages` caches, emits `penro:local-data-cleared` `{reason: 'revoked'}`, prompts re-registration |
| `403` other | Cross-site cookie request rejected (or forbidden registration) | Treated as non-retryable-class 4xx: error message surfaced and backoff scheduled (user can retry manually) |
| `404` | Conflict route-model binding (`public_id`) not found | Non-408/429 4xx branch: message surfaced + backoff |
| `409` with `status: "stale"` | Conflict resolution `local`/`merged` `base_version` no longer equals current server `version` | `resolveConflict` catches it, updates cached conflict's `server_payload` / `server_version` from `application`, re-renders review modal with fresh server values and a stale notice (conflict stays open, modal stays open) |
| `419` | CSRF/session token mismatch (`ValidateCsrfToken` on web/session-mapped requests) | Client shows "Your login session expired. Sign in online to continue." (falls into 4xx branch) |
| `422` | Outer batch invalid, validation failure on resolve input, conflict not open for this device, underlying application deleted, empty/non-updatable fields on `local`/`merged`, invalid merged fields, invalid `cursor` | Message surfaced + backoff; per-item push validation errors are `200` item results, not `422` |
| `429` | `throttle:sync` exceeded (60/min) | Message "Sync rate limit reached..." + backoff honoring `Retry-After` (numeric seconds × 1000, minimum 2000 ms) |
| `5xx` / `status 0` (network/timeout) | Server or network failure (fetch abort at timeout: default 20s API timeout, 15s conflicts/revoke, 10s device check) | Outbox untouched; `status: 0` or 5xx triggers bounded exponential backoff with jitter |

Client `fetch` options on every sync API call: `credentials: 'same-origin'`, `cache: 'no-store'`, `Accept: application/json`, `X-Requested-With: XMLHttpRequest`, `Content-Type: application/json` when a body is present, and `X-CSRF-TOKEN` from `<meta name="csrf-token">` on non-`GET`/`HEAD` requests. `/api/` responses are never cached by the service worker.

## Local storage model (IndexedDB)

Database name `penro_foreshore_offline`, IndexedDB version **1** (`DB_VERSION = 1`, `SCHEMA_VERSION = 1` exposed via `schemaVersion()` which reads `meta.schema_version` defaulting to `1`). Five object stores (implemented in `resources/js/offline-db.js`):

| Store | Key | Indexes | Contents |
|---|---|---|---|
| `applications` | `public_id` (keyPath) | `deleted_at` (`deleted_at`), `updated_at` (`updated_at`) | Cached server fields plus local working overlay and local-only metadata flags |
| `outbox` | `id` (keyPath, `autoIncrement: true`) | `public_id` (`public_id`), `created_at` (`created_at`) | Ordered local operations awaiting sync; `allOutbox()` always sorts by numeric `id` |
| `lookups` | `key` (keyPath) | — | Single row `{key: 'all', data: {statuses, municipalities, barangays, cenros, hash}}` written by `saveLookups` |
| `meta` | `key` (keyPath) | — | `{key, value}` rows. Used keys: `cursor`, `last_sync_at`, `device_public_id`, `device_info`, `schema_version` (read with default `1`; `setMeta('schema_version', ...)` is available for migrations) |
| `conflicts` | `public_id` (**conflict** ULID, keyPath) | `application_public_id` (`application_public_id`) | Open conflicts for this device, each with an added `cached_at` ISO timestamp (`upsertConflicts` / `replaceConflicts`) |

Lookup item shapes from `SyncSerializer::lookups()` (also includes a top-level `hash = sha256(json_encode($lookups))`):
- `statuses`: `{id, name, sort_order}` ordered by `sort_order` (the 8 statuses).
- `municipalities`: `{id, name, code, latitude, longitude}` ordered by `name` (municipality reference coordinates only — never parcel polygons).
- `barangays`: `{id, municipality_id, name}` ordered by `municipality_id`, `name`.
- `cenros`: `{id, name, code}` ordered by `name`.

### Local record metadata flags

`LOCAL_META_KEYS` (stripped whenever a clean server-shaped snapshot is taken by `snapshotFromRecord`):

- `_serverSnapshot`: last known clean server state of the record, captured the first time a local edit touches a non-`local_only` cached record. Used to rebuild the working view when operations are discarded or rejected.
- `local_only`: `true` for records created offline that have not yet been acknowledged by the server (and kept true while a `create` remains their base).
- `has_pending`: `true` while non-rejected outbox operations exist for this record.
- `has_rejected`: `true` when rejected outbox entries exist for this record.
- `local_updated_at`: ISO timestamp of the last local mutation (distinct from server `updated_at`).
- `needs_server_refresh`: flag maintained by reconciliation/pull to hint a refresh is pending (cleared on local writes).
- `has_conflict` and `sync_conflict_public_id`: `true` / conflict `public_id` when an open conflict exists for this record (maintained both by push conflict results and by `replaceConflicts`, which clears flags when conflicts disappear from the server's open list).

Local record shape invariant: `version` stays the last known server version (`1` for never-synced `local_only` creates). The optimistic working view is derived by `overlayOps(serverApp, pendingOps)` applying non-rejected operations in `id` order (merging `payload` fields for `create`/`update`, setting `application_status_id` for `status_change`, and setting/clearing `deleted_at` for `archive`/`restore`).

### Outbox entry shape and atomic writes

Every local mutation (`queueOperation`) runs inside **one IndexedDB `readwrite` transaction spanning `['applications', 'outbox']`** (`transaction.oncomplete` awaited) so the optimistic record change and its outbox entry commit or roll back together. A page reload or browser crash cannot persist one without the other.

Outbox entry shape:

```json
{
  "id": 14,
  "operation_id": "01JDEVICEMINTEDULID000001",
  "entity": "application",
  "operation": "create|update|archive|restore|status_change",
  "public_id": "01JAPPLICATIONULID0000000",
  "base_version": 3,
  "payload": {},
  "created_at": "2027-01-02T09:00:00.000Z",
  "attempts": 0,
  "last_error": null,
  "errors": null,
  "status": "pending"
}
```

- `base_version` stored on creation is `null` for `create`, else current local `version` (or `lastPending.base_version`, fallback `1`).
- `status` is `'pending'` or `'rejected'` (there is no separate `'syncing'` persisted status; single-flight in-memory `syncPromise` prevents concurrent runs from the same tab).
- `errors` holds Laravel's `{field: [messages]}` validation error map when rejected (`markOutboxRejected`); `last_error` holds the human message. `attempts` increments via `markOutboxAttempt` on transport/batch failures and unknown non-ack results. The sync modal displays `pending` and `rejected` counts and per-entry validation errors.

### Client-side coalescing (`queueOperation`)

Before appending a new outbox row, `queueOperation` looks at the last **non-rejected** entry for that `public_id` (`lastPending`, ordered by `id`) and coalesces only safe consecutive combinations (reusing `lastPending` and keeping its original `operation_id` and `created_at`):

| New op | `lastPending.operation` | Result |
|---|---|---|
| `update` | `create` | Merged into `create.payload` (`{...create.payload, ...payload}`); local record updated in place with `local_only: true`; outer `operation` stays `create` (initial status stays `create.payload.application_status_id`). |
| `status_change` | `create` | Folds `application_status_id` into `create.payload.application_status_id` (initial status at push time); `remarks` from the status change are **not** pushed into `create` (create has no status-log remark parameter); local `application_status_id` updated. |
| `update` | `update` | Shallow-merges payload into last `update` payload (`{...old, ...new}`). Status is never in update payloads. |
| `status_change` | `status_change` | Shallow-merges payload (`application_status_id`, `remarks`) into last `status_change`. |
| `archive` when `current.deleted_at` is already set, or `restore` when `current.deleted_at` is already clear | any `lastPending` | No-op: returns `lastPending` without adding a redundant outbox row. |
| Anything else (including `archive`↔`restore` alternation, `update` after `status_change`, etc.) | — | Appends a new outbox row with a fresh `operation_id`. |

`archive`/`restore` payloads are `{}` (or empty for field purposes). Because coalescing preserves the existing outbox row, coalesced entries keep their original queue position and `base_version`.

### Reconciliation rules (client IndexedDB)

- **`reconcileApplicationFromServer(serverApp)`** (called on push `applied`/`duplicate` ack and after conflict resolution): runs in one transaction over `['applications', 'outbox', 'conflicts']`; reads all outbox rows for `serverApp.public_id` (`allOps`) and `pendingOps` (`status !== 'rejected'`), replaces `_serverSnapshot` with `{...serverApp}`, sets `version = Number(serverApp.version) || 1`, and composes the working record via `composeWorkingRecord` overlaying `pendingOps` on the new snapshot (`local_only: false`, `has_pending: pendingOps.length > 0`, `has_rejected: allOps.some(status === 'rejected')`, `local_updated_at` = latest `allOps` `created_at` or `null`, `needs_server_refresh: false`). It does **not** delete rows from `conflicts`; it re-checks `conflicts` for any non-`resolved` conflict on that `application_public_id` and re-applies `has_conflict: true` / `sync_conflict_public_id` if one is still cached (conflict removal happens via explicit `removeConflict` on resolution and `replaceConflicts` during `refreshConflicts`). Thus remaining queued edits on the same record survive a push ack while advancing their base `version` to the acknowledged server version.
- **`applyPull({applications, cursor})`** (runs once per pull page, single transaction over `['applications', 'outbox', 'conflicts', 'meta']`):
  - Reads open `conflicts` in that transaction to build `conflictedAppIds` and **skips any incoming server record whose `public_id` is locally conflicted** — a pull never overwrites conflict context or comparison snapshots mid-review.
  - Groups all local outbox rows for the pulled `public_id` by `id` (`allOps`) and separates `pendingOps` (`status !== 'rejected'`).
  - If `!existing || allOps.length === 0` (record unknown locally, or it has no outbox rows of any status): writes the clean server copy with `version = incomingVersion`, `_serverSnapshot` set to the clean snapshot, and local flags reset (`local_only: false`, `has_pending: false`, `has_rejected: false`, `local_updated_at: null`, `needs_server_refresh: false`), preserving any `has_conflict`/`sync_conflict_public_id` flags on `existing`.
  - If `allOps.length > 0` (the record has pending and/or rejected outbox entries):
    - Updates the base snapshot to the incoming server record when `!existingSnapshot || incomingVersion >= existingSnapshot.version`, otherwise keeps `existingSnapshot`.
    - Keeps outer `version` at **`Number(existing.version) || Number(snapshot.version) || 1`** — deliberately **not** advancing `version` to `incomingVersion` while local operations are queued. Why: outer `version` represents the base version those local edits were made against. If the server moved to `version 4` from another source while local edits are based on `version 3`, pushing later with `base_version: 3` correctly triggers a `409`-style version `conflict` result instead of overwriting `version 4`. By contrast, when *our own* earlier-round push is acknowledged, `reconcileApplicationFromServer` sets `version` to the acked server version so dependent ops in the next round send the new `base_version`.
    - Saves `composeWorkingRecord` overlaying `pendingOps` on the chosen snapshot in `id` order (preserving rejected flags from `allOps` and `localOnly: false`), so pending local edits remain visible on top of fresh server data.
  - Writes `meta.put({key: 'cursor', value: payload.cursor})` in the same transaction whenever `cursor` is non-null (`cursor` advance and record updates commit atomically — a crash mid-page never skips unapplied changes).
- **`discardOutboxOperation(id)`** (single transaction over `applications` + `outbox`): deletes the chosen outbox entry and rebuilds the working record from `_serverSnapshot` plus all remaining non-rejected ops in `id` order (rejected siblings remain listed as rejected). For a never-synced record (`local_only` with no `_serverSnapshot`), it rebuilds from the remaining `create` payload; if discarding removes the `create` of a never-synced record (so no `create` remains), it **deletes the local record and its remaining outbox rows** since it cannot exist on the server without `create`.
- **`retryRejectedOperation(id)`**: resets a rejected entry to `status: 'pending'`, `attempts: 0`, `last_error: null`, `errors: null`, and **mints a fresh `operation_id` ULID** — mandatory because the server caches rejection responses in `sync_operations` by `operation_id` and would otherwise replay the old rejection with `replayed: true`.

## Sync protocol

### Pull

1. Server calls `SyncChangeRecorder::backfill()` on every pull: if `sync_changes` is **completely empty**, it seeds one row per existing application (including soft-deleted, via `withTrashed()->chunkById(200)`) inside one DB transaction (`{application_id, version, deleted_at}`). If `sync_changes` already has any row, backfill is a no-op. The local development DB was migrated and backfilled (`37` `sync_changes` rows for `37` applications).
2. Every server write through `ApplicationWriter` (`create`, `update`), `ApplicationWorkflow` (`changeStatus`, `archive`, `restore`), and sync/conflict paths appends a `sync_changes` row `{application_id, version, deleted_at, created_at}` inside the same DB transaction as the record write. `updated_at` is never used as a sync cursor.
3. Cursor format: base64-encoded JSON `{"id": <last sync_changes.id>}` produced by `encodeCursor`. `parseCursor` also accepts a plain digit string (`ctype_digit`) for convenience; any other non-empty string throws `ValidationException` on `cursor` (HTTP `422`). Null/empty cursor means start from `id > 0` (beginning of log).
4. `SyncService::pull`:
   - Fetches `limit + 1` rows from `sync_changes` with `id > afterId` ordered by `id ASC`, eager-loading `application`.
   - `has_more = rows.count > limit`; page = first `limit` change rows. `cursor` in response is `base64({"id": lastPageChange.id})`, or the input cursor unchanged when the page is empty.
   - Deduplicates within the page to the **latest change row per `application_id`**, then serializes each existing application via `SyncSerializer::application` (soft-deleted models included — archived records arrive as full serialized records with non-null `deleted_at` acting as tombstone markers, plus current field values).
   - Returns `{applications, cursor, has_more, lookups: {statuses, municipalities, barangays, cenros, hash}, server_time: ISO-8601}`.
   - Updates `registered_devices.last_sync_at` and writes `sync_logs` with `direction = 'pull'`, `status = 'completed'`, `records_pulled = count(applications)` (deduplicated count returned), `records_pushed = 0`, `conflicts = 0`, `started_at`/`finished_at`.
   - Hard-deleted (permanently deleted archived) applications leave no `sync_changes` rows due to FK `cascadeOnDelete`; pull therefore never resurrects them on clients that had them, but cannot tombstone-remove them from already-populated IndexedDB caches (documented limitation; hard delete is online-only and intended for cleanup, while archive/restore is the normal lifecycle).
5. Client `pullAll()` pages with `limit=500`, starting from `meta.cursor`, up to **100 pages per sync run** (`while (pages < 100)`), stopping early when `!response.has_more || !response.cursor`. Each page's records and cursor are applied in one IndexedDB transaction (`applyPull`); `lookups` are saved on the first page of the run (every pull response carries fresh lookups and their `hash`).

### Push

#### Client batching and ordering (`pushPending`)

1. `sync()` is **single-flight** per browser tab (`syncPromise` returned if a run is already in progress). A full sync run executes strictly in this order: `refreshConflicts()` → `pushPending()` → `pullAll()` → `refreshConflicts()`. Pulling after pushing means acknowledged records come back with authoritative server state, and conflict lists are fresh both before push (to know blocked records) and after push/pull.
2. `pushPending()` runs up to **25 rounds**:
   - Loads `allOutbox()` filtered to `entry.status !== 'rejected'`, sorted by auto-increment `id`.
   - `blockedPids` (a `Set` of `public_id`) starts with every application `public_id` appearing in `allConflicts()` (locally open conflicts block pushes immediately) and grows during the run.
   - Builds a batch by iterating outbox order and skipping any entry whose `public_id` is in `blockedPids` or already in this round's `seenPids` — guaranteeing **at most one operation per record per round** (so dependent operations on the same record execute in queue order across rounds without client-side `base_version` chain arithmetic) and **at most 50 operations per HTTP batch**.
   - Breaks when outbox (non-rejected) is empty or `batch` is empty (e.g. all remaining entries belong to blocked records).
   - For each batch entry, `base_version` sent on the wire is **`null` for `create`**, and for non-`create` is `Number(record?.version) || Number(entry.base_version) || 1` read live from IndexedDB `getApplication(entry.public_id)` at batch construction time (reflecting prior round acks reconciled onto the record).
3. Wire body per operation sent by client:
   ```json
   {
     "operation_id": "01J...",
     "entity": "application",
     "operation": "update",
     "public_id": "01J...",
     "base_version": 4,
     "payload": {"actual_use": "..."}
   }
   ```
   Client also includes the entry's `base_version` semantics above; extra fields in `payload` on `update` are ignored by the server's `fieldUpdateRules` intersection.

#### Server per-operation envelope validation (`processOperation`)

Validator rules on each item:
- `operation_id`: `required`, string, max 64.
- `entity`: `required`, `Rule::in(['application'])`.
- `operation`: `required`, `Rule::in(['create', 'update', 'archive', 'restore', 'status_change'])`. (`delete` is **not** a sync op name; archival is `archive` and unarchiving is `restore`.)
- `public_id`: `required`, string, `size:26`, regex `/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i` (Crockford ULID).
- `base_version`: `nullable`, integer, `min:0`.
- `payload`: `present`, array.

If envelope validation fails, that item immediately returns `status: 'rejected'` with message `'The operation payload is invalid.'` and `errors` — and is **not** recorded in `sync_operations` (re-sending the same malformed `operation_id` re-validates it).

If envelope validation passes, `SyncOperation::where('operation_id', ...)` is checked first:
- Found → returns the cached `response` array merged with `'replayed' => true` (no side effects, no new `sync_operations` row).
- Not found → dispatches to `applyCreate`/`applyUpdate`/`applyArchive`/`applyRestore`/`applyStatusChange` and persists a `sync_operations` row `{operation_id, device_id, user_id (actor), entity, operation, public_id, application_id (nullable, from result application.id), result (status string), response (full result JSON)}`. Because `record_operation` defaults to `true` for all dispatched results, **validation rejections and conflicts are also cached in `sync_operations`** by `operation_id` (one more reason client retry of a rejected op mints a new `operation_id`). `operation_id` is globally `UNIQUE` across devices (`sync_operations.operation_id` unique index).

#### Server per-operation semantics

Each operation runs in its own DB transaction with `lockForUpdate()` on the target `applications` row (looked up by `public_id` with `withTrashed()`), so concurrent batches serialize per record while one rejected/conflicted record does not roll back other records in the batch (partial batch processing).

Common version gate `conflictIfStale(device, current, operation, allowTrashed = false)`:
- Passes (returns `null`, no conflict) only when `base_version !== null` **and** `(int) base_version === (int) current->version` **and** (`allowTrashed || !current->trashed()`). (`allowTrashed = true` only for `restore`.)
- Otherwise creates `sync_conflicts`:
  - `device_id` = pushing device's id, `application_id` = target id,
  - `base_version` = `(int) ($baseVersion ?? 0)`, `server_version` = `(int) $current->version`,
  - `local_payload` = the **entire operation envelope** (so it carries `operation` and inner `payload` for later resolution), `server_payload` = `SyncSerializer::application($current)` (full serialized current record),
  - `status` = `'open'`.
  - Returns item `{operation_id, status: 'conflict', message: 'The server has a newer version of this application.', conflict_public_id, conflict: serializeConflict(...), application: serializeApplication(current)}`. Nothing on the application is overwritten.

Operation rules and results:

| Op | Pre-checks / duplicate cases | Validation & application | Version & logs |
|---|---|---|---|
| `create` | If `Application::withTrashed()` with `public_id` exists → `duplicate` (`'An application with this public_id already exists.'`) with existing server record (idempotent create). | `applicationRules(creating: true)`: `application_number` (`required|string|max:100`), `application_status_id` (`required|integer|exists:application_statuses,id`), `source_year` (`required|integer|min:1900|max:2100`); optional/nullable: `application_type` (`in:FLA,MLA`), `actual_use` (`max:255`), `actual_occupant` (`max:255`), `total_land_area` (`numeric|min:0|max:9999999999.99`), `market_zonal_value` (`max:999999999999.99`), `improvement_value` (`max:999999999999.99`), `barangay_id`/`municipality_id`/`cenro_id` (`exists` in own tables — note cross-field barangay↔municipality membership is enforced on the online Livewire form, not re-checked in `SyncService` rules, so client forms must validate it too), `date_of_application`/`date_received_by_penro`/`date_released_by_penro`/`date_received_by_ro`/`date_approved_appraisal` (`date`), `approved_provisional_permit` (`max:255`), `provisional_permit_number` (`max:100`), `annual_rental` (`numeric|min:0|max:999999999999.99`), `source_sheet` (`max:50`), `source_row` (`min:0`), `remarks` (`max:65535`). Strings are trimmed and empty strings normalized to `null`. `public_id` is forced from envelope. `ApplicationWriter::create` creates record with `version = 1`, writes initial `application_status_logs` row (`from_status_id = null`, `to_status_id = application_status_id`, fixed initial remark, `changed_by` = device owner), logs `application.created`, records `sync_changes`. | `version = 1`. Failure → `rejected` `'The application payload failed validation.'` + `errors`. Success → `applied` + `application`. |
| `update` | Record missing on server → `rejected` (`errors.public_id`). Stale `base_version` (or record soft-deleted) → `conflict` via `conflictIfStale`. | Intersects `payload` with `fieldUpdateRules()` (`applicationRules(false)` — all field rules above with `sometimes|required` on `application_number`/`source_year`, **minus `application_status_id`**). If intersection empty → `rejected` `'No application fields were supplied.'` (`errors.payload`). Validates intersected fields; on failure `rejected` with `errors`. Calls `ApplicationWriter::update` (`fill`, `version + 1`, `application.updated` activity log, `sync_changes`). | `version + 1`. Status never changed (`application_status_id` stripped by intersection). |
| `archive` | Record missing → `rejected`. Already trashed (`current->trashed()`) → `duplicate` (`'The application is already archived.'`) checked **before** `conflictIfStale`. | `conflictIfStale` (must match `base_version` and not be trashed) → `ApplicationWorkflow::archive`: increments `version` and saves, soft deletes (`deleted_at`), logs `application.archived`, records `sync_changes` with `deleted_at`. `payload` may be `{}`. | `version + 1`. Success → `applied` with fresh serialized record (`deleted_at` set). |
| `restore` | Record missing → `rejected`. `conflictIfStale(..., allowTrashed: true)` runs **before** already-active check (must match `base_version`, trashed allowed). | Already active (`!current->trashed()`) after version gate → `duplicate` (`'The application is already active.'`). Otherwise `ApplicationWorkflow::restore` restores, increments `version`, saves, logs `application.restored`, records `sync_changes` with `deleted_at = null`. | `version + 1`. Success → `applied`. |
| `status_change` | Record missing → `rejected`. `conflictIfStale` (not trashed, matching `base_version`). Validates `payload`: `application_status_id` (`required|integer|exists:application_statuses,id`), `remarks` (`nullable|string|max:65535`). Failure → `rejected` with `errors`. | If target `application_status_id` equals current status id → `duplicate` (`'The application already has this status.'`) with no version change. Otherwise `ApplicationWorkflow::changeStatus` creates `application_status_logs` row (`from_status_id`, `to_status_id`, trimmed `remarks` or `null`, `changed_by` = device owner `user_id`, `changed_at`), updates `application_status_id` and `version + 1`, logs `application.status_changed`, records `sync_changes`. Does **not** write `applications.remarks`. | `version + 1` (only when status actually changes; same-status is `duplicate`). |

#### Push response and client handling of results

Server `200` response:
```json
{
  "results": [ /* one result object per input operation, in input order */ ],
  "summary": { "applied": 7, "conflicts": 1, "rejected": 2 },
  "server_time": "2027-01-02T09:01:00+08:00"
}
```
- Per-op `status` values are `applied`, `duplicate`, `conflict`, or `rejected`. (`applied` results carry `application`; `duplicate` carry `message` + `application`; `conflict` carry `message`, `conflict_public_id`, `conflict`, `application`; `rejected` carry `message` and `errors` map — `errors` normalized by the client whether object of arrays or array.)
- `summary.applied` counts **both** `applied` and `duplicate` item statuses (acknowledged ops); `summary.conflicts` counts `conflict`; `summary.rejected` counts `rejected`.
- `sync_logs` entry for push: `direction = 'push'`, `status = 'completed'` when `conflicts === 0 && rejected === 0`, else `'partial'`; `records_pushed = summary.applied` (applied + duplicate count), `records_pulled = 0`, `conflicts = summary.conflicts`, `error_message` = joined rejection messages (or null). If an unexpected exception escapes the operation loop, `logSync(..., 'failed', ...)` records the exception message and the exception is rethrown (HTTP 500).

Client handling per `result` (`pushPending` matches results back to batch entries by index/`operation_id`):

| Result status | Client action |
|---|---|
| `applied` or `duplicate` | Deletes outbox entry by `id` and calls `reconcileApplicationFromServer(result.application)` (advances `version` to server version, updates `_serverSnapshot`, overlays remaining non-rejected ops on that record). Duplicate create is therefore treated as success and reconciled without duplicating. |
| `conflict` | Deletes the conflicting outbox entry (it now lives safely in `sync_conflicts.local_payload` on server and `conflicts` store locally), upserts `result.conflict` into IndexedDB `conflicts`, adds `public_id` to `blockedPids` for the rest of the run, and updates the cached local record with `has_conflict: true`, `sync_conflict_public_id`, and `has_pending` recomputed from remaining non-rejected ops. Optimistic local values and `version` remain untouched for side-by-side review. |
| `rejected` | Marks the outbox entry `status = 'rejected'` with `last_error`, `errors`, incremented `attempts` (`markOutboxRejected`), and adds `public_id` to `blockedPids` **for the remainder of this run** so later queued ops on that record are not pushed past a rejected predecessor in the same run. |
| Any other status (e.g. a future transient/retry status) | Calls `markOutboxAttempt(entry, message)` (increments `attempts`, stores `last_error`, keeps `status = 'pending'`) and adds `public_id` to `blockedPids` for the remainder of this run — retried later. |

- If the **HTTP batch itself fails** (network error, timeout, 5xx, 429, 401, 403, or outer 422), `pushPending` calls `markOutboxAttempt` on **every entry in that batch** (recording error message) and rethrows to `sync()`'s error handler; **no outbox entries are deleted** on batch-level failure. Already-committed operations from earlier rounds remain safely deduplicated by `operation_id` on retry.

### Ordering summary

- Outbox sequence order is preserved by numeric `id` (`created_at` is display/secondary only).
- Server processes each batch's `operations` array sequentially in the order given (`foreach ($operations as $operation)`), each in its own transaction, never wrapping the whole 50-op batch in one transaction.
- Same-record dependent operations never appear twice in one batch and are never sent while an open local conflict blocks that `public_id`.
- Rejected operations stay parked in `outbox` with `status: 'rejected'` and are skipped by subsequent `pushPending` filters until the administrator corrects/retries them (fresh `operation_id`) or discards them.

## Conflict detection and resolution

### Principles

- Detection is **version-based** (`base_version` vs `applications.version`), never timestamp-based (`updated_at` microsecond precision is for display only).
- A conflict stores both payloads (`local_payload` with the original operation envelope, `server_payload` with the full serialized server record at conflict time), `base_version`, and `server_version`.
- Conflicts **never overwrite** server data on creation or during push/pull.
- Conflicts remain `open` until explicitly resolved on the owning device; there is no force-resolve endpoint and no automatic resolution.
- The UI presents side-by-side review (base version, server version, local values, field-by-field comparison and full payload context) and requires an explicit choice of `server`, `local`, or `merged`.

### Resolution semantics (`SyncService::resolveConflict`)

Preconditions before entering transaction:
- Route `{conflict}` resolved by conflict `public_id` (`404` if nonexistent).
- `$conflict->device_id === $device->id` and `$conflict->status === 'open'`, else `422` `errors.conflict`.
- Input validation (`422` on failure): `resolution` required in `server,local,merged`; `base_version` required for `local`/`merged` (int ≥1); `payload` required array for `merged`.
- `$conflict->application` must be non-null, else `422` `errors.conflict = ['The underlying application no longer exists.']`. Because `$conflict->application` is a standard Eloquent `BelongsTo` relation on soft-deleting `Application`, it applies the `SoftDeletingScope`: if the server application is currently archived (`trashed()`), this precondition returns `422` even though the row still exists (see [Known limitations](#known-limitations-carried-into-phase-9)). (The same relation is used in `serializeConflict` for `application_public_id`, which serializes as `null` while the application is soft-deleted.)

Inside one DB transaction (`lockForUpdate()` on application with `withTrashed()`):

- Common check for `local` and `merged` only: if `(int) validated.base_version !== (int) current.version`, returns (not throws) `['status' => 'stale', 'message' => 'The server version changed while the conflict was open.', 'server_version' => current.version, 'application' => serialize(current)]` → controller returns **HTTP `409`**. Conflict stays `open` and **nothing on the application or conflict row changes**. Client updates cached `server_payload`/`server_version` in IndexedDB `conflicts` and re-renders the review modal with the new server values so the administrator reviews fresh state before re-submitting.
- `resolution === 'server'`: **no `base_version` check and no write to the application at all** (`version` and fields stay exactly as they are on the server now, not necessarily even the old `server_payload` snapshot). Only the conflict row is closed.
- `resolution === 'local'` or `'merged'` (after `base_version` match):
  - `payload` = `$conflict->local_payload['payload'] ?? []` for `local`, or `$validated['payload']` for `merged`.
  - Branch by original `$localOperation = $conflict->local_payload['operation'] ?? 'update'`:
    - `archive` **and `resolution === 'local'`**: if `$current->trashed()` → `writer->update($current, [], $actor)` (bumps version only, leaves archived); else `workflow->archive($current, $actor)` (archives and bumps version).
    - `restore` **and `resolution === 'local'`**: if `$current->trashed()` → `workflow->restore($current, $actor)` (restores and bumps version); else `writer->update($current, [], $actor)` (bumps version only).
    - `status_change` (for either `local` or `merged`): `resolveStatusChangeConflict($current, $payload, $actor)` — validates `application_status_id` (`required|integer|exists:application_statuses,id`) and `remarks` (`nullable|string|max:65535`). If `application_status_id` already equals current status → `writer->update($current, [], $actor)` (version bump only, no duplicate status log); otherwise `workflow->changeStatus(...)` appends one status log row and increments version. Note for `local` it uses `local_payload.payload` (the original `status_change` payload, which contains only status + remarks); for `merged` the client merge form supplies `{application_status_id, remarks}`.
    - Everything else (`update`/`create` `local`/`merged`, and also `merged` submitted on an `archive`/`restore` conflict via raw API): `$fields = array_intersect_key($payload, $this->fieldUpdateRules())` — intersects with non-status field rules (`application_status_id` is **always excluded**, including for `create` conflicts; choosing `local`/`merged` on a `create` conflict updates non-status fields on the existing server record and never changes its status). If `$fields === []` → throws `ValidationException` `errors.payload = ['No application fields were supplied for this resolution.']` (HTTP `422`, transaction rolls back). Otherwise validates `$fields` against `fieldUpdateRules()` (`422` on invalid field values) and calls `writer->update($current, normalizeAttributes($fields), $actor)` (`version + 1`, `application.updated`, `sync_changes`).
- Finally (all three resolutions, once no exception/stale return):
  - Updates conflict row: `status = 'resolved'`, `resolution` (`server`/`local`/`merged`), `resolved_by` = actor user id (`$device->user_id`), `resolved_at = now()`. `local_payload`, `server_payload`, `base_version`, and `server_version` are preserved for audit.
  - Writes `sync.conflict_resolved` activity log on the application (`"Sync conflict resolved with the {$resolution} version."`, actor = owning user).
  - Returns `200` `{status: 'resolved', resolution, application: serialize(current fresh state), conflict: serializeConflict(refreshed)}`.

Client `resolveConflict(conflictPublicId, {resolution, base_version?, payload?})` in `offline-sync.js`:
- Sends conflict `public_id` (URL-encoded) to `/api/v1/sync/conflicts/{conflict}`.
- On `{status: 'resolved', application}`: removes the conflict from IndexedDB `conflicts`, runs `reconcileApplicationFromServer(response.application)` (advances `version`, updates `_serverSnapshot`, overlays any remaining non-rejected outbox ops for that record), refreshes `GET /conflicts`, emits state, and kicks off `sync({manual: true})` so remaining queued operations push immediately.
- On HTTP `409` `status: 'stale'`: `offline-sync.js` updates cached conflict `server_payload` and `server_version` in IndexedDB `conflicts` (`upsertConflicts`), emits state, and returns `{status: 'stale', message, server_version, application}` without closing anything. The caller in `offline-modals.js` keeps the modal open and calls `renderConflictModal` with `staleMessage` (showing the stale notice banner with refreshed server values and a warning toast `"Conflict is stale. Review the refreshed server version."`) so the administrator reviews fresh server state before choosing again.

### Review modal UX guards (`offline-modals.js`)

- Choice buttons: `Keep server version` (`server`), `Use my offline version` (`local`, when allowed for op), and merge editor (`merged`, when supported).
- `archive` and `restore` conflicts offer only `server` and `local` (no merge editor — field merging makes no sense for pure archive/restore intent).
- `status_change` hides the `local` button if `localPayload.application_status_id` is null/missing; merge editor for `status_change` edits target status + status remarks and validates `validateStatusChangeValues` with `maxRemarks: 2000` (client stricter than server 65535), **allowing same-as-server target status** because the server handles it by version-bumping only (documented behavior of `resolveStatusChangeConflict`).
- Field merge editor is offered only for `update`, `create`, and `status_change` ops; merge validation runs with `partial: false, includeStatus: false` (all required non-status fields like `application_number` and `source_year` must be present and non-blank in the merged payload; `application_status_id` is excluded). Applying a merge asks `window.confirm` before submitting.
- `GET /conflicts` and IndexedDB `conflicts` contain only this device's open conflicts. If a conflict link from the global dashboard refers to a conflict created by **another** device registration (e.g., another browser profile or a device that re-registered after sign-out), `openConflictModal` (after attempting one manual sync refresh) renders: **"This conflict is not available on this device."** explaining that review belongs on the device that pushed the conflicting change, with an optional link to open the application record and an "Open sync settings" button.

## PWA and caching (`public/` shell files and `public/sw.js`)

### Manifest, icons, and layout hooks

- `public/manifest.webmanifest`:
  - `name`: `PENRO Foreshore Monitoring and Management System`; `short_name`: `PENRO Foreshore`;
  - `start_url`: `/applications`; `scope`: `/`; `display`: `standalone`; `orientation`: `any`;
  - `background_color`: `#f7f5f0`; `theme_color`: `#183D32`; `lang`: `en-PH`;
  - `icons`: `/icons/icon-192.png` (192×192, purpose `any`), `/icons/icon-512.png` (512×512, `any`), `/icons/icon-maskable-512.png` (512×512, `maskable`).
- `resources/views/layouts/app.blade.php` includes `<meta name="csrf-token">`, `<meta name="theme-color" content="#183D32">`, `<link rel="manifest" href=".../manifest.webmanifest">`, favicon/apple-touch-icon links, and `@vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/offline.js'])`.
- `vite.config.js` adds `resources/js/offline.js` to the Laravel plugin `input` so `npm run build` emits a hashed `offline-*.js` chunk (code-splitting shared `offline-*.js` modules into 16 modules) and records it in `public/build/manifest.json`. Production build is required (`public/hot` must not exist) so service worker precaching and phone clients load the same compiled assets.

### Service worker lifecycle and update safety

Service worker script: `/sw.js` (served from origin root, default scope `/`), registered by `offline.js`.

- Caches:
  - `penro-shell-<version>`: `<version>` is the **first 8 bytes (16 lowercase hex characters)** of the SHA-256 digest (`crypto.subtle.digest('SHA-256', ...)` in `digest()`) of the exact `/build/manifest.json` response text. Holds precached shell routes, Vite build files, discovered font/asset URLs, and icons.
  - `penro-meta`: tiny Cache Storage metadata holding two `Response` JSON entries keyed by synthetic paths: `/__penro-sw-meta/shell-cache` (`META_KEY`, active shell cache name `{shellCacheName}`) and `/__penro-sw-meta/pending-shell-cache` (`META_PENDING_KEY`, `{shellCacheName, version}` of an installed-but-not-yet-activated worker). Survives worker restarts so a restarted active worker never deletes or confuses its own shell cache.
  - `penro-pages`: runtime HTML navigation cache. Keys are `pathname + search` (`pageCacheKey(url)`, origin-relative, not full origin URL).
  - Fallback edge case: if no shell pointer or `penro-shell-*` cache exists (e.g., very first load went offline mid-install), `getActiveShellCacheName()` falls back to `penro-shell-fallback`, trying to cache `/offline.html` on demand.
- **`install` (`installShell()`):**
  1. Fetches `/build/manifest.json` with `{cache: 'no-store', credentials: 'same-origin'}`. If not `ok`, install throws (worker does not install).
  2. Hashes manifest text via `digest()` (first 8 digest bytes rendered as 16 hex chars) → `shellCacheName = 'penro-shell-' + version`; opens that cache.
  3. Collects all `entry.file`, `entry.css[]`, and `entry.assets[]` paths from every manifest entry (covers CSS, `app.js`, `offline.js` and its code-split imports, and bundled assets).
  4. Fetches compiled `.css` files and regex-parses `url(...)` references (skipping `data:`, `blob:`, `#...` and cross-origin URLs) to also precache **self-hosted Inter `.woff2` font files** and other CSS-referenced assets.
  5. Adds fixed `SHELL_ROUTES` (`/offline.html`, `/manifest.webmanifest`) and `STATIC_ASSETS` (`/favicon.svg`, `/favicon.ico`, `/apple-touch-icon.png`, `/icons/icon-192.png`, `/icons/icon-512.png`, `/icons/icon-maskable-512.png`).
  6. Precaches with `Promise.allSettled` (individual non-OK/cross-type asset failures do not abort the entire install) storing responses where `response.ok && response.type === 'basic'`.
  7. Records `pending-shell-cache` in `penro-meta` — **deliberately leaves the active `shell-cache` pointer untouched**, so the currently running old service worker keeps serving its matching shell version while the new one waits.
  8. Best-effort seeds `/applications` HTML into `penro-pages` (8-second fetch timeout, `no-store`, stored only if `isCacheablePageResponse`) so first offline visits to the register work even before the user manually visited it.
  9. **Never calls `self.skipWaiting()` on its own.**
- **Update activation (user-confirmed safe point):**
  - `offline.js` listens to SW `updatefound` / registration `waiting` state and shows an update banner (`#offline-sw-update`) when a new worker is installed and waiting.
  - Clicking the update action checks for unsaved/dirty forms (confirm dialog if dirty), sets a `swReloadPending` flag, and posts `{type: 'SKIP_WAITING'}` to the waiting worker.
  - Only on `message` `{type: 'SKIP_WAITING'}` does the worker run `event.waitUntil(self.skipWaiting())`.
  - On `activate`, worker resolves active shell from `installingShellCacheName` (same worker lifecycle) → `pending-shell-cache` → existing active pointer, writes it to `META_KEY`, deletes all other `penro-shell-*` caches, and calls `self.clients.claim()`. It intentionally does **not** delete `penro-pages` on activate.
  - Page listens for `controllerchange` and reloads **once only when `swReloadPending` is set** (i.e. after explicit user confirmation), avoiding surprise reloads on background updates or first install.

### Fetch strategies (`sw.js` fetch handler)

Applies only to `request.method === 'GET'` and `url.origin === self.location.origin`. Non-`GET` and cross-origin requests pass through to the browser untouched.

| Request class | Strategy | Exact behavior |
|---|---|---|
| `/api/` or `/livewire/` (prefix match) | **Never intercepted / never cached** | SW returns immediately from `fetch` listener (no `respondWith`). All sync API calls and Livewire updates always hit the network directly. |
| Navigations (`request.mode === 'navigate'`) | **Network-first** with 4.5s timeout, cached fallback on network failure or `status >= 500` | Fetches with 4.5s abort timeout. If `isCacheablePageResponse(response, url)` (`response.ok && !response.redirected && type === 'basic'` and `Content-Type` contains `text/html`, excluding `/login` and `/logout*`), caches under `pathname + search` in `penro-pages`. If `response.status >= 500`, tries cached offline fallback first and returns it if found (otherwise returns the 5xx response). On thrown network/timeout error, tries cached offline fallback. Fallback order `matchOfflinePage(url)`: (1) exact `pathname + search` in `penro-pages`; (2) for `/applications` paths (`/applications` or `/applications/...`), `pathname`-only key in `penro-pages`, then `/applications` key; (3) for **non-application** paths only exact match was tried, so falls to precached `/offline.html` in active shell cache; (4) if even `/offline.html` is unavailable, returns a plain-text `503` `"You are offline. Reconnect to load this page or open /applications."`. |
| Static assets (`isCacheableStaticAsset`) | **Cache-first** in active shell cache | Excludes `/build/manifest.json` and `/sw.js` explicitly (always fetched fresh from network). Matches `/build/*`, `/icons/*`, `/fonts/*`, and extensions `css, js, mjs, woff, woff2, ttf, otf, png, svg, ico, webmanifest`. Lookup order: active shell cache by `pathname` → `caches.match(pathname)` across **all** caches (so assets from a previous still-installed shell remain reachable while a new worker waits or a page from before update loads an old hash) → network fetch; caches `ok` `basic` responses (except `/build/manifest.json`) into active shell cache by `pathname`. |
| Everything else (other same-origin `GET` XHR/fetch) | Not intercepted | Handled by browser network stack directly. |

`penro-pages` is **purged** (all `penro-pages*` cache names deleted) via `{type: 'CLEAR_PAGE_CACHES'}` message to active/controller service worker **and** direct `caches.delete` from the page on administrator sign-out and device revocation (`clearCachedPages()`). Cached HTML pages are never treated as authoritative record data — IndexedDB is the record cache; cached HTML only supplies the page shell/bootstrap to boot the offline workspace.

`public/offline.html` is a self-contained (inline-styled, no external CSS/JS dependency) static fallback page explaining:
- that you are offline and the live server cannot be reached right now;
- what **is** available offline (previously synchronized application records and queued edits on `/applications`, which sync automatically when reconnected);
- a link/button to open `/applications` and a link back to dashboard/home context. Non-application offline navigations land on this page rather than a browser network error.

### Background Sync (feature-detected enhancement)

- Client feature-detects `'serviceWorker' in navigator && 'SyncManager' in window` (`registerBackgroundSync()`). After a sync run that leaves non-rejected outbox entries (and when queued while supported), it calls `registration.sync.register('penro-sync-outbox')` (silently caught if permission/policy rejects it).
- `sw.js` listens for `sync` events with `event.tag === 'penro-sync-outbox'` and `event.waitUntil(notifyClients({type: 'RUN_SYNC'}))` broadcasting to all window clients (`includeUncontrolled: true`). Note this design uses open page clients to run authenticated sync (HttpOnly cookie + same-origin fetch in window context); the service worker itself does not perform push batches. `offline-sync.js` listens for `navigator.serviceWorker` `message` `{type: 'RUN_SYNC'}` and calls `sync()`.
- Browsers without `SyncManager` (e.g. iOS Safari / Firefox) lose nothing essential because manual, `online`-event, focus/visibility, periodic, and backoff-timer triggers run in the open page.

## Offline `/applications` workspace (client UI architecture)

Livewire pages themselves were **not** rewritten to dual-mode; instead `resources/js/offline.js` + `offline-workspace.js` layer an offline workspace on top while leaving online Livewire behavior identical:

- **Online with reachable server:**
  - `/applications`, `/applications/create`, `/applications/{public_id}`, `/applications/{public_id}/edit` render normal Livewire components reading live MySQL via Eloquent (active default, archived tab, URL filters, `wire:navigate`, online validation/messages).
  - Boot calls `checkServerReachable(true)` once and `refreshDevice()` + `sync()` (non-blocking background sync) to keep IndexedDB populated with server records, lookups, and conflicts so later offline sessions have data.
  - Online status is reflected in the header pill (`data-online-pill`): `Online` (green), `Offline` (browser `!navigator.onLine`), or `Server offline` (`navigator.onLine` true but `/up` unreachable / failing).
- **When offline mode activates** (any `/applications*` route while `!navigator.onLine || serverReachable === false`, or after SW network-first fallback serves cached `/applications` HTML offline and boot detects unreachable server):
  - Renders into `#offline-workspace` (`div` in layout) and hides `<main id="main-content">` only while the offline workspace is active (`hidden`). Keeps sidebar, header, online pill, sync button (`#offline-sync-trigger`, with pending/rejected/conflict badge), banner root (`#offline-banner-root`), modal root (`#offline-modal-root`), and toast root (`#offline-toast-root`) working.
  - Navigation inside the workspace uses capture-phase `click` interception on plain same-origin `<a>` links (skips modifier clicks, `target`, `download`, `#`, `mailto:`, `tel:`, `wire:navigate` handled cleanly) + `history.pushState` / `popstate` + `renderWorkspaceRoute(pathname, search)`. URL contract mirrors online register via `parseIndexParams`/`buildIndexUrl` (`q`, `status`, `municipality`, `cenro`, `year`, `missing`, `missing-rental`, `tab=active|archived`, `sort` in `date|number|occupant|area|rental|status|year`, `direction`, `page`, `PER_PAGE = 15`), rendered against IndexedDB records (`offline-index.js`).
  - Routes supported offline: `/applications` index (mobile cards + desktop table, 2-col mobile KPIs, collapsible filters with active badge, active/archived tabs, `—` for missing values), `/applications/create` (new form), `/applications/{public_id}` (record detail from cache), `/applications/{public_id}/edit` (edit form — blocked for archived records, prompting restore).
  - While offline-like (`isOfflineLike()`), clicking non-`/applications` internal links (e.g. sidebar `/dashboard`, `/location`, `/rental`, `/reports`) is intercepted and renders a **"Page not available offline"** view explaining that page requires the live server and linking back to `/applications` (history URL updated so Back works). Once back online with a reachable server, non-register links navigate normally again.
- **Connectivity transitions:**
  - Never auto-reloads or auto-navigates on reconnect. When reachability returns while the offline workspace is showing, a banner appears: **"Back online — live server data is available."** with **"Sync now"** and **"Back online — Reload live data"** buttons; reload confirms first if the form is dirty. (While still offline, banner shows offline state, pending counts, and a Sync now option.)
  - Auto-refresh of the offline workspace (`refreshWorkspace`) is skipped when on create/edit with `formDirty` or with focus inside an `INPUT`/`TEXTAREA`/`SELECT`, so background sync events never overwrite keystrokes. Notices from archive/save actions are passed through navigation and displayed once (`navigateToHref({notice})`).
  - `?conflicts=open` and `?conflict=<conflictPublicId>` deep-link parameters on `/applications` are handled by `handleIndexDeepLinks` when the offline workspace renders (opens conflict review modal or sync modal, then `replaceState` strips the params to clean register URL). Separately, dashboard conflict links carry `data-offline-open-conflicts` and are intercepted in `offline.js` in **all states (online and offline)**:
    - Link with `conflict=<id>` on an online non-workspace page: prevents default, runs `sync({manual: true})`, then `openConflictModal(conflictId)` directly over the current page (no full navigation).
    - Link with `conflicts=open` (no specific `conflict` id) while online: opens the Sync & device modal directly.

### Offline CRUD and client validation (`offline-forms.js`, `offline-record.js`, `offline-rental.js`)

- **Create offline:**
  - Mints `public_id` and `operation_id` client-side ULIDs.
  - Requires `application_number` (≤100 chars) and `application_status_id` (valid cached status id) and `source_year` (integer 1900..2100) just like server create rules; validates numeric/date/length fields and municipality-scoped barangay selection client-side before queueing. Validates with full-form mode (`partial: false`) on submit so blank `source_year` or `application_number` produces inline errors rather than being silently omitted.
  - New record stored with `version: 1`, `deleted_at: null`, `local_only: true`, `_serverSnapshot: null`, `has_pending: true`; queued as `operation: 'create'` with `base_version: null` and full field `payload` including initial `application_status_id`.
  - Full active application records can be created offline (not restricted to drafts); initial status is required and validated both client- and server-side.
- **Edit offline:**
  - Form pre-fills from the cached working record; on submit `diffUpdatePayload` computes only changed non-status fields (never includes `application_status_id` or local metadata flags). Empty diff → toast "No changes to save" and no outbox row.
  - Uses `partial: false` edit validation with live per-field error clearing once submitted (`attemptedSubmit`) so clearing a previously non-empty required field surfaces an error.
  - Duplicate `application_number` check against cached local records warns but still allows save (application numbers repeat legitimately across years).
  - Queueing `update` overlays payload onto local working copy in the same IndexedDB transaction as outbox write.
- **Status change offline:**
  - Separate modal/section on record detail (active records only; archived records must be restored first): `status_change` payload `{application_status_id, remarks}`.
  - Client `validateStatusChangeValues` caps status `remarks` at **2000** characters (stricter than server `65535`) — note empty/unchanged target status rejected client-side against current working status (`ApplicationWorkflow` would reject duplicates anyway; if status becomes duplicate by the time it pushes after another status change, server returns `duplicate` which reconciles cleanly).
  - Offline detail page displays queued local status operations on the record instead of claiming they are already in server `statusLogs`.
- **Archive and restore offline:**
  - `archive` queues `operation: 'archive'`, sets local `deleted_at` (moves record from active tab to archived tab locally); `restore` queues `operation: 'restore'`, clears local `deleted_at` back to active. Optimistic overlay handles both.
- **Annual rental calculator offline (`offline-rental.js`):**
  - Exact port of `App\Services\Applications\AnnualRentalCalculator`: land appraisal = `bcmul(bcmul(area, market_zonal_value, 6), '0.03', 6)` rounded to 2 decimals; improvement appraisal = `bcmul(improvement_value, '0.01', 6)` rounded to 2 decimals; `annual_rental` = sum of the two rounded 2-decimal money amounts (rounded again via `roundMoney`). Rounding each component first (rather than rounding only the sum) matters for cent-level parity with the server.
  - Bit-for-bit PHP parity is achieved via exact IEEE-754 double decomposition (`formatBinaryFixed` matching C `sprintf('%.6F')`/`'%.2F'` ties-to-even), BigInt micro-unit (`value × 10^6`) BCMath scale-6 multiplications, and a port of PHP's `_php_math_round` (`PHP_ROUND_HALF_UP`).
  - Non-numeric, negative (`< -0.000001`), or non-finite inputs return `null` (`—` in UI — never fabricated `0`); tiny negative inputs between `-0.0000005` and `0` normalize to `'0'` just like PHP `normalize()`.
  - Manual rental override is allowed with a mismatch warning comparing entered value to computed value; missing inputs show `—` rather than fabricating `0`.

### Sync & device UI (`offline-modals.js`, `offline.js`)

- Header `Sync` button (`#offline-sync-trigger`, `[data-open-sync]`) opens the Sync & device modal with:
  - Connection/sync status: online/server-reachable state, syncing spinner, last sync time (`last_sync_at` meta), pending count, rejected count, open conflicts count, next automatic retry time when backoff is active, last run summary, and any error/notice banner.
  - Device section:
    - If no device registered on this browser (or plain `401` cleared device meta): **Register this device** form (`device_name` pre-filled from browser/platform guess, editable ≤100; `platform` auto-detected string ≤50) enabled only while online — calls `POST /api/v1/sync/device/register` with CSRF header, saves `device_public_id` and `device_info` to IndexedDB `meta`, refreshes `GET /api/v1/sync/device` and runs `sync({manual: true})`.
    - If registered: device name, platform, `last_seen_at`/`last_sync_at`, open conflict count for device (`GET /device` returns `open_conflicts` int and `last_sync` log row), rename form (`PATCH /device`), and Revoke device button (`DELETE /device` after confirm; purges local IndexedDB and `penro-pages` caches). Also refreshes device status on boot when online via `refreshDevice()` — if `GET /device` returns `401` (token deleted by server sign-out elsewhere or expired) it clears device meta so UI prompts registration rather than leaving stale device info.
  - Actions: **Sync now** (`sync({manual: true})`), Register Background Sync (automatic when pending remain and supported), Clear/re-register info.
  - **Outbox queue tab/list:** pending entries in order with op label, application number/public id, created time, attempts, `last_error`; rejected entries highlighted with server `errors` per field (normalized from object-of-arrays or flat array) and message, with per-entry **Retry** (`retryRejectedOperation` → fresh `operation_id` + `sync({manual: true})`) and **Discard** (`discardOutboxOperation` after confirm, rebuilding local record from `_serverSnapshot`) buttons.
  - **Conflicts tab/list:** this device's open conflicts from IndexedDB (synced from `GET /api/v1/sync/conflicts`), each opening `openConflictModal(conflict.public_id)` for side-by-side comparison (`server_payload` vs `local_payload.payload` diff table + base/server version badges + merge form or explicit buttons, with `window.confirm` on merge apply and inline server `422` field error display without closing modal).

### Dashboard conflict visibility and live updates

- `resources/views/pages/⚡dashboard.blade.php` renders an **"Offline sync conflicts"** panel (`aria-label="Offline sync conflicts"`, `data-offline-sync-conflicts-section`):
  - Count badge `openSyncConflictCount` = global `SyncConflict::where('status', 'open')->count()` (**all devices**, so conflicts are visible on the dashboard even before the offending device comes online). Resolved conflicts are excluded.
  - Subtitle explains conflicts never overwrite server data and that conflicting records' pushes stay paused; shows `Review conflicts` link → `/applications?conflicts=open` and lists up to 10 latest open conflicts (limit in dashboard query — displays `"Showing X of Y open conflicts."` when more exist) with application number (linked to record `wire:navigate`), device name (`device.device_name` or `Unknown device`), `Base v{b} vs server v{s}`, relative age, and a **Compare & resolve** button linking to `/applications?conflicts=open&conflict={conflict.public_id}` with `data-offline-open-conflicts` (plain link without `wire:navigate` so `offline.js` capture handler intercepts it in all states).
- `updateDashboardConflictSection()` in `offline-modals-core.js` also appends any locally cached conflicts for **this device** that are not already in the server-rendered list (useful right after an offline push conflict before dashboard re-render), marked `"This device"` with a note that conflicts are resolved by the device that created them. It never removes server-rendered items.
- Dashboard online figures (KPIs, charts, totals, attention counts) continue to read live MySQL with soft-delete exclusion — offline IndexedDB records are never mixed into online dashboard numbers.

## Connectivity and sync triggers

### Reachability and online indicator

- `navigator.onLine` alone is not treated as proof of server reachability. `isServerOnline()` requires `navigator.onLine && state.serverReachable !== false`; `isOfflineLike()` is `!navigator.onLine || state.serverReachable === false`.
- `checkServerReachable(force = false)`:
  - Returns `false` immediately when `!navigator.onLine` (sets `serverReachable = false`).
  - Cached result reused for **10 seconds** (`Date.now() - lastReachabilityCheck < 10_000`) unless `force = true` or result is still `null`; concurrent callers share one in-flight `reachabilityPromise` unless `force`.
  - Performs `fetch('/up', {method: 'GET', credentials: 'same-origin', cache: 'no-store', signal})` with **4.5s** `AbortController` timeout; `ok` = `response.ok`, any throw/timeout sets `serverReachable = false`. `/up` is Laravel's built-in health route configured in `bootstrap/app.php` (`health: '/up'`), excluded from web-session heaviness and never cached by SW (`/up` is not HTML-nav or static asset).

### Automatic and manual triggers (`setupSyncTriggers` in `offline-sync.js`)

| Trigger | Condition and cooldown/backoff interaction |
|---|---|
| Manual Sync now button / banner Sync now / post-resolve sync | `sync({manual: true})`. Bypasses `nextRetryAt` backoff gate (still single-flight via `syncPromise`); checks `navigator.onLine` and `checkServerReachable(true)`. |
| Browser `online` event | Resets `nextRetryAt = 0` and clears retry timer (clears backoff penalty on network reconnect), runs `checkServerReachable(true)`, then calls `sync()` (non-manual, `nextRetryAt` now 0). |
| Browser `offline` event | Immediately sets `state.serverReachable = false` and emits state (UI pill switches to `Offline`, offline workspace activates on `/applications`). Does not clear outbox. |
| Window `focus` and `visibilitychange` (becoming `visible`) | Runs `focusSync()`: only when document visible and `navigator.onLine`, and only if more than **30 seconds** (`FOCUS_COOLDOWN_MS = 30_000`) since last focus sync; calls `sync()` (non-manual, respects `nextRetryAt`). |
| Periodic timer | Every **60 seconds** (`PERIODIC_INTERVAL_MS = 60_000`), when `navigator.onLine && !state.syncing`, calls `sync()` (non-manual, respects `nextRetryAt`). |
| Backoff retry timer | Scheduled `setTimeout` for `delay` after a retryable failure; fires only if `navigator.onLine` (clears `nextRetryAt = 0` and calls `sync()`). Plus a **2-second watchdog interval** that re-triggers `sync()` if `nextRetryAt` has passed (within 500ms early window), `retryTimer` is absent, and browser is online — protects against browser timer throttling/coalescing. |
| Background Sync (`SyncManager`) | When supported and registered under tag `penro-sync-outbox`, SW `sync` event posts `RUN_SYNC` to window clients → `sync()` (non-manual, respects `nextRetryAt` and reachability). |

### Backoff and retry timing (`backoffDelay`, `scheduleBackoff`)

- Formula: `base = min(60_000, 1_000 * 2 ** max(0, attempts - 1))` ms (`1s, 2s, 4s, 8s, 16s, 32s, 60s, 60s...`), plus **jitter** `floor(random() * 1_000)` ms (`0–999 ms`), maximum ≈ 60,999 ms. `attempts` (`backoffAttempts` in module state) increments once per scheduled retryable failure and resets to `0` (along with `nextRetryAt = 0` and timer cleared) on a fully completed `sync()` run.
- `Retry-After` header handling: `api()` parses numeric `Retry-After` seconds (`Number(header)`) and converts to ms (`error.retryAfter = seconds * 1000` when finite and > 0; HTTP-date form is not parsed by client and falls back to normal backoff). `scheduleBackoff` uses `Math.max(error.retryAfter, 2_000)` ms when present (at least 2s), else `backoffDelay`.
- Non-manual `sync()` calls return early (without setting `syncing`) while `Date.now() < nextRetryAt`, except `online` handler and manual `sync({manual: true})` which clear or bypass the gate. Manual sync is still gated by `syncPromise` single-flight and reachability.
- `scheduleBackoff` is **not** called for `device_revoked` (`code`) or `401` status (those stop sync until re-registration rather than hammering the server). Reachability failure (`/up` unreachable) also schedules backoff via `scheduleBackoff(null)` so offline/sever-down periods do not poll aggressively every 60s.

## Security and local data protection

- **Device credential only in HttpOnly cookie:** raw Sanctum token exists only in the `penro_sync_device` HttpOnly cookie (or explicit `Authorization: Bearer` header for non-browser API clients). Never stored in `localStorage`, `sessionStorage`, or IndexedDB, never logged to console by client code. IndexedDB `meta` stores only `device_public_id`, `device_info` (non-secret device metadata), `cursor`, `last_sync_at`, `schema_version`.
- **Ability and tokenable scoping:** sync endpoints require `RegisteredDevice` tokenable + `sync` ability + non-revoked device; `sanctum.guard = []` prevents web-session impersonation on `/api/v1/sync/*` (except `/register` which is deliberately session-authenticated to bootstrap the cookie). Even with `ResolveDeviceToken` in the global priority list, its only effect is promoting the cookie to an `Authorization: Bearer` header (ignored by non-Sanctum web routes) and setting `sanctum.guard = []` (which affects Sanctum guard config on requests passing through that middleware; for web Livewire/session routes `ResolveDeviceToken` is **not** globally prepended to `web` middleware — it is prepended to the *priority list* so when its class is present in a route's middleware stack it runs before `AuthenticatesRequests`; standard web routes do not include `ResolveDeviceToken`, so web session auth on `/applications`, `/logout`, and `/api/v1/sync/device/register` is completely unaffected). Registration itself runs on `web` stack with `auth` + CSRF + `throttle:sync`.
- **CSRF and same-origin protections:**
  - Registration (`POST /api/v1/sync/device/register` in `web` routes) is protected by Laravel's `ValidateCsrfToken` and session `auth`.
  - Sync `/api/v1/sync/*` routes are in `api.php` (no session CSRF middleware needed) and rely on: (a) bearer token secrecy (never readable by cross-site JS), (b) `SameSite=Lax` cookie (not sent on cross-site POSTs), and (c) defense-in-depth `EnsureActiveDevice` same-origin checks (`Sec-Fetch-Site` and `Origin` scheme/host/effective-port comparison) on all unsafe cookie-origin requests. Explicit bearer requests are exempt from `Origin` check because they cannot be ambiently attached by a browser cross-site form.
- **Rate limiting and server-side validation:** every endpoint is behind `throttle:sync` (60/min). Every operation envelope and field payload is validated server-side regardless of client validation; `local`/`merged` resolution re-validates merged/original fields server-side with `fieldUpdateRules`; `status_change` and its resolutions validate status id and remarks length; ULIDs are regex-checked; cursor parsing rejects malformed values with `422`.
- **Audit trail:** server records `activity_logs` for `device.registered`, `device.renamed`, `device.revoked`, `application.created`, `application.updated`, `application.status_changed`, `application.archived`, `application.restored`, `sync.conflict_resolved`, `auth.login`, `auth.logout` with `user_id` (device owner for device-originated writes), IP address, user agent, subject identifiers, and timestamps. `sync_logs` additionally records every pull/push run with counts, conflict count, error summary, `started_at`, `finished_at` (`SyncLog` also has ULID `public_id`).

### Cache and local data purge matrix

`clearLocalData()` clears **all five IndexedDB object stores** (`applications`, `outbox`, `lookups`, `meta`, `conflicts`) in one `readwrite` transaction. `clearCachedPages()` deletes all `penro-pages*` Cache Storage entries both via SW message (`CLEAR_PAGE_CACHES`) and directly from `caches` API. Note `clearLocalData()` also clears `meta.cursor`, so after re-registration the next pull starts from cursor `null` (full pull of `sync_changes`, paginated, rebuilding cache cleanly).

| Event | Server token/cookie action | Client IndexedDB + page cache action | Outbox/unsynced protection |
|---|---|---|---|
| Administrator clicks Sign out | `LogoutController` deletes all tokens of the cookie's device (for this user), forgets `penro_sync_device` cookie, invalidates session | Client intercepts `form[data-logout-form]` submit, counts pending outbox + rejected outbox + open conflicts from IndexedDB; if `pending + rejected + conflicts > 0` shows `window.confirm` warning listing **Pending changes**, **Rejected changes**, **Open conflicts** and stating unsynced work on this device will be permanently removed. If confirmed (or counts are 0), runs `clearLocalData()` and `await clearCachedPages()`, then calls native `form.submit()` (bypassing handler recursion via `submittingLogout` flag) | Explicit warning confirmation before destructive purge; cancel leaves outbox and session untouched |
| Self-revoke (`DELETE /api/v1/sync/device` from Sync modal) | Deletes device tokens, sets `revoked_at`, logs `device.revoked`, forgets cookie | Client confirms (warns about unsynced items), calls `clearLocalData()` + `clearCachedPages()` after server success | Confirmation dialog warns before wiping |
| Server responds `403 {code: 'device_revoked'}` (device revoked from another browser/session) | Server deletes presented token, forgets cookie | `handleRevokedDevice()` stops sync (no backoff), runs `clearLocalData()` + `clearCachedPages()`, emits `penro:local-data-cleared` with `detail: {reason: 'revoked'}`, updates UI to "register again" state | Local unsynced changes on that revoked device cannot be pushed and are purged per contract; warning surfaced in UI |
| Plain `401` on sync (token missing/invalid, token deleted by another browser's sign-out on same `RegisteredDevice`, session lost, or `EnsureActiveDevice` token check failure — not `device_revoked`) | Cookie may remain in browser but is rejected | Clears **only** `device_public_id` meta and `device_info` meta (`setMeta('device_info', null)`) and in-memory `state.device = null`; **keeps `applications`, `outbox`, `lookups`, `cursor`, and `conflicts` intact**; shows `"Device authorization is required. Register this device to resume syncing (local changes are kept)."`; **no backoff scheduled** | Local changes are explicitly preserved across re-registration |

> **Important operational nuance on re-registration after `401`:** `registerDevice` always creates a **new** `registered_devices` row (new `id` and `public_id`) and a new token. Preserved local outbox operations push fine under the new device credential. However, `sync_conflicts` rows carry `device_id` of the **old** `RegisteredDevice`; open conflicts belonging to the old device row are not returned by `GET /conflicts` for the new device and cannot be resolved with the new device's token (`422`). If a conflict was already open before token loss, resolve it before revoking/re-registering or keep the same device token (avoid signing out / losing cookie until resolved). Dashboard still displays such open conflicts globally with their original device name. This ownership rule is intentional (only the pushing device can review its conflict context) and is documented for administrators.

### Offline device revocation limitation and mitigations

- **A server cannot force-wipe a device that is offline or never contacts the server again.** Server-side revocation (`DELETE /device` → `SyncDeviceService::revoke`) deletes the device's Sanctum tokens and sets `revoked_at`. Because tokens are deleted, subsequent requests from that device fail at `auth:sanctum` with **`401`** (which the client treats as an authorization-expiry state that **keeps local data** so work is not lost on accidental token loss). The `403 device_revoked` auto-purge path fires only when a request still authenticates to a `RegisteredDevice` whose `revoked_at` is non-null (or when the device revokes itself via `DELETE /device` while online, which purges locally on success).
  - **Consequence for a lost offline device:** revoking a lost device's tokens from another browser immediately blocks all server sync for that credential, but **does not erase IndexedDB data physically stored on the lost offline device**. Likewise, if someone later signs in on that browser and registers a *new* device, plain `401` handling did not wipe old local caches. **Do not rely on token revocation alone to erase data from a lost offline device.** Mitigations:
    - Device passcode / biometric lock and OS account separation (dedicated OS user profile per PENRO administrator).
    - Automatic screen lock policy and full-disk encryption (BitLocker/FileVault/Android/iOS device encryption).
    - Sign-out purge on shared PENRO computers (which wipes IndexedDB and page caches and deletes tokens on the server).
    - Browser storage eviction policies / not storing offline caches on public shared machines beyond the shift; installing as a PWA under the user's own OS profile.
- IndexedDB itself is **not encrypted by the browser** and contains applicant names, locations, permit details, and financial values (`total_land_area`, `market_zonal_value`, `improvement_value`, `annual_rental`) as well as `server_payload` in conflicts. Treat physical/browser-profile access to registered devices as sensitive.
- Never store plaintext passwords, session cookies in JS, or raw API tokens in IndexedDB or `localStorage`.

### Retention policy

- `sync_logs` (pull/push audit rows), `sync_operations` (idempotency cache including original `response` JSON), and **resolved `sync_conflicts`** (with `local_payload`, `server_payload`, `resolution`, `resolved_by`, `resolved_at`) are **retained indefinitely** in MySQL. No pruning command or scheduled cleanup job is configured in Phase 8; retention/archival policy can be revisited deliberately in Phase 9/10 if table size grows.
- Consequence of indefinite `sync_operations` retention: idempotency by `operation_id` never expires while rows exist (subject only to FK cascades on `device_id`/`user_id` delete or `registered_devices` removal, which never happens through revoke since revoke keeps the device row). `application_id` on `sync_operations` is `nullOnDelete` so hard-deleting an application keeps the idempotency record.
- `activity_logs` are likewise retained indefinitely per existing project policy.
- Browser IndexedDB data and `penro-pages` caches are retained across page reloads and browser restarts until sign-out purge, revocation purge, manual browser storage clearing, or browser storage pressure eviction. Outbox survives reload and browser restart because entries live in IndexedDB (not memory).

## Failure handling matrix

| Failure | Server behavior | Client behavior | Data safety outcome |
|---|---|---|---|
| Network unavailable / browser offline (`!navigator.onLine`) | Not contacted | `sync()` returns early with notice `"You are offline. Changes are saved on this device and sync when you reconnect."`; `serverReachable = false`, pill shows `Offline`; local CRUD writes continue into IndexedDB + outbox atomically | Outbox and local records preserved; nothing discarded |
| Server unreachable while browser online (`/up` fails/timeout or `status >= 500`) | None or 5xx; network-first navigation may fall back to cached page | `serverReachable = false`, pill shows `Server offline`; offline workspace activates on `/applications`; non-manual sync attempts schedule backoff; error/notice says changes are kept safely on device | Outbox preserved; no fake success shown |
| Server `5xx` or network drop mid-batch | Transaction per op means committed ops stay committed; uncommitted rolled back; `sync_logs` `failed` row if exception escapes loop | Batch entries get `markOutboxAttempt` (`attempts + 1`, `last_error` set, status stays `pending`); backoff with jitter scheduled; already-committed ops deduplicated by `operation_id` on retry (`replayed: true` or `duplicate`) | No outbox loss; no duplicate creates |
| HTTP `429` rate limit | `throttle:sync` returns `429` + `Retry-After` seconds; no push/pull work performed | Backoff uses `max(RetryAfter*1000, 2000)` ms; message `"Sync rate limit reached. Sync will retry automatically in a moment."` | Outbox intact; retries after cooldown |
| Validation rejection (item-level `rejected` result or outer `422`) | Item-level: returns `{status:'rejected', message, errors}` cached in `sync_operations` by `operation_id`, logged in `sync_logs` `partial` with `error_message`; outer batch `422`: nothing processed | Item-level: entry marked `status:'rejected'` with `errors`/`last_error`, surfaced in Sync modal Outbox list and banner count with per-field messages, excluded from future pushes until admin acts; later ops on same `public_id` blocked for remainder of run. Retry mints fresh `operation_id`; Discard rebuilds record from `_serverSnapshot` (and removes never-synced record if its `create` is discarded) | Rejected data is never silently dropped — kept visibly in outbox until corrected/retried or explicitly discarded |
| Version conflict (`base_version` mismatch on `update`/`archive`/`restore`/`status_change`) | Creates `sync_conflicts` (`status:'open'`, both payloads, versions) and returns `conflict`; **never overwrites server record**; records `sync_operations` `conflict` | Deletes pushed outbox entry (payload now preserved in `conflict.local_payload`), stores conflict in IndexedDB `conflicts`, marks record `has_conflict` + `sync_conflict_public_id`, blocks that record's pushes (`blockedPids` for open local conflicts on every subsequent push run until resolved); visible in side-by-side review modal, Sync modal conflicts list, and global dashboard panel | Neither server nor conflicting local intent lost; conflict stays open until explicit `server`/`local`/`merged` choice |
| Conflict resolution goes stale while reviewing (`409`) | Returns `409 {status:'stale', server_version, application}`; conflict remains `open`; no application write | Updates cached conflict `server_payload`/`server_version`, keeps modal open, shows stale warning and re-renders comparison against fresh server version; user re-confirms choice | Cannot clobber a newer server write made after conflict opened |
| Revoked device (`403 code: 'device_revoked'` or self-revoke) | Deletes token(s), sets `revoked_at` (self-revoke) or deletes presented token (`EnsureActiveDevice`), forgets cookie | Stops sync immediately (no backoff retry loop); purges all IndexedDB stores and `penro-pages` caches; emits `penro:local-data-cleared {reason:'revoked'}`; UI requires re-registration to sync again | Server protected from revoked credentials; local cache cleared on contact/self-revoke (offline lost device caveat documented above) |
| Duplicate create (replayed `public_id` or retried create) | Existing `public_id` → `status: 'duplicate'` with current server record (including `withTrashed` match); replayed `operation_id` → cached original response + `replayed: true` | `duplicate` handled identically to `applied`: deletes outbox entry and runs `reconcileApplicationFromServer` with returned server record | Exactly one application row per `public_id`; client converges to server record |
| Partial batch failure (mix of applied, duplicate, conflict, rejected in one `200` response) | Processes all items independently, returns per-item `results` and `summary` counts, writes `sync_logs` with `status: 'partial'` and `records_pushed` / `conflicts` counts | Handles each item independently in `results` loop (`applied`/`duplicate` reconciled and removed; `conflict` stored and blocked; `rejected` parked as `rejected`; unknown marked for attempt). Only unacknowledged/retryable entries stay in active outbox for future syncs | Per-op outcomes respected; client never retries already-acknowledged operations unnecessarily |
| Lost/expired device token without revocation flag (`401`) | `auth:sanctum` or `EnsureActiveDevice` returns `401` | Keeps all IndexedDB records, cursor, conflicts, and outbox; clears `device_public_id`/`device_info` meta; asks user to sign in online and register device again; no backoff loop | Unsynced local work survives session/token expiry |

## HTTPS LAN and phone development setup (shared MySQL)

Phone PWA/service-worker testing over Wi-Fi requires a **secure context** (`https://` — or `localhost` on desktop only; plain `http://192.168.x.x` is **not** a secure context for service workers/PWA install, and cookies marked `Secure` are only sent/set over HTTPS and only set by the server when `$request->isSecure()` is true). Use the included Node HTTPS reverse proxy (`https-dev.mjs`, script `npm run dev:https`) in front of `php artisan serve`.

### Topology

- One Laravel application and **one shared MySQL database** (`penro_foreshore_db` locally) serve both desktop and phone — phone and desktop see the same authoritative online records immediately.
- Desktop browser accesses `http://127.0.0.1:8000` (or `http://localhost:8000`) directly on `php artisan serve`.
- Phone browser accesses `https://192.168.3.45:8443` (replace with your computer's current LAN IPv4) on the HTTPS proxy, which forwards to `127.0.0.1:8000`.
- `https-dev.mjs` (`npm run dev:https`, plain Node `node:https` + `node:http`, zero new npm dependencies):
  - Listens on `0.0.0.0:${HTTPS_PORT}` (default `8443`).
  - Forwards to `http://127.0.0.1:${UPSTREAM_PORT}` (default `8000`), preserving original `Host` header and method/path/body, adding `x-forwarded-proto: https`, `x-forwarded-port`, `x-forwarded-host`, and appending client IP to `x-forwarded-for`.
  - Env overrides: `HTTPS_PORT`, `UPSTREAM_PORT`, `CERT_FILE` (default `.https-dev/cert.pem`), `KEY_FILE` (default `.https-dev/key.pem`). Exits with an error message if cert/key files are missing; returns `502` "Upstream Laravel server is unavailable." if Laravel is not running.
  - Because the proxy connects from `127.0.0.1`, Laravel's `trustProxies(at: ['127.0.0.1', '::1'])` in `bootstrap/app.php` trusts `X-Forwarded-Proto: https` → `$request->isSecure()` is `true` → `penro_sync_device` cookie gets `Secure` and generated asset URLs use `https://192.168.3.45:8443/...`. (Covered by automated test `device cookie is secure when registration goes through the trusted loopback HTTPS proxy`.)

### One-time certificate setup (mkcert recommended)

On the development PC (`mkcert` installed via `winget install FiloSottile.mkcert` or `choco install mkcert`):

```powershell
mkcert -install
# Replace 192.168.3.45 with the PC's current Wi-Fi/LAN IPv4 (ipconfig)
mkcert -cert-file .https-dev/cert.pem -key-file .https-dev/key.pem 192.168.3.45 localhost 127.0.0.1
mkcert -CAROOT
```

- `.https-dev/` is listed in `.gitignore` (private key and certificates are never committed).
- Run `mkcert -CAROOT` to print the folder containing `rootCA.pem`. Copy `rootCA.pem` to the phone (USB, local share, etc.) and **install and trust it as a CA certificate** (Android: Settings → Security / Encryption & credentials → Install a certificate → CA certificate; iOS: install profile in Settings → General → VPN & Device Management, then enable full trust in Settings → General → About → Certificate Trust Settings). Without installing the root CA, Chrome/Safari on the phone will refuse or bypass service-worker-capable trust for `https://192.168.3.45:8443`.
- If the PC's LAN IP changes (DHCP), regenerate the leaf cert for the new IP and restart the HTTPS proxy (and update phone bookmark URL).

### Running desktop + phone together

1. Ensure `.env` has `APP_URL=http://localhost:8000` (default local setup) and the MySQL connection (`penro_foreshore_db`). Optionally set `SANCTUM_STATEFUL_DOMAINS=localhost,localhost:8000,127.0.0.1,127.0.0.1:8000,192.168.3.45:8443` — note `/api/v1/sync/*` does not depend on Sanctum stateful domain matching because `ResolveDeviceToken` sets `sanctum.guard = []` and authenticates purely via the promoted bearer token with `SameSite=Lax` cookie + same-origin checks.
2. **Build production frontend assets** (never run with Vite hot server for phone testing):
   ```powershell
   npm run build
   ```
   Ensure `public/hot` **does not exist** (`public/hot` makes Laravel emit `http://[::1]:5173` dev asset URLs unreachable from a phone and bypasses built assets). `public/build/` is gitignored and served directly by Laravel from disk.
3. Start Laravel bound to loopback (only proxy needs LAN exposure):
   ```powershell
   php artisan serve --host=127.0.0.1 --port=8000
   ```
4. In a second terminal start the HTTPS proxy:
   ```powershell
   npm run dev:https
   ```
   (It prints `HTTPS proxy listening on https://0.0.0.0:8443 -> http://127.0.0.1:8000`.) Allow port `8443` through Windows Defender Firewall for private networks if prompted.
5. Desktop: open `http://127.0.0.1:8000/applications` (or `http://localhost:8000/applications`) and sign in.
6. Phone (on the **same Wi-Fi**): open `https://192.168.3.45:8443/applications`, sign in, and in Sync & device modal **Register this device** (cookie `Secure` is set over HTTPS). Install the PWA from browser menu ("Add to Home screen" / "Install app").

### LAN/PWA troubleshooting rules

- **`public/hot` absent and build after frontend changes:** after editing any `resources/js/offline*.js`, `resources/css/app.css`, or Blade layout, run `npm run build` and hard-refresh the phone (Chrome Android: menu → reload while holding, or close tab/reopen; DevTools → Application → Service Workers shows active version). New JS/CSS hashes produce a new `manifest.json` SHA-256 digest → new `penro-shell-<digest>` cache name → new SW worker waits until user confirms the update banner ("Reload to update" / update prompt) or hard-refreshes once old clients close.
- **Cookie `Secure` flag and LAN IP:** on plain `http://192.168.3.45:8000` the cookie is not `Secure` (works for cookie transport over HTTP, but service worker and PWA install do not work on non-localhost HTTP origins). Always use `https://192.168.3.45:8443` for phone PWA tests rather than plain HTTP LAN IP. Do not run `php artisan serve --host=0.0.0.0` for normal local-only work unless needed; `127.0.0.1` + proxy limits plain-HTTP exposure.
- **Livewire online on phone over HTTPS:** Livewire `wire:navigate` and update POSTs go to the same origin `https://192.168.3.45:8443/livewire/...` (never cached by SW). Cross-origin issues are avoided because page URL, asset URLs, and API URLs share the same scheme/host/port via forwarded headers and `trustProxies`.
- **Registering two devices for testing:** desktop browser and phone browser each register their own `RegisteredDevice` (`Field phone` vs `Desktop Chrome`). Conflicts created by phone pushes belong to the phone's `device_id` and appear in phone's Sync modal/`GET /conflicts`; they appear on both desktop's and phone's dashboard global conflict panel, and desktop opening phone's conflict link sees the "not available on this device" explanation modal (unless resolved on the phone itself).

## Test plan and verification status

### Automated tests (Pest — passing)

Run commands and current verified results:

```text
php artisan test --compact                                                → 142 passed, 832 assertions
php artisan test --compact tests/Feature/SyncApiTest.php                  → 18 passed, 170 assertions
php artisan test --compact tests/Feature/ApplicationRegisterTest.php
  tests/Feature/DashboardTest.php tests/Feature/AuthenticationTest.php     → 37 passed, 184 assertions
vendor/bin/pint --dirty --format agent                                    → passed
npm run build                                                             → passed (offline entry emitted, public/hot absent)
node --check on all resources/js/offline*.js                              → passed (syntax check)
```

`tests/Feature/SyncApiTest.php` (18 feature tests) covers:
1. Device registration returns `201`, sets HttpOnly `SameSite=lax` cookie with Sanctum plain token (`<id>|<secret>` format), `sync` ability, `RegisteredDevice` tokenable, `device.registered` activity log; revoked device rejected.
2. Sync endpoints reject missing tokens, non-device/session-only auth, and tokens without `sync` ability (`401`).
3. Pull returns active and archived (`deleted_at`) changed applications, lookups with `hash`, backfills `sync_changes` once from existing rows, and advances opaque base64 cursor (`has_more`, no duplicates across pages).
4. Push create is idempotent by `operation_id` replay (`replayed: true`, one row) and by existing `public_id` (`duplicate`).
5. Version-matched `update`, `archive`, `restore` succeed and increment `version`; archive/restore toggle soft delete.
6. Stale `base_version` push creates `sync_conflicts` and never overwrites server data; `merged` resolution validates and increments version and closes conflict with audit.
7. `server` conflict resolution closes conflict without changing application fields or version.
8. `status_change` push appends `application_status_logs` and changes status; cookie-based requests enforce same-origin (`Origin`/`Sec-Fetch-Site`).
9. Rejected operations return item `rejected` with validation `errors` and write `sync_logs` `partial` entries.
10. Browser device cookie allows same-origin sync POSTs and blocks `cross-site` POSTs (`403`).
11. Explicit `Authorization: Bearer` tokens work without cookie and default-port origins (`https://host` vs `https://host:443`, `http://host` vs `http://host:80`) pass origin comparison.
12. Signing out (`POST /logout`) deletes this browser device's Sanctum tokens and forgets `penro_sync_device`.
13. Device cookie is `Secure` when registration arrives through trusted loopback HTTPS proxy (`X-Forwarded-Proto: https` from `127.0.0.1`/`::1`).
14. `local` resolution of a `status_change` conflict appends a status log and increments version.
15. `local` resolution of an `archive` conflict archives (or version-bumps if already archived) without requiring field payload.
16. Stale conflict resolution (`local`/`merged` with outdated `base_version`) returns `409` with fresh `application` copy, keeps conflict `open`, and does not change server data.
17. `update` operations cannot change `application_status_id` (`fieldUpdateRules` intersection).
18. `merged` conflict resolution for `update` ignores supplied `application_status_id` (status history stays append-only).

`DashboardTest.php` adds coverage that open sync conflicts appear on the dashboard (and resolved ones do not), that dashboard links use `/applications?conflicts=open` and `&conflict=<public_id>` with `data-offline-open-conflicts` (non-`wire:navigate` for offline interception), and shell hooks exist. `ApplicationRegisterTest.php` covers manifest `start_url`/`scope`/icon files, presence of `sw.js`, `offline.html`, and icon files on disk, and layout hooks (`csrf-token` meta, `manifest.webmanifest`, `#offline-workspace`, `#offline-modal-root`, `data-open-sync`). `AuthenticationTest.php` covers logout session invalidation alongside the sync-token cleanup.

### Browser manual verification checklist (device/PWA behavior)

Automated Pest tests verify HTTP routes, middleware, database state transitions, and static PWA asset/manifest presence. IndexedDB transaction behavior, service worker caching strategies, and multi-device offline UX run in real browsers and are verified manually (no headless browser runner is installed in this repo):

- [ ] Install PWA on desktop Chrome/Edge and on Android Chrome over `https://<LAN-IP>:8443` (mkcert root CA trusted); verify standalone window opens `/applications` and brand icon/theme color render.
- [ ] Register device on browser A and browser B; verify cookie `penro_sync_device` is HttpOnly, `Secure` (over HTTPS), `SameSite=Lax`, and absent from DevTools Application → Local Storage and IndexedDB `meta` store (only `device_public_id`/`device_info` present).
- [ ] Online load `/applications`, open Sync modal and confirm initial sync completed (`last_sync_at` populated, `applications` store in DevTools → IndexedDB populated with synced records and `_serverSnapshot` absent or clean until edited, `lookups` row `key: 'all'` present).
- [ ] Turn browser offline (DevTools Network → Offline, or disable Wi-Fi): reload `/applications`; verify shell loads offline without browser network-error page, offline workspace renders from IndexedDB with `—` for missing values, active default and Archived tab work, filters/sort/pagination work offline, and sidebar link to `/dashboard` shows "Page not available offline".
- [ ] While offline: create a new application (required initial status), edit an existing record's fields, change status with remarks (≤2000 chars), archive one record and restore another. Verify IndexedDB `outbox` rows persist after full tab close and browser restart, `version` on cached records is not locally incremented, and optimistic records appear immediately.
- [ ] Go back online: verify automatic sync (or press Sync now) pushes queued operations in order, server `version` increments only on server, new record gets server row with matching client-minted `public_id`, status history in MySQL contains appended log (not changed by later field `update`), and dashboard online totals reflect them.
- [ ] Create conflict: push stale `update` from device B after device A changed same record (or use two browsers on same DB editing same `public_id` while one is offline). Verify server value unchanged, `sync_conflicts` `open` row exists, conflict badge/count updates on dashboard globally, pushes for that record pause, and Sync modal shows side-by-side comparison.
- [ ] Resolve each way on the owning device: `server` (record version/values untouched), `local` (fields applied, version +1, status untouched for update), `merged` (edited values applied, status untouched; confirm dialog required). Verify conflict disappears from `open` lists but remains in MySQL `sync_conflicts` with `resolved` metadata and `sync.conflict_resolved` in activity log, and `sync_logs` recorded push/pull runs.
- [ ] Trigger stale-on-resolve `409` (open review modal on device B, update same record online elsewhere, then submit `local`/`merged`): verify modal stays open showing fresh server values and conflict remains open.
- [ ] Open another device's conflict link from dashboard on this device: verify "This conflict is not available on this device." explanation renders instead of error or blind write.
- [ ] Validation rejection: block or corrupt a payload (or push invalid value via test harness) and verify rejected entry appears under Outbox with field errors, does not silently vanish, and Retry mints a new `operation_id` (network tab shows new `operation_id` on push body) and Discard rebuilds record from `_serverSnapshot`.
- [ ] Sign out with pending/rejected/conflict items: verify warning dialog lists unsynced counts; Cancel keeps outbox; Confirm clears IndexedDB stores and `penro-pages` caches, logs out, deletes browser device tokens in `personal_access_tokens`, and forgets `penro_sync_device`. After signing back in and re-registering, pull repopulates from MySQL cleanly from a fresh cursor.
- [ ] Service worker update flow: change a JS string, run `npm run build`, hard-refresh/load page online — verify new worker stays waiting (current page does **not** unexpectedly reload), update banner appears, clicking update confirms if dirty and activates once with one reload; `/api/v1/sync/*` and `/livewire/*` requests never appear in Cache Storage.
- [ ] Background Sync supported browser (Chrome/Edge): verify `penro-sync-outbox` registration appears under DevTools → Application → Background Sync and `RUN_SYNC` triggers foreground client sync; disable Background Sync (or test Firefox/Safari) and verify manual + online/focus/periodic triggers still sync reliably.

## Decisions resolving former open questions

1. **Which records may be created offline — all application records, or only drafts?**
   Full active application records may be created offline on `/applications/create`. There is no separate "draft" workflow table or draft status. A device-minted ULID `public_id` is assigned before first push, initial `application_status_id` is required and validated client- and server-side (writing the initial `application_status_logs` row on create via `ApplicationWriter::create` with `version = 1`), and the record appears in the active register immediately. (Application numbers remain non-unique with a warning only.)
2. **May an administrator force-resolve a conflict without reviewing both payloads?**
   No. Resolution requires an explicit choice of `server`, `local`, or `merged` through `POST /api/v1/sync/conflicts/{conflict}` on the owning device. `local` and `merged` require `base_version` equal to the server's current `version` (`409 stale` otherwise, forcing re-review against fresh server data). `merged` payloads are validated and exclude `application_status_id` for field merges (status changes stay append-only via `status_change`). `server` closes only the conflict without writing to the application. All resolutions log `sync.conflict_resolved` and retain original conflict payloads indefinitely. Conflicts created by other devices cannot be resolved from the current device.
3. **Retention policy for sync logs and conflict payloads?**
   Indefinite retention in MySQL for `sync_logs`, resolved `sync_conflicts` (including `local_payload`, `server_payload`, `resolution`, `resolved_by`, `resolved_at`), `sync_operations` idempotency records, and `activity_logs`. There is no automated pruning schedule in Phase 8. Browser-side copies are cleared on sign-out (with unsynced warning) and revocation purge, and refreshed authoritatively by `GET /conflicts` / pull cursors while online.
4. **Which device credential storage mechanism is used on shared PENRO computers?**
   A single server-issued Sanctum token (scoped to a `RegisteredDevice` with `sync` ability) stored exclusively in the HttpOnly, `SameSite=Lax` cookie `penro_sync_device` (1-year expiry, `Secure` when served over HTTPS, path `/`, exempt from Laravel cookie encryption). It is never stored in `localStorage`, `sessionStorage`, or IndexedDB and never read by JavaScript. CSRF token header (`X-CSRF-TOKEN`) plus `EnsureActiveDevice` same-origin verification protect cookie-authenticated unsafe requests. Signing out revokes that browser device's Sanctum tokens on the server, forgets the cookie, and purges all local IndexedDB stores and cached HTML pages after confirming any unsynced changes.

## Known limitations carried into Phase 9

- **Offline-device remote wipe is best-effort:** cross-device revocation deletes server tokens (immediately blocking sync) rather than wiping the remote browser; the target browser purges locally on self-revoke or sign-out (always online) or if it receives `403 device_revoked` (which requires a still-valid token on a row marked `revoked_at`). Revoked-and-token-deleted devices receiving `401` keep local IndexedDB data for safety. Rely on OS device encryption, passcode/biometric locks, screen lock, separate OS profiles, and sign-out purge on shared computers.
- **Conflict ownership is bound to `RegisteredDevice.id`:** re-registering a browser creates a new `RegisteredDevice`; open conflicts from the previous device row are not returned by the new device's `GET /conflicts` and cannot be resolved by it (dashboard still shows them globally with device name). Resolve open conflicts before revoking/re-registering a device where possible. Resolving other-device conflicts from a single administrator session is a candidate Phase 9 policy decision if cross-device administration is desired.
- **Archived-underlying-application conflict precondition:** `resolveConflict` reads `$conflict->application` through Eloquent's default `SoftDeletes` global scope; if the underlying server record is currently archived (`trashed`), resolution returns `422` ("The underlying application no longer exists.") until restored online. Restore-then-resolve or online resolution after restore is the workaround; Phase 9 can evaluate `withTrashed()` lookup consistency with `lockForUpdate()` inside the transaction.
- **Permanent hard delete writes no tombstone:** `ApplicationWorkflow::deleteArchived()` `forceDelete()` cascades `sync_changes` rows without recording a deletion event, so hard-deleting an archived record online cannot remove already-pulled archived copies from devices until local cache purge. Offline hard delete is disabled; use `archive` (soft delete with `deleted_at` marker and version bump) for normal lifecycle.
- **Offline form barangay↔municipality cross-check vs sync rule:** client forms validate that selected `barangay_id` belongs to `municipality_id`; `SyncService` validates `barangay_id` and `municipality_id` independently with `exists` rules (matching Phase 5 `ApplicationWriter` caller assumptions). Malicious/raw API clients could pair mismatched existing IDs on `create`/`update` (same for `cenro_id` consistency) — server cross-field validation parity can be tightened in Phase 9 security review.
- **PHPStan static analysis baseline:** Pest (142 passed, 832 assertions) and Pint are green, but `vendor/bin/phpstan analyse` (level 7, `phpstan.neon`) currently reports findings across pre-existing modules and some sync files (mostly Larastan relation/`auth()->user()` PHPDoc unions, `Carbon` string cast inference, and array offset typing). No runtime failures are indicated by tests; static-analysis cleanup is deferred to Phase 9 security/testing review.
