# MediFlow Licensing & Update Service (Web Solute Integrated Ltd)

A small, separate PHP application on **Web Solute's own hosting**. Do **not** ship this folder to hospitals; hospital packages never include it, and `tools/build-release.php` packages only release folders.

It stores commercial data only: plans, licences, releases and check-ins. It never receives patient data. Installations send `installation_id`, `licence_key`, `version` and `php`.

## Deploy (cPanel)

1. Create a subdomain, e.g. `licensing.<your-domain>`, with HTTPS (AutoSSL). Point its document root at `licensing-server/public`. If you can't change the document root, upload `public/` into the subdomain folder and keep `src/`, `views/`, `config/`, `tools/` **one level above it**.
2. Create a MySQL database and user. Import `schema.sql`.
3. Copy `config/config.example.php` to `config/config.php` and fill in:
   - the database credentials;
   - the signing key path and passphrase: the private key from MediFlow's `tools/keygen.php`, stored outside `public_html` with permissions 600;
   - the `release_dir` folder (outside `public_html`).
4. Create a console user:
   ```
   php tools/create-admin.php "Full Name" you@<your-domain>
   ```
5. Sign in at `https://licensing.<your-domain>/login`.
6. Review **Plans**. The seeded prices are the initial suggestions (Starter ₦20,000, Professional ₦45,000, Hospital ₦80,000 per month; Enterprise by quotation). The modules, user limits and support levels are placeholders to edit before selling.

## API (used by MediFlow installations)

All endpoints take `POST` with a JSON body of the four metadata fields, and are rate-limited per IP.

| Endpoint | Returns |
|---|---|
| `/api/v1/licence/check` | `{token}`: the signed licence |
| `/api/v1/updates/check` | `{available, manifest}`: the newest published release the installation may install (respects `min_from_version` and update entitlement) |
| `/api/v1/updates/download?version=X.Y.Z` | the package (`application/gzip`) |

## Security notes

- **Licence keys** are shown once at issue and stored only as SHA-256 hashes.
- **Console:** Argon2id passwords, CSRF tokens, `SameSite=Strict` session cookies, 1-hour idle timeout, login rate limit, and an `admin_log` of every change.
- **Signing key:** whoever holds it can issue licences and push updates to every hospital. Keep it offline-backed-up and passphrase-protected. Rotate it only together with a MediFlow release that ships the new public key.
- **Suspension or expiry** only stops updates for a hospital. MediFlow never locks a hospital out of its own patient records.
