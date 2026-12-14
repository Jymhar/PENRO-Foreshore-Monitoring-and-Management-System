# PENRO Foreshore Monitoring and Management System

Offline-first web-based information management system for the Provincial Environment and Natural Resources Office (PENRO), Philippines. It centralizes foreshore lease (FLA) and miscellaneous lease (MLA) application records, manual status tracking, location monitoring, rental monitoring, reporting, and activity auditing.

> **Current status:** Phase 3 administrator authentication and the institutional application shell are implemented. The dashboard currently reports only real register totals; application management arrives in Phase 5. Workbook import is pending confirmation of the CENRO code mapping and import scope, so no production data has been imported yet.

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

The schema design is based on these workbooks, inspected during Phase 1:

- `foreshore report.xlsx` — CY 2026 (11 records)
- `Summary of Appraisal.xlsx` — CY 2022–2026 (approximately 40 populated records)

The source workbooks are reference data. They are not committed to this repository.
