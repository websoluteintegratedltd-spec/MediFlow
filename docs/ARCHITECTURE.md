# MediFlow — Architecture & Implementation Roadmap

**Product:** MediFlow Hospital Management System
**Developed by:** Web Solute Integrated Ltd — https://websolute.com.ng/

## 1. Inspection findings (Phase 1)

- The repository was **empty** at the start of the project (greenfield). There was no existing code to reverse
  engineer, so REA was not needed; it remains available for later analysis of shipped artefacts (e.g. verifying
  a built update package).
- Local environment: PHP 8.2.12 (XAMPP), MariaDB 10.4.32, Apache with `mod_rewrite` + `mod_headers`,
  `AllowOverride All` on htdocs. `upload_max_filesize`/`post_max_size` = 40M.
- PHP extensions present: pdo_mysql, openssl, mbstring, fileinfo, gd, curl, zip-less (no `zip` extension),
  **no `sodium`**. Consequence: licence/update signatures will use **OpenSSL (RSA-PSS / ECDSA via `openssl_sign`)**
  rather than libsodium Ed25519, since OpenSSL is near-universal on cPanel while sodium is not guaranteed.
  The update packager must not depend on `ZipArchive` being present; the installer reports it as optional.

### cPanel limitations designed around

| Limitation | Design response |
|---|---|
| No Composer / SSH on many hosts | Zero Composer dependencies; own PSR-4 style autoloader. |
| No Node.js / build step | Hand-written CSS design system (no Tailwind CDN runtime, no build). Front-end libs (Chart.js) vendored locally. |
| No Redis / background workers | Rate limiting, locks and scheduled-task bookkeeping in MySQL tables; cron optional ("poor man's cron" fallback on admin page loads). |
| Docroot is usually `public_html` | Whole app uploads to a folder; root `.htaccess` routes everything to `public/` and denies `app/`, `config/`, `storage/`, `database/`. Config is a `.php` file so it never leaks even if `.htaccess` is ignored. `storage/` can be relocated outside the web root via config. |
| Shared `/tmp` session dir on shared hosts | Sessions stored in the app's private `storage/sessions`. |
| Not all hosts allow `exec()`/`mysqldump` | Backups (Phase 8) implemented in pure PHP (PDO streaming dump + file archive), with mysqldump used only when available. |

## 2. Deployment model — independent installations

One master codebase (Web Solute). Each hospital gets its **own copy** of the files, **own database**, **own
`config/env.php`** (DB credentials, app key, installation ID), own `storage/` (uploads, backups, logs) and own users.
There is no tenant column, no cross-installation lookup and no shared server. The only outbound traffic an installation
will ever make is to Web Solute's licence/update service (Phase 7), carrying installation ID, version and licence status —
never patient data — and the installation keeps working when that service is unreachable.

## 3. Directory layout

```
MediFlow/
├── .htaccess              # routes to public/, denies private dirs
├── public/                # the only web-reachable code
│   ├── index.php          # front controller
│   └── assets/            # css, js, vendored libs, images
├── app/
│   ├── Core/              # App, Config, Database, Router, Request, Response, View, Session, Csrf, Validator, Security
│   ├── Middleware/        # Auth, Permission, Csrf, Installed guards
│   ├── Auth/              # Authenticator, PasswordPolicy, RateLimiter
│   ├── Services/          # AuditLogger, SettingsService, (later) clinical/billing services
│   ├── Repositories/      # SQL lives here, never in controllers or views
│   ├── Controllers/       # thin HTTP handlers
│   ├── Install/           # installer wizard (disabled once installed)
│   └── helpers.php
├── views/                 # PHP templates (escaped output via e())
├── config/                # env.php (generated, private), app.php (defaults)
├── database/migrations/   # versioned SQL migrations (used by installer AND updater)
├── storage/               # private: uploads, sessions, logs, backups, cache, installed.lock
└── docs/
```

Layering: **Controller → Service → Repository → Database**. Controllers validate input and check permissions;
services hold business rules (e.g. clinical amendment workflow); repositories hold SQL. Views only render.

## 4. Data architecture

Single database per installation, `utf8mb4`, InnoDB, all timestamps stored in **UTC** (connection `time_zone = '+00:00'`),
displayed in the hospital's configured time zone.

- **Administrative domain:** `settings`, `users`, `roles`, `permissions`, `role_permissions`, `departments`, `staff`,
  `appointments`, `invoices`, `payments`, `suppliers`, `inventory_*`, `notifications`, `audit_logs`, `rate_limits`.
- **Clinical domain:** `patients`, `medical_history`, `allergies`, `consultations`, `clinical_notes`, `clinical_note_amendments`,
  `diagnoses`, `prescriptions`, `lab_orders`, `lab_results`, `vital_signs`, `treatment_plans`.
- Clinical tables are only touched by clinical services/repositories, each gated by `clinical.*` / `lab.*` permissions.
- Clinical records are never hard-deleted by ordinary users: `archived_at` + retention workflow; completed notes are
  immutable and corrected via an amendment table (who/when/why + previous content).
- `audit_logs` is append-only with a **hash chain** (`prev_hash`, `hash`) so tampering with history is detectable.
- `schema_migrations` records each applied migration (version + checksum) — the basis of safe updates.

## 5. Security model

- Passwords: Argon2id (`password_hash`), bcrypt fallback, transparent rehash on login. Policy: ≥10 chars, mixed case, digit.
- Sessions: private save path, `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS, strict mode, ID regenerated on login,
  idle timeout, absolute lifetime, and a per-user `session_version` so "log out everywhere" invalidates every session.
- Login protection (DB-backed, survives restarts, shared across PHP workers): per account+IP and per IP buckets with
  **temporary** lockouts (never permanent) and generic error messages.
- CSRF token on every state-changing request; all SQL via PDO prepared statements (emulation off); output escaping by default;
  CSP without `unsafe-inline` scripts; `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS on HTTPS;
  `X-Powered-By` removed.
- RBAC: one role per user, permissions per role; **every route declares its permission** and is checked server-side.
  Super Administrator role is protected from being stripped/deleted.
- Uploads: MIME sniffed with `finfo`, size-limited, images re-encoded through GD, stored under `storage/` with random
  names and served only through authorised controller endpoints.

## 6. Licensing & updates (Phase 7 design)

- Licence = JSON payload (installation ID, plan, modules, user limit, start/expiry) **signed by Web Solute's private key**;
  each installation ships only the public key and verifies offline. Online check refreshes it; failure → grace period.
- Licence expiry can only restrict *administrative/commercial* features (e.g. adding users beyond limit, receiving updates).
  It **never** blocks patient-record access, clinical work or data export, and never deletes/encrypts data.
- Updates: signed manifest + package hash; pre-flight (version, disk, DB), mandatory backup, file swap preserving
  `config/` and `storage/`, run pending migrations, health check, rollback to previous release + DB backup on failure.
  A manual "upload package" path covers hosts without outbound HTTP.

## 7. Roadmap

| Phase | Scope | Status |
|---|---|---|
| 1 | Inspection, architecture, roadmap | Done (this document) |
| 2 | Core framework, config, DB + migrations, installer wizard, hospital profile, auth, RBAC, audit, security headers, app shell UI | Done (v0.2.0) |
| 3 | Dashboard charts, departments, staff accounts & schedules, patients & documents, appointments & calendar | Done (v0.3.0) |
| 4 | Done (v0.4.0) — Consultations, clinical notes + amendments, diagnoses, prescriptions, vitals, lab, treatment plans | |
| 5 | Done (v0.5.0) — Billing, invoices, Paystack (server-side verify, webhook HMAC, idempotency), pharmacy, inventory, suppliers, reports/exports | |
| 6 | Done (v0.6.0) — Patient portal (separate auth guard) | |
| 7 | Done (v0.7.0) — Licensing client + Web Solute licence/update service, signed packages, migrations, rollback | |
| 8 | **Next:** Legal pages, cookie consent, DSAR workflows, MFA, backups/restore, accessibility & security testing | |
| 9 | Fresh cPanel install, full regression, update/rollback/restore drills, performance | |

## 8. Phase 3 design notes

- **Charts** are server-rendered SVG (bar, line, donut) with a text data table under each, rather than Chart.js. There is nothing to download, no CDN call from a hospital network, no conflict with the strict CSP, and screen readers can read them. Chart.js can be vendored locally later if interactive charts are needed.
- **Numbers** (patients `MF-000001`, appointments `APT-000001`, staff `STF-00001`) come from the `sequences` table via `LAST_INSERT_ID(value + 1)`: one atomic statement, so concurrent registrations never get the same number. The patient prefix is the `patient.id_prefix` setting.
- **Time**: schedules are hospital-local wall-clock times; appointments are stored in UTC and converted with the hospital time zone. Chart day-buckets are computed in PHP because many shared hosts lack MySQL time-zone tables (`CONVERT_TZ`).
- **Double-booking** is prevented for both doctor and patient: overlap checks run inside the booking transaction with `SELECT … FOR UPDATE`, so two receptionists cannot take the same slot at the same moment.
- **Schema upgrades**: when new code arrives with unapplied migrations, only sign-in and `/system/update` are reachable. A Super Administrator confirms a backup exists and applies them. Phase 7 replaces this with signed packages, automatic backup and rollback.
- **Privacy**: opening a patient record, searching and downloading documents are audited (IDs and field names only). Documents are stored privately, type-sniffed, served only through an authorised endpoint, and soft-deleted. Patient records are archived, never deleted.
- **Staff safety rules**: only a Super Administrator can grant or manage that role; nobody can change their own role or status; the last active Super Administrator cannot be removed. A role change or deactivation ends that user's sessions immediately.
- **Reminders**: no SMS/email provider is configured, so reminders are a printable call list. Automatic reminders need gateway credentials from the hospital.

## 9. Phase 4 design notes (clinical & laboratory)

- **Separation**: all clinical SQL and rules live in `app/Clinical/` (repositories + services). Administrative code never queries clinical tables, and every clinical route requires a `clinical.*`, `vitals.record` or `lab.*` permission. Receptionists and accountants cannot open the clinical record at all.
- **Nothing clinical is deleted or silently edited.**
  - Consultations are *drafts* (editable only by the author) until **Complete & sign**. After that, changes go through **Amend** (`clinical.amend`) with a mandatory reason, and each changed section's before/after text is stored in `clinical_amendments` and shown on the consultation.
  - Diagnoses added after signing are recorded as amendments.
  - Notes, vitals, allergies, history and diagnoses are corrected by marking them *entered in error* / *inactive* / *resolved* with a reason. The original stays visible (struck through). Only the author or a clinician with amendment rights can withdraw a note or vitals entry.
- **Archived patients** are read-only clinically; no new entries, orders or consultations.
- **Allergy alert**: prescribing a medicine whose name matches an active drug allergy stops the prescription until the prescriber gives an override reason (stored on the prescription and audited). This is name matching only, not drug-class or interaction checking, and the UI says so.
- **Vital-sign attention flags** use typical adult thresholds and are labelled as prompts, not diagnoses. Plausibility limits reject typos (e.g. 370 °C).
- **Laboratory**:
  - The workflow is request → sample collected → results entered (shown to clinicians as *Preliminary — not verified*) → verified.
  - By default the verifier must be a different person from whoever entered the result (`lab.independent_verification` setting).
  - Verified results are corrected only by a recorded amendment.
  - Test name, unit and reference range are **copied onto each result at request time**, so editing the catalogue never changes a historic report.
  - MediFlow ships **no reference ranges** (they are lab- and analyser-specific). The optional starter list contains test names only, and a result with no configured range gets no flag rather than a false "normal".
- **Printing**: prescriptions and lab reports have print layouts with hospital branding. Lab reports show verified results only and say "Interim report" when tests are pending.
- **Audit**: chart, consultation, prescription and lab-order views, plus every clinical write, are logged with IDs only (no clinical text).

## 10. Phase 5 design notes (billing, payments, pharmacy, reports)

- **Money** is stored as integer minor units (`*_minor` BIGINT, kobo/cents) and parsed with `to_minor()` without floating point. Display uses `money()`.
- **Automatic charges**: starting a consultation (if a consultation service is configured), requesting a priced lab test, and dispensing a priced medicine each add a line to the patient's open *draft* invoice. Every automatic line has a unique `origin` (`consultation:ID`, `lab_result:ID`, `dispense_item:ID`) with a UNIQUE index, so nothing is billed twice even under concurrent requests. Charging **never blocks care**: failures are logged (`billing.charge_failed`) for the accounts team. Cancelling a lab request releases its charge if the bill is still a draft; otherwise `billing.refund_review_needed` is audited.
- **Invoices**: draft → issued (lines locked) → part-paid / paid; cancel only with no payments. Taking a payment on a draft issues it. Payments can never exceed the balance. POS/transfer payments require a reference for reconciliation.
- **Authorisation**: discounts need `billing.discount`. Others' requests wait for an authoriser, and nobody approves their own. Reversing a payment also needs `billing.discount` and a reason. Payment gateway keys can only be managed by the Super Administrator.
- **Paystack**:
  - Server-side `transaction/verify` is the only thing that records a payment; reference, status, amount and currency must all match.
  - The webhook requires a valid HMAC-SHA512 `x-paystack-signature`. Only *signed* deliveries are de-duplicated, so an unsigned request cannot pre-empt a genuine one.
  - Each reference records at most one payment (row lock + unique `payment_id`), so callback, webhook and retries can race safely.
  - A payment confirmed after the invoice was already settled is flagged as *unapplied* for refund, never double-counted.
  - The secret key is AES-256-GCM encrypted with the installation key; no card data is stored; metadata sent to Paystack is the invoice number only.
  - Webhooks need a public HTTPS URL; on a local machine use "Check status".
- **Pharmacy**:
  - Stock lives in batches with expiry dates, and a goods-received note records each delivery. Expired stock cannot be received.
  - Dispensing takes stock first-expiry-first-out from *usable* batches only (available and not expired), with batch rows locked.
  - Quarantined batches can be released; recalled batches never can. Expired or recalled stock is written off through the ledger.
  - `stock_movements` is an append-only ledger that reconciles with on-hand quantities.
- **Reports**: each report also requires the module permission for its data (e.g. revenue needs `billing.view`). Exports need `reports.export`, are audited, are UTF-8 CSV with a BOM for Excel, and neutralise spreadsheet formula injection. PDF output is the browser's print-to-PDF from the print view (no PDF library is bundled).
- **Infrastructure fix**: `Database::transaction()` now joins an already-open transaction instead of failing, so audit entries written inside billing transactions are no longer lost.

## 11. Phase 6 design notes (patient portal)

- **Separate identity.** Patients sign in against `patient_accounts`, never `users`, so a portal account can never pick up a staff role or permission. Portal session keys (`portal_*`) are distinct from staff keys (`uid`/`sv`); each guard re-validates the account, patient status, session version and browser on every request.
- **No email needed to onboard.**
  - Staff (`patients.edit`) issue a one-time activation code on a printable slip.
  - The code is ~50 bits from an unambiguous alphabet, stored only as an HMAC with the app key, valid 72 hours, single-use and rate-limited.
  - The patient proves identity with patient number + code + date of birth (when on file).
  - Re-issuing a code is also the password reset: it clears the old password and ends all portal sessions. Disabling access ends them too.
- **Only released information.** Patients see verified lab results only (preliminary values never leave the server), issued invoices (never drafts), their prescriptions (can be hidden with `portal.show_prescriptions`), appointments and their own requests. Consultation notes, diagnoses and staff-only fields are not exposed.
- **No IDOR.** The patient id always comes from the session; every item lookup is `WHERE id = ? AND patient_id = ?`. Tested: another patient's result, bill, appointment and request ids all return 404 / "not found".
- **Self-service rules.** Appointment *requests* (max 3 pending) are booked by reception through normal booking rules, which links the request. Patients may cancel their own scheduled appointments up to 2 hours before. Online payment reuses the Paystack flow (server-side verification); CSP `form-action` allows only Paystack's checkout host.
- **Notifications** are written for patients with a portal account and stay deliberately generic ("Your test results are ready"), never values or diagnoses, so they are safe to relay later by SMS or email.
- **Information requests (NDPA).**
  - Patients (or staff, for in-person, phone and letter requests) log access, correction, deletion, portability and objection requests.
  - `privacy.manage` staff track due dates and respond. Completing or refusing needs a written response, which the patient sees.
  - The deadline is a setting (`privacy.request_days`, default 30) to be confirmed with the hospital's DPO; MediFlow does not assert a statutory timeline.
- **Kill switch.** `portal.enabled = 0` makes every portal URL return 404 and hides the staff-side portal controls.

## 12. Phase 7 design notes (licensing & updates)

Full operational guide: `docs/UPDATES.md`.

- **Signed tokens, verified offline.** Licences and release manifests are `base64url(canonical JSON).base64url(ECDSA P-256 signature)`. Web Solute keeps the private key; installations ship the public key (`config/licence_public.pem`, not yet committed: generate it with `tools/keygen.php`). OpenSSL is used because the sodium extension is often missing on cPanel.
- **Licences never endanger care.** Expiry or suspension pauses software updates only. Patient records, clinical work, billing, exports and creating staff accounts are never blocked. The plan's staff limit is checked only when creating or re-activating accounts. Online checks are optional and send only installation ID, licence key, MediFlow version and PHP version; the payload is shown on the Licence page.
- **Packages** are `.tar.gz` built and read by MediFlow's own ustar implementation (`app/Updates/Tar.php`).
  - During testing, PHP's `phar://` streams returned corrupted bytes when two compressed archives were read in one request. That silently broke the first rollback attempt, so Phar is not used at all.
  - Every path is validated before writing; only release folders are allowed.
  - Every written file is re-read and SHA-256-verified.
  - Atomic rename, with an in-place fallback for files Windows keeps locked.
- **Update run:**
  - preflight → maintenance mode → verified pure-PHP DB dump + verified code archive → install → migrate → health checks (including a live HTTP request with a one-time bypass token) → done;
  - any failure: automatic rollback of code, release-added files and the database;
  - maintenance mode always ends;
  - manual rollback of the latest update, with or without the database;
  - full logs in `update_runs`.
- **Classes pre-loaded.** The updater pre-loads every class it needs before replacing files, so one request never mixes old and new code.
- **Licensing server** (`licensing-server/`): a separate small app on Web Solute hosting.
  - Holds plans (configurable prices) and licences (keys stored as hashes).
  - Signs uploaded releases and stores them as drafts, published only after testing.
  - Serves a rate-limited JSON API; every check-in is logged.
  - Never part of hospital packages.

## 13. Phase 8 design notes (privacy, security, backups)

Operational guides: `docs/PRIVACY_CONFIG.md`, `docs/SECURITY.md`, `docs/BACKUP_RESTORE.md`, `docs/THIRD_PARTY.md`.

- **Legal pages** (`app/Privacy/LegalPages.php`, table `legal_pages`):
  - Defaults come from `database/legal-templates/*.md`, written as factual descriptions of MediFlow with the hospital's legal choices left as bracketed items.
  - Nothing is public until the hospital publishes it, and publishing is refused while the draft notice remains.
  - The renderer accepts a deliberately tiny Markdown subset. It escapes first, then adds headings, lists, bold and `https://` links, so stored content can never inject HTML.
- **Cookie consent** (`CookieConsent`):
  - The `mf_consent` cookie holds `v1.prefs.0|1`. The format avoids `=` so PHP stores it unencoded and `app.js` can read it.
  - `app.js` writes local storage only with consent and clears it on reject.
  - The banner and settings page are plain forms, so they work without JavaScript.
- **Consent ledger** (`patient_consents`):
  - Append-only; the newest row per purpose is current, and only real changes are written.
  - Care is never consent-based here. Consents cover optional communications only.
  - The unsubscribe link is stateless: an HMAC of the patient id with the app key.
- **Exports** (`PatientExport`):
  - Two scopes: `portal` (exactly what the patient already sees) and `full` (needs `privacy.manage` + `clinical.view` plus a recorded reason).
  - JSON, audited.
- **Retention:** automatic deletion is limited to operational data. Clinical, billing and audit data are only *listed* for human review. Deleting health records automatically is a legal decision software should not make.
- **MFA** (`app/Auth/Totp.php`, `app/Auth/Mfa.php`):
  - After a correct password the session holds only `_mfa` (uid, session version, UA hash, timestamp; 5 minutes). `Auth::login()` runs after the second factor.
  - Replay protection uses `UPDATE … WHERE mfa_last_step < ?`, so two concurrent requests with the same code cannot both succeed. Recovery codes are consumed the same way (compare-and-swap on the JSON column).
  - Role requirement is enforced in the `auth` middleware, next to forced password change.
- **Encrypted backups** (`app/Backup/BackupCipher.php`, `BackupManager.php`):
  - Own streaming format, because no library is assumed on cPanel. AES-256-GCM, 1 MiB chunks, AAD = header + index + final flag; truncation and re-ordering are detected.
  - PBKDF2 master key from the hospital passphrase, then a per-file HKDF subkey (random file id), so random 96-bit nonces are never reused across many backups under one key.
  - The derived key is kept encrypted with the app key for cron. This trades "server compromise reveals the backup key" (the attacker would already hold the live database) for unattended backups. Copies taken off the server stay protected by the passphrase.
  - A run is serialised with `flock`. Rows left `running` by a crash are marked failed on the next run.
  - The database dump is taken while the backup's own history row says "running", so `bin/restore.php` completes that row after restoring.
  - Restores are CLI-only (`bin/restore.php`).

## 14. Phase 9 notes (deployment and final testing)

Evidence and the go-live checklist: `docs/RELEASE_CHECKLIST.md`. Test suite: `tests/README.md`.

- **Install package:** `tools/build-dist.php`.
  - Contents: the release-managed files, plus the root, `config/` and `storage/` `.htaccess` files and an empty storage skeleton. It refuses to package `env.php`, install keys or locks.
  - Output is `.tar.gz` (plus `.zip` when the zip extension exists), because neither XAMPP's CLI nor many hosts ship the zip extension. cPanel File Manager extracts both.
- **Acceptance tests:**
  - They drive installed copies over HTTP (`tests/lib.php` fills real forms from the rendered page, CSRF token included).
  - Expected access in the permission matrix is computed from `routes.php` and the role table, not hand-written, so a missing `perm:` guard or an over-granted role fails the run.
  - The runner fails on any new PHP warning in the target's log. That is how the missing `partially_dispensed` label was found.
- **Version strings:** release manifests may use `X.Y.Z-(alpha|beta|rc).N`; `version_compare()` orders pre-releases before the final release.
- **Dispensing:** a prescription whose whole-number quantities have been fully supplied becomes `dispensed` even if the pharmacist forgets the "complete" tick, so it doesn't linger in the queue or show "partly collected" in the portal.
- **Reference docs** `DATABASE.md` and `ROLES.md` are generated from a fresh install (`tools/generate-reference-docs.php`), so they cannot drift from the migrations.

## 15. 0.10.0 notes (full product: sign-up, email, inpatients, insurance, documents)

- **Entry hub** (`/`): patients sign in or create an account; staff, including administrators and super administrators, sign in. There is no public staff sign-up.
- **Self sign-up** (`app/Portal/PatientAccounts.php`):
  - it always creates a new patient record (`patients.self_registered = 1`);
  - `PatientLink` lets staff confirm identity, or move the portal account and the patient-created rows (requests, consents, notifications, contacts, appointments) to an existing record and archive the duplicate;
  - merging is refused if the online record has any clinical or billing rows.
- **Account statuses:** `invited` → (activation code) → `active`; `unverified` → (email link) → `active`; `disabled`.
- **Sign-in identifiers:** the patient number or the account email (`patient_accounts.email`, unique). The account query aliases the record's email as `patient_email`, so the two never collide.
- **Mailer** (`app/Services/Mailer.php`, `SmtpClient.php`):
  - transports `off | mail | smtp | log`; plain text; `mail_log` records metadata only;
  - `Notifier` sends the email twin of portal notifications only to patients who consented to reminders.
- **Inpatients** (`app/Inpatient`):
  - generated columns `open_patient` / `open_bed` with unique indexes make "one open admission per patient / per bed" a database rule;
  - nightly bed charges use origin `bed:<admission>:<local date>` through the existing idempotent charge path, from the scheduler, bed moves and discharge;
  - discharge creates a `discharge_summary` clinical document.
- **Insurance** (`app/Billing/InsuranceService.php`):
  - a claim reserves part of an invoice for an insurer, and `BillingRepository::pendingClaims()` is subtracted from what counter and Paystack payments may take;
  - insurer payments post as method `insurance`;
  - the revenue report's columns now come from `BillingService::METHODS`, after a test caught a misaligned "insurance" column.
- **Documents** (`app/Clinical/DocumentService.php`): immutable once issued; revoke with a reason; portal shows only shared, non-revoked documents of the signed-in patient.
- **Migrations are resumable (0.10.1).** DDL auto-commits, so an interrupted migration leaves its earlier statements applied. `Migrator` skips only statements that fail with "already exists" codes (1050/1060/1061/1091/1826) and logs them; any other error still stops the run. Each single CREATE/ALTER is all-or-nothing, so "already exists" means that whole statement was applied before. Write migrations so every statement is safe to repeat in this way (e.g. `CREATE TABLE IF NOT EXISTS`, `INSERT IGNORE`, drop-then-add for keys that change).
- **MySQL 8 vs MariaDB:** a foreign key on the base column of a STORED generated column may not use `SET NULL`/`CASCADE` on MySQL 8. Test schema changes on both engines when possible.

## 16. 0.11.0 notes (records department, offline drafts)

- **Tables** (migration 0010): `record_types`, `records` (`status` draft/active/deleted, `version`, `client_uuid` unique, `confidentiality` normal/restricted), `record_files` (soft-removed, SHA-256), `record_versions` (a JSON snapshot of the previous version on every edit, delete and restore; `client_uuid` unique). Foreign keys are RESTRICT: only `RecordService::purge()` removes rows, and only from the trash.
- **Permissions:** `records.view` (admin, doctor, nurse, records officer), `records.manage` (records officer), `records.purge` (super administrator only). `RecordService::canSee()` hides restricted records and other people's drafts from anyone without `records.manage`, in lists, pages and downloads.
- **Files** go to `storage/uploads/records/<HMAC of record id>/<random>.<ext>`. The type is detected from the content, not the name: `%PDF-` header, `getimagesize`, OOXML zip with `[Content_Types].xml` and no `vbaProject.bin`, UTF-8 text without NUL bytes. Downloads use the same headers as patient documents (attachment unless PDF/image, `nosniff`, sandbox CSP).
- **Offline drafts** (`public/assets/js/records-offline.js`, `public/sw.js`):
  - **Storage:** IndexedDB `mediflow-offline`. Fields, file names and file bytes are encrypted with AES-GCM under a non-extractable per-user key that the browser generates and keeps in the same database. Only ids, state and timestamps are stored in the clear.
  - **Upload:** `POST /records/sync` (multipart; CSRF from `GET /records/sync/token`, which also returns the user id so one person's drafts are never sent under another person's sign-in). It always answers JSON: 200 / 422 `errors` / 409 `conflict` + current `version` / 400 / 404.
  - **Idempotency:** each draft has a client UUID. A new record stores it in `records.client_uuid`; an edit stores it in `record_versions.client_uuid`. A repeat returns the first result (`duplicate: true`), and a unique-key race (1062) resolves the same way.
  - **Lost updates:** edits send `base_version`; the service compares it again under `SELECT ... FOR UPDATE`.
  - **Service worker:** cache-first for `/assets/*`; network-first for the blank `/records/new` only (a copy with `?patient=` is never stored); an offline notice for other navigations; never touches POST. The page cache is dropped at sign-out and on the sign-in page, so the next person never gets the previous user's form.
  - **Without a secure context** (plain HTTP), the script does nothing and the forms post normally.
- **Structural rule for similar systems:** every records module gets full CRUD with restorable trash, a separate purge permission, content-checked uploads, version history and audit, plus offline save-in-draft that syncs on reconnect, built as above.
