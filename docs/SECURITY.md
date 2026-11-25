# MediFlow security

How MediFlow protects an installation, what was tested in Phase 8, and what the hospital must still do.
MediFlow provides security features; it does not by itself make a hospital compliant with any law or standard.

## Controls in the software

| Area | Control |
|---|---|
| Sign-in | Argon2id password hashes; minimum 10 characters with mixed case and a number. Temporary lockout after 5 failures per account+IP and 20 per IP in 15 minutes. Constant-time response whether or not the email exists. |
| Two-factor sign-in | Optional TOTP (RFC 6238) with any authenticator app; can be **required per role** (Roles & permissions). Secret stored AES-256-GCM encrypted with the installation key; 10 one-time recovery codes stored only as HMACs. Codes cannot be replayed (last used time-step is recorded with a conditional update). 5 wrong codes lock the second step. An administrator with `staff.manage` can reset it for a lost phone; this is audited and signs the person out everywhere. |
| Patient sign-up | Always creates a NEW record, never attached to existing records by matching details. Staff link accounts only after a photo-ID check, which is recorded. Rate-limited per IP; hidden honeypot field against bots; email confirmation required when email is configured. |
| Password resets | Patient and staff reset links: single-use, 60 minutes, stored only as SHA-256 hashes. The response is identical whether or not the address exists. Links are built only from the configured `app.url` (never the request's Host header, preventing reset-link poisoning). Resetting signs out every session; two-factor is still required. Emergency `bin/reset-password.php` needs server shell access. |
| Email | Plain text, no clinical content. Header injection blocked. SMTP password encrypted with the installation key; SMTP uses verified TLS. Appointment/result notices go only to patients who consented to reminders. |
| Sessions | HttpOnly, SameSite=Lax cookie (Secure on HTTPS). ID regenerated at sign-in. Bound to the browser's user agent. 30-minute idle and 12-hour absolute limits. "Sign out other devices" and password change invalidate every other session. |
| Authorisation | Every route declares its permission (`perm:…`) and is checked on the server. Menus are cosmetic only. Patients use a separate portal guard and can reach only their own released data. |
| Forms | CSRF token on every POST (except the signed Paystack webhook). All output escaped with `e()`. Prepared statements for every query. |
| Headers | Content-Security-Policy with per-request script nonce, `X-Frame-Options: DENY`, `nosniff`, strict referrer, Permissions-Policy, COOP, HSTS on HTTPS, `no-store` caching. |
| Files | Uploads stored outside `public/`, type-checked by content, served only through permission checks. `.htaccess` denies `app`, `bin`, `config`, `database`, `docs`, `storage`, `tools`, `views` and the licensing server. |
| Audit | Append-only, hash-chained (HMAC) audit log of sign-ins, record access and changes, exports, consent changes, backups and MFA events. Sensitive fields are scrubbed from audit details. |
| Backups | AES-256-GCM, key from the hospital's passphrase (PBKDF2-SHA256, 310,000 iterations), per-file HKDF subkeys, authenticated chunk order and end-of-file. See `BACKUP_RESTORE.md`. |
| Updates | ECDSA P-256 signed packages, verified before installation, automatic rollback. See `UPDATES.md`. |
| Data minimisation | No analytics, advertising or third-party scripts (see `THIRD_PARTY.md`). Patient data is never sent to AI or external services by default. |

## Phase 8 test record (local XAMPP, PHP 8.2, MariaDB 10.4)

Performed against a fresh test installation, which was reset afterwards.

- **CSRF:** every new POST route (consent, privacy settings, incidents, legal pages, MFA, backups, role MFA policy, exports, unsubscribe) returned 403 without a token.
- **Access control:** a doctor account got 403 on `/privacy*`, `/system/backups`, `/roles`, the full-record export and "Back up now". It could still report an incident, which is intended. A portal session could not reach the staff export.
- **Stored XSS:** `<script>` and `<img onerror>` payloads were saved through the breach register, the record of processing, the DPO settings and consent notes. Every page rendered them escaped. The legal-page Markdown renderer escapes first and allows only `https://` links, so `javascript:` links and raw HTML stay inert.
- **Injection / traversal:** encoded `../`, null bytes and quote characters in legal slugs, ids and the unsubscribe link were rejected with 404. Direct requests for `config/env.php`, `storage/backups/`, `bin/cron.php` and `database/legal-templates/` returned 403.
- **Invalid input:** text with invalid UTF-8 is rejected with a message instead of a database error.
- **MFA:**
  - enrolment with a wrong code was refused; a correct code turned MFA on;
  - recovery codes are shown once;
  - the password alone does not sign in;
  - a code cannot be replayed, and a recovery code works only once;
  - throttling works;
  - a role requirement forces enrolment and blocks turning MFA off;
  - an administrator reset signs the user out.
- **Backups:**
  - wrong passphrase, a flipped ciphertext byte, a flipped header byte and a truncated file were all rejected;
  - a full restore removed data created after the backup and restored uploads.
- **Accessibility:** an automated check on 19 new and changed pages covered `lang`, the title, a single `<h1>`, labelled form controls, image `alt`, named buttons and links, and duplicate ids. One duplicate id was found and fixed. The sign-in page has a second `<h1>` inside the decorative hero, which is `aria-hidden`. Every page was also checked at 375 px for horizontal overflow, and none had any. No console or CSP errors.

These are functional tests by the developer, not an independent penetration test. Before go-live a hospital handling patient data should commission one.

## Hospital responsibilities

- Serve MediFlow **only over HTTPS** (HSTS is sent automatically on HTTPS).
- Require two-factor sign-in at least for administrator roles and anyone with clinical or financial access.
- Set the backup passphrase, keep it off the server, download backups regularly to a separate location, and run a restore test monthly.
- Add the cron job (`bin/cron.php`) so scheduled backups and housekeeping run.
- Keep PHP and the server patched. Apply MediFlow updates.
- Review the audit log and the breach register. Train staff to report incidents (My account → Report a data-protection incident).
- Deactivate accounts on the day a staff member leaves.

## Known limitations

- **Records saved offline stay on the device until they upload.** They are encrypted (AES-GCM, non-extractable per-user browser key), which protects them from anyone reading the browser's files directly. They are not protected from someone who can run code in MediFlow's pages in that browser profile. Only the person who wrote them is offered them, and only their sign-in uploads them. Hospitals that use shared computers should give each person their own browser profile, or turn the feature off (`records.offline_drafts` = `0`).

- MFA setup shows a setup key and an `otpauth://` link, but no QR code. Generating QR codes needs a library that has not been added yet.
- The root `.htaccess` is installation data, so updates do not change it. Installations created before v0.8.0 should add `bin` to the deny rule by hand (see `UPDATES.md`). `bin/*.php` also refuses to run outside the command line.
- Copies of the database made by the updater and the pre-restore safety copy (`storage/backups/db-*.sql.gz`) are compressed but **not encrypted**. They stay on the server, which already holds the live database. Delete them once they are no longer needed.
