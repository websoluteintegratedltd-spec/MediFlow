# MediFlow — Hospital Management System

**MediFlow — Developed by Web Solute Integrated Ltd**
https://websolute.com.ng/ · websoluteintegratedltd@gmail.com · 09050742441

MediFlow is a standalone, independently installed HMS. Every hospital runs its **own copy** with its **own database**,
configuration, users, documents, audit log and backups. There is no shared patient database.

- Architecture & roadmap: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- Installation (cPanel & local): [docs/INSTALLATION.md](docs/INSTALLATION.md)
- Licensing, updates & rollback: [docs/UPDATES.md](docs/UPDATES.md)
- Web Solute licensing server: [licensing-server/README.md](licensing-server/README.md)

## Status

| Phase | Status |
|---|---|
| 1 Architecture | Done |
| 2 Foundation: installer, config, migrations, auth, RBAC, audit, security headers, settings, app shell | Done (v0.2.0) |
| 3 Dashboard, departments, staff & schedules, patients & documents, appointments & calendar | Done (v0.3.0) |
| 4 Clinical record, consultations + amendments, vitals, allergies, prescriptions, treatment plans, laboratory | Done (v0.4.0) |
| 5 Billing & discounts, payments incl. Paystack, pharmacy & inventory, dispensing, reports & exports | Done (v0.5.0) |
| 6 Patient portal: activation codes, appointments & requests, released results, medicines, bills & online payment, information requests | Done (v0.6.0) |
| 7 Signed licences (offline-verified), licensing & update server, signed update packages, verified backups, automatic and manual rollback | Done (v0.7.0) |
| 8 Legal pages, cookie consent, consent ledger, data exports, record of processing, breach register, retention, optional/required two-factor sign-in, encrypted backups + restore, security & accessibility testing | Done (v0.8.0) |
| 9 Install package, acceptance test suite (journey, permissions, security, payments, backup, update/rollback, performance), full documentation | Done (v0.9.0) |
| 10 Sign-in hub, patient self sign-up and email sign-in, email (server mail / SMTP), password resets, emergency admin reset, inpatients (wards, beds, admissions, discharge, nightly billing), insurance/HMO claims, letters and certificates | **Release candidate (v0.10.0)**: 1.0.0 after the live checks in `docs/RELEASE_CHECKLIST.md` |

## Documentation
| 11 Records department (all record types, files, drafts, version history, restricted records, trash and permanent delete) with offline save-in-draft that uploads on reconnect | **v0.11.0** |

| For | Document |
|---|---|
| Overview of what MediFlow is | this README, `docs/ARCHITECTURE.md` |
| Installing on cPanel, hosting requirements | `docs/INSTALLATION.md` |
| Everyone, role by role (PDF with screenshots) | `docs/MediFlow-User-Guide.pdf` |
| Hospital administrators | `docs/ADMIN_MANUAL.md`, `docs/ROLES.md` |
| Data protection set-up | `docs/PRIVACY_CONFIG.md` |
| Security | `docs/SECURITY.md`, `docs/THIRD_PARTY.md` |
| Backups and restore | `docs/BACKUP_RESTORE.md` |
| Updates, rollback, licensing | `docs/UPDATES.md`, `docs/LICENSING.md` |
| Problems | `docs/TROUBLESHOOTING.md` |
| Developers | `docs/DATABASE.md`, `docs/API.md`, `tests/README.md` |
| Release sign-off | `docs/RELEASE_CHECKLIST.md` |

## Requirements

PHP 8.2+ (pdo_mysql, openssl, mbstring, fileinfo, json, session, ctype, filter; gd and curl recommended),
MySQL 8.0+ or MariaDB 10.4+, Apache with `mod_rewrite` and `.htaccess` (`AllowOverride All`). No Composer, Node or Redis.

## Local development (XAMPP)

1. Place the project at `C:\xampp\htdocs\MediFlow` and start Apache + MySQL.
2. Create an empty database, e.g. `CREATE DATABASE mediflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
3. Open http://localhost/MediFlow — you are redirected to the installer.
4. Copy the installer key from `storage/install-key.php` and complete the wizard.

To reset a local install: delete `config/env.php` and `storage/installed.lock`, then drop/recreate the database.
Set `'app' => ['debug' => true]` in `config/env.php` to see error details locally (never in production).

## Project structure

```
public/            web entry point (index.php) and static assets — the only web-reachable code
app/Core           framework: App, Config, Database, Migrator, Router, Request/Response, View, Session, Csrf, Security, Validator
app/Auth           Auth (sessions, permissions), Mfa + Totp (two-factor), RateLimiter (DB-backed), PasswordPolicy
app/Privacy        legal pages, cookie consent, consent ledger, patient export, retention
app/Portal         patient portal: auth, self sign-up (PatientAccounts), identity linking (PatientLink), notifications
app/Inpatient      wards, beds, admissions, transfers, discharge, nightly bed billing
app/Billing        invoices, payments, Paystack, insurance/HMO claims (InsuranceService)
app/Backup         encrypted backup format (BackupCipher) and BackupManager
bin/               CLI only: cron.php (backups, housekeeping, bed-night billing), restore.php, reset-password.php (emergency)
tools/             Web Solute only: keygen, build-release (update packages), build-dist (install packages), generate-reference-docs
tests/             acceptance tests run against installed test copies (never shipped)
app/Middleware     route guards: auth, guest, perm:<permission>
app/Repositories   all SQL
app/Services       AuditLogger (hash-chained), SettingsService, BrandingService
app/Controllers    thin HTTP controllers
app/Install        installer wizard + hosting checks (routes disabled once installed)
app/routes.php     every route declares its permission
views/             PHP templates — escape everything with e()
database/migrations  versioned SQL, applied in order, tracked in schema_migrations
config/app.php     shipped defaults; config/env.php is generated per installation (private, never overwritten)
storage/           private: sessions, logs, uploads, backups, cache, installed.lock
```

## Upgrading an existing installation

Upload the new files without overwriting `config/env.php` or `storage/`. At the next sign-in the Super Administrator
is taken to **Database update**: take a database backup, tick the confirmation and apply. Other staff see a
maintenance notice until then.

## Conventions

- New table/column → new migration file `NNNN_description.sql` (never edit an applied one).
- New page → route in `app/routes.php` with a `perm:` middleware, controller method, view. Hiding a link is not access control.
- Output: always `e()`. SQL: always prepared statements via `Database::run()`.
- Audit significant actions with `AuditLogger::log()` — identifiers and field names only, never clinical text or secrets.
- Timestamps are stored in UTC; display with `fmt_datetime()`.
