# System Architecture

## Status

Phase 5 baseline. The framework, database schema, administrator authentication, institutional shell, dashboard analytics, and application management are implemented and tested. Reporting and offline synchronization are not implemented yet.

## Verified technology stack

| Layer | Technology | Verified version |
|---|---|---|
| Runtime | PHP | 8.5.13 |
| Framework | Laravel | 13.46.0 |
| UI | Livewire + Blade | Livewire 4.4.12 |
| Styling | Tailwind CSS via Vite | Tailwind 4.x |
| Client reactivity | Alpine.js (bundled with Livewire where needed) | Provided by Livewire |
| Database | MySQL / MariaDB | MariaDB 10.4.32 in development |
| Build | Vite (`vite-plus`) | Installed via `package.json` |
| Tests | Pest | Pest 5.x |
| Static analysis | Larastan / PHPStan | Installed |

Dependencies for charting, PDF export, Excel export, API tokens, and PWA support are **not installed yet**. Each will be justified before installation.

## High-level shape

```text
Browser / installed PWA
  ├─ Blade + Livewire components (online CRUD and dashboards)
  ├─ Service worker (asset and shell caching)
  ├─ IndexedDB (local records, outbox, sync metadata)
  └─ Sync client (manual and automatic when online)
                │ HTTPS / JSON
                ▼
Laravel application
  ├─ Web routes + session auth (administrator)
  ├─ Versioned sync API (device-authenticated)
  ├─ Domain services (records, status, reports, sync)
  ├─ Policies / middleware (authentication, rate limiting, device checks)
  └─ Eloquent models + database transactions
                │
                ▼
MySQL (authoritative database)
  └─ Audit tables: status logs, remarks, activity logs, sync logs, conflicts
```

## Layering conventions

- **Livewire components** own UI state and call domain services or models. They must not contain large reporting queries.
- **Controllers** are reserved for non-Livewire endpoints, authentication, exports, and the sync API. They validate through Form Requests.
- **Services** hold multi-step business operations: application creation/update, status transitions, imports, report assembly, synchronization. Anything touching more than one table runs in a database transaction.
- **Models** define relationships, casts, scopes, and small accessors. Business workflows belong in services.
- **Form Requests** perform server-side validation. Validation is never delegated to the browser.
- **Policies** guard record access. With one administrator role, policies still centralize authorization so a future role expansion does not require scattered checks.

## Key architectural decisions

### 1. MySQL is the single authoritative store

Every device synchronizes to the central MySQL database. IndexedDB is a working copy, never a second source of truth. Conflicts are detected and surfaced; the server never silently accepts a blind overwrite.

### 2. Livewire-first UI with Blade layouts

The interface is server-rendered and progressively enhanced. This keeps authorization and validation on the server and reduces custom JavaScript. Alpine.js is limited to local interactions. Offline screens use the same design language but read from IndexedDB.

### 3. Internal bigint keys plus public ULIDs

Transactional tables keep an auto-incrementing bigint primary key for compact foreign keys. Each syncable record also receives a `public_id` (ULID) that is:

- generated on the client for offline-created records,
- unique across devices,
- used in URLs and API payloads,
- the idempotency key for synchronization.

This avoids exposing sequential identifiers and prevents duplicate records when a queued create is retried.

### 4. Optimistic concurrency with a version counter

Every syncable record carries an integer `version`. A client submits the version it based its edit on. The server compares versions inside a transaction:

- matching version → apply the change and increment the version;
- stale version → record a conflict and return both versions for manual resolution.

`updated_at` is not sufficient because two edits can occur within the same second.

### 5. Manual status tracking with an append-only history

Application status is selected by the administrator after import. Status changes write to `application_status_logs`. The current status is a foreign key on `applications` for fast filtering, while the log preserves the full history.

The only automated status assignment is the import baseline: because the workbook has no status column, the importer gives each new record a first status derived from its furthest dated stage (approved appraisal, received by RO, released from PENRO, received by PENRO, otherwise pending) and records one initial log entry. That runs only at creation; re-imports skip existing records, so an administrator's later status changes are never overwritten by workbook dates.

### 6. Missing values remain null

Land area, annual rental, and appraisal dates are nullable. Reports distinguish "no value recorded" from a recorded zero. Aggregates use `SUM` over non-null values and separately report the count of missing values.

### 7. Timezone

The application timezone is `Asia/Manila` (`config/app.php`, overridable with `APP_TIMEZONE`). Dates from workbooks are interpreted as Philippine civil dates, not UTC instants.

### 8. No hardcoded analytics

Dashboard metrics and reports are database queries. There are no static sample figures in production views. Development seed data is clearly separated from real records and is never loaded into production.

The Phase 4 dashboard computes its figures with a small set of aggregate queries: totals use `SUM` over non-null columns, missing-value panels use `COUNT` over null columns, the status distribution uses `withCount` on the status relationship, and recent activity reads the append-only status log. No figures are cached in configuration or hardcoded in Blade.

## Workbook import (implemented)

The CY 2022–2026 register was loaded with `php artisan foreshore:import --path="…xlsx" [--dry-run]`. The importer is plain application code; it does not add a spreadsheet dependency.

| Stage | Class | Responsibility |
|---|---|---|
| Archive reading | `Support\Foreshore\WorkbookReader` | Opens the `.xlsx` zip and reads worksheet XML with `zip` and `SimpleXML`, returning cell text per sheet. |
| Sheet parsing | `Support\Foreshore\AppraisalSheetReader` | Detects the year, maps header labels to fields (column order changes by year), parses dates and numbers, returns `AppraisalRow` values plus warnings. |
| Deduplication | `Support\Foreshore\AppraisalImportService::plan()` | Merges rows sharing a number within one sheet, reports conflicts and cross-year reuse, derives the baseline status, collects lookups and data-quality findings. |
| Writing | `Support\Foreshore\AppraisalImportService::import()` | Runs in one transaction: creates lookups with `firstOrCreate`, creates missing applications, writes initial status logs, remarks, and one activity-log entry. |
| Command | `Console\Commands\ImportForeshoreApplications` | Prints the plan, warnings, and result; `--dry-run` stops before writing. |

`AppraisalImportPlan` and `AppraisalImportResult` are typed DTOs so the command only renders and the service only decides. Idempotency is application-level: `(source_year, source_sheet, application_number)` identifies a row, and an existing record is skipped rather than updated, which protects manual edits made after import. The import transaction rolls back completely if a required status is missing.

Because sheet layouts differ per year (annual rental sits in a different column, and only some sheets have a released-by-PENRO date or a permit-number column), header detection is positional-agnostic. Tests build a synthetic workbook in a temporary directory so the suite does not depend on the real file.

## Application management (implemented)

Phase 5 adds the administrative register and record lifecycle. All four routes are protected by the `auth` middleware inside the normal web session, and all writes are transactional.

| Concern | Implementation |
|---|---|
| Register | `pages::applications.index` is a Livewire 4 single-file page. Search, filters, sort field, direction, and archive scope are URL-bound. The query eager-loads status, municipality, barangay, and CENRO, and paginates at 15 records with the query string preserved. |
| Record page | `pages::applications.show` resolves the record by `public_id`, including soft-deleted records, and displays stored values, processing dates, source trace, notes, and status history. It derives data-quality findings from the stored values only. |
| Create/edit | `pages::applications.form` serves both routes. Barangay options are scoped to the selected municipality; a duplicate application number produces a warning rather than a validation failure because numbers are not globally unique. |
| Writes | `Services\Applications\ApplicationWriter` creates and updates records, writes the initial status log on create, increments `version`, and records an audit entry in one transaction. Editing never rewrites status history. |
| Workflow | `Services\Applications\ApplicationWorkflow` handles status changes, notes, archive, and restore. Status changes lock the record row, reject the current status, append to `application_status_logs`, and increment `version`. |
| Audit | `Support\ActivityLogger` writes the actor, action, subject type and ID, description, IP address, and user agent to `activity_logs`. |

Status changes remain manual. The imported baseline status is a one-time reading of dated stages; after import, every change is an explicit administrator action. Application notes are stored in `application_remarks`, separate from the source `remarks` column, so imported wording is never overwritten by an administrative note.

Data-quality findings shown on the record page are computed on read: date stages that run out of order, source remarks or notes that mention a return, and missing core values. They are advisory; the record is not modified automatically.

## Administrator authentication (implemented)

The system supports exactly one administrator account. Authentication is session-based and handled by Livewire single-file components; there is no public registration, password reset route, or seeded default account.

| Concern | Implementation |
|---|---|
| Account creation | `php artisan app:create-administrator` prompts for name, email, and a confirmed password. The command fails if any user row already exists, so a second account cannot be created through it. |
| Password storage | Framework `hashed` cast; plaintext passwords are never stored or logged. |
| Login | `pages::auth.login` Livewire component validates input, normalizes the email, and uses `Auth::attempt()`. |
| Throttling | Manual limiter keyed by normalized email plus client IP: five failed attempts per minute, with the remaining wait reported to the user. |
| Session handling | Session ID is regenerated after successful authentication; sign-out invalidates the session and regenerates the CSRF token. |
| Audit trail | `auth.login` and `auth.logout` rows are written to `activity_logs` with the user, IP address, and user agent. |
| Route protection | `guest` middleware on the sign-in page, `auth` middleware on the dashboard and every application route. `redirectGuestsTo('/login')` and `redirectUsersTo('/dashboard')` are configured in `bootstrap/app.php`. |
| Layouts | `resources/views/layouts/app.blade.php` (authenticated shell) and `guest.blade.php` (split sign-in screen), resolved through Livewire's `layouts::` namespace. |

Icons are an inline Lucide-path Blade component rather than a JavaScript dependency, so the shell renders without client-side icon libraries. Alpine.js is supplied by Livewire and is limited to local interactions such as the mobile sidebar and password visibility toggle.

## Security boundaries

- All administrative routes use session authentication and CSRF protection.
- Authentication attempts are rate limited.
- Sync endpoints use device-scoped API authentication and reject revoked devices.
- Passwords are hashed with bcrypt/argon; plaintext passwords are never stored.
- API tokens are stored hashed by the framework and are never placed in `localStorage`.
- Applicant data is never exposed through unauthenticated routes.
- Exports and bulk actions are audited.
- Production requires HTTPS, secure cookies, a dedicated database user, and tested backups.
- Offline storage is treated as sensitive. Device revocation and local cache purge are part of the sync design.

## Planned application structure

```text
app/
  Console/Commands/       Setup, maintenance, and `foreshore:import` commands
  Http/
    Controllers/            Web and API controllers (authentication, exports)
    Requests/               Validated input objects
    Middleware/             Device, rate-limit, and access middleware
  Models/                   Eloquent models and relationships
  Policies/                 Record authorization
  Services/
    Applications/           Create, update, archive, status transitions
    Reports/                Report queries and export assembly
    Sync/                   Push/pull, conflict detection, idempotency
  Support/
    Foreshore/              Workbook reading, row parsing, import planning
database/
  migrations/               Normalized schema
  seeders/                  Statuses and verified lookups only
  factories/                Test data
resources/
  views/
    layouts/                Institutional shell and guest sign-in layout
    components/             Reusable UI primitives and inline icon set
    pages/                  Livewire 4 single-file page components
  js/                       PWA registration, IndexedDB, sync client
  css/                      Design tokens and Tailwind entry
routes/
  web.php
  api.php                   Versioned sync API (planned)
tests/
  Feature/
  Unit/
```

## External dependencies planned

| Need | Candidate | Justification | Status |
|---|---|---|---|
| API authentication | Laravel Sanctum | First-party, cookie/token support, device tokens | Not installed |
| Excel export | `maatwebsite/excel` | Required `.xlsx` administrative reports | Not installed |
| PDF export | `barryvdh/laravel-dompdf` | Server-rendered PDF reports with Laravel support | Not installed |
| Charts | Chart.js | Required dashboard/report visualizations | Not installed |
| Icons | Lucide path data in an inline Blade component | No runtime dependency; icons render server-side | Implemented inline |
| Offline storage | Native IndexedDB (small wrapper) | Avoids unnecessary dependencies | Not installed |
| PWA | Custom service worker + manifest | Full control over caching and update behavior | Not installed |

Versions and compatibility will be checked against Laravel 13 and PHP 8.5 before installation.

## Known constraints

- Background Sync is not available in every browser. A manual sync action and an online-event trigger are required fallbacks.
- IndexedDB is not encrypted by the browser. Physical device security, device revocation, and cache clearing are the practical controls.
- Remote access requires a reachable server; offline mode does not provide remote connectivity.
- MariaDB 10.4 is acceptable for local development but production should use a supported MySQL 8+ release.
