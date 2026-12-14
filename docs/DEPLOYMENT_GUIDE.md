# Deployment Guide

> **Status: Draft.** This guide describes the intended production deployment. It has not been validated against a live server yet. Update it after the first staging deployment.

## 1. Target environment

| Component | Recommendation |
|---|---|
| PHP | 8.5 with required extensions (`pdo_mysql`, `zip`, `gd`, `mbstring`, `openssl`, `fileinfo`, `curl`, `intl` if needed) |
| Laravel | 13.x (pin the deployed version) |
| Database | MySQL 8.0+ (MariaDB 10.4 is development-only) |
| Web server | Nginx or Apache with HTTPS |
| Node.js | Build-time only; production serves compiled assets |
| Queue | Database queue initially; Redis if volume requires it |
| Scheduler | System cron every minute |
| Backups | Automated MySQL dumps plus application storage, tested restores |

## 2. Server preparation

1. Provision the server and a TLS certificate.
2. Create a dedicated system user for the application.
3. Install PHP 8.5, Composer, MySQL client, and required extensions.
4. Create the database and a dedicated least-privilege user:

```sql
CREATE DATABASE penro_foreshore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'penro_app'@'localhost' IDENTIFIED BY '<strong-random-password>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES
  ON penro_foreshore.* TO 'penro_app'@'localhost';
FLUSH PRIVILEGES;
```

5. Point the web server document root at the `public/` directory. Never expose the project root.

## 3. Application configuration

1. Deploy the release and install production dependencies:

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

2. Create `.env` from `.env.example` and set production values. At minimum:

```dotenv
APP_NAME="PENRO Foreshore Monitoring and Management System"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<official-host>
APP_TIMEZONE=Asia/Manila

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=penro_foreshore
DB_USERNAME=penro_app
DB_PASSWORD=<strong-random-password>

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true
CACHE_STORE=database
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
MAIL_HOST=<mail-host>
MAIL_PORT=587
MAIL_USERNAME=<mail-user>
MAIL_PASSWORD=<mail-password>
MAIL_FROM_ADDRESS=<official-address>
MAIL_FROM_NAME="${APP_NAME}"
```

3. Generate the application key once on a fresh deployment:

```bash
php artisan key:generate
```

Never regenerate the key on an existing deployment; it invalidates encrypted data and sessions.

4. Create the storage link:

```bash
php artisan storage:link
```

5. Run migrations:

```bash
php artisan migrate --force
```

6. Cache configuration and routes after deployment:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

Clear these caches before changing configuration.

## 4. Administrator account

Create the single administrator with the application's setup command. It is available from Phase 3 onward:

```bash
php artisan app:create-administrator
```

The command refuses to run if any user already exists, so it cannot create a second administrator. It prompts for the full name, email address, and a confirmed password of at least 12 characters with mixed case, a number, and a symbol. The password is hashed by the framework and never stored in plaintext.

Do not commit a default password. Do not use `admin@example.com` / `password` outside local tests. If the account must be recreated, revoke the existing row through an audited procedure rather than bypassing the guard.

Password reset strategy must be finalized before go-live. If email is unavailable, define an offline, audited reset procedure.

## 5. Queue and scheduler

If queued exports, imports, or sync jobs are used:

```bash
php artisan queue:work --sleep=3 --tries=3 --timeout=120
```

Supervise the worker with systemd or Supervisor and restart it on deployment.

Add the scheduler:

```cron
* * * * * cd /path/to/application && php artisan schedule:run >> /dev/null 2>&1
```

## 6. HTTPS and security headers

- Force HTTPS at the web server and set `APP_URL` to the HTTPS host.
- Enable HSTS after HTTPS is confirmed.
- Set secure, HttpOnly, SameSite cookies.
- Restrict access to administrative endpoints by authentication; do not publish the application as an open site.
- Keep `APP_DEBUG=false`; verify that errors render generic pages.
- Rate-limit login and sync endpoints.
- Restrict database access to the application host.
- Remove unused services and close unused ports.
- Keep PHP, Laravel, and npm dependencies patched; review advisories before upgrades.

## 7. Backups

- Take automated daily MySQL dumps, encrypted at rest.
- Back up application storage and `.env` through a separate secret-management process.
- Keep multiple generations and at least one off-host copy.
- Test restoration quarterly on a separate database.
- Define retention according to PENRO records policy.
- Before any migration, take a verified backup.
- Document who can restore and how.

## 8. PWA installation

1. Serve the site over HTTPS; service workers require a secure context.
2. Confirm the manifest, icons, and service worker are reachable.
3. Install from the browser's install action on desktop, Android, or iOS.
4. Sign in and run the first synchronization while online.
5. Verify offline access to the shell and previously synchronized records.
6. Register the device in device management and give it a recognizable name.

## 9. Deployment sequence

1. Notify users of a maintenance window.
2. Take and verify a database backup.
3. Put the application in maintenance mode if required.
4. Deploy code and dependencies.
5. Run migrations.
6. Build and publish assets.
7. Clear and rebuild caches.
8. Restart queue workers.
9. Exit maintenance mode.
10. Verify login, dashboard, record view, report export, and sync.
11. Record the release version and time.

## 10. Go-live checklist

- [ ] HTTPS certificate valid and auto-renewing
- [ ] `APP_DEBUG=false`, `APP_ENV=production`
- [ ] Dedicated database user, strong password
- [ ] Administrator account created securely
- [ ] Migrations applied; no pending migrations
- [ ] Backups scheduled and a restore tested
- [ ] Queue worker and scheduler running
- [ ] Login rate limiting verified
- [ ] Unauthenticated access to records denied
- [ ] Sync endpoints require a valid device
- [ ] Device revocation tested
- [ ] Offline install and sync tested on at least one desktop and one mobile device
- [ ] Excel, PDF, and print reports verified against real records
- [ ] Audit logging verified for create, update, status change, archive, restore, and export
- [ ] Monitoring for disk, database, and application errors in place

## 11. Rollback

1. Put the application in maintenance mode.
2. Restore the previous release artifact.
3. Restore the database only if the migration is not backward compatible; otherwise roll back the last migration batch with `php artisan migrate:rollback`.
4. Rebuild caches and restart workers.
5. Verify login and core records.

Never roll back a migration without a verified backup.
