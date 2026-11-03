# Licensing

MediFlow is licensed per installation by Web Solute Integrated Ltd. Licensing controls **software updates only**. It never blocks patient care, records, billing, exports or staff accounts. The full operational procedure (keys, issuing, releases) is in `UPDATES.md` §1–4; this page summarises it.

## How it works

- A licence is a **signed token** (ECDSA P-256). It names:
  - the hospital and its **installation ID**;
  - the plan, user limit, start and expiry dates, grace days, support end date and status.
- Each installation verifies the token **offline** against the public key shipped in `config/licence_public.pem`. No connection to Web Solute is needed to use the software.
- A licence issued for another installation ID is rejected, so licences can't be copied between hospitals.
- **Online check (optional):** an administrator clicks "Check online" or "Check for updates". MediFlow then sends only the installation ID, the licence key, the MediFlow version and the PHP version. The exact payload is shown on the Licence page, and no patient, staff or hospital records are ever sent.

## Licence states

| State | Meaning | Effect |
|---|---|---|
| Active | Within the licence period | Updates allowed |
| Expiring | Fewer than 30 days left | Updates allowed; a notice is shown to administrators |
| Grace | Expired, within the grace period (default 30 days) | Updates allowed; renewal notice |
| Expired | Past the grace period | **Updates paused**; everything else works |
| Suspended | Suspended by Web Solute | **Updates paused**; everything else works |
| Not configured / no licence / invalid | No public key, no licence, or a bad token | Updates unavailable; everything else works |

The plan's **user limit** is checked only when creating or re-activating staff accounts. Existing accounts are never disabled because of it.

## Web Solute: one-time setup

1. Generate the signing key pair once, on a trusted machine:
   ```
   php tools/keygen.php --private=/secure/mediflow-signing.pem --public=config/licence_public.pem
   ```
   - Commit `config/licence_public.pem`. It must be in every release.
   - Keep the private key offline, backed up and passphrase-protected. Whoever holds it can issue licences and push updates to every hospital.
2. Deploy the licensing server (`licensing-server/README.md`) on Web Solute hosting. It holds plans, licences (keys stored as hashes), releases and check-in logs. It never holds patient data.

## Issuing a licence

1. The hospital sends its **installation ID**, shown on its Licence page.
2. In the licensing console, create the licence (plan, dates, grace, support end).
3. Give the hospital the licence key, or the signed token for offline installation. They paste it on the Licence page.

## API

See `API.md` for the licensing server endpoints.
