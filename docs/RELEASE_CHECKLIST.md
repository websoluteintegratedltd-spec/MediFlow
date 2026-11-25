# Release checklist and definition of done

Status of **MediFlow 0.10.0 (release candidate)** against the master specification's definition of done, with the evidence for each item. Items marked **Pending** need real infrastructure or credentials that were not available during development. **1.0.0** should be tagged only when they are done.

## 0.11.0 results (25 Nov 2026)

New in 0.11.0: records department with offline save-in-draft. Fresh install (`localhost/MediFlow`, MariaDB 10.4):

| Suite | Result |
|---|---|
| migration_resume | 13 / 13 |
| e2e_journey | 44 / 44 |
| accounts | 38 / 38 |
| inpatient_insurance | 43 / 43 |
| records (new) | 50 / 50 |
| permission_matrix | 811 / 811 |
| security_sweep | 350 / 350 |
| paystack_verification | 15 / 15 |
| crawl | 302 / 302 |
| application error log | clean |
| Offline round trip (headless Chrome, server unreachable) | form opened from cache, record queued, uploaded once after sign-in, cache cleared at sign-out |
| a11y.php on records pages, 375 px layout | no findings, no horizontal scroll |

Not yet run for 0.11.0: an upgrade of a 0.10.1 install with data, and a test on MySQL 8.

## 0.10.0 results (6 Nov 2026)

New in 0.10.0: sign-in hub, patient self sign-up and email sign-in, email (server mail / SMTP), patient and staff password reset, emergency CLI admin reset, inpatients, insurance/HMO claims, letters and certificates.

| Suite | Fresh 0.10.0 install (`localhost/MediFlow`) | 0.9.0 install with data, upgraded to 0.10.0 (`hospital-a`) |
|---|---|---|
| End-to-end patient journey | 44 / 44 | 44 / 44 (before upgrade) |
| Accounts: hub, sign-up, email confirmation, resets, identity linking, CLI reset, SMTP | 38 / 38 | 38 / 38 |
| Inpatients, documents, insurance | 43 / 43 | 43 / 43 |
| Permission matrix (9 roles × 72 pages + anonymous) | 741 / 741 | 741 / 741 |
| Security sweep (CSRF on all POST routes, headers, paths, throttling, webhook) | 328 / 328 | 328 / 328 |
| Paystack verification | 15 / 15 | — |
| Link crawl (no broken pages, dead links or PHP errors) | 265 / 265 | 254 / 254 |
| Backup → restore | 11 / 11 | — |
| Update 0.9.0 → 0.10.0 → rollback (code + database) → update | — | 15 / 15 |
| Accessibility checks (new and changed pages) | all pass | — |
| Application PHP error log during runs | clean (after the fix below) | clean |

Defects found and fixed in this round:
- **Revenue report columns.** Adding the "insurance" payment method misaligned the revenue report's columns: payments landed in an unnamed extra column. The test runner's error-log check caught it. Columns now come from the single list of payment methods.
- **Two `<h1>` headings** on the sign-in pages (decorative hero). The hero heading is now a styled paragraph.
- **Hidden Host-header risk.** The existing `absoluteUrl()` helper falls back to the request's Host header when `app.url` is empty. Email links (password reset, confirmation) use only the configured `app.url`.
- **Unstyled ward board** (beds listed as bullets) — styled, with status shown as text and colour.

Pending for email specifically: delivery was verified with the "log" transport and a local SMTP server, not with a real mail provider. Send a test from **Email** on the live server.

## Test environment used

- Windows 11, XAMPP: Apache, PHP 8.2.12, MariaDB 10.4.
- Two independent installations made from the **install package** (`mediflow-0.9.0-install.tar.gz`, extracted as cPanel File Manager would). Each was installed through the web installer with its own database:
  - `hospital-a` started as a 0.8.0 package install and was upgraded;
  - `hospital-b` was a fresh 0.9.0 install.
- Packages were signed with a **test** key pair. The production key pair has not been generated yet.

## Results (final run, 3 Nov 2026)

| Suite | Fresh 0.9.0 install | 0.8.0 → 0.9.0 upgraded install |
|---|---|---|
| End-to-end patient journey (`e2e_journey.php`) | 44 / 44 | (run on 0.8.0 before the upgrade: found the two defects fixed in 0.9.0) |
| Permission matrix, 9 staff roles × 61 pages + anonymous (`permission_matrix.php`) | 631 / 631 | 631 / 631 |
| Security sweep: CSRF on all 121 POST routes, headers, paths, throttling, webhook (`security_sweep.php`) | 270 / 270 | 270 / 270 |
| Paystack server-side verification (`paystack_verification.php`) | 15 / 15 | 15 / 15 |
| Backup → restore test → CLI restore (`backup_restore.php`) | 11 / 11 | — |
| Update → rollback (code + DB) → broken update auto-rollback → update (`update_rollback.php`) | — | 21 / 21 |
| Application PHP error log during the runs | clean | clean |

**Performance** (`performance.php`, fresh install seeded with 20,000 patients, 60,000 appointments, 10,000 consultations, 20,000 lab orders, 40,000 invoices / 80,000 lines / 40,000 payments, 200,000 audit entries; best of 3, local machine, warm cache):

| Page | Time |
|---|---|
| Dashboard | 316 ms |
| Patient list / search by name / by number / patient page | 108 / 253 / 289 / 166 ms |
| Appointments (day) / Billing / Laboratory | 172 / 188 / 139 ms |
| Reports / 12-month report | 121 / 161 ms |
| Audit log / Retention review | 430 / 416 ms |

Patient search uses a contains (`LIKE '%…%'`) match, which scans the patients table. That is fine at this size. Hospitals expecting several hundred thousand patients should be load-tested on their actual server, and a full-text index considered.

**Isolation:** the two installations have different installation IDs and app keys, separate databases and separate session stores. A session cookie from one is rejected by the other.

## Defects found and fixed in Phase 9

1. **Prescription status label missing.** Partly dispensed prescriptions showed a blank status badge and logged PHP warnings on the prescription pages (a Phase 4 view missed a status added in Phase 5). Fixed, and the test runner now fails on any new PHP warning.
2. **Fully supplied prescriptions stayed "partially dispensed"** unless the pharmacist ticked "complete". They lingered in the pharmacy queue and showed "partly collected" in the portal. Now auto-completed when every whole-number quantity has been supplied.
3. **Misleading hosting checks.** `zip` and `sodium` were reported as needed although MediFlow uses neither. `zlib` (which it does need) was not checked, and `storage/updates` writability was not checked. All corrected.
4. **Pre-release versions** (`1.0.0-rc.1`) were rejected by both the installation and the licensing server. They are now accepted. Only installations on 0.9.0 or later understand them, so 0.9.0 itself uses a plain version.
5. **Settings without a screen.** The portal on/off switch, prescriptions in the portal, the lab two-person rule and the expiry warning period existed only in the database. They are now under Hospital settings → Operational settings.
6. **Payment settings menu item** was tied to `updates.manage` while the page is Super-Administrator-only. A custom role could have seen a link that always failed. It is now tied to the same rule as the page.

## Definition of done

| Requirement | Status | Evidence |
|---|---|---|
| A hospital can install MediFlow independently | Done (local cPanel-style) | Install package + web installer with hosting checks; two independent installs |
| Each installation has its own database; no shared patient records | Done | Separate DBs, IDs, keys and sessions; cross-installation session rejected |
| Administrators can configure their facility | Done | Hospital settings, operational settings, departments, staff, roles, services, lab catalogue, stock (journey) |
| All core modules function correctly | Done | 44-step journey across every module |
| Role-based permissions enforced server-side | Done | 631-check matrix derived from routes and roles |
| Clinical records have appropriate access controls | Done | Matrix; amendments-only; two-person lab verification; portal sees released data only |
| Paystack payments verified server-side | Done (simulated) / **Pending live** | 15 checks with signed webhooks over HTTP. **Pending:** one real test-mode payment with the hospital's Paystack *test* keys |
| Licensing works independently of patient data | Done | Offline-verified tokens; only ID, key and versions sent; licence states never block clinical work |
| Software updates are authenticated and versioned | Done | Signed manifests + SHA-256; forged or altered packages rejected |
| Failed updates have a recovery procedure | Done | Automatic rollback proven with a broken package; manual rollback; `UPDATES.md` §7 |
| Records accessible during licensing/update outages | Done | No runtime dependency on Web Solute servers; licence expiry and suspension pause updates only |
| Backups can be restored | Done | Encrypted backup, restore test, CLI restore returns DB to backup point |
| Sensitive documents are protected | Done | Uploads outside `public/`; private paths 403; permission-checked downloads |
| Security controls tested | Done (developer testing) | Security sweep + Phase 8 tests. **Recommended:** an independent penetration test before go-live |
| Legal pages configurable | Done | Phase 8; templates must be completed by the hospital's DPO or lawyer |
| Accessibility considered | Done | Phase 8 automated checks on 19 pages, keyboard, focus, reduced motion, 375 px layouts |
| Works on a compatible cPanel environment | **Pending** | Verified on an Apache/PHP 8.2/MariaDB stack that behaves like cPanel. **Pending:** install on a real cPanel account and run the suites against it |
| Technical and user documentation available | Done | See the documentation index in `README.md` |

## Before tagging 1.0.0 (Web Solute)

1. Run `php tools/keygen.php …` and commit the **production** `config/licence_public.pem`. Keep the private key offline.
2. Deploy the licensing server (`licensing-server/README.md`) on Web Solute hosting and issue a test licence.
3. On a **real cPanel account**: upload the install package, install, set up the cron job and HTTPS, then run `tests/run_all.php --with-backup` against it from a developer machine with `--root` pointing to a synced copy, or run the suites over SSH.
4. With Paystack **test** keys in Payment settings: make one card payment through the portal, confirm it is recorded once after verification, and check the webhook delivery in the Paystack dashboard.
5. Build the 1.0.0 update package with the production key and update the cPanel test install from 0.9.0 through Software updates.
6. Commission an independent penetration test if the first customer handles significant patient volumes.

## Go-live checklist (each hospital)

- [ ] HTTPS active and the HTTP→HTTPS redirect enabled in `.htaccess`
- [ ] "Private folders protected" passes in the installer check
- [ ] `config/env.php` copied to secure offline storage
- [ ] Backup passphrase set and stored in two safe places; cron job running ("Scheduler last ran" is recent); first backup made, restore-tested and downloaded off the server
- [ ] Two-factor sign-in required for administrator roles
- [ ] Staff accounts created with the least access they need; no shared accounts
- [ ] Departments, schedules, services (consultation fee linked), lab catalogue and stock entered
- [ ] Legal pages completed by the DPO or lawyer and published; DPO details set; record of processing reviewed
- [ ] Licence installed
- [ ] Paystack configured and a test-mode payment verified, if online payments are used
