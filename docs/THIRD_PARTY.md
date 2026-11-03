# Third-party code and external connections

Reviewed for v0.8.0 by searching the code for external hosts and outbound HTTP calls.

## Libraries and SDKs

None. MediFlow has no Composer or npm dependencies, no CDN scripts or styles, no web fonts, no analytics, no advertising and no error-reporting services. Every script, style and icon is served from the installation itself. The CSP (`default-src 'self'`) enforces this in the browser.

## Outbound connections

MediFlow connects to other servers **only** in these cases:

| Destination | When | Data sent |
|---|---|---|
| Paystack (`api.paystack.co`, browser redirect to `checkout.paystack.com`) | Only when the hospital has entered Paystack keys and a cashier or patient starts an online payment. | Payer email, amount, currency, payment reference, invoice number, the first 8 characters of the installation ID. **No clinical data.** Card details go directly to Paystack and never pass through MediFlow. |
| Web Solute licensing server (URL configurable on the Licence page) | Only when an administrator clicks "Check online" / "Check for updates", or downloads an update. | Installation ID, licence key, MediFlow version, PHP version (shown on the Licence page). **No patient, staff or hospital records.** |
| The installation itself | Installer hosting check, and the update health check. | A request to its own URL. |

The hospital is the controller of all patient data. Paystack acts as a payment processor. Web Solute receives no personal data through the software unless the hospital separately engages it for hosting or support. That arrangement belongs in the Data Processing Agreement.

## Adding a service in future

Any new integration (SMS, email, AI, cloud storage) must:

- be off by default;
- send the minimum data;
- be documented here and in the hospital's record of processing;
- never send patient data to an AI service without an explicit hospital setting and a legal basis.
