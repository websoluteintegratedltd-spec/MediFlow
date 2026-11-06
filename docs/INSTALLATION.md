# MediFlow — Installation and cPanel deployment guide

One copy of MediFlow serves **one hospital**, with its own database, configuration, installation ID, keys and backups. Never point two hospitals at the same database.

## 1. Hosting requirements

### Minimum

| Item | Requirement |
|---|---|
| PHP | 8.2 or newer (cPanel → **MultiPHP Manager** / **Select PHP Version**) |
| PHP extensions (required) | pdo, pdo_mysql, openssl, mbstring, json, fileinfo, session, ctype, filter, zlib |
| PHP extensions (recommended) | gd (logo re-encoding), curl (online licence/update checks and Paystack) |
| Database | MySQL 8.0+ or MariaDB 10.4+ |
| Web server | Apache (or LiteSpeed) with `mod_rewrite` and `.htaccess` honoured (`AllowOverride All`) |
| HTTPS | An SSL certificate. **Required before any real patient data is entered.** |
| PHP settings | `upload_max_filesize` and `post_max_size` ≥ 16M, `memory_limit` ≥ 256M, `max_execution_time` ≥ 120 (updates and backups) |
| Cron | One cron job every 15 minutes (scheduled backups and housekeeping). Optional but strongly recommended. |
| Not needed | Composer, Node.js, Redis, SSH (SSH or cPanel Terminal is only needed to **restore** a backup) |

The installer checks all of this (**hosting compatibility check**) before it will install.

### Sizing guidance

MediFlow was load-tested locally with **20,000 patients, 60,000 appointments, 40,000 invoices and 200,000 audit entries**. Every main page answered in 0.1–0.45 s (see `docs/RELEASE_CHECKLIST.md`). Real performance depends on the host. As a guide:

- **Small clinic** (a few staff signed in at once, up to tens of thousands of patients): good-quality shared cPanel hosting with PHP 8.2+, an SSD, at least 1 GB RAM for PHP and daily host backups.
- **Hospital** (dozens of concurrent staff, many documents): a cPanel VPS or dedicated server with at least 2 vCPU and 4 GB RAM, room to grow storage for documents and backups, and server monitoring.
- **Large hospital or many concurrent users:** assess the expected concurrent users, database size and document volume with your host before choosing a plan. Do not use low-resource shared hosting.

Storage grows mainly with uploaded documents and backups. Each backup is about the size of the database plus all documents, and the default is to keep 14.

## 2. Create the database (cPanel → MySQL® Databases)

1. Create a database, e.g. `cpuser_mediflow`.
2. Create a database user with a long, unique password.
3. **Add User To Database** → tick **ALL PRIVILEGES**.

## 3. Upload the files

The install package is `mediflow-<version>-install.tar.gz` (a `.zip` may also be provided). It has a top-level `mediflow/` folder.

1. cPanel → **File Manager** → open `public_html` (for `https://yourhospital.com/mediflow`) or a subdomain's folder.
2. **Upload** the package, then right-click it → **Extract**.
3. The site will be at `…/mediflow`. To serve it at the domain root instead, move the **contents** of `mediflow/`, including the hidden `.htaccess`, up one level.
4. In File Manager → **Settings**, tick **Show Hidden Files** and confirm `.htaccess` exists in the MediFlow folder and in `config/` and `storage/`.
5. Permissions: folders `755`, files `644`. PHP must be able to write to `config/` and `storage/` (and its sub-folders). On cPanel with suPHP or PHP-FPM this is the default.
6. Delete the uploaded package file.

## 4. Run the installer

1. Visit `https://yourhospital.com/mediflow`. You are taken to `/install`.
2. Read the **hosting compatibility check**. Every *Fail* must be fixed; read every *Warning*. **Private folders protected** must pass, because it proves `config/` and `storage/` cannot be downloaded.
3. Open `storage/install-key.php` in File Manager and copy the key on the `KEY:` line into the installer. This stops anyone else from claiming a freshly uploaded copy.
4. Enter:
   - the database details (host is usually `localhost`);
   - the hospital profile (name, logo, address, contacts, currency, time zone, date format);
   - the **Super Administrator** account.
5. Click **Install MediFlow**.

The installer:
- creates all tables and seeds the default roles and permissions;
- generates a unique **installation ID** and **application key** in `config/env.php`;
- creates the administrator and writes `storage/installed.lock`;
- deletes the installer key.

After that, every `/install` URL returns 404.

## 5. Immediately after installing

1. **HTTPS:**
   - cPanel → **SSL/TLS Status** → run **AutoSSL**;
   - then uncomment the HTTPS redirect lines at the top of MediFlow's `.htaccess`;
   - check that `http://` redirects to `https://`.
2. **Keep `config/env.php` safe:** download a copy and store it securely offline. It holds the database password and the application key. Encrypted settings, the audit-log integrity check and the stored backup key depend on that key.
3. **Backups** (Backups page):
   - set the backup passphrase and keep it in two safe places away from the server;
   - add the cron job in cPanel → **Cron Jobs**, every 15 minutes (the Backups page shows the exact line):
     ```
     */15 * * * * php /home/CPANELUSER/public_html/mediflow/bin/cron.php >/dev/null 2>&1
     ```
     If `php` is not found, use the full path your host gives (e.g. `/usr/local/bin/php` or `/opt/cpanel/ea-php82/root/usr/bin/php`);
   - click **Back up now**, then **Run restore test** with the passphrase;
   - see `BACKUP_RESTORE.md`.
4. **Email** (Hospital settings → **Email**): choose **Server mail** or **SMTP**, then send a test message. This enables patient sign-up confirmation, self-service password resets and appointment emails. MediFlow works without it, but resets then go through the front desk.
5. **Security** (Roles & permissions):
   - require two-factor sign-in at least for administrators;
   - create staff accounts with the least access they need.
6. **Hospital setup:**
   - departments, staff schedules, billable services (link the consultation fee), the lab test catalogue, medicines and stock, wards and beds, and insurers;
   - Paystack keys (optional, Super Administrator only).
7. **Data protection:** work through `PRIVACY_CONFIG.md` and publish the legal pages after your DPO or lawyer has reviewed them.
8. **Licence:** enter the licence from Web Solute (Licence page). Clinical work never depends on it; it only enables software updates.
9. **Server hardening:** ask your host for `expose_php = Off` and `ServerTokens Prod`. Optionally move `storage/` outside `public_html` and set `'paths' => ['storage' => '/home/CPANELUSER/mediflow-storage']` in `config/env.php`.

## 6. Updating

Use **Software updates** in MediFlow. It takes verified backups, installs the signed package, migrates the database and rolls back automatically on failure. See `UPDATES.md`. Do **not** update by uploading files over an existing installation.

## 7. Moving to a new server

1. Install the same MediFlow version on the new server, using a new empty database.
2. Restore your latest backup with `bin/restore.php`.
3. Copy the original `app.key` and `installation_id` into the new `config/env.php`.

See `BACKUP_RESTORE.md` → "Restoring onto a new server".

## 8. Reinstalling (test environments only)

Delete `config/env.php` and `storage/installed.lock`, and use a new, empty database. **Never do this on a live hospital installation.**

Problems? See `TROUBLESHOOTING.md`.
