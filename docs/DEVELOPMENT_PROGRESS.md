# Development Progress

Last updated: 2027-01-02

## Phase summary

| Phase | Description | Status |
|---|---|---|
| 1 | Project inspection and initialization | **Complete** |
| 2 | Database design, migrations, models, seeders | **Schema complete; 37 records imported** |
| 3 | Authentication and application layout | **Complete** |
| 4 | Dashboard | **Complete (live analytics plus Phase 8 sync conflicts panel)** |
| 4b | CY 2022–2026 workbook import | **Complete** |
| 5 | Application management | **Core complete; single-record export, bulk actions, and attachments pending** |
| 6 | Location and rental monitoring | **Complete (6a location + 6b rental)** |
| 7 | Reports and analytics | **Complete** |
| 8 | Offline functionality and synchronization | **Complete (8a–8d, 2027-01-02)** |
| 9 | Security and testing review | Not started |
| 10 | Deployment | Not started |

## Phase 1 — completed work

### Environment verified

- PHP 8.5.13 (Herd Lite), Laravel 13.46.0, Livewire 4.4.12, Composer 2.10.3.
- Node.js 26.15.0, npm 11.21.3, Git 2.56.0.
- MySQL/MariaDB reachable on `127.0.0.1:3306`; development database `penro_foreshore_db` reachable.
- Required PHP extensions present, including `pdo_mysql`, `zip`, `gd`, `mbstring`, `openssl`, `fileinfo`, and `curl`.
- Application timezone is `Asia/Manila`.

### Project baseline

- The production build was initialized in `C:\Users\JAY MHAR\Desktop\foreshore` from the clean Laravel 13 + Livewire 4 starter kit.
- Existing installations were inspected and preserved:
  - `C:\Users\JAY MHAR\foreshore_penro` — partial prototype, not continued.
  - `C:\Users\JAY MHAR\Documents\PENRO-Foreshore-Monitoring-System` — clean starter source, untouched.
- Git repository copied with branch `main`, remote `origin` = `https://github.com/Jymhar/PENRO-Foreshore-Monitoring-System`.
- Application name set to `PENRO Foreshore Monitoring and Management System`.
- `.env.example` now documents the MySQL connection; `.env` remains untracked.
- MySQL base migrations are current (users, cache, jobs).

### Source data inspected

- `foreshore report.xlsx` (CY 2026, 11 records) and `Summary of Appraisal.xlsx` (CY 2022–2026).
- Column structures, date representations, duplicate application numbers, CENRO codes, and provisional-permit values were analyzed. Findings are recorded in `PROJECT_OVERVIEW.md` and `DATABASE_DESIGN.md`.

### Documentation

Created the required documentation set:

- `README.md`
- `docs/PROJECT_OVERVIEW.md`
- `docs/SYSTEM_ARCHITECTURE.md`
- `docs/DATABASE_DESIGN.md`
- `docs/DEVELOPMENT_PROGRESS.md`
- `docs/OFFLINE_SYNC.md`
- `docs/DEPLOYMENT_GUIDE.md`

### Verification

```text
php artisan --version  → Laravel Framework 13.46.0
php artisan migrate:status → all base migrations Ran
php artisan test --compact → 5 passed, 5 assertions
```

## Phase 2 — database schema complete

Completed on 2026-12-14.

### Migrations

All eleven tables were created and migrated successfully:

- `municipalities`, `barangays`, `cenros`, `application_statuses`
- `applications` with ULID `public_id`, version counter, source traceability, nullable area/rental, soft deletes, and restrictive foreign keys
- `application_status_logs`, `application_remarks`
- `registered_devices`, `sync_logs`, `sync_conflicts`, `activity_logs`

### Models and factories

- Eloquent models for every table with typed relationships, casts, and soft deletes where required.
- `HasPublicId` concern generates ULIDs for syncable records.
- `Application::getRouteKeyName()` uses `public_id` for route binding.
- Factories created for every model; the application factory supports a `withoutRental()` state for missing-data tests.

### Seeders

- `ApplicationStatusSeeder` creates the exact eight required statuses and is idempotent.
- `DatabaseSeeder` no longer creates the starter kit's test user. It seeds reference statuses only.

### Tests and verification

```text
php artisan migrate       → all eleven migrations ran
php artisan db:seed       → ApplicationStatusSeeder completed
php artisan test          → 18 passed, 47 assertions
phpstan analyse           → 0 errors
pint                      → passed
```

The tests cover status seeding, duplicate application numbers, null-versus-zero behavior, ULID generation, relationships, soft delete/restore, status history, remarks, referential integrity, activity logs, device revocation, and sync conflict casts.

### Deliberately not done yet

- No municipality, barangay, or CENRO records were seeded. Their mapping and import scope must be confirmed first.
- No workbook records were imported.
- No production administrator account was created.

## Phase 3 — administrator authentication and application shell

Completed on 2026-12-14.

### Authentication

- `pages::auth.login` Livewire 4 single-file component performs validation, normalizes the email address, applies a manual rate limiter (five failures per email/IP pair per minute), and authenticates with `Auth::attempt()`.
- Successful sign-in regenerates the session, records an `auth.login` activity log entry with the IP address and user agent, and redirects to the intended URL or the dashboard.
- `LogoutController` records `auth.logout`, signs the user out, invalidates the session, and regenerates the CSRF token.
- `bootstrap/app.php` now redirects guests to `/login` and authenticated users to `/dashboard`.
- `php artisan app:create-administrator` creates the single administrator after validating name, unique email, and a confirmed 12-character mixed-case password with a number and symbol. It refuses to run when any user already exists.
- The sign-in screen shows the command hint only while the `users` table is empty.

### Application shell

- `layouts::app` provides the authenticated shell: fixed institutional sidebar, mobile drawer, header with date and online/offline indicator, footer, skip link, and a sign-out form.
- `layouts::guest` provides the split sign-in layout with the institutional palette and an accessible form.
- `x-icon` renders an inline Lucide-path SVG set; `x-brand-mark` draws the application mark as SVG. Neither adds a JavaScript dependency.
- The same mark is supplied as `public/favicon.svg`, `public/favicon.ico`, and `public/apple-touch-icon.png`, and is linked from both layouts.
- `x-stat-card` is the reusable figure tile used by the dashboard.
- Tailwind 4 theme tokens in `resources/css/app.css` define the institutional palette, Inter as the sans font, and reduced-motion and `x-cloak` base styles.

### Dashboard shell

- `pages::dashboard` greets the administrator by first name and reports three figures computed from the database: applications on record, municipalities configured, and statuses configured.
- An installation-readiness panel reports whether the administrator account, the eight statuses, location reference data, and application records exist.
- The empty register state explicitly states that no sample or placeholder records are generated. No figures are hardcoded.

### Tests and verification

```text
php artisan test --compact   → 32 passed, 117 assertions
phpstan analyse              → 0 errors
pint                         → passed
npm run build                → manifest and Inter assets produced
```

Coverage added: guest redirects, guest-only sign-in page, unconditional setup hint removal, successful and failed sign-in, throttling, session invalidation on sign-out, single-administrator guard, weak-password rejection, authenticated dashboard access, database-driven totals, and incomplete-readiness messaging. The two pre-existing starter tests now assert the `/` redirect instead of a 200 response.

### Deliberately not done yet

- No production administrator account exists. The account must be created locally or on the server with the setup command.
- No password reset flow. The strategy is still undecided because one administrator and possibly no mail server are assumed.
- The dashboard does not yet include charts, area/rental totals, recent updates, attention lists, or sync status. Those belong to Phase 4.
- No application CRUD, report, or offline capability exists yet.

## Phase 4 — dashboard analytics

Completed on 2026-12-14.

### Figures and panels

Every value is a database query over non-deleted applications; nothing is hardcoded or estimated.

- **Four summary cards:** applications on record, total land area (m²), total annual rental (₱), and the number of records missing area, rental, location, or application date. Area and rental cards show an em dash instead of `0.00` when there are no records, so a blank value is never presented as a measured zero.
- **Status distribution:** all eight workflow statuses in their configured order, with counts and proportional bars. Statuses with zero records are still listed.
- **Needs attention:** counts for `Pending`, `On Hold`, and `Returned / For Compliance`, plus a total.
- **Recent status changes:** the latest six entries from `application_status_logs`, showing the application number, previous and new status, timestamp, and actor when recorded.
- **Data completeness:** missing land area, annual rental, municipality, and application date counts. Each row reads "Complete" when the count is zero.
- **Empty register:** until the first record exists, the dashboard shows the installation-readiness checklist and an explicit statement that no sample records are generated.

Soft-deleted applications are excluded from every figure because the queries run through Eloquent's soft-delete scope. The status distribution uses `withCount` on the status relationship and therefore counts only current, non-deleted applications.

### Deliberate implementation choices

- No chart library was installed. Distribution bars are accessible CSS elements, so the dashboard adds no dependency and works offline once the shell is cached. Chart.js remains an option for the reports phase, subject to approval.
- The dashboard issues a small, fixed number of aggregate queries rather than loading records into memory.
- "Needs attention" is derived from status names, not dates, consistent with the manual-status rule.

### Tests and verification

```text
php artisan test --compact   → 36 passed, 143 assertions
phpstan analyse              → 0 errors
pint                         → passed
npm run build                → assets rebuilt with the new utilities
```

Added coverage: database-driven totals, area and rental sums, missing-value counts per field, all eight statuses listed including empty ones, attention totals, recent status-change rendering with actor, soft-delete exclusion, and the em-dash behaviour on an empty register.

### Deliberately not done yet

- No sync-status widget; it belongs to Phase 8 when synchronization exists.
- No charts beyond the CSS distribution bars.

## Phase 4b — CY 2022–2026 workbook import

Completed on 2026-12-14.

### Source and scope

The user confirmed that all available calendar-year sheets are in scope. `Summary of Appraisal.xlsx` is the canonical source because it contains every year; the standalone `foreshore report.xlsx` matches its CY 2026 sheet exactly and is used only as a verification copy, so the 2026 rows are not imported twice.

The CY 2022 sheet contains no data rows. CY 2023–2026 produced 38 populated rows, which became **37 applications** after one within-year duplicate was merged. Nothing was fabricated to fill an empty year.

### Importer

`php artisan foreshore:import --path="…xlsx"` reads the workbook directly through a small `WorkbookReader` built on PHP's `zip` and `SimpleXML` extensions. No Composer package was added.

- **Dynamic header mapping.** The appraisal sheets change column order between years (for example, annual rental is column O in 2023/2024, N in 2025, and O in 2026; date terms also differ). The parser reads the header labels and sub-headers instead of assuming fixed columns.
- **Dates.** Both Excel serial numbers (for example `45292` → `2024-01-01`) and text dates (`01/15/2024`, `08-25-2026`) are converted deterministically. Values that cannot be parsed are left blank and reported.
- **Numbers.** Commas, currency symbols, and whitespace are stripped before casting; unparseable values stay blank rather than becoming zero.
- **Duplicate policy.** Rows sharing an application number inside the same sheet are consolidated: missing values are filled from the duplicate, conflicting values are reported, and a remark records the contributing rows. The same number in different years is kept as a separate record because application numbers are not globally unique. `FLA No. 086410-03` (CY 2023/2024) and `FLA No. 086410-09` (CY 2025/2026) are recorded as reused numbers.
- **Status derivation.** The furthest recorded stage determines the initial status: approved appraisal (or an approved provisional permit date), received by RO, released from PENRO, received by PENRO, otherwise pending. This is a deterministic reading of the dates, not a workflow event. Return-related remarks are preserved but do not change the status automatically.
- **Lookups.** Only municipalities, barangays, and CENROs present in the source are created. `CM` and `MAASIN` map to CENRO Maasin; `CSJ` and `SAN JUAN` map to CENRO San Juan. Display names are normalised (`STO. NIÑO` → `Sto. Niño`, `ZONE III` → `Zone III`).
- **Idempotency.** An application is identified by source year, sheet, and application number. Re-running the command skips existing records and does not overwrite manual edits.
- **Audit trail.** Each new application gets one initial `application_status_logs` entry and an `application_remarks` entry when the source row has remarks. One `activity_logs` row records the import run.

### Dry-run findings reviewed before import

- **Merged duplicate:** CY 2024 `FLA No. 086408-05`, worksheet rows 8 and 15. Row 15 supplied the occupant, actual use, and appraisal date; row 8 supplied the provisional-permit date. No values conflicted.
- **Reused numbers:** `FLA No. 086410-03` (CY 2023 and 2024) and `FLA No. 086410-09` (CY 2025 and 2026). Both are kept as separate records.
- **Missing values:** 1 missing land area, 7 missing annual rental, 3 missing application date, 0 missing municipality; 8 records have at least one gap.
- **Chronology warnings:** 11 source rows have at least one date that precedes an earlier stage (for example, a PENRO receipt date earlier than the application date). These are preserved exactly as supplied and reported, not silently corrected.
- **Return-related remarks:** 6 rows mention a return or memo. Their statuses follow the dated stage and are flagged for manual review.
- **CY 2022:** zero rows; reported as an empty sheet.

### Imported snapshot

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
Activity log entries      1
```

Status distribution after import: Pending 1, Received by PENRO 4, Released from PENRO 5, Approved Appraisal 27. Stored totals: 16,293.00 m² of land area and ₱1,066,618.09 of annual rental across the records that carry those values.

### Tests and verification

```text
php artisan test --compact   → 45 passed, 222 assertions
phpstan analyse              → 0 errors
pint                         → passed
```

Nine importer tests build a synthetic XLSX workbook in a temporary directory and cover the dry run, full import, status derivation, serial and text dates, reused numbers, idempotent re-runs, duplicate merging, missing files, and location/CENRO normalisation. The real workbook was imported separately only after its dry-run report was reviewed.

## Phase 5 — application management

Completed on 2026-12-14.

### Register

`pages::applications.index` is the application register. It lists active records by default at 15 per page and eager-loads status, municipality, barangay, and CENRO.

- **Search** covers application number, occupant, and actual use. SQL wildcard characters in the search term are escaped, so a literal `%` or `_` does not widen the result.
- **Filters** cover status, municipality, CENRO, source year, records with missing core values, and archive scope (active only, include archived, archived only).
- **Sorting** covers application date, number, occupant, land area, annual rental, status (by configured status order), and source year, with a direction toggle. Records with a null sort value are ordered last.
- **State** is URL-bound, so a filtered view survives a reload and can be shared. A single action clears every filter. The layout switches from a table to record cards on small screens.
- **Empty and loading states** distinguish an empty register from a filter that matched nothing, and the table dims while a Livewire request is in flight.

### Record page

`pages::applications.show` resolves the record by `public_id`, including archived records.

- Displays stored values, the five processing dates, annual rental, permit details, location, and source traceability (`source_year`, `source_sheet`, `source_row`, public ID, version, timestamps).
- Shows the append-only status history with previous and new status, timestamp, administrator, and per-change remark.
- Shows administrative notes separately from the source `remarks` column, with an inline form for adding a note.
- Computes a **needs review** panel from stored data only: date stages that run out of order, source remarks or notes that mention a return, and missing area, rental, municipality, barangay, CENRO, or application date. The panel is advisory; values are never corrected automatically.
- Exposes edit, archive, and restore actions according to the record's state. Archived records remain viewable and restorable.

### Writes and workflow

- `Services\Applications\ApplicationWriter` creates and updates records in one transaction. Creation writes the first `application_status_logs` row and an `application.created` audit entry with version 1. Updates increment `version`, write `application.updated`, and never modify status history.
- `Services\Applications\ApplicationWorkflow` handles status changes, notes, archive, and restore. A status change locks the record row, rejects selecting the current status, appends `application_status_logs` with the acting administrator, optionally stores a remark, increments `version`, and writes `application.status_changed`. Notes write `application_remarks` and `application.remark_added`. Archive and restore use the soft-delete flag and write `application.archived` or `application.restored`, so history and notes survive.
- `Support\ActivityLogger` centralises audit writes with actor, action, subject type and ID, description, IP address, and user agent.
- The create/edit form is one component for both routes. It validates the required application number and initial status, numeric area and rental, dates, and that the barangay belongs to the selected municipality. Changing the municipality clears a barangay that no longer belongs to it.
- Application numbers are not globally unique. The form warns when a number is already in use but still allows saving, because reuse across years or sheets can be legitimate.

### Tests and verification

```text
php artisan test --compact   → 76 passed, 370 assertions
phpstan analyse              → 0 errors
pint                         → passed
npm run build                → assets rebuilt with the register and form utilities
```

Thirty feature tests cover register authentication, listing, the workspace navigation link, search across all three fields, status/municipality/year/missing-data filters, archive scopes, sorting in both directions, filter reset, and the workflow notice. Record tests cover authentication, full detail rendering, unknown identifiers, archived review, all three data-quality findings, status changes with actor and audit, current-status rejection, status validation, notes, note validation, archive, and restore. Form tests cover rendering, creation with initial history and audit entries, required fields, numeric validation, municipality-scoped barangays, edit prefill, update without rewriting status history, and blocking edits on archived records.

### Deliberately not done yet

- Bulk actions and document attachments are not implemented. Multi-report Excel/PDF/Print exports were added in Phase 7 (`/reports`); single-record export from the register remains pending.
- Offline editing and sync of application records were delivered in Phase 8 (see Phase 8 sections below).

## Inspection findings carried into Phase 2

1. The prototype schema's global unique constraint on `application_number` conflicts with real data.
2. The prototype's boolean `approved_provisional_permit` loses dates and permit numbers.
3. The prototype's status list does not match the required eight statuses and has no status history.
4. Prototype location seed data was fabricated and must not be reused.
5. Excel dates include serial numbers and mixed text formats; a deterministic converter is required.
6. CENRO codes `CM` / `CSJ` need confirmation before mapping.
7. Duplicate application numbers within and across years require a duplicate-review workflow.

## Known limitations and risks

- Authentication, the administrative shell, dashboard analytics (including the offline sync conflicts panel), the application register with detail and workflow pages, the workbook import, Phase 7 reports/exports, and Phase 8 offline/PWA and device-authenticated sync are implemented. Settings pages and single-record export from the register remain unbuilt.
- Online dashboard figures read MySQL records only (never IndexedDB); the dashboard `Offline sync conflicts` panel shows global open conflicts and the header pill reflects browser/server reachability.
- Excel (`maatwebsite/excel`), PDF (`barryvdh/laravel-dompdf`), and Sanctum (`laravel/sanctum`) dependencies are installed for report exports and device-authenticated sync; charting is inline SVG/CSS and the importer uses PHP's built-in zip/XML extensions.
- Location lookup data and workbook records are imported (37 applications, 13 municipalities, 26 barangays, 2 CENROs). The current development database holds the imported register and a backfilled `sync_changes` log.
- The `CM` / `CSJ` CENRO mapping is confirmed as CENRO Maasin and CENRO San Juan. All CY 2022–2026 sheets are in scope; CY 2022 is empty in the source.
- Source rows with date-order inconsistencies and return-related remarks are preserved and surfaced in the record's needs-review panel; they need manual decisions, not automatic correction.
- Application numbers are not globally unique. The create/edit form warns about reuse but does not block it, because the source contains legitimate reuse across years.
- Development database uses a blank root password; this is local only. Plain HTTP on a LAN IP is not a secure context for service workers, so phone PWA testing requires the included HTTPS proxy (`npm run dev:https` with mkcert certificates).
- Background Sync support varies by browser and is only a feature-detected enhancement; manual, `online` event, focus/visibility (30s cooldown), and 60s periodic triggers are the primary sync drivers.
- Offline sync edge cases deferred to Phase 9 review (documented in detail in `docs/OFFLINE_SYNC.md`):
  - Conflicts belong to the `RegisteredDevice` row that pushed them. Re-registering a browser after cookie loss creates a new device row, which cannot resolve conflicts owned by the previous device row; cross-device conflict resolution by an administrator is not implemented.
  - Cross-device revocation deletes Sanctum tokens immediately, so a later call from the revoked device fails `401` (which preserves local IndexedDB data) rather than `403 device_revoked`. Local purge on revocation happens on self-revoke, sign-out (with unsynced-work warning), or when a still-valid token reaches `EnsureActiveDevice` on a revoked row. A lost device that never reconnects cannot be remotely wiped and must rely on OS passcode/biometrics, screen lock, full-disk encryption, and separate OS profiles; IndexedDB is not encrypted at rest by the browser.
  - `SyncService::resolveConflict` checks `$conflict->application` through the default SoftDeletes-scoped relation before its `withTrashed()` lock, so resolving a conflict (including `server` resolution) while the server application is archived fails `422` (`The underlying application no longer exists.`) until the record is restored.
  - Sync payload validation checks `barangay_id` and `municipality_id` with independent `exists` rules; the barangay-belongs-to-municipality cross-check is enforced client-side only, not inside `SyncService`.
  - Permanent delete of an archived record is online-only and removes its `sync_changes` rows by foreign-key cascade (no hard-delete tombstone); other devices that already cached that record keep their local copy until cleared.
  - `sync_logs`, `sync_operations`, resolved `sync_conflicts` (with both payloads), and `activity_logs` are retained indefinitely with no pruning job.
  - Client `Retry-After` handling parses numeric seconds only (not HTTP-date values), and the `syncPromise` single-flight guard is per browser tab (server `operation_id` uniqueness and row locks prevent duplicate writes across tabs).
- `vendor/bin/phpstan analyse` at level 7 currently reports **140 errors** across reports, models, dashboard/location services, and sync middleware/controllers (and needs `--memory-limit=512M` or higher locally because the default 128M limit crashes parallel workers). Several stem from PHPDoc/type inference (for example `$request->user()` typed `User|null` making `instanceof RegisteredDevice` checks appear unreachable to Larastan). Cleanup or an agreed baseline is queued for Phase 9. Pest and Pint pass.
- There is no automated headless browser E2E suite; service worker caching, IndexedDB transactions, multi-device conflict UX, and phone PWA install are verified manually using the checklist in `docs/OFFLINE_SYNC.md`.
- The workbooks are reference data and are not in version control; the import process is reproducible from the original files and the committed importer.

## Phase 6 — location and rental monitoring

Completed on 2026-12-16.

### 6a — Location monitoring

- Auth-protected `/location` page with URL-bound filters (status, municipality, CENRO, source year, missing area, missing location) and deep links to the Applications register.
- Real Leaflet/OpenStreetMap basemap bounded to Southern Leyte. Municipality reference points for all 19 LGUs were sourced from OpenStreetMap/Nominatim and stored in `municipalities.latitude` / `municipalities.longitude`; no parcel coordinates or boundaries were fabricated.
- KPI cards: Applications in view, With municipality, Location not recorded, Municipalities represented, Mapped land area. Missing values display as `—`, never `0`.
- All map/table/KPI figures exclude soft-deleted applications.
- Coordinate locator: validates `lat,lng` input, rejects out-of-bounds coordinates (Southern Leyte only), dispatches a locate event to Leaflet, and drops a temporary pin without writing records.
- Applications table refinements: no horizontal scroll, long text truncates with hover, status pill stays readable.

### 6b — Rental monitoring

- Auth-protected `/rental` page with URL-bound filters (status, municipality, CENRO, source year, missing rental) and deep links to the Applications register.
- KPI cards: Applications in view, Total annual rental (`₱`, `—` when no rental recorded), With rental recorded, Missing rental, Municipalities represented.
- Municipality breakdown lists all 19 Southern Leyte municipalities plus a `Location not recorded` row when unassigned active records exist. CENRO breakdown includes a `CENRO not recorded` row when applicable.
- Missing rental is never counted as zero. Archived records are excluded.
- Register deep links use a dedicated `missing-rental=1` filter; the register also gained a matching “Only records with no annual rental” checkbox.

### Tests and verification

```text
php artisan test --compact tests/Feature/LocationMonitoringTest.php   → 11 passed
php artisan test --compact tests/Feature/RentalMonitoringTest.php    → 8 passed
php artisan test --compact tests/Feature/ApplicationRegisterTest.php → 12 passed
php artisan test --compact                                           → 97 passed
```

## Phase 7 — reports and analytics

Completed on 2026-12-28.

### 7a — Tabbed reports and shared filters

- Auth-protected `/reports` page using a tabbed Livewire component rather than separate routes per report.
- Eight live-database reports: Master list, Appraisal, Pending, Status, Municipality, CENRO, Rental, and Processing, backed by `app/Services/Reports/ReportService.php`.
- Shared URL-bound filters (status, municipality, CENRO, source year, date range, incomplete-only) remain in sync across tabs and reset pagination on change.
- Only active records are counted; archived records are excluded. Missing values display as `—` in the UI and are never rendered as `0` or `0%`.
- Installed `maatwebsite/excel` and `barryvdh/laravel-dompdf`; `ReportExportController` handles Excel, PDF, and Print exports and logs `report.exported` activity.

### 7b — Annex A appraisal export

- `app/Exports/AppraisalReportSheet.php` reproduces the `Summary of Appraisal.xlsx` Annex A layout: `Annex A` / CY header, grouped `Location` columns, numbered rows, `m-d-Y` dates, and blank cells for missing values.
- URL-bound `split` (`splitByYear`, on by default) splits Excel sheets, PDF sections, and Print views by source year, with a `No Source Year` fallback. Combined sheets include `Source Year` when applicable.
- `Provisional Permit No.` is kept in Annex A exports while omitted from the on-screen Appraisal table.
- Manual `Target/CM/CSJ` footer lines are omitted because no database source exists for them.

### 7c — Table, pagination, and mobile polish

- First two columns are sticky on desktop (`md+`) horizontal scroll for every report table; a `ResizeObserver` measures column 1 so column 2 never overlaps it.
- Appraisal and Master list place `Application No.` + occupant (`Actual Occupant/Lessee/Permitee` / `Occupant`) as the frozen on-screen pair while exports keep the original Annex A / register column order.
- Every report tab limits rows to 15 per page with URL-bound pagination reset on tab/filter/split changes; summaries and exports always use the full filtered result.
- Reports pagination/footer matches the Applications register (`Showing X–Y of Z records` plus Laravel paginator links).
- Mobile UI pass: no whole-page horizontal scroll on `/dashboard`, `/rental`, `/location`, `/applications`, or `/reports`; mobile card tables on all four data pages (Applications cards uniform with Rental/Location/Reports); 2-column KPI grids on mobile; collapsible mobile filters with active count badge and Clear action; dashboard chart polish.

### Tests and verification

```text
php artisan test --compact                                           → 120 passed, 632 assertions
php artisan test --compact tests/Feature/ReportsTest.php
  tests/Feature/AppraisalReportTest.php                              → 10 passed, 64 assertions
php artisan test --compact tests/Feature/ApplicationRegisterTest.php → 14 passed, 57 assertions
php artisan test --compact tests/Feature/AuthenticationTest.php      → 11 passed, 53 assertions
npm run build                                                       → passed (public/hot absent)
vendor/bin/pint --dirty --format agent                               → passed
```

## Phase 8a — server sync API and device authentication

Completed on 2026-12-28.

### Installed packages and schema

- Installed `laravel/sanctum` v4.5.0; published `personal_access_tokens`, created `sync_operations`, and added a monotonic `sync_changes` log plus a precision increase on `applications.updated_at`.
- `RegisteredDevice` now uses `HasApiTokens` and acts as the Sanctum tokenable with the `sync` ability; `SyncChange` and `SyncOperation` models were added.

### Endpoints and protocol

- `SyncDeviceService` registers, renames, and revokes devices with `device.registered`, `device.renamed`, and `device.revoked` activity logs. Registration issues a single-use plain token in the HttpOnly `penro_sync_device` cookie (SameSite=Lax, Secure on HTTPS; exempted from cookie encryption); the token is never written to `localStorage`.
- `ResolveDeviceToken` promotes the cookie to a Bearer header; `EnsureActiveDevice` verifies the `RegisteredDevice` tokenable, `sync` ability, non-revoked status, and same-origin CSRF for cookie-based unsafe requests. `RateLimiter::for('sync')` limits requests to 60/min per credential or IP.
- `app/Http/Controllers/SyncController.php` and `routes/api.php` expose `/api/v1/sync/device`, `/pull`, `/push`, `/conflicts`, and `/conflicts/{conflict}`; device registration is at `POST /api/v1/sync/device/register`.
- `SyncService` implements a cursor over `sync_changes` (including archived markers), idempotent ordered push via `operation_id` and `public_id`, version-based conflict creation and resolution (`server`, `local`, `merged` with staleness guard), and `sync_logs` audit entries.
- `ApplicationWriter` and `ApplicationWorkflow` append to `sync_changes` on every create, update, status change, archive, and restore, and increment `version` on archive/restore. `SyncChangeRecorder::backfill()` seeds the log once for existing records on the first pull.

### Tests and verification (as of Phase 8a, 2026-12-28; superseded by Phase 8b–8d below)

```text
php artisan test --compact tests/Feature/SyncApiTest.php → 9 passed, 98 assertions
php artisan test --compact                               → 129 passed, 731 assertions
vendor/bin/pint --dirty --format agent                     → passed
```

Coverage at 8a: HttpOnly device registration, revoked-device rejection, ability and session-auth rejection, cookie same-origin enforcement, pull cursor/backfill/archived markers, idempotent create replay, version-matched update/archive/restore, stale conflict and merged/server resolution, status-change logging, validation rejection, and `sync_logs` audit.

### Scope notes resolved in 8b–8d

- PWA manifest, service worker, IndexedDB local store, offline UI, outbox client, and dashboard sync conflict panel were all delivered in 8b–8d below.
- Permanent delete of an archived application remains **online-only** and removes its `sync_changes` rows by foreign-key cascade (no hard-delete tombstone). Offline lifecycle operations are `archive` and `restore` only.

## Phase 8b — PWA shell, service worker, and offline workspace shell

Completed on 2027-01-02.

### Manifest, icons, and layout shell

- `public/manifest.webmanifest`: `start_url: /applications`, `scope: /`, `display: standalone`, `orientation: any`, `lang: en-PH`, `theme_color: #183D32`, `background_color: #f7f5f0`, with `/icons/icon-192.png`, `/icons/icon-512.png` (`any`) and `/icons/icon-maskable-512.png` (`maskable`).
- `public/offline.html`: self-contained static fallback page explaining that the requested page is unavailable offline and linking to `/applications`.
- `vite.config.js` adds `resources/js/offline.js` as a Vite entry (`vite-plus` + `laravel-vite-plugin` + Bunny self-hosted Inter fonts). `resources/views/layouts/app.blade.php` loads the manifest, `csrf-token` meta, and `resources/js/offline.js`, and provides shell containers that do not alter Livewire page markup: `[data-online-pill]` header status (`Online` / `Offline` / `Server offline`), `#offline-sync-trigger` (Sync button with pending badge, opens Sync & device modal), `#offline-banner-root`, `#offline-sw-update` (user-confirmed service worker update banner), `#offline-workspace` (offline view host), `#offline-modal-root`, and `#offline-toast-root`. `resources/css/app.css` adds `@source '../js';` so Tailwind v4 compiles utility classes used in JS-rendered offline templates. Phase 7 mobile layout invariants remain intact.

### Service worker (`public/sw.js`)

- **Cache names and versioning:** active shell cache `penro-shell-<version>` where `<version>` is the first 8 bytes (16 lowercase hex characters) of the SHA-256 digest of `/build/manifest.json` (fallback name `penro-shell-fallback`). Cache metadata lives in a dedicated Cache Storage cache `penro-meta` (`META_KEY` = `/__penro-sw-meta/shell-cache` active pointer, `META_PENDING_KEY` = `/__penro-sw-meta/pending-shell-cache` pending `{shellCacheName, version}`) so a restarted worker knows which cache is active. Runtime HTML pages are stored in `penro-pages`.
- **Install (no auto-activation):** precaches every `file`/`css`/`assets` entry from `/build/manifest.json`, parses same-origin CSS `url(...)` references to precache bundled fonts/assets, and precaches `/offline.html`, `/manifest.webmanifest`, favicons, and PWA icons via `Promise.allSettled`. Writes `META_PENDING_KEY` without touching `META_KEY` (active shell stays intact for already-open clients) and never calls `skipWaiting()` during install. Best-effort seeds `/applications` into `penro-pages` (8s fetch timeout, only cacheable `ok` basic HTML).
- **Activate / update confirmation:** `activate` runs when the browser activates the worker (or when the user confirms the `#offline-sw-update` banner, which posts `{type: 'SKIP_WAITING'}` and sets `swReloadPending`); it promotes the pending cache into `META_KEY`, deletes stale `penro-shell-*` caches, and calls `clients.claim()`. The page reloads **at most once** on `controllerchange` only when `swReloadPending` is set, confirming first if a form is dirty. Old hashed assets stay reachable during the waiting window via cross-cache fallback.
- **Navigation strategy (network-first):** `GET` navigations fetch network with a 4.5s timeout. Only `ok`, non-redirected, `type === 'basic'`, `text/html` responses that are not `/login` or `/logout*` are cached in `penro-pages` under `pathname + search`. On network error/timeout (or `status >= 500` when a cached fallback exists) it serves `penro-pages` exact URL → path-only cached `/applications*` entry → cached `/applications`, falling back to precached `/offline.html` (and finally a plain-text `503` if even that is missing). Non-`/applications` path misses also fall back to `/offline.html`.
- **Static assets (cache-first):** `/build/*`, `/icons/*`, `/fonts/*`, and static CSS/JS/font/image extensions (excluding `/build/manifest.json` and `/sw.js`) are matched first in the active shell cache by pathname, then across all caches via `caches.match(pathname)`, then fetched from network into the active shell cache.
- **Never cached / never intercepted:** `/api/`, `/livewire/`, non-`GET` requests, and cross-origin requests bypass the fetch handler completely.
- **Messages and Background Sync:** handles `{type: 'SKIP_WAITING'}` and `{type: 'CLEAR_PAGE_CACHES'}` (deletes `penro-pages*` caches). Background Sync tag `penro-sync-outbox` (`sync` event) broadcasts `{type: 'RUN_SYNC'}` to open window clients — the authenticated sync itself always runs in the page where the HttpOnly cookie is sent, never inside the service worker.

### Reachability and online/offline routing (`resources/js/offline.js`)

- Reachability = `navigator.onLine && serverReachable !== false`. Server reachability is probed with `GET /up` (4.5s timeout) and cached for 10s, so a running browser with no Laravel server behind it still enters offline mode even though Wi-Fi is connected.
- Online and reachable: Livewire pages on `/applications` are untouched and query MySQL live; IndexedDB is populated/refreshed in the background by sync.
- Offline-like (`!navigator.onLine || serverReachable === false`): `/applications`, `/applications/create`, `/applications/{public_id}`, and `/applications/{public_id}/edit` render into `#offline-workspace` and hide `<main id="main-content">` only while the offline workspace is active. Plain left-clicks on same-origin links are intercepted in capture phase with History API routing. Internal non-`/applications` links clicked while offline-like render a "Page not available offline" view with a link back to `/applications` instead of navigating to a broken page.
- Dashboard `?conflict=<public_id>` links are intercepted in **all** states (when workspace is not already active): they run `sync({manual: true})` then open the conflict review modal. `?conflicts=open` links are intercepted while online to open the Sync modal. `?conflict` / `?conflicts` query params on the offline workspace open the corresponding modal and are stripped via `replaceState`.

## Phase 8c — IndexedDB store, offline CRUD, outbox, and sync engine

Completed on 2027-01-02.

### IndexedDB schema (`resources/js/offline-db.js`)

Database `penro_foreshore_offline`, version `1` (`SCHEMA_VERSION = 1`), five object stores:

| Store | Key path | Indexes / notes |
|---|---|---|
| `applications` | `public_id` | indexes `deleted_at`, `updated_at`; stores server snapshot fields plus local metadata (`version` = server base version, `_serverSnapshot`, `has_pending`, `has_conflict`, `sync_conflict_public_id`, `has_rejected`, `local_only`, `local_updated_at`); `version` is never incremented locally |
| `outbox` | `id` (autoIncrement) | indexes `public_id`, `created_at`; rows hold `operation_id` (ULID), `public_id`, `operation` (`create`/`update`/`archive`/`restore`/`status_change`), `base_version`, `payload`, `created_at`, `status` (`pending`/`rejected`), `attempts`, `errors`, `last_attempt_at` |
| `lookups` | `key` | single row `key: 'all'` holding `{statuses, municipalities, barangays, cenros, hash}` |
| `meta` | `key` | keys `cursor`, `last_sync_at`, `device_public_id`, `device_info`, `schema_version` |
| `conflicts` | `public_id` (conflict ULID) | index `application_public_id`; rows store `local_payload`, `server_payload`, `server_version`, `base_version`, `operation`, `status`, `application_public_id`, `cached_at` |

- **Atomic local writes:** `queueOperation` updates the `applications` record overlay and inserts into `outbox` inside a single `['applications', 'outbox']` `readwrite` transaction awaited through `transaction.oncomplete` — a local change is never persisted without its outbox entry. `applyPull` likewise persists each pulled page and its `cursor` in one transaction.
- **Safe coalescing:** new edits coalesce into the last non-rejected outbox row for the same record only for `update` into `create` (folds fields into create payload, keeping original `operation_id`), `update` into `update`, `status_change` into `create` (sets initial `application_status_id` only, not create `remarks`), and `status_change` into `status_change`. Archive/restore that are no-ops on the current local state queue nothing.
- **Server reconciliation:** `reconcileApplicationFromServer` (on push `applied`/`duplicate` ack or conflict resolution) sets `version` to the server version, refreshes `_serverSnapshot`, overlays remaining non-rejected ops, and preserves any unresolved cached conflict flags. `applyPull` skips locally conflicted records, advances `_serverSnapshot` when `incomingVersion >= snapshot.version`, keeps outer `version` at the local edit base when unacknowledged ops exist (so pushes based on an older version still conflict honestly rather than silently overwriting newer server edits), and overlays pending ops. Server soft-deletes set `deleted_at` (archive marker); hard deletes produce no tombstone.
- **Rejected operations:** validation rejections mark the outbox row `status: 'rejected'` with `errors` and keep it visible in the UI. Retrying (`retryRejectedOperation`) mints a **fresh `operation_id` ULID** — required because the server caches and replays results by `operation_id` — and resets status to pending. Discarding (`discardOutboxOperation`) removes the entry and rebuilds local state from `_serverSnapshot` plus remaining ops (discarding a never-synced record's `create` deletes the local record and its queued ops). Rejected entries are skipped by automatic push runs until retried or discarded.

### Offline register, detail, forms, and rental parity

Eleven ES modules in `resources/js/` (`offline.js`, `offline-db.js`, `offline-sync.js`, `offline-workspace.js`, `offline-index.js`, `offline-forms.js`, `offline-record.js`, `offline-rental.js`, `offline-ui.js`, `offline-modals-core.js`, `offline-modals.js`) implement the offline workspace and modals.

- **Register (`offline-index.js`):** mirrors online register URL parameters (`q`, `status`, `municipality`, `cenro`, `year`, `missing`, `missing-rental`, `tab=active|archived`, `sort` default `date`, `direction` default `desc`, `page`, `PER_PAGE = 15`), active tab by default with archived on its own tab, mobile cards + desktop table, 2-column mobile KPI grids, collapsible mobile filters with active-count badge, no whole-page horizontal scroll, and `—` for missing UI values (never `0` or `0%`).
- **Create (`offline-forms.js` + workspace):** mints a ULID `public_id`, sets local `version: 1` (server assigns authoritative `version` on push), `local_only: true`, `base_version: null` on the `create` op. Requires `application_number`, initial `application_status_id`, and `source_year` (1900–2100); records are full records from creation (no separate draft entity). Non-blocking duplicate `application_number` warning and municipality-scoped barangay validation match online rules.
- **Edit, status, archive, restore:** field edit diffs only changed non-status fields (`diffUpdatePayload` excludes `application_status_id`; "No changes to save" toast when empty). Status change is a separate action using `status_change` with its own remarks. Archive/restore queue `archive`/`restore` ops. Archived records must be restored before editing or changing status.
- **Detail (`offline-record.js`):** shows stored fields, cached lookups, rental appraisal breakdown, queued status ops, and sync/conflict/rejection state with actions to review conflicts or retry/discard rejected ops.
- **Rental parity (`offline-rental.js`):** exact port of `AnnualRentalCalculator` using scale-6 BigInt micro-units (`bcmul` products), rounding land appraisal (`area × market_zonal_value × 3%`) and improvement appraisal (`improvement_value × 1%`) separately, summing in cents, and applying PHP `round(..., 2)` HALF_UP formatting (`₱` display, `—` when inputs missing).
- **Intentionally online-only:** `ApplicationRemark` administrative notes (offline edits only the scalar `remarks` column), full server `statusLogs` history (offline detail shows queued local status ops; server history returns after reload online), creating new barangays, permanent delete of archived records, and resolving conflicts created by another `RegisteredDevice`.
- **Reconnect behavior:** never auto-reloads over unsaved work. Shows a "Back online — live server data is available." banner with **Back online — Reload live data** (dirty-form confirmation) and **Sync now** buttons. Background rerenders skip forms that are dirty or contain focused inputs. Logging out (`form[data-logout-form], form[action$="/logout"]`) is intercepted when non-rejected pending outbox rows, rejected rows, or open conflicts exist to confirm permanent removal of unsynced local work; confirming clears all 5 IndexedDB stores and `penro-pages` caches before native form submission. Server `LogoutController` now also deletes all Sanctum tokens for the cookie's `RegisteredDevice` (when owned by the signing-in user) and forgets `penro_sync_device`.

### Sync engine (`resources/js/offline-sync.js`)

- **Single-flight and run order:** concurrent calls share `syncPromise`. A full run executes `refreshConflicts → pushPending → pullAll → refreshConflicts` and updates `last_sync_at` on clean completion.
- **Push loop (`pushPending`):** up to 25 rounds, batches of at most 50 operations, at most one operation per `public_id` per round. Skips `status === 'rejected'` rows, locally conflicted records, and `blockedPids` (records that hit a conflict, rejection, or batch-level failure earlier in the run). `base_version` for non-create ops is read live from local record `version` (`|| entry.base_version || 1`), `null` for `create`.
- **Per-item results in partial batches:**
  - `applied` or `duplicate` → delete outbox row and `reconcileApplicationFromServer` (`summary.pushed++`).
  - `conflict` → delete the conflicting outbox row (its payload is preserved inside `result.conflict`), upsert the conflict into IndexedDB `conflicts`, set local record conflict flags while keeping optimistic field values and base `version`, and add `public_id` to `blockedPids` so later ops for that record do not push in this run (`summary.conflicts++`).
  - `rejected` → `markOutboxRejected` (stores `errors`, increments `attempts`) and add to `blockedPids` (`summary.rejected++`); surfaced for manual correction/retry/discard.
  - Unknown status → `markOutboxAttempt` with fallback message and add to `blockedPids` (kept in outbox for retry).
  - Batch-level network/HTTP failure → `markOutboxAttempt` on all batch entries (nothing deleted) and throw into backoff handling.
- **Pull loop (`pullAll`):** pages `GET /pull` with `limit=500`, up to 100 pages per run, following `next_cursor` while `has_more`. Saves `lookups` on the first page (and refreshes `lookups` hash) and saves each page atomically with its cursor.
- **Status append-only on server (strengthened in 8b–8d):** `SyncService::fieldUpdateRules()` is `applicationRules(false)` without `application_status_id`. Both `applyUpdate` and non-status field conflict resolutions intersect payloads with `fieldUpdateRules()`, so `update` and `local`/`merged` field resolutions can never change `application_status_id`. Status changes occur only on `create` (initial status + initial status log), `status_change` ops (`ApplicationWorkflow::changeStatus` lock + append-only log + version bump; `duplicate` result without write if already at that status), and `status_change` conflict resolution (`local`/`merged`, which calls `writer->update` version bump without a log row when target status equals server status). Also hardened: `EnsureActiveDevice` same-origin check applies to all cookie-authenticated unsafe requests even if a Bearer header is also present (explicit Bearer-only clients without `syncTokenFromCookie` remain exempt), and `ResolveDeviceToken` is prepended ahead of `AuthenticatesRequests` in middleware priority (`bootstrap/app.php`).
- **Sync triggers:**
  - Manual (`Sync now` button, Sync modal, banner, dashboard deep links) — `manual: true` bypasses `nextRetryAt` backoff gate.
  - Browser `online` event — clears backoff and force-checks `/up` reachability.
  - Window `focus` and `visibilitychange` — 30s cooldown (`FOCUS_COOLDOWN_MS = 30_000`).
  - Periodic timer — every 60s (`PERIODIC_INTERVAL_MS = 60_000`), plus a 2s retry-timer watchdog for scheduled `nextRetryAt`.
  - Background Sync tag `penro-sync-outbox` registered when `registration.sync` is feature-detected; SW broadcasts `RUN_SYNC` to open clients (best-effort enhancement only).
- **Backoff and `Retry-After`:** bounded exponential backoff `min(60_000, 1_000 * 2^(attempts-1)) + random(0..999)` ms; numeric `Retry-After` header honored via `Math.max(retryAfterMs, 2000)` (HTTP-date strings are not parsed). Non-manual runs skip while `Date.now() < nextRetryAt`; clean completion resets backoff. `5xx`, network errors, `408`, and `429` are retryable; other 4xx errors (e.g. outer batch `422`) surface an error and back off.
- **Device auth failure handling:**
  - `403` with `code: 'device_revoked'`, or successful self-revocation in the Sync modal → stops sync without backoff, clears all 5 IndexedDB stores (`clearLocalData()`) and page caches (`clearCachedPages()` / `CLEAR_PAGE_CACHES` message), clears in-memory device state, dispatches `penro:local-data-cleared` (`{reason: 'revoked'}`), and prompts to register again.
  - `401` (missing/deleted/expired token without `device_revoked`) → clears `device_public_id` and `device_info` meta and `state.device`, **preserves all IndexedDB records, outbox, cursor, and conflicts**, shows `"Device authorization is required. Register this device to resume syncing (local changes are kept)."`, and does not enter backoff. This protects unsynced work from being wiped by a dropped session, at the cost of not auto-purging when a remotely revoked device's token was already deleted server-side (see Known limitations).
  - Device token storage: raw Sanctum token is only ever in HttpOnly cookie `penro_sync_device` (1 year, `SameSite=Lax`, `path=/`, `Secure` when request is HTTPS, exempt from Laravel cookie encryption). Never written to `localStorage`, `sessionStorage`, or IndexedDB. Non-GET sync API requests include `X-CSRF-TOKEN` from the `csrf-token` meta tag, and server-side protection for cookie-auth unsafe requests is enforced by `EnsureActiveDevice` origin/`Sec-Fetch-Site` checks plus `SameSite=Lax`.

## Phase 8d — conflict review UX, dashboard visibility, and HTTPS LAN development

Completed on 2027-01-02.

### Side-by-side conflict review (`resources/js/offline-modals.js`, `offline-modals-core.js`)

- Sync & device modal handles online device registration (`POST /api/v1/sync/device/register` on web middleware with session + CSRF), device rename (`PATCH /device`), self-revocation (`DELETE /device`), manual `Sync now`, and lists of pending/rejected outbox entries (with Retry/Discard per rejected entry) and open conflicts.
- Side-by-side review modal displays base version vs server version, full server payload beside local operation payload (`local_payload.payload` plus operation type), field-level diff highlighting (excluding `application_status_id` from field merge for update/create), local requested status/remarks for `status_change`, and explicit resolution choices — never an automatic/force overwrite:
  - `server` (all conflicts): closes conflict on server with zero application writes and reconciles local cache to the server record.
  - `local` (all conflicts; button hidden for `status_change` if `application_status_id` is missing): applies local non-status fields, local archive/restore (or version-bump update if already in target state), or local status change.
  - `merged` (merge editor shown only for `update`, `create`, and `status_change`; `archive`/`restore` offer `server` and `local` only): field merge validates via `validateApplicationValues(values, {creating: false, lookups, includeStatus: false, partial: false})`, keeps only `APPLICATION_FIELD_KEYS` in `payload` (never `application_status_id`), and rejects an empty payload. `status_change` merge validates `application_status_id` + remarks with `validateStatusChangeValues(..., {maxRemarks: 2000, currentStatusId: null})` and allows selecting the current server status (server only bumps version then; the `The application already has this status.` validation error is stripped client-side). Both branches confirm via `window.confirm('Apply this merged resolution against the current server version?')` and submit `{resolution: 'merged', base_version: Number(conflict.server_version), payload}`.
- **Staleness guard (`409`):** `local`/`merged` send `base_version` matching the displayed `conflict.server_version`. If the server record changed meanwhile, server returns HTTP `409` `{status: 'stale', server_version, application}` and leaves the conflict `open`. `resolveConflict` in `offline-sync.js` updates cached `server_payload`/`server_version` and returns `{status: 'stale'}`; the modal caller re-renders the open modal with fresh server values, a "Server version changed while this conflict was open" banner, and toast `"Conflict is stale. Review the refreshed server version."`.
- **Resolution success:** removes the local conflict row, reconciles the local record from the returned server application, refreshes conflicts from the server, and runs a manual `sync()` so any remaining non-conflicting queued edits for that record push immediately. Conflicts and their payloads remain stored on the server (`status: 'resolved'`) indefinitely.
- **Conflict ownership scope:** `GET /conflicts` and `POST /conflicts/{conflict}` are scoped to the authenticated `RegisteredDevice`. Opening a conflict ID cached locally that belongs to another device row (or no longer returned by the server) opens an explanation modal — "This conflict is not available on this device." — explaining that conflicts must be resolved on the device that created them, with a shortcut to Sync & device.

### Dashboard sync conflict panel and header status

- `resources/views/pages/⚡dashboard.blade.php` renders an `Offline sync conflicts` section (`data-offline-sync-conflicts-section`) showing global open conflict count (`SyncConflict::where('status', 'open')->count()` across all devices — distinct from `GET /device`'s `open_conflicts`, which counts only the current device's open conflicts), up to 10 newest open conflicts with record number (link to record page online), device name, `Base vX vs server vY` and age, plus:
  - `Review conflicts` → `/applications?conflicts=open` (plain link with `data-offline-open-conflicts`, no `wire:navigate` — intercepted by `offline.js` in all states to open the Sync modal online).
  - `Compare & resolve` → `/applications?conflicts=open&conflict=<public_id>` (plain link with `data-offline-open-conflicts`, no `wire:navigate` — intercepted in all states to run manual sync and open the side-by-side modal directly).
- `updateDashboardConflictSection()` in `offline-modals-core.js` refreshes the badge (`Math.max(serverCount, cachedOpenCount)`) and appends any cached local-device open conflicts missing from the server-rendered list in a separate "Listed from this device's offline conflict cache" block without deleting server items. Online dashboard KPIs/charts/lists continue to read live MySQL only.

### HTTPS LAN development option (`https-dev.mjs`)

- Plain `http://<LAN-IP>:8000` is not a browser secure context, so service workers and PWA installation fail over LAN HTTP. `https-dev.mjs` (`npm run dev:https`, built-in Node `https`/`http`/`fs` modules only — no new npm dependencies) is an HTTPS reverse proxy listening on `0.0.0.0:8443` (env `HTTPS_PORT`) and forwarding to `http://127.0.0.1:8000` (env `UPSTREAM_PORT`) with original `Host` preserved and `X-Forwarded-Proto: https` set. Returns `502` `"Upstream Laravel server is unavailable."` when Laravel is down. Reads certificates from `.https-dev/cert.pem` and `.https-dev/key.pem` by default (env `CERT_FILE`, `KEY_FILE`; `.https-dev/` added to `.gitignore`).
- `bootstrap/app.php` configures `trustProxies(at: ['127.0.0.1', '::1'])` so Laravel trusts `X-Forwarded-Proto` from the loopback proxy: `$request->isSecure()` becomes true and `deviceCookie` sets the `Secure` attribute. Because `/api/v1/sync/*` authenticates via promoted Bearer token (`ResolveDeviceToken` sets `sanctum.guard = []`), `SANCTUM_STATEFUL_DOMAINS` is not required.
- Local phone setup (PC Wi-Fi IP `192.168.3.45`; substitute current `ipconfig` IPv4 if different):
  1. `mkcert -install`
  2. `mkcert -cert-file .https-dev/cert.pem -key-file .https-dev/key.pem 192.168.3.45 localhost 127.0.0.1`
  3. `mkcert -CAROOT` → copy `rootCA.pem` to the phone and install/trust it as a CA certificate.
  4. `npm run build` and confirm `public/hot` is absent (`Test-Path public/hot` → `False`).
  5. Terminal 1: `php artisan serve --host=127.0.0.1 --port=8000`.
  6. Terminal 2: `npm run dev:https` (allow TCP 8443 in Windows Firewall for private networks).
  7. Desktop: `http://127.0.0.1:8000/applications`. Phone on same Wi-Fi: `https://192.168.3.45:8443/applications` → sign in → header **Sync** → **Register this device** → install PWA from browser menu.
  8. After JS/CSS/Blade changes run `npm run build` and hard-refresh the phone (or use the in-app SW update banner). Both desktop and phone read/write the **same MySQL database** (`penro_foreshore_db`).

### Server and client refinements summary (since 3c8f495)

- `app/Http/Controllers/Auth/LogoutController.php`: decodes raw `penro_sync_device` cookie (handles URL-encoded values when no `|` is present), deletes all Sanctum tokens belonging to that `RegisteredDevice` when its `user_id` matches the signing-in user, writes `auth.logout` activity log, invalidates session/regenerates CSRF token, and forgets `penro_sync_device` on the redirect cookie jar.
- `app/Http/Middleware/EnsureActiveDevice.php`: same-origin check for unsafe cookie-auth requests now triggers whenever `syncTokenFromCookie` is set even if a Bearer header is also sent; explicit Bearer requests without cookie flag remain exempt.
- `app/Http/Middleware/ResolveDeviceToken.php`: when promoting the `penro_sync_device` cookie to `Authorization: Bearer`, now also sets `$request->attributes->set('syncTokenFromCookie', true)` (consumed by `EnsureActiveDevice` for same-origin checks) and `config(['sanctum.guard' => []])` so Sanctum never falls back to the web session guard on `/api/v1/sync/*`.
- `bootstrap/app.php`: adds `$middleware->prependToPriorityList(AuthenticatesRequests::class, ResolveDeviceToken::class)` so cookie-to-Bearer promotion runs before Sanctum/`auth` middleware resolves the user whenever `ResolveDeviceToken` is in the route stack, and adds `trustProxies(at: ['127.0.0.1', '::1'])` for the local HTTPS proxy.

### Tests and verification (Phase 8 complete, 2027-01-02 — run sequentially)

```text
php artisan test --compact                                            → 142 passed, 832 assertions
php artisan test --compact tests/Feature/SyncApiTest.php              → 18 passed, 170 assertions
php artisan test --compact tests/Feature/ApplicationRegisterTest.php  → 16 passed, 75 assertions
php artisan test --compact tests/Feature/DashboardTest.php            → 10 passed, 56 assertions
php artisan test --compact tests/Feature/AuthenticationTest.php       → 11 passed, 53 assertions
node --check (all 11 resources/js/offline*.js)                        → passed
npm run build                                                         → passed (offline entry in manifest; public/hot absent)
vendor/bin/pint --dirty --format agent                                → passed
vendor/bin/phpstan analyse --memory-limit=512M                        → 140 pre-existing level-7 errors (Phase 9 cleanup)
```

`SyncApiTest.php` (18 tests) now covers: registration HttpOnly cookie flags and `sync` ability plus revoked-device registration rejection; `RegisteredDevice` tokenable and `sync` ability required (web session and wrong-ability tokens rejected); pull with archived markers, lookups hash, and cursor pagination; create idempotency by `operation_id` and `public_id`; versioned update/archive/restore with server-only version increments; stale `update` conflict creation and `merged` resolution; `server` resolution leaving server values/version untouched; `status_change` op appending status log and same-origin enforcement; validation rejection with `sync_logs` audit; cookie-authenticated POST allowed same-origin and blocked cross-site/`Origin`; explicit Bearer requests exempt from origin check and default-port origin matching; sign-out deleting the device's Sanctum tokens and forgetting the cookie; `Secure` cookie attribute via loopback HTTPS proxy `X-Forwarded-Proto`; `local` resolution of `status_change` appending history and `local` resolution of `archive` archiving; `409` stale conflict resolution leaving conflict `open`; `update` unable to change `application_status_id`; and `merged` field resolution ignoring any injected `application_status_id`.

New UI/PWA coverage in `ApplicationRegisterTest.php` asserts offline/PWA shell hooks on the register page and valid installable manifest/icons/`offline.html`/SW files; `DashboardTest.php` asserts open sync conflicts appear on the dashboard while resolved ones are hidden, and dashboard conflict links use plain non-`wire:navigate` URLs with `?conflicts=open&conflict=...`.

Important local test note: never run multiple `php artisan test` processes in parallel against local MySQL — they share `penro_foreshore_db_test` and `RefreshDatabase` races on `DROP`/`CREATE TABLE` (manifests as `42S02`/`42S01` errors). Sequential runs pass cleanly. No automated headless browser E2E suite exists in the repo; manual browser verification steps are documented in `docs/OFFLINE_SYNC.md`.

## Next steps

1. **Manual desktop and phone browser E2E verification** following the checklist in `docs/OFFLINE_SYNC.md` (PWA install, SW update banner without auto-reload, offline CRUD/status/archive/restore persistence across restart, reconnect sync, two-device version conflict + `server`/`local`/`merged` resolution + `409` stale flow, sign-out unsynced-work purge, `Secure` cookie flags over `https://192.168.3.45:8443`). Serve over HTTPS on LAN with `npm run dev:https` and keep `public/hot` absent after `npm run build`.
2. **Phase 9 — security and testing review:**
   - Triage PHPStan level 7 (currently 140 errors; run with `--memory-limit=512M`) — fix root causes or establish an explicitly agreed baseline without blanket ignores.
   - Review the Phase 8 edge cases listed under Known limitations and `docs/OFFLINE_SYNC.md` (remote wipe vs `401` retention trade-off, device-bound conflict ownership after re-registration, SoftDeletes precondition in `resolveConflict`, server-side barangay↔municipality cross-validation, hard-delete tombstone policy, retention/pruning for `sync_logs`/`sync_operations`/resolved `sync_conflicts`, HTTP-date `Retry-After` parsing, cross-tab sync coordination).
   - Consider adding automated browser E2E coverage (e.g. Playwright) for offline/PWA flows if dependency addition is approved.
3. **Remaining non-Phase-8 scope (optional/scheduled):** Settings module (profile, lookup administration, backup settings — device management already exists in the Sync & device modal) and single-record export from the Applications register. Keep the importer dry run available for re-verification before any future workbook refresh.
4. **Phase 10 — deployment:** production HTTPS, `npm run build` with no `public/hot`, `php artisan migrate --force`, administrator creation command on fresh environments, and reviewed imports per `docs/DEPLOYMENT_GUIDE.md`.

## Change log

| Date | Change |
|---|---|
| 2026-12-14 | Phase 1 complete: baseline initialized, environment and database verified, documentation created, starter tests passing. |
| 2026-12-14 | Phase 2 schema complete: 11 migrations, 11 models, factories, status seeder, 18 passing tests, PHPStan and Pint clean. Workbook import intentionally deferred. |
| 2026-12-14 | Phase 3 complete: single-administrator authentication with throttling, session regeneration, audit logging, setup command, institutional guest/app layouts, inline Lucide icon set, database-driven dashboard shell, 32 passing tests. |
| 2026-12-14 | Phase 4 core complete: status distribution, area/rental totals, missing-data counts, attention list, recent status changes, em-dash empty states, and soft-delete exclusion. CENRO mapping confirmed. 36 passing tests. |
| 2026-12-14 | Phase 4b complete: dependency-free XLSX importer with dry-run mode; 37 applications imported from CY 2023–2026 (CY 2022 empty), 13 municipalities, 26 barangays, 2 CENROs; one within-year duplicate merged, two reused numbers kept separate; 9 importer tests and 45 passing tests overall. |
| 2026-12-14 | Phase 5 core complete: application register with URL-bound search, filters, sorting, pagination, and archive scope; record page with status history, notes, and a data-quality review panel; create/edit form with municipality-scoped barangays and duplicate-number warning; transactional writer and workflow services with audit logging; archive/restore. 30 new feature tests, 76 passing tests overall. |
| 2026-12-16 | Phase 6 complete: Location monitoring (Leaflet/OSM, 19 sourced municipality reference points, bounded Southern Leyte map, filters, deep links, coordinate locator) and Rental monitoring (municipality/CENRO totals, missing-rental visibility, register deep links). Added dedicated register `missing-rental` filter. 97 passing tests overall. |
| 2026-12-28 | Phase 7 complete: tabbed `/reports` with eight live reports, shared URL-bound filters, Excel/PDF/Print exports with `report.exported` audit logging, Annex A appraisal export with split-by-year option, sticky two-column desktop tables, 15-row pagination, and uniform mobile cards/filters/KPI grids. Fixed date/empty-value handling and admin password reset. 120 passing tests, 632 assertions. |
| 2026-12-28 | Phase 8a complete: Sanctum device registration/rename/revoke with HttpOnly cookie, `/api/v1/sync/*` pull/push/conflicts endpoints, monotonic `sync_changes` cursor, ULID idempotency and version-based conflicts, `sync_logs` audit, and 9 sync feature tests. 129 passing tests, 731 assertions. |
| 2027-01-02 | Phase 8b–8d complete (Phase 8 finished): installable PWA manifest/icons and service worker with versioned shell cache, precached build assets/fonts, network-first HTML, cache-first static assets, `/api/` & `/livewire/` bypass, and user-confirmed updates; IndexedDB store with atomic outbox and cursor transactions; offline `/applications` register/detail/create/edit/status/archive/restore overlay preserving Phase 7 mobile invariants; single-flight sync engine with ordered batched pushes, backoff + `Retry-After`, and `online`/focus/periodic/manual/Background Sync triggers; side-by-side `server`/`local`/`merged` conflict review with `409` stale handling; global dashboard offline conflicts panel and header online/server-offline pill; sign-out local purge + server device token cleanup with unsynced-work confirmation; server status-append-only enforcement on updates/field merges and hardened cookie same-origin checks; HTTPS LAN dev proxy (`https-dev.mjs` + loopback trusted proxies + `Secure` cookie) and dev DB `sync_changes` backfill. 142 passing tests (832 assertions; 18 sync tests). PHPStan level 7 currently reports 140 errors queued for Phase 9. |
