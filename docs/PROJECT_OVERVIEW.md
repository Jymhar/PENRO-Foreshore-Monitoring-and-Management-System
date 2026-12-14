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
| Authentication | Admin login/logout, hashed passwords, sessions, rate limiting, device registration | Login, logout, throttling, and audit logging complete; device registration pending |
| Dashboard | Live counts, area/rental totals, charts, recent updates, attention list, sync status | Counts, status distribution, area/rental totals with missing-value counts, attention list, recent status changes complete; sync status pending |
| Application records | Create, view, edit, archive, restore, search, filter, sort, paginate, export | Next |
| Application tracking | Eight manual statuses, status history, remarks, timestamps | Not started |
| Location monitoring | Municipality/barangay/CENRO filters, counts, area totals, non-fabricated geographic presentation | Not started |
| Rental monitoring | Annual rental totals, per-application and per-location summaries, missing-data visibility | Not started |
| Reports | Master list, appraisal, pending, status, municipality, CENRO, rental, processing; Excel/PDF/print | Not started |
| Activity logs | Administrative actions and exports with actor, timestamp, and record identifiers | Not started |
| Settings | Profile, statuses, municipalities, barangays, CENROs, devices, backup configuration, system information | Not started |
| Offline/PWA | Installable app, cached assets, IndexedDB, local CRUD, outbox, sync API, conflicts | Not started |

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

Two workbooks were inspected during Phase 1. They are reference data and remain outside version control.

### `foreshore report.xlsx`

- One sheet: CY 2026.
- 11 populated application rows.
- Includes a `Date Released from PENRO` column that does not appear in earlier years.
- `WITH APPROVED PROVISIONAL PERMIT` is blank in every populated row.

### `Summary of Appraisal.xlsx`

- Sheets: CY 2022, CY 2023, CY 2024, CY 2025, CY 2026.
- CY 2022 is an empty template.
- CY 2023 and CY 2024 include an additional `PROVISIONAL PERMIT NO.` column.
- CY 2023–2025 column layout has no `Date Released from PENRO` column.
- Approximately 40 populated records in total.

### Data characteristics that affect the design

- Application numbers repeat across years, and at least one number repeats within the same sheet. They cannot be treated as globally unique keys.
- Dates are stored inconsistently as text (`07-02-2026`, `10/17/2023`) and as Excel serial numbers (`46306`, `45149`).
- CENRO values are inconsistent: `Maasin` / `San Juan` in CY 2022–2025 and `CM` / `CSJ` in CY 2026.
- Blank land area or rental values are missing information, not zero.
- The provisional-permit column mixes blanks, dates, and permit numbers.
- Records include multi-line remarks and occupant names with titles/representatives.

## Explicit non-goals for the initial release

- Public-facing portals or applicant self-service.
- Automatic status derivation from dates.
- Fabricated coordinates, parcel boundaries, or map polygons.
- Multi-office tenancy or role-based permission matrices.
- Native mobile applications. The PWA is the offline client.

## Assumptions and open questions

These items must be confirmed before or during Phase 2. No assumption below is treated as official policy until confirmed.

1. **CENRO codes:** `CM` is assumed to mean CENRO Maasin and `CSJ` to mean CENRO San Juan, based on CY 2022–2025 sheets using the full names in the same column position.
2. **Duplicate application numbers:** the same number may represent a re-appraisal in a later year. Within-year duplicates may be source data errors. The system must preserve all rows and provide duplicate review rather than reject imports.
3. **Provisional permit:** the field is modeled as nullable text (date or permit number) so no source information is lost. A separate permit-number field is also retained for years that provide it.
4. **Municipality/barangay master list:** seed values will come only from the workbooks, not invented geographic data.
5. **Import scope:** whether all CY 2022–2026 records are to be imported into the production system or only a subset.
6. **Annual rental semantics:** whether the recorded value is always the approved appraisal amount, and how re-appraisals should be versioned.
