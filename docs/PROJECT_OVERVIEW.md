# Project Overview

## Identity

**PENRO Foreshore Monitoring and Management System** — an offline-first, web-based information management system for the Provincial Environment and Natural Resources Office (PENRO), Philippines.

The system replaces manual Excel-based monitoring of foreshore lease applications (FLA) and miscellaneous lease applications (MLA) with a centralized, auditable database and a responsive administrative interface.

## Users

- **Administrator** — the only role in the initial release. Full access to every module: records, status tracking, locations, rentals, reports, activity logs, devices, and settings.
- No separate staff accounts, granular permissions, or public accounts are part of the initial scope. The schema keeps a `users` table so additional accounts can be introduced deliberately later without redesigning authentication.

## Objectives

1. Replace spreadsheet monitoring with centralized records.
2. Maintain complete and searchable application records.
3. Track processing status manually, with history.
4. Monitor application locations by municipality, barangay, and CENRO.
5. Track approved appraisals and annual rentals.
6. Generate administrative reports and exports.
7. Support offline operation on desktop, laptop, tablet, and smartphone.
8. Synchronize local changes securely when connectivity returns.

## Functional scope

| Module | Scope | Status |
|---|---|---|
| Authentication | Admin login/logout, hashed passwords, sessions, rate limiting, device registration | Complete: login, logout, throttling, audit logging, and Sanctum device registration/rename/revocation with `sync`-scoped tokens in an HttpOnly cookie |
| Dashboard | Live counts, area/rental totals, charts, recent updates, attention list, sync status | Complete: live counts, status distribution, area/rental totals with missing-value counts, attention list, recent status changes, global open sync conflicts panel with review links, and header online/server-offline status with Sync button |
| Application records | Create, view, edit, archive, restore, search, filter, sort, paginate, export | Complete: register, detail, create/edit, archive/restore, search, filter, sort, pagination, and offline CRUD/sync; Excel/PDF/Print exports are in Reports (Phase 7); single-record export from the register remains pending |
| Application tracking | Eight manual statuses, status history, remarks, timestamps | Complete: append-only status history with actor and timestamp (online and synced `status_change` operations only), administrative notes, and data-quality flags for imported anomalies |
| Location monitoring | Municipality/barangay/CENRO filters, counts, area totals, non-fabricated geographic presentation | Core complete (municipality reference-point map; no parcel boundaries) |
| Rental monitoring | Annual rental totals, per-application and per-location summaries, missing-data visibility | Complete |
| Reports | Master list, appraisal, pending, status, municipality, CENRO, rental, processing; Excel/PDF/print | Complete: tabbed `/reports` with shared URL-bound filters, Annex A-style appraisal exports, split-by-year option, sticky desktop columns, 15-row pagination, and mobile cards |
| Activity logs | Administrative actions and exports with actor, timestamp, and record identifiers | Application create/update/status/note/archive/restore/delete, authentication actions, `report.exported`, `device.registered`, `device.renamed`, `device.revoked`, and `sync.conflict_resolved` audited; sync runs recorded in `sync_logs` |
| Settings | Profile, statuses, municipalities, barangays, CENROs, devices, backup configuration, system information | Not started (device registration/rename/revocation is handled in the Sync & device modal rather than a Settings page) |
| Offline/PWA | Installable app, cached assets, IndexedDB, local CRUD, outbox, sync API, conflicts | Complete (Phase 8, 2027-01-02): installable PWA manifest and icons, service worker shell and runtime caches with user-confirmed updates, IndexedDB cache and atomic outbox, offline `/applications` CRUD/status/archive/restore, device-authenticated sync API, and side-by-side conflict review |

## Operational terminology

| Term | Meaning |
|---|---|
| PENRO | Provincial Environment and Natural Resources Office |
| CENRO | Community Environment and Natural Resources Office |
| RO | Regional Office |
| FLA | Foreshore Lease Application |
| MLA | Miscellaneous Lease Application |
| Appraisal | Assessment that establishes the annual rental for an application |
| Provisional permit | Permit issued while the application is being processed; the workbook records either a date or a permit number in this column |

## Source records

Two workbooks were inspected during Phase 1 and the summary workbook was imported in Phase 4b. They are reference data and remain outside version control.

### `foreshore report.xlsx`

- One sheet: CY 2026.
- 11 populated application rows.
- Includes a `Date Released from PENRO` column that does not appear in earlier years.
- `WITH APPROVED PROVISIONAL PERMIT` is blank in every populated row.
- Its CY 2026 rows match the summary workbook's CY 2026 sheet, so it is kept as a verification copy and not imported twice.

### `Summary of Appraisal.xlsx`

- Sheets: CY 2022, CY 2023, CY 2024, CY 2025, CY 2026.
- CY 2022 is an empty template.
- CY 2023 and CY 2024 include an additional `PROVISIONAL PERMIT NO.` column.
- CY 2023–2025 column layout has no `Date Released from PENRO` column.
- 38 populated rows: 12 in CY 2023, 7 in CY 2024, 8 in CY 2025, and 11 in CY 2026.
- After merging the one within-year duplicate, the import created 37 applications.

### Imported register

```text
Applications             37
  CY 2023                12
  CY 2024                 6 (7 rows, 1 duplicate merged)
  CY 2025                 8
  CY 2026                11
Initial status logs      37
Source remarks           18
Municipalities           13
Barangays                26
CENROs                    2
```

Derived baseline statuses: Pending 1, Received by PENRO 4, Released from PENRO 5, Approved Appraisal 27. Records that were missing area, rental, or a date were imported with those fields blank and reported by the dry run.

### Reports and exports

- `/reports` is a single tabbed page with eight live-database reports: Master list, Appraisal, Pending, Status, Municipality, CENRO, Rental, and Processing.
- Filters are URL-bound and shared across tabs: status, municipality, CENRO, source year, date range, and incomplete-only.
- Excel, PDF, and Print exports follow the active filters and include **all** filtered rows (not only the current 15-row page); each export writes a `report.exported` activity log.
- The Appraisal export follows the Annex A layout (grouped `Location` headers, numbered rows, `m-d-Y` dates, blank cells for missing values) and supports a URL-bound `split` option for separate sheets by source year (`splitByYear` on by default). `Provisional Permit No.` is retained in exports while hidden on-screen.
- Missing values render as `—` in the UI and as blanks in exports; only active records are counted, and archived records are excluded.

### Offline, sync, and devices

- **Online source of truth:** MySQL is authoritative. When online with a reachable server, `/applications` and all other Livewire pages query MySQL live and never read IndexedDB for screen data. IndexedDB (`penro_foreshore_offline`) is a local cache plus durable outbox used only when offline or when the server is unreachable (`GET /up` probe).
- **Device authentication:** the administrator registers a browser/device online from the header **Sync** button; Sanctum issues a `sync`-ability token on the `RegisteredDevice` model stored only in the HttpOnly cookie `penro_sync_device` (`SameSite=Lax`, `Secure` on HTTPS, never in `localStorage` or IndexedDB). Cookies are promoted to Bearer headers by `ResolveDeviceToken` and guarded by `EnsureActiveDevice` (ability, revocation, `last_seen_at`, and same-origin checks on unsafe cookie requests). Rate limit `throttle:sync` is 60 requests/minute.
- **Outbox and idempotency:** local creates, edits, status changes, archives, and restores write the record overlay and an `outbox` row (ULID `operation_id` and ULID `public_id`) in one IndexedDB transaction. Server caches each processed `operation_id` result and replays duplicates; `create` also deduplicates by `public_id`.
- **Versions and conflicts:** integer `version` is incremented only by the server. Non-create operations send `base_version`; mismatches create `open` rows in `sync_conflicts` and never overwrite server data. Conflicts stay open until explicitly resolved (`server`, `local`, or `merged`) on the owning device, block further pushes for that record, and surface on the dashboard and side-by-side review modal.
- **Append-only status:** `update` operations and field conflict resolutions can never change `application_status_id`. Status changes occur only on initial `create`, explicit `status_change` operations, or `status_change` conflict resolution, appending to `application_status_logs` (a same-status conflict resolution only bumps `version`).
- **PWA shell:** installable web app manifest and icons; service worker precaches the app shell, compiled Vite CSS/JS, self-hosted fonts, and icons; network-first page navigations with cached/`offline.html` fallback; cache-first versioned static assets; `/api/` and `/livewire/` are never cached. A new service worker waits until the user confirms the update banner.
- **Offline limits and device loss:** administrative notes (`application_remarks`), full online status-log history, new barangay creation, permanent deletion of archived records, and cross-device conflict resolution are online-only. Signing out purges IndexedDB and cached pages (after warning about unsynced work) and deletes the device's Sanctum tokens. Cross-device revocation blocks server access immediately, but a lost device that never reconnects cannot be remotely wiped and must rely on OS-level screen lock, passcode/biometrics, disk encryption, and separate user profiles (see `docs/OFFLINE_SYNC.md`).

### Data characteristics that affect the design

- Application numbers repeat across years, and at least one number repeats within the same sheet. They cannot be treated as globally unique keys.
- Dates are stored inconsistently as text (`07-02-2026`, `10/17/2023`) and as Excel serial numbers (`46306`, `45149`).
- CENRO values are inconsistent: `Maasin` / `San Juan` in CY 2022–2025 and `CM` / `CSJ` in CY 2026.
- Blank land area or rental values are missing information, not zero.
- The provisional-permit column mixes blanks, dates, and permit numbers.
- Records include multi-line remarks and occupant names with titles/representatives.

## Explicit non-goals for the initial release

- Public-facing portals or applicant self-service.
- Automatic status changes from dates after a record exists. The import assigns one baseline status from the furthest dated stage because the source has no status column; after that, the administrator controls status manually.
- Fabricated coordinates, parcel boundaries, or map polygons.
- Multi-office tenancy or role-based permission matrices.
- Native mobile applications. The PWA is the offline client.

## Decisions and remaining questions

1. **CENRO codes:** confirmed — `CM` maps to CENRO Maasin and `CSJ` to CENRO San Juan. The importer applies the mapping and reports unknown values.
2. **Duplicate application numbers:** within-year duplicates are merged by filling blanks and reporting conflicts; the same number in a later year is kept as a separate record because it may represent a re-appraisal. CY 2024 `FLA No. 086408-05` was merged from rows 8 and 15; `FLA No. 086410-03` (CY 2023/2024) and `FLA No. 086410-09` (CY 2025/2026) are recorded as reused numbers.
3. **Provisional permit:** the field is modeled as nullable text (date or permit number) so no source information is lost. A separate permit-number field is also retained for years that provide it.
4. **Municipality/barangay master list:** confirmed — lookups are created only from workbook values, not invented geographic data. This produced 13 municipalities and 26 barangays.
5. **Import scope:** confirmed — all CY 2022–2026 sheets. CY 2022 has no data rows and therefore produced no records.
6. **Annual rental semantics:** still open — whether the recorded value is always the approved appraisal amount, and how re-appraisals should be versioned.
7. **Source anomalies:** 11 rows contain at least one date earlier than a preceding stage, and 6 remarks mention a return or memo. These were imported exactly as supplied, flagged in the dry run, and are surfaced on the record page for manual review; they are never corrected automatically.
