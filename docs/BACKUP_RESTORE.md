# Backups and restore

## What a backup contains

One encrypted file `storage/backups/mediflow-backup-YYYYMMDD-HHMMSS-<id>.mfbak` holding:

- `database.sql.gz` — every table. It uses plain SQL with one statement per line, so it can also be imported with the `mysql` client.
- `uploads/…` — every uploaded patient document and the hospital logo.
- `config/env.php` — database credentials, the installation key and the installation ID.
- `manifest.json` — the MediFlow version, the installation ID, the table and row counts, and a SHA-256 hash of every file.

## Encryption

- **Cipher:** AES-256-GCM in 1 MiB chunks.
- **Key:** derived from the hospital's backup passphrase with PBKDF2-SHA256 (310,000 iterations, random salt). Each file then gets its own key via HKDF.
- **Tamper detection:** every chunk is authenticated together with the file header, its position and an end-of-file flag. Any edit, re-ordering or truncation is detected.
- **Unattended backups:** MediFlow stores the derived key encrypted with the installation's app key, so scheduled backups can run without a person present.
  - A copied `.mfbak` file is useless without the passphrase.
  - Restoring on a new server needs the passphrase.
- **Lost passphrase:** it cannot be recovered by MediFlow or Web Solute. Keep it in two safe places away from the server.
- **Changing the passphrase:** affects new backups only. Keep the old passphrase as long as you keep backups made with it.

## Setting up (Backups page, permission `backups.manage`)

1. Set the backup passphrase. It needs at least 12 characters, with upper- and lower-case letters and a number. A short sentence works well.
2. Choose the schedule (default: daily) and how many backups to keep on the server (default: 14). Older files are deleted automatically; their history rows remain.
3. Add the cron job in cPanel → Cron Jobs, every 15 minutes:
   ```
   */15 * * * * php /home/USER/path-to-mediflow/bin/cron.php >/dev/null 2>&1
   ```
   The Backups page shows when the scheduler last ran. `cron.php` also runs retention housekeeping once a day.
4. Click **Back up now**, then **Run restore test** with the passphrase.
5. **Download** a backup (your account password is required; downloads are audited). Store it off the server, e.g. on an encrypted drive kept elsewhere.

## Restore test (monthly)

On the Backups page, run **Run restore test** on a backup. The test:

- checks the file's checksum;
- decrypts every block;
- unpacks the archive and checks every file against the manifest;
- confirms the SQL dump is complete.

If you enter the passphrase, it also proves the passphrase opens the file. Results are recorded on the backup and in the audit log.

## Restoring (command line only)

Restores replace live data, so they cannot be started from the browser. Use SSH or cPanel's Terminal. You can type the passphrase at the prompt, or set it in `MEDIFLOW_BACKUP_PASSPHRASE`.

```
php bin/restore.php inspect  storage/backups/<file>.mfbak            # verify only, changes nothing
php bin/restore.php extract  <file>.mfbak /home/USER/restore-check    # decrypt + unpack to a folder
php bin/restore.php restore  <file>.mfbak --with-uploads              # replace the live database (+ documents)
```

`restore` does the following:

1. It decrypts and verifies the whole file before touching anything.
2. It refuses backups made by a **newer** MediFlow version.
3. It asks you to type `RESTORE`.
4. It saves a safety copy of the current database (`storage/backups/db-pre-restore-*.sql.gz`, unencrypted — delete it when satisfied).
5. It restores the database and, with `--with-uploads`, the documents.
6. It never overwrites `config/env.php`. The backup's copy is written to `config/env.php.from-backup`.

### Restoring onto a new server (disaster recovery)

1. Upload the same or a newer MediFlow version and install it normally into an empty database. Any hospital name or admin will do; it is about to be replaced.
2. Upload the `.mfbak` file, then run `php bin/restore.php restore <file> --with-uploads`.
3. Open `config/env.php.from-backup`. Copy its `app.key` and `installation_id` into `config/env.php`, keeping the new server's database credentials, then delete the `.from-backup` file. Without the original app key:
   - encrypted settings (such as Paystack keys and the stored backup key) cannot be read;
   - the audit chain cannot be verified.
4. Sign in, open **Backups**, and set the passphrase again so scheduled backups resume.
5. If the backup was made with an older version, open `/system/update` to apply database updates.
6. Re-check the licence and the cron job, then run a new backup.

### Without MediFlow

`extract` writes `database.sql.gz`. It is ordinary MySQL SQL:

```
gunzip -c database.sql.gz | mysql -u USER -p DBNAME
```
