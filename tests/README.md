# MediFlow acceptance tests

These tests drive a **real, freshly installed test copy** of MediFlow over HTTP, as a browser would, and read its database to set up and check results. They are developer and release tooling: they are **not** part of hospital packages, and they must **never** be pointed at a live hospital. They create records, and two of them (backup restore, update rollback) replace data.

Requirements: PHP 8.2 CLI with curl, and a test installation reachable over HTTP whose files are on the same machine (`--root`).

## Run

```
php tests/run_all.php --base=http://localhost/hospital-b/mediflow --root=C:/xampp/htdocs/hospital-b/mediflow \
    --admin=admin@hospital-b.test --password=... [--with-backup] [--with-performance]
```

| Suite | What it proves |
|---|---|
| `migration_resume.php` | Interrupts every migration halfway in a scratch database and checks it completes when re-run (the 0.10.1 cPanel/MySQL 8 failure). Needs CREATE DATABASE rights. |
| `e2e_journey.php` | A full patient journey across every module, each step by the role that does it: departments, staff (UI), services, lab catalogue, stock → registration → booking → check-in → triage → consultation, diagnosis, lab request, prescription → lab collection, result, two-person verification and automatic flagging → automatic charges, invoice, cash payment, receipt → FEFO dispensing → portal activation, results, bills → operational settings → reports, CSV export, audit-chain verification. |
| `accounts.php` | Sign-in hub; patient self sign-up with email off and on (confirmation link), duplicate/weak/bot sign-ups refused; sign-in by email or patient number; patient and staff password reset by email link (single-use, no account discovery); identity confirmation and linking to an existing record; emergency CLI reset; SMTP delivery through a local test server (`fake_smtp.php`). |
| `inpatient_insurance.php` | Wards and beds; single-sex rule; one open admission per patient and bed (also at database level); transfer and bed status; nightly billing via the scheduler (idempotent); discharge summary; cancellation; letters and certificates with portal sharing and revocation; insurers, cover, claim at coverage %, patient share cap, reduced approval, insurer payment, CSV export, access control. |
| `records.php` | Records department: filing with content-checked uploads (disguised and macro files refused) and exact downloads; drafts private to their author; edits with version history; filed records never revert to draft; stale edits refused; the offline sync endpoint (idempotent client UUIDs, 409 with the current version, 422 JSON errors, CSRF); restricted records; trash, restore and permanent delete (purge permission, typed reference, files removed, audit kept); record types; CSV export with formula guard; the patient page section; service worker and offline script served. |
| `crawl.php` | Follows every link reachable by an administrator and a visitor: no broken pages, dead links, placeholder text or PHP errors. |
| `a11y.php` | Static accessibility checks on saved pages (`lang`, title, one `<h1>`, labels, alt text, named controls, duplicate ids). |
| `permission_matrix.php` | Every staff role × every GET page: the expected access is derived from the route's `perm:` guard and the role's permissions in the database. It also checks Super-Administrator-only pages, and that anonymous visitors are redirected to sign-in. |
| `security_sweep.php` | Every POST route rejects a missing or forged CSRF token. It also checks security headers, cookie flags, blocked private paths, error disclosure, parameterised search, login throttling and forged Paystack webhooks. |
| `paystack_verification.php` | Payments are recorded only after server-side verification, exactly once, for the right amount and currency. Mismatches, declines, unknown references and paid invoices are refused. Webhook HMAC-SHA512 signatures are checked over HTTP, and duplicates are processed once. No real keys or network needed. |
| `backup_restore.php` (`--with-backup`) | Passphrase, encrypted backup, restore test with the passphrase, then a CLI restore returns the database to the backup point. **Destructive.** |
| `performance.php` (`--with-performance`) | Seeds 20,000 synthetic patients (plus appointments, invoices and audit rows) and times the busiest pages against budgets. Slow; the data is fake and clearly marked `PERF-`. |
| `update_rollback.php` (separate) | Through the Software updates page: install a signed package, roll back code and database, check that a deliberately broken package rolls back automatically, then install again. Needs packages signed with a **test** key that matches the target's `config/licence_public.pem`. |

`run_all.php` also fails the run if the application wrote any PHP warning or error to its log during the tests.

## Typical release check
**Offline drafts in a browser (by hand, or headless Chrome).**

1. Map a test host to Apache: `--host-resolver-rules="MAP mf.test 127.0.0.1:80" --unsafely-treat-insecure-origin-as-secure=http://mf.test`.
2. Sign in as a records officer and open **New record** twice, so the service worker keeps it.
3. Restart the browser with the host mapped to a closed port (`MAP mf.test 127.0.0.1:9`). The form must open, **Save and file record** must put it under "Saved on this device", and other pages must show the offline notice.
4. Map the host back, sign in and open **Records**. The record must upload once, and the panel must empty.
5. Signing out must clear the cached form: `caches.keys()` keeps only `mf-assets-*`.


1. `php tools/build-dist.php`, then extract the package into a fresh web folder and install it with an empty database.
2. `php tests/run_all.php … --with-backup`.
3. Build `X.Y.Z` and a broken `X.Y.Z+1` update package with a test key. Install the previous release in another folder and run `update_rollback.php`.
4. Record the results in `docs/RELEASE_CHECKLIST.md`.
