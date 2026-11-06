# API and external endpoints

MediFlow is a server-rendered application and has **no public data API**. Patient data is reachable only through signed-in pages that check permissions. These are the only machine-facing endpoints.

## In each hospital installation

| Method and path | Caller | Authentication | Purpose |
|---|---|---|---|
| `POST /webhooks/paystack` | Paystack | `X-Paystack-Signature`: HMAC-SHA512 of the raw body with the hospital's Paystack secret key | Payment notifications. Unsigned or wrongly signed deliveries get **401** and are logged. Signed duplicates are acknowledged once. `charge.success` triggers a server-side **verify** call to Paystack; the payment is recorded only if Paystack confirms the exact amount and currency. Returns 500 on internal errors so Paystack retries. CSRF does not apply here; the signature replaces it. |
| `GET /payments/paystack/callback?reference=…` | Payer's browser after checkout | Reference, verified with Paystack server-side | Shows the payment result. Never trusts query parameters for amounts. |
| `GET/POST /unsubscribe/{patientId}/{signature}` | Patient (link in messages) | `signature` = first 32 hex characters of HMAC-SHA256(`"unsubscribe|"` + id, app key) | Withdraws marketing consent. GET shows a confirmation page; POST (with CSRF) records the withdrawal. |
| `GET /legal/{slug}`, `GET /cookie-settings`, `POST /consent` | Anyone | None (CSRF on POST) | Published legal pages and the cookie choice. |

| `GET/POST /portal/signup` | Prospective patient | CSRF, IP rate limit, honeypot | Self-registration: creates a new record and portal account (see SECURITY.md). |
| `GET /portal/verify/{token}`, `POST /portal/verify/resend` | Patient (email link) | 64-hex single-use token (hash stored), 48 h | Confirms the sign-up email. |
| `GET/POST /portal/forgot`, `GET/POST /portal/reset/{token}` | Patient | Single-use token, 60 min | Patient password reset by email. |
| `GET/POST /password/forgot`, `GET/POST /password/reset/{token}` | Staff | Single-use token, 60 min | Staff password reset by email. |

There are no other unauthenticated endpoints apart from the sign-in pages, the patient portal sign-in and activation, and `/branding/logo`.

## Licensing server (Web Solute)

All endpoints take `POST` with `Content-Type: application/json`, are rate-limited per IP, and accept this body:

```json
{ "installation_id": "uuid", "licence_key": "XXXX-…", "version": "0.9.0", "php": "8.2.12" }
```

| Endpoint | Success response | Errors |
|---|---|---|
| `/api/v1/licence/check` | `{"token": "<signed licence>"}` | 403 if the installation ID and key don't match a licence; 429 rate limit |
| `/api/v1/updates/check` | `{"available": true, "manifest": "<signed manifest>"}` or `{"available": false, "reason"?: "…"}` | 403 / 429 |
| `/api/v1/updates/download?version=X.Y.Z` | The package (`application/gzip`) | 403 if not entitled; 404 unknown release |

The installation verifies every token and manifest offline with its public key before using it. A package is installed only if its SHA-256 matches the signed manifest.

### Signed token format

```
base64url(canonical JSON payload) "." base64url(ECDSA P-256 / SHA-256 signature)
```

- **Licence payload:** `type: "mediflow.licence"`, `licence_id`, `licence_key`, `installation_id`, `hospital_name`, `plan`, `plan_name`, `modules`, `user_limit`, `starts_on`, `expires_on`, `grace_days`, `support_until`, `status`, `issued_at`.
- **Release manifest:** `type: "mediflow.release"`, `version`, `min_from_version`, `php_min`, `released_on`, `notes`, `filename`, `size`, `sha256`, `files`.
- **Versions:** `X.Y.Z`, optionally `-alpha.N` / `-beta.N` / `-rc.N`. Pre-release suffixes are accepted only by installations running 0.9.0 or later.
