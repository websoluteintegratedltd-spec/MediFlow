# MediFlow — Installation Guide (cPanel)

## 1. Before you start

- A cPanel account with PHP 8.2+ (select it in **MultiPHP Manager** or **Select PHP Version**).
- MySQL 8.0+ or MariaDB 10.4+.
- An SSL certificate (cPanel → **SSL/TLS Status** → run AutoSSL). Patient data must never travel over plain HTTP.
- The MediFlow release package (ZIP) from Web Solute Integrated Ltd.

Recommended PHP settings: `upload_max_filesize` and `post_max_size` ≥ 16M, `memory_limit` ≥ 256M.
Enable extensions: pdo_mysql, openssl, mbstring, fileinfo, gd, curl (zip recommended).

## 2. Create the database

1. cPanel → **MySQL® Databases** → create a database (e.g. `cpuser_mediflow`).
2. Create a database user with a strong, unique password.
3. **Add User To Database** → tick **ALL PRIVILEGES**.

Each hospital must have its own database. Never point two installations at the same database.

## 3. Upload the files

1. cPanel → **File Manager** → `public_html` (or a sub-folder such as `public_html/mediflow`).
2. Upload and extract the ZIP. Make sure the hidden `.htaccess` files were extracted (File Manager → Settings → Show hidden files).
3. Permissions: folders `755`, files `644`. `config/` and `storage/` (and its sub-folders) must be writable by PHP.

## 4. Run the installer

1. Visit `https://yourhospital.com/mediflow` — you are redirected to `/install`.
2. Review the **hosting compatibility check**. Fix every *Fail*; read every *Warning*.
   "Private folders protected" must pass — it proves `/storage` and `/config` cannot be downloaded.
3. Open `storage/install-key.php` in File Manager, copy the key on the `KEY:` line and paste it into the installer.
   (This stops anyone else from installing a freshly uploaded copy before you.)
4. Enter the database details, the hospital profile (name, logo, address, contact, currency, time zone, date format)
   and the Super Administrator account.
5. Review and click **Install MediFlow**.

The installer then: creates the tables, seeds roles and permissions, generates a unique **installation ID** and
**application key** in `config/env.php`, creates the administrator, writes `storage/installed.lock`, and deletes the
installer key. All `/install` URLs return 404 from then on.

## 5. After installation

- Download a copy of `config/env.php` and store it securely offline. It contains the database password and the
  application key (the audit log's integrity check depends on that key).
- Uncomment the HTTPS redirect at the top of the root `.htaccess` once SSL works.
- Ask your host to set `ServerTokens Prod` / `expose_php = Off` so the `Server` header does not reveal versions
  (this is server-level and cannot be changed from `.htaccess` on most shared hosts).
- Optional: move `storage/` outside `public_html` and set `'paths' => ['storage' => '/home/cpuser/mediflow-storage']` in `config/env.php`.

## Troubleshooting

| Symptom | Fix |
|---|---|
| 404 on every page / installer never loads | `mod_rewrite` or `.htaccess` disabled; confirm hidden `.htaccess` files were uploaded. |
| "Private folders protected: Fail" | Server ignores `.htaccess` — ask host to enable `AllowOverride All`, or move `storage/` outside the web root. |
| "Access denied" on database step | Wrong user/password, or the user is not added to the database with ALL PRIVILEGES. |
| "This database already contains a MediFlow installation" | Use an empty database. The installer never overwrites existing hospital data. |
| "Your form expired" | Session timed out or cookies blocked — refresh the page and try again. |
| Error page with a reference code | Look for that code in `storage/logs/php-error-YYYY-MM.log`. |

## Reinstalling (test environments only)

Delete `config/env.php` and `storage/installed.lock`, and use a new empty database.
**Never do this on a live hospital installation** — data stays in the old database but the app will no longer point to it.
