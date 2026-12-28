# Development Progress

Last updated: 2026-12-28

## Phase summary

| Phase | Description | Status |
|---|---|---|
| 1 | Project inspection and initialization | **Complete** |
| 2 | Database design, migrations, models, seeders | **Schema complete; 37 records imported** |
| 3 | Authentication and application layout | **Complete** |
| 4 | Dashboard | **Core complete; sync widget pending Phase 8** |
| 4b | CY 2022–2026 workbook import | **Complete** |
| 5 | Application management | **Core complete; exports pending** |
| 6 | Location and rental monitoring | **Complete (6a location + 6b rental)** |
| 7 | Reports and analytics | **Complete** |
| 8 | Offline functionality and synchronization | **8a complete (sync API & device auth); 8b–8d pending** |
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

- No Excel/PDF export, bulk actions, or document attachments.
- No offline editing or sync of application records; that belongs to Phase 8.

## Inspection findings carried into Phase 2

1. The prototype schema's global unique constraint on `application_number` conflicts with real data.
2. The prototype's boolean `approved_provisional_permit` loses dates and permit numbers.
3. The prototype's status list does not match the required eight statuses and has no status history.
4. Prototype location seed data was fabricated and must not be reused.
5. Excel dates include serial numbers and mixed text formats; a deterministic converter is required.
6. CENRO codes `CM` / `CSJ` need confirmation before mapping.
7. Duplicate application numbers within and across years require a duplicate-review workflow.

## Known limitations and risks

- Authentication, the administrative shell, dashboard analytics, the application register with detail and workflow pages, the initial workbook import, and Phase 7 reports/exports exist; offline/PWA capability does not.
- The dashboard reads stored records only; it has no sync-status widget until Phase 8.
- Excel (`maatwebsite/excel`), PDF (`barryvdh/laravel-dompdf`), and Sanctum (`laravel/sanctum`) dependencies are installed for report exports and device-authenticated sync; charting is inline SVG/CSS and the importer uses PHP's built-in zip/XML extensions.
- Location lookup data and workbook records are imported (37 applications, 13 municipalities, 26 barangays, 2 CENROs). The current development database holds the imported register.
- The `CM` / `CSJ` CENRO mapping is confirmed as CENRO Maasin and CENRO San Juan. All CY 2022–2026 sheets are in scope; CY 2022 is empty in the source.
- Source rows with date-order inconsistencies and return-related remarks are preserved and surfaced in the record's needs-review panel; they need manual decisions, not automatic correction.
- Application numbers are not globally unique. The create/edit form warns about reuse but does not block it, because the source contains legitimate reuse across years.
- Development database uses a blank root password; this is local only.
- Background Sync support varies by browser; the design requires manual and online-event fallbacks.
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

### Tests and verification

```text
php artisan test --compact tests/Feature/SyncApiTest.php → 9 passed, 98 assertions
php artisan test --compact                               → 129 passed, 731 assertions
vendor/bin/pint --dirty --format agent                     → passed
```

Coverage: HttpOnly device registration, revoked-device rejection, ability and session-auth rejection, cookie same-origin enforcement, pull cursor/backfill/archived markers, idempotent create replay, version-matched update/archive/restore, stale conflict and merged/server resolution, status-change logging, validation rejection, and `sync_logs` audit.

### Deliberately not done yet

- No PWA manifest, service worker, IndexedDB local store, offline UI, outbox client, or dashboard sync widget (Phase 8b–8d).
- Permanent delete of an archived application removes its `sync_changes` rows by foreign-key cascade; a tombstone strategy will be added if clients retain permanently deleted records.

## Next steps

1. Confirm the Phase 8b–8d scope: offline create/edit/status/archive directly on existing `/applications` pages versus a staged read-only local cache first, and whether to plan an HTTPS dev option for phone PWA testing.
2. Implement Phase 8b–8d: PWA shell/manifest/service worker, IndexedDB and outbox, offline UI and conflict review, plus dashboard sync-status widget.
3. Keep the importer dry run available for re-verification before any future workbook refresh.
4. Phase 9 security/testing review, then Phase 10 deployment.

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
