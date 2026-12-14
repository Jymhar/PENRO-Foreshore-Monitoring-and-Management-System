# Database Design

> **Status: Implemented in Phase 2; source import completed in Phase 4b.** Migrations, models, factories, and status seeding are in place and covered by tests. The CY 2022–2026 workbook has been imported, creating the location lookups and 37 application records. Seeders still create reference statuses only.

## Conventions

- Engine: InnoDB, charset `utf8mb4`, collation `utf8mb4_unicode_ci`.
- Primary keys: `BIGINT UNSIGNED AUTO_INCREMENT` unless stated otherwise.
- Syncable records: additional `public_id` `CHAR(26)` (ULID), unique.
- Timestamps: `created_at`, `updated_at`; `deleted_at` for soft-deleted records where restoration is required.
- Money and area: `DECIMAL`, never floating point. Land area `DECIMAL(12,2)`; annual rental `DECIMAL(14,2)`.
- Missing values: `NULL`. Zero is reserved for a value explicitly recorded as zero.
- Foreign keys: restrictive by default. Lookup deletions use `RESTRICT`; historical records must not silently lose references. Application FKs to lookups may use `RESTRICT` or `NULL` only after a deliberate archival decision.
- Business identifiers are stored as text exactly as recorded; no parsing into integers.

## Entity map

| Table | Purpose | Syncable |
|---|---|---|
| `users` | Administrator accounts | No |
| `municipalities` | Verified municipality lookup | Yes |
| `barangays` | Barangay lookup, belongs to municipality | Yes |
| `cenros` | CENRO lookup | Yes |
| `application_statuses` | Configurable status lookup | Yes |
| `applications` | Core application record | Yes |
| `application_status_logs` | Append-only status history | Yes (append-only) |
| `application_remarks` | Chronological administrative remarks | Yes (append-only) |
| `registered_devices` | Authorized offline devices and revocation state | No |
| `sync_logs` | Sync runs per device | No (server audit) |
| `sync_conflicts` | Unresolved and resolved conflicts | No (server audit) |
| `activity_logs` | Administrative audit trail | No (server audit) |

No settings table is planned yet. System information comes from configuration. Backup configuration belongs in environment/configuration, not the database. A settings table will be added only if an operational requirement cannot be met through configuration.

## `applications`

| Column | Type | Rules | Source |
|---|---|---|---|
| `id` | bigint unsigned, PK | auto-increment | internal |
| `public_id` | char(26) | unique, ULID | generated |
| `application_number` | varchar(100) | indexed, **not globally unique** | Foreshore/Miscellaneous Lease Application No. |
| `application_type` | varchar(20) | nullable, indexed; `FLA` or `MLA` where confidently derived | prefix of application number |
| `actual_use` | varchar(255) | nullable | Actual Use |
| `actual_occupant` | varchar(255) | nullable, indexed | Actual Occupant/Lessee/Permitee |
| `total_land_area` | decimal(12,2) | nullable, `>= 0` | Total Land Area (sq. m.) |
| `barangay_id` | bigint unsigned FK | nullable | Barangay |
| `municipality_id` | bigint unsigned FK | nullable | Municipality |
| `cenro_id` | bigint unsigned FK | nullable | CENRO |
| `date_of_application` | date | nullable | Date of Application |
| `date_received_by_penro` | date | nullable | Date Received by PENRO |
| `date_released_by_penro` | date | nullable | Date Released from PENRO (CY 2026 only) |
| `date_received_by_ro` | date | nullable | Date Received by RO |
| `date_approved_appraisal` | date | nullable | Date Approved Appraisal |
| `approved_provisional_permit` | varchar(255) | nullable; stores the recorded date or value | WITH APPROVED PROVISIONAL PERMIT |
| `provisional_permit_number` | varchar(100) | nullable | PROVISIONAL PERMIT NO. (CY 2023/2024) |
| `annual_rental` | decimal(14,2) | nullable, `>= 0` | Annual Rental |
| `application_status_id` | bigint unsigned FK | required | manually selected |
| `remarks` | text | nullable | current Remarks |
| `source_year` | smallint unsigned | nullable, indexed | workbook sheet year |
| `source_sheet` | varchar(50) | nullable | traceability |
| `source_row` | unsigned int | nullable | traceability |
| `version` | unsigned int | default 1 | optimistic concurrency |
| `created_at`, `updated_at` | timestamps | | |
| `deleted_at` | timestamp | nullable, indexed | soft delete |

### Application-number identity

The same application number appears in multiple annual sheets and once twice within CY 2024. A unique constraint on `application_number` would reject genuine records and hide source anomalies.

Decision: **no global unique constraint on `application_number`.** Instead:

- every row keeps `source_year`, `source_sheet`, and `source_row` for traceability;
- imports run duplicate detection and produce a review report;
- synchronization idempotency relies only on `public_id`;
- administrators can merge or annotate suspected duplicates through a controlled workflow (planned).

No database-level composite key was added. The importer treats `(source_year, source_sheet, application_number)` as its idempotency key in application code: a row already imported is skipped, while the known CY 2024 duplicate was merged during the dry run before writing. Because a number can legitimately reappear in a later year, cross-year reuse stays as separate records and is reported rather than constrained.

### Provisional permit

The workbook column mixes blanks, dates, and permit numbers (`R8-028-2023 (PSL)`). A boolean would destroy information. It is modeled as nullable text. The separate permit-number column is retained for sheets that provide it.

### Status and dates

Status is manual after import. Status transitions write `application_status_logs` rows, and the administrator selects every subsequent status.

The initial import is the one exception, and it is a baseline rather than ongoing inference. Because the source workbook has no status column, the importer derives each record's first status from its furthest dated stage: approved appraisal (or an approved provisional permit date), received by RO, released from PENRO, received by PENRO, otherwise pending. That derivation runs only when creating a new record and is written as a single status-log entry. Re-running the import skips existing records, so it never overwrites a status the administrator has since set.

The dates themselves remain plain business dates on the application; they do not drive status changes later.

## `application_statuses`

Seeded with exactly the required operational statuses:

1. Pending
2. Received by PENRO
3. Released from PENRO
4. Received by RO
5. Approved Appraisal
6. On Hold
7. Returned / For Compliance
8. Completed

Suggested columns: `id`, `name` (unique), `description` nullable, `sort_order` unsigned smallint, `is_active` boolean default true, timestamps. Status rows should not be deleted if referenced; deactivate instead.

## `application_status_logs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned, PK | |
| `public_id` | char(26) | unique |
| `application_id` | FK → applications | cascade on application hard delete only |
| `from_status_id` | FK → application_statuses | nullable for the initial status |
| `to_status_id` | FK → application_statuses | required |
| `remarks` | text | nullable |
| `changed_by` | FK → users | nullable only for system/import actions |
| `changed_at` | timestamp | server time |
| `created_at`, `updated_at` | timestamps | |

Index: `(application_id, changed_at)`.

## `application_remarks`

Chronological notes distinct from the current `applications.remarks` field. Columns: `id`, `public_id`, `application_id`, `body` text, `created_by` FK users nullable, timestamps. Index `(application_id, created_at)`.

## Lookup tables

### `municipalities`

`id`, `name` (unique), `code` nullable, timestamps. Seeded only with municipalities found in the workbooks.

Observed in source: Tomas Oppus, Macrohon, Malitbog, Hinundayan, Maasin City, Liloan, Sogod, Limasawa, San Ricardo, Padre Burgos, Pintuyan, Libagon, Saint Bernard.

### `barangays`

`id`, `municipality_id` FK, `name`, timestamps. Unique `(municipality_id, name)`. Seeded only with barangays observed in the workbooks plus a verified official list if one is supplied.

### `cenros`

`id`, `name` (unique), `code` nullable unique, timestamps. Observed names: Maasin, San Juan. Observed codes: `CM`, `CSJ`.

The mapping is confirmed and applied by the importer: `CM`, `MAASIN`, and `CENRO MAASIN` resolve to CENRO Maasin (code `CM`); `CSJ`, `SAN JUAN`, and `CENRO SAN JUAN` resolve to CENRO San Juan (code `CSJ`). Unrecognised values are reported and leave the CENRO link blank.

## Audit and synchronization tables

### `registered_devices`

`id`, `public_id`, `user_id` FK, `device_name`, `platform`, `last_seen_at`, `last_sync_at`, `revoked_at` nullable, timestamps. Tokens are issued through Sanctum and stored hashed by the framework; this table stores device metadata, not plaintext tokens.

### `sync_logs`

`id`, `public_id`, `device_id` FK, `direction` (`push`/`pull`/`full`), `status` (`started`/`completed`/`failed`/`partial`), `records_pushed`, `records_pulled`, `conflicts`, `error_message` nullable, `started_at`, `finished_at`, timestamps.

### `sync_conflicts`

`id`, `public_id`, `device_id` FK, `application_id` FK nullable, `base_version`, `server_version`, `local_payload` JSON, `server_payload` JSON, `status` (`open`/`resolved`), `resolution` nullable, `resolved_by` FK users nullable, `resolved_at` nullable, timestamps. Index `(status, created_at)`.

### `activity_logs`

`id`, `user_id` FK nullable, `action` varchar, `subject_type` nullable, `subject_id` nullable, `description` text, `ip_address` nullable, `user_agent` nullable, `created_at`. No `updated_at`; entries are append-only. Index `(subject_type, subject_id)` and `(created_at)`.

## Relationships

- Municipality has many barangays and applications.
- Barangay belongs to municipality; has many applications.
- CENRO has many applications.
- Application belongs to municipality, barangay, CENRO, and status.
- Application has many status logs, remarks, and conflicts.
- User has many status logs, remarks, activity logs, devices, conflict resolutions.

## Importer data-quality rules

Implemented in `app/Support/Foreshore` and exposed as `php artisan foreshore:import`:

1. Dates are converted from Excel serial numbers and from `m/d/Y`, `n/j/Y`, `m-d-Y`, `n-j-Y`, and `Y-m-d` text using an explicit converter; unparseable values stay `NULL` and are reported.
2. The original application number string is preserved, including prefixes and punctuation.
3. Whitespace is trimmed and blank strings become `NULL`.
4. Blank area or rental stays `NULL`; it is never converted to zero.
5. Every record keeps `source_year`, `source_sheet`, and `source_row`.
6. Duplicate numbers within one sheet are merged (blanks filled, conflicts reported) and cross-year reuse is reported as separate records; no source row is deleted.
7. Municipality, barangay, and CENRO values are created only from source text, with the confirmed CENRO mapping; unknown values are reported, not invented.
8. The import runs in a transaction with a `--dry-run` mode that writes nothing.
9. Re-running the import is idempotent and does not overwrite manual edits.

## Phase 2 implementation record

Completed on 2026-12-14:

- Migrations created for all eleven tables, in dependency order.
- Eloquent models created with typed relationships, casts, soft deletes, and ULID generation through the `HasPublicId` concern.
- Factories created for every model to support tests.
- `ApplicationStatusSeeder` seeds the exact eight required statuses and is idempotent.
- `DatabaseSeeder` seeds reference statuses only. It does **not** create a test user or any application record.
- Migration run verified against the development database.
- Feature tests cover status seeding, duplicate application numbers, null-versus-zero handling, ULID generation, location/status relationships, soft delete/restore, status history, remarks, referential integrity, activity logs, device revocation, and sync conflict casts.

Verified results:

```text
php artisan migrate  → all migrations ran
php artisan db:seed   → ApplicationStatusSeeder completed
php artisan test      → 18 passed, 47 assertions
phpstan analyse       → 0 errors
pint                  → passed
```

## Phase 4b import record

Completed on 2026-12-14 from `Summary of Appraisal.xlsx` (CY 2022–2026 sheets):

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

CY 2022 is empty in the source, so it produced no records. Lookups and applications exist only because the workbook contained them; seeders still create no operational data.
