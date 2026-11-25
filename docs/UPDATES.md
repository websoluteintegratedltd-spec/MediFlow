# MediFlow — Licensing, Updates & Rollback

Audience: Web Solute technicians and hospital Super Administrators.

## 1. How trust works

- Web Solute holds one **private signing key** (ECDSA P-256), created with `tools/keygen.php` and never stored in this repository.
- Every MediFlow copy ships the matching **public key** in `config/licence_public.pem`.
- Licences and release manifests are signed tokens. An installation verifies them **offline**, so they cannot be forged or edited, even by the hospital.
- A release manifest carries the package's SHA-256 and size. The package's own `config/app.php` must declare the manifest version.
- Every path in the package is checked before anything is written: only release folders are allowed, never `config/env.php`, `storage/` or the root `.htaccess`.

Until `config/licence_public.pem` is installed, licensing and signed updates show **"Not configured"** and everything else works normally.

## 2. One-time setup (Web Solute)

1. Generate the key pair on a trusted machine. Back up the private key offline and protect it with a passphrase:
   ```
   php tools/keygen.php --private=/secure/mediflow-signing.pem --public=config/licence_public.pem
   ```
   On Windows/XAMPP, add `--openssl-conf=C:/xampp/php/extras/ssl/openssl.cnf`.
2. Commit `config/licence_public.pem` (public, safe to commit). **Never** commit the private key.
3. Deploy `licensing-server/` on Web Solute's own hosting. See `licensing-server/README.md`.

## 3. Licences

| State | What happens |
|---|---|
| Active | Everything, including updates. |
| Expiring (≤ 30 days) | Everything; renewal reminder shown to Super Administrators. |
| Grace (expired ≤ grace days, default 30) | Everything, including updates; reminder shown. |
| Expired (past grace) / Suspended | **Updates paused.** Patient care, records, billing, exports and creating staff accounts are NOT affected. |
| Invalid / for another installation | Updates paused; message shown. |

- **Staff-account limit.** The plan's limit is checked only when an account is created or re-activated. Existing accounts are never disabled.
- **Expiry never blocks new staff.** A lapsed licence never stops a hospital adding a replacement nurse or doctor.
- **Never destructive.** MediFlow never deletes, encrypts or hides data because of licence state, and never needs the licence server to run.
- **What is sent online.** Online checks send only `installation_id`, `licence_key`, `version` and `php`. Administrators can see this payload on the Licence page.

**Issuing a licence:**

1. In the console, open *Licences* → *Issue a new licence*, using the Installation ID from the hospital's *Licence* page.
2. The licence key is shown once. Give it to the hospital's Super Administrator.
3. Online hospitals: enter the server address and key, then click **Check licence now**.
4. Offline hospitals: copy the "Licence text for manual installation" and paste it into *Install a licence manually*.

**Renewal:** edit the dates or plan on the licence. The hospital picks up the change at its next online check, or by pasting the new licence text.

## 4. Building and publishing a release

1. Set the new `version` in `config/app.php`. Add any `database/migrations/NNNN_*.sql`. Migrations must be additive, because DDL cannot be rolled back except by restoring the backup.
2. Build and sign:
   ```
   php tools/build-release.php --min-from=0.7.0 --notes="What changed" --key=/secure/mediflow-signing.pem
   ```
   This produces `dist/mediflow-X.Y.Z.tar.gz`, `.manifest.json` and `.manifest.token`.
3. In the console, open *Releases*, upload the package and its `.manifest.json`. The server re-checks the hash and signs the manifest.
4. **Install it on a test copy first.** Then click **Publish**; licensed installations entitled to updates are now offered it.
5. For hospitals without internet access, send the `.tar.gz` and the signed manifest (`.manifest.token`, also shown on the release).

## 5. Installing an update (hospital Super Administrator)

1. Open *Software updates*. Either click **Check for updates online** (downloads and verifies), or upload the package and paste the signed manifest.
2. Run the **pre-update checks**:
   - licence entitlement
   - newer version, and an allowed upgrade path
   - PHP version
   - package signature, hash and paths
   - database reachable
   - disk space
   - file permissions
   - no update already running
3. Tell staff about a short maintenance window, then click **Back up & install**. MediFlow then:
   1. switches on maintenance mode: staff see a "being updated" page; only the update screens and sign-in work;
   2. takes a **verified database backup** (pure PHP, no `mysqldump` needed) to `storage/backups/db-pre-update-*.sql.gz`;
   3. takes a **verified code backup** to `storage/backups/code-*.tar.gz`;
   4. installs the files, checking each one by SHA-256 after writing;
   5. runs the database migrations;
   6. runs health checks: version, no pending migrations, core files present, and a live request proving the new code serves the sign-in page;
   7. switches off maintenance mode and records the result and full log under *Update history*.

If **any** step fails after files begin to change, MediFlow **rolls back automatically**:

- the code is restored from the backup;
- files added by the failed release are removed;
- the database is restored if migrations had started;
- maintenance mode is switched off.

The history shows `failed rolled back` with the reason.

## 6. Rolling back later

*Update history* → the most recent successful update → **Roll back to X**.

- **Code only** (default) is safe when the old version can still use the database. Additive migrations leave extra columns or tables that old code ignores.
- **Code + database** restores the pre-update database. **Everything recorded since that update is lost.** Use it only when the release changed the database in a way the old version cannot use, and preferably straight after a bad update.

## 7. Manual recovery (if automatic rollback reports an error)

The run's log names the two backup files. With file-manager or SSH access:

1. Code: extract `storage/backups/code-<version>-<time>.tar.gz` over the installation folder. Delete any `*.mfnew` files. Do not touch `config/env.php` or `storage/`.
2. Database:
   ```
   gunzip -c storage/backups/db-pre-update-<version>-<time>.sql.gz | mysql -u USER -p DBNAME
   ```
   Or import it with phpMyAdmin. The file is standard SQL, one statement per line, and starts by dropping and re-creating each table.
3. Delete `storage/maintenance.json` if it exists.

## 8. Notes and limits

- **Stale files.** Files removed from a newer release are not deleted from installations (harmless leftovers). They are listed if you compare a code backup with the package.
- **Backup retention.** Pre-update backups are kept in `storage/backups/`, which is not web-accessible. Copy them off-server as part of your backup routine. Encrypted, scheduled backups come with Phase 8.
- **Live check.** The live sign-in check needs the server to reach its own URL (`app.url` in `config/env.php`). Where loopback is blocked, it is logged as a warning and the other checks still apply.
- **Licensing server copy.** The licensing server keeps its own copy of `Signature.php` (namespace `WSL`); keep both copies identical.

## Upgrading to 0.8.0

- Migration `0008` adds legal pages, consents, processing records, the breach register, MFA columns and backup history.
- After updating, an administrator should:
  - open **Backups** and set a passphrase;
  - add the cron job (`bin/cron.php`);
  - work through `docs/PRIVACY_CONFIG.md`.
- The root `.htaccess` is not replaced by updates. Add `bin` to its deny rule:
  `RewriteRule ^(app|bin|config|database|storage|views|docs|tools|tests|dist|licensing-server)(/|$) - [F,L]`.
  The scripts refuse to run over HTTP anyway.

## Upgrading to 0.9.0

- No database changes. 0.9.0 adds the fresh-install package (`tools/build-dist.php`), the acceptance test suite (`tests/`), more documentation, operational settings and hosting-check corrections.
- **Two kinds of package:**
  - `mediflow-X.Y.Z-install.tar.gz` (from `tools/build-dist.php`) is for **new** installations only.
  - `mediflow-X.Y.Z.tar.gz` plus its signed manifest (from `tools/build-release.php`) is the **update** package, installed through Software updates.
  - Never extract an install package over an existing installation.
- Versions may now carry a pre-release suffix (`1.0.0-rc.1`). Only installations already running 0.9.0 or later accept such packages. Ship releases to older installations as plain `X.Y.Z`.

## Upgrading to 0.10.0

- Migration `0009` adds:
  - patient self sign-up and email sign-in, password-reset fields, and the email log;
  - wards, beds, admissions and bed moves;
  - insurers, patient cover and claims, plus the "insurance" payment method;
  - clinical documents;
  - six permissions, granted to the default roles.

  Custom roles get none of the new permissions; grant them under **Roles & permissions**.
- Tested: 0.9.0 → 0.10.0 on a database with data, rollback to 0.9.0 including the database, and the re-update. Data was unchanged throughout.
- After updating, set up **Email** and, if needed, **Wards and beds** and **Insurance / HMO** (see `ADMIN_MANUAL.md`).

## 0.10.1 — fix for MySQL 8 (cPanel)

- **Symptom:** on MySQL 8 servers, installing or updating to 0.10.0 failed. Every retry then showed `Migration 0009_full_product.sql failed: … Duplicate column name 'email'`.
- **Cause:**
  - Migration 0009 put an `ON DELETE SET NULL` foreign key on `admissions.bed_id`, a column that a stored generated column (`open_bed`) is calculated from. MySQL 8 forbids that combination; MariaDB allows it, so local testing on MariaDB passed.
  - MySQL commits each structure change at once, so the failed run left its first changes in place, and every retry stopped on them.
- **Fix:**
  - The key is now `ON DELETE RESTRICT`. Beds are never deleted, so nothing is lost. The migration replaces the key on tables left by a failed run.
  - The migrator now finishes an interrupted migration: it skips only statements whose object already exists (MySQL errors 1050/1060/1061/1091/1826), logs them to `storage/logs`, and runs the rest.
  - `tests/migration_resume.php` interrupts every migration halfway and checks that it completes.
- **If an install failed this way:** replace the files with the 0.10.1 package (or at least `app/Core/Migrator.php` and `database/migrations/0009_full_product.sql`) and run the installer again with the same database. It continues where it stopped. You don't need to empty the database.

## 0.11.0 — records department with offline drafts

- **New:** **Records** (sidebar → Patient care) for every kind of hospital record:
  - case-note files, births, deaths, consents, incoming referrals, medico-legal, correspondence, administrative and hospital-defined types;
  - attachments (PDF, images, Word, Excel, text, CSV), download and view, drafts, version history, restricted records;
  - trash with restore, permanent delete for Super Administrators, search and CSV export;
  - a Records section on each patient page.
- **Offline save-in-draft:** on HTTPS sites, records typed while the connection is down are kept encrypted on the device and upload automatically when it returns, never twice, and never over someone else's newer changes. See `ADMIN_MANUAL.md` → "Records offline".
- **Database:** migration `0010_records_department.sql` (4 new tables, 3 permissions, 1 setting). It only adds things and can be run again safely.
- **Permissions:** Records Officer can view and manage records. Administrator, doctor and nurse can view them. Super Administrator can also delete permanently. Custom roles get nothing new; grant `records.view` / `records.manage` under **Roles & permissions**.
- **Tested:**
  - `tests/records.php` (50 checks) and the full suite on a fresh install;
  - the offline round trip in headless Chrome with the server unreachable: the form opened from the cache, the record was queued, then uploaded once after sign-in, and sign-out cleared the cached form;
  - accessibility checks and 375 px layout on all records pages.
