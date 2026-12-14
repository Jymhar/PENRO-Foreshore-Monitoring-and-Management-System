# PENRO Foreshore Monitoring and Management System

Offline-first web-based information management system for the Provincial Environment and Natural Resources Office (PENRO), Philippines. It centralizes foreshore lease (FLA) and miscellaneous lease (MLA) application records, manual status tracking, location monitoring, rental monitoring, reporting, and activity auditing.

> **Current status:** Phase 4 dashboard analytics, the CY 2022–2026 workbook import, and Phase 5 application management are implemented. The development database contains 37 imported applications (the CY 2022 sheet is empty in the source). The register, record pages, forms, and dashboard are database-driven; no sample records are generated.

## Verified stack

| Component | Version |
|---|---|
| PHP | 8.5.13 |
| Laravel | 13.46.0 |
| Livewire | 4.4.12 |
| Tailwind CSS | 4.x (Vite plugin) |
| MySQL / MariaDB | MariaDB 10.4.32 (XAMPP, local development) |
| Node.js / npm | 26.15.0 / 11.21.3 |
| Composer | 2.10.3 |

## Requirements

- PHP 8.5 with `pdo_mysql`, `zip`, `gd`, `mbstring`, `openssl`, `fileinfo`, `curl`
- Composer 2.x
- Node.js 22+ and npm
- MySQL 8+ or MariaDB 10.4+ for development; MySQL 8+ is recommended for production

The PHP binary bundled with XAMPP is 8.0 and is **not** compatible with Laravel 13. Use the PHP 8.5 binary from Herd Lite or another PHP 8.5 installation.

## Local setup

1. Create the development database (default name: `penro_foreshore_db`).
2. Copy `.env.example` to `.env` and set the database credentials.
3. Install and initialize:

```bash
composer install
php artisan key:generate
php artisan migrate
npm install
npm run build
```

4. Create the single administrator account (the command refuses to run if a user already exists):

```bash
php artisan app:create-administrator
```

5. Start the application:

```bash
php artisan serve
# or the combined development process
composer run dev
```

6. Run the test suite:

```bash
php artisan test --compact
```

The login page shows the `app:create-administrator` hint automatically until an administrator exists. Passwords must be at least 12 characters with mixed case, a number, and a symbol. Sign-in attempts are limited to five per email/IP pair per minute.

`npm run build` downloads the Inter webfont through the Vite font plugin, so the build machine needs network access. Compiled assets in `public/build` are intentionally not committed.

## Importing appraisal records

The importer reads the original `.xlsx` workbooks directly; no spreadsheet package is required. Always preview first:

```bash
php artisan foreshore:import --path="C:\path\to\Summary of Appraisal.xlsx" --dry-run
php artisan foreshore:import --path="C:\path\to\Summary of Appraisal.xlsx"
```

The dry run prints per-sheet row counts, duplicates, reused application numbers, derived statuses, lookup data, missing values, and every date-order warning without writing anything. The import is idempotent: a record is identified by its source year, sheet, and application number, so running the command again skips records that already exist and never overwrites manual edits.

Import rules:

- Rows are merged only within the same sheet when they share an application number; missing values are filled from the duplicate row and conflicting values are reported.
- The same application number in different years remains a separate record because a number is not globally unique and may represent a new appraisal.
- The current status is derived from the furthest recorded stage: approved appraisal (or an approved provisional permit date), received by RO, released from PENRO, received by PENRO, otherwise pending. Remarks that mention a return are preserved for manual review rather than changing the status automatically.
- Municipality, barangay, and CENRO rows are created only from values present in the source. `CM` and `MAASIN` map to CENRO Maasin; `CSJ` and `SAN JUAN` map to CENRO San Juan.
- Every application keeps `source_year`, `source_sheet`, and `source_row`, plus an initial status-log entry and any source remarks.

## Managing applications

Sign in and open **Applications** in the workspace navigation.

- The register searches application number, occupant, and actual use. It filters by status, municipality, CENRO, source year, archived scope, and records with missing core values. It sorts by application date, number, occupant, area, rental, status, or source year, and paginates at 15 records per page. Filters and sort state are kept in the URL so a view can be shared or reloaded.
- The record page shows stored values, processing dates, source traceability, administrative notes, and the append-only status history. It also flags date-order inconsistencies, source remarks that mention a return, and missing values for manual review. Nothing is corrected automatically.
- Status changes are manual. Each change writes an `application_status_logs` row with the previous and new status, the administrator, an optional remark, and a timestamp, then increments the record version. The current status cannot be selected again.
- Notes are stored separately in `application_remarks` so the original source remarks are preserved.
- Creating and editing validate the application number, numeric fields, dates, and that the selected barangay belongs to the selected municipality. Application numbers are not globally unique, so the form warns when one is already in use instead of blocking a legitimate reuse.
- Archive uses soft deletes. History and notes are retained, archived records can be reviewed, and restoring returns the record to the register.
- Application create, update, status change, note, archive, and restore actions are written to `activity_logs` with the administrator, IP address, and user agent.

Exports, bulk actions, attachment storage, and offline editing are not part of this phase.

## Documentation

- [Project overview](docs/PROJECT_OVERVIEW.md)
- [System architecture](docs/SYSTEM_ARCHITECTURE.md)
- [Database design](docs/DATABASE_DESIGN.md)
- [Development progress](docs/DEVELOPMENT_PROGRESS.md)
- [Offline synchronization](docs/OFFLINE_SYNC.md)
- [Deployment guide](docs/DEPLOYMENT_GUIDE.md)

## Data and security notice

- The system is intended for authorized PENRO personnel only.
- Applicant and lease information is not public data. Do not expose it through unauthenticated endpoints.
- `.env` files and database dumps must never be committed.
- Development uses a local database with a blank root password. Production must use a dedicated least-privilege database user, HTTPS, and tested backups. See the deployment guide.
- Dashboard and report figures must always be computed from database records; they must never be hardcoded.

## Source records

The schema and imported records come from these workbooks, inspected during Phase 1:

- `foreshore report.xlsx` — CY 2026 (11 records). Its 2026 rows are identical to the CY 2026 sheet in the summary workbook, so it is used as a verification copy rather than imported twice.
- `Summary of Appraisal.xlsx` — separate CY 2022, CY 2023, CY 2024, CY 2025, and CY 2026 sheets. The CY 2022 sheet contains no data rows; the other four sheets produced 38 data rows, which became 37 applications after one within-year duplicate was merged.

The source workbooks are reference data. They are not committed to this repository.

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
```

Status distribution after import: Pending 1, Received by PENRO 4, Released from PENRO 5, Approved Appraisal 27. The imported dates include several chronology inconsistencies present in the source, which are listed by the dry run and preserved rather than corrected. Six remarks mention a return; they remain on the record for manual status review.
