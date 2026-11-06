# Configuring data protection

MediFlow gives the hospital tools for its data-protection duties, for example under the Nigeria Data Protection Act 2023. The hospital, as data controller, remains responsible for its decisions. Have the items below reviewed by your Data Protection Officer (DPO) or a lawyer. **Nothing in MediFlow certifies compliance.**

## Go-live checklist (Data protection, permission `privacy.manage`)

1. **Settings** (`/privacy`):
   - the DPO name and email;
   - the days to answer information requests;
   - the breach-notification hours used for the countdown;
   - the retention values.
   Defaults are placeholders: confirm every number with your DPO.
2. **Legal pages** (`/privacy/legal`): Privacy Policy, Terms of Service, Refund and Cancellation Policy, Cookie Policy, Acceptable Use Policy, Data Processing Agreement, Security and Data Protection Statement.
   - The templates describe how MediFlow works and mark the hospital's decisions as **[bracketed items]**. Complete every one.
   - A page cannot be published while it still contains the "DRAFT TEMPLATE" notice.
   - Published pages appear in the footer of every screen, including the patient portal.
   - Placeholders such as `{{hospital_name}}` and `{{dpo_email}}` are filled from settings when the page is shown.
   - Every save is versioned and audited.
3. **Record of processing activities** (`/privacy/processing`):
   - review the four draft entries (patient care, billing, staff accounts and audit, licensing);
   - add your own activities (e.g. CCTV, HR, insurance claims);
   - mark each one reviewed.
4. **Two-factor sign-in:** require it for administrator roles and other sensitive roles under Roles & permissions.
5. **Backups:** set the passphrase and the cron job (see `BACKUP_RESTORE.md`).

## Day-to-day features

- **Information requests** (`/privacy/requests`):
  - Patients ask through the portal; staff log requests made in person, by phone or by letter.
  - Each request has a due date; overdue requests are highlighted on the Data protection page.
- **Access and portability:**
  - Patients can download what the portal shows them (JSON) from **My details**.
  - Staff with `privacy.manage` **and** `clinical.view` can export the complete record from the patient's page after verifying identity. A reason or request reference is required and is audited.
- **Correction:** demographic errors are corrected on the patient record. Clinical entries are never overwritten; use the clinical amendment process.
- **Deletion:** medical records are subject to legal retention. Refuse with the reason where they must be kept. MediFlow never deletes clinical records automatically.
- **Consent** (optional uses only — care is not consent-based):
  - "Appointment and result reminders" and "Health promotions and hospital news".
  - Staff record the patient's choice and how it was given (in person, paper form, phone); patients change it in the portal.
  - Every change is kept as a dated ledger entry.
  - The signed unsubscribe link `/unsubscribe/{id}/{signature}` (`Consents::unsubscribeUrl()`) withdraws marketing consent without signing in. Include it in any future promotional messages.
- **Breach register** (`/privacy/breaches`):
  - Any staff member can report an incident from **My account**.
  - The privacy team records the assessment, risk, people affected, actions, and the dates the regulator and affected people were told.
  - A countdown shows the notification deadline (confirm the legal deadline with your DPO).
  - An incident cannot be closed without recording the actions taken.
- **Retention** (`/privacy/retention`):
  - Housekeeping deletes only short-lived operational data: rate-limit counters, expired sessions and password-reset tokens, old read portal notifications, old payment-webhook and licence-check logs, and old update packages.
  - It runs daily from the cron job and can be run by hand.
  - A review list shows patients inactive beyond the review period, so a person can decide what to do. Nothing is deleted.
- **Cookies:**
  - MediFlow uses one session cookie and one `mf_consent` cookie (both strictly necessary).
  - With consent, it also keeps display preferences (theme, collapsed menu) in the browser's local storage.
  - The banner offers Accept all, Reject non-essential and Customise. Rejecting removes stored preferences.
  - There are no analytics or tracking cookies.

## Online sign-up and email (0.10.0)

- **Data collected** at online sign-up: name, sex, date of birth, mobile phone, email and password (hashed). The person confirms the details are theirs (or that they're a parent or guardian) and that they've seen the privacy policy, which is linked if published. Add patient self-registration to your record of processing.
- **Identity:** online records are flagged until staff check photo ID; the ID type checked is recorded in the audit log.
- **Emails** never include clinical content. Appointment, result-ready, bill and document notices are sent only to patients who agreed to **reminders**; every email says how to opt out. Account emails (confirmation, password reset) are always sent because they're needed for the account.
- The **Email → Recent messages** log stores recipient, type, subject and outcome, never the message body.
- **Clinical documents** (letters, certificates, discharge summaries) appear in the portal only when the clinician ticks "make available to the patient". Revoked documents disappear from the portal immediately.
