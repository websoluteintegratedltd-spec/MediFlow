# Troubleshooting

When MediFlow shows an error page with a **reference code**, find that code in `storage/logs/php-error-YYYY-MM.log`. The log line has the technical detail; the page never shows it to users. Include the code when contacting Web Solute support.

## Installation

| Symptom | Cause and fix |
|---|---|
| 404 on every page, or the installer never loads | `mod_rewrite` is off, or the hidden `.htaccess` files were not uploaded or extracted. Show hidden files in File Manager and re-extract. |
| "Private folders protected: **Fail**" | The server ignores `.htaccess`. Ask the host to enable `AllowOverride All`, or move `storage/` outside the web root (see INSTALLATION §5). Do not continue until it passes. |
| A required PHP extension shows *Missing* | Enable it in cPanel → **Select PHP Version → Extensions**, or ask the host. |
| "Not writable: /config" or "/storage" | Set folders to `755` (or `775` if the host runs PHP as a different user). Never use `777`. |
| "Access denied" at the database step | Wrong user or password, or the user was not added to the database with **ALL PRIVILEGES**. |
| Installation or update fails with "Migration … failed: … Duplicate column" / "already exists" | An earlier attempt stopped part-way (database structure changes can't be undone automatically). From 0.10.1 MediFlow resumes such migrations: upload the current files and run the installer or update again. The real cause of the first failure is in `storage/logs/php-error-*.log`. |
| "This database already contains a MediFlow installation" | Use an empty database. The installer never overwrites hospital data. |
| "That installer key is not correct" | Copy the key from the `KEY:` line of `storage/install-key.php` again. A new key is made if that file is deleted. |

## Signing in

| Symptom | Cause and fix |
|---|---|
| "Your form expired" | The session timed out (30 minutes idle) or the browser blocks cookies. Reload the page and try again. |
| "Too many sign-in attempts" | A temporary lockout after repeated failures. It clears after 15 minutes; it is never permanent. |
| Signed out unexpectedly | Someone used "Sign out other devices" or changed the password, an administrator deactivated the account, or the 12-hour maximum session ended. |
| Forgot password | With email configured, use **Forgotten your password?** on the sign-in page. Otherwise an administrator resets it. |
| The only Super Administrator is locked out | On the server: `php bin/reset-password.php their@email` (add `--disable-2fa` if the phone is lost). It prints a one-time password. |
| Lost two-factor phone | Use a recovery code. Without one, an administrator with staff management rights resets two-factor sign-in on the staff profile, after confirming identity. |
| A Super Administrator is locked out of everything | Another Super Administrator can reset the password. If there is none, contact Web Solute support. Never edit the database by hand. |

## Daily use

| Symptom | Cause and fix |
|---|---|
| A menu item is missing | The role does not have the permission. A Super Administrator can change roles under **Roles & permissions**. |
| "You do not have permission" (403) | As above. The access attempt is recorded in the audit log. |
| Cannot verify a lab result | The person who entered a result cannot verify it. A second authorised person must. |
| A prescription stays in the pharmacy queue | Not every line has been dispensed in full. Dispense the rest, or tick "This completes the prescription". |
| "Saved on this device" never appears / records form does not open offline | Offline drafts need HTTPS (or `localhost`) and a current browser, and the **New record** form must have been opened online on that device once. Check that `records.offline_drafts` is `1`. |
| A record saved offline shows "Needs attention" or "Changed on the server" | **Open** it from **Saved on this device**: the reason is shown above the form (for example an unknown patient number). Fix it and save again. "Changed on the server" means someone edited the record meanwhile: compare with the current record before saving, because saving replaces their version (the old one stays in the record's History). |
| Records saved offline do not upload | The person who wrote them must be signed in on that device. "Sign in again to upload" in the panel means the session ended; sign in and they upload within a minute, or press **Upload now**. |
| Uploads fail | The file is larger than `upload_max_filesize` / `post_max_size`, or it is not an allowed type. |
| Times look wrong | Check the hospital time zone in **Hospital settings**. Times are stored in UTC and shown in that zone. |
| Paystack button missing | Paystack is not enabled or configured (Super Administrator → Payment settings), or the currency is not supported. |
| A Paystack payment was made but is not recorded | On the invoice, click **Check status** next to the pending online payment. MediFlow records it only after Paystack confirms the exact amount and currency. Amount mismatches are never recorded automatically. |

## Backups and scheduler

| Symptom | Cause and fix |
|---|---|
| "Scheduler last ran: never" | The cron job is missing or the PHP path is wrong. Copy the exact line from the Backups page; try the full PHP path from your host. |
| Backup **Failed** | Read the error on the Backups page and in the log. The usual causes are disk space and `max_execution_time`. |
| "Wrong passphrase, or the backup is damaged" | The wrong passphrase, or a file changed or copied incompletely (e.g. by FTP in ASCII mode; use binary). |
| "The stored backup key cannot be read" | `app.key` in `config/env.php` changed. Set the backup passphrase again. |

## Updates and licence

| Symptom | Cause and fix |
|---|---|
| "Licence allows updates: no" | The licence is missing, expired beyond grace, or suspended. Contact Web Solute. Clinical work is not affected. |
| "Signature invalid" / "manifest is malformed" | The package or manifest was not issued by Web Solute, or was altered. Download it again. |
| An update failed | MediFlow rolled back automatically and is running the previous version. Read the update log on the Software updates page and contact Web Solute support. If the log reports a rollback error, follow `UPDATES.md` §7. |
| Site stuck in maintenance | Only possible if the server was killed mid-update. Follow `UPDATES.md` §7 (manual recovery). |

## Patients, email, inpatients and insurance

| Symptom | Cause and fix |
|---|---|
| "Online registration is not available" | Online sign-up is off: **Hospital settings → Operational settings**. |
| A patient can't sign in after signing up | They haven't opened the confirmation email yet. The sign-in page offers **Send a new confirmation link**. Check **Email → Recent messages** for delivery errors. |
| "Forgotten password" says online reset isn't available | Email is not set up. Set it up under **Email**, or issue a new activation code from the patient's page. |
| Test email fails with "PHP mail() returned false" | The server doesn't send mail for PHP. Use **SMTP** with a mailbox from cPanel → Email Accounts (host `mail.yourdomain`, port 587, STARTTLS). |
| Emails land in spam | Use an address on your own domain as the sender, and ask your host to set up SPF and DKIM for it. |
| A patient appears twice after signing up online | Expected until the front desk checks ID: open the online record and **Link to existing record**. |
| "This patient is already admitted" | Open the existing admission from the patient page; discharge or move them there. |
| A bed can't be chosen | Only **Available** beds can take a patient. On the ward board, mark cleaned beds **available**. |
| Bed nights not appearing on the bill | They are billed each night by the scheduler (cron), at bed moves and at discharge. Check that the cron job runs (Backups page → "Scheduler last ran") and that the ward has a nightly rate. |
| "Claim from insurer" is missing on an invoice | The invoice must be issued, the patient must have **active** cover today (patient page → Insurance), and some balance must be unclaimed. |
| Patient can't pay the full invoice | The part claimed from the insurer isn't theirs to pay. If the insurer rejects the claim, record the rejection and the amount returns to the patient. |
