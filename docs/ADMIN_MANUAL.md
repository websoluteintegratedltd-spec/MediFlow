# Administrator manual

For the hospital's Super Administrator and Administrators. Menu names are shown in **bold**. What each role can do is listed in `ROLES.md`.

## 1. First-day setup (in this order)

1. **Hospital settings:**
   - name, logo, address, contacts, registration number, currency, time zone, date format;
   - under **Operational settings**: patient portal on/off, prescriptions in the portal, the second-person lab verification rule, and the medicine expiry warning period.
2. **Departments** — e.g. General Outpatients, Paediatrics, Laboratory, Pharmacy.
3. **Staff:**
   - create one account per person with the right role and department; never share accounts;
   - the person receives a temporary password and must change it at first sign-in;
   - add each doctor's weekly availability on their staff profile, so booking offers free time slots.
4. **Roles & permissions:**
   - review the default roles and adjust them if your hospital works differently;
   - under **Required two-factor sign-in**, require it at least for administrators.
5. **Billing → Services:** add billable services and prices, then link the consultation fee service. Consultations, lab results and dispensed medicines are then charged automatically, and never twice.
6. **Lab test catalogue:** tests, units, reference ranges (used to flag results high or low), critical limits and prices.
7. **Medicines & stock:**
   - add medicines, then **Receive stock** with batch numbers and expiry dates;
   - dispensing always uses the batch that expires first, and never expired, quarantined or recalled batches.
8. **Payment settings** (Super Administrator only): Paystack public and secret keys. They are optional. The secret key is stored encrypted, and payments are recorded only after server-side verification.
9. **Backups:** set the passphrase, the schedule and the cron job; run a backup and a restore test. See `BACKUP_RESTORE.md`.
10. **Data protection:** DPO details, legal pages, record of processing. See `PRIVACY_CONFIG.md`.
11. **Licence:** paste the licence from Web Solute.

## 2. Everyday administration

| Task | Where |
|---|---|
| Someone joins | **Staff → New staff member** |
| Someone leaves | Staff profile → **Deactivate** on their last day. Their records and audit history are kept. |
| Suspected misuse | Staff profile → **Suspend** while it is investigated. It takes effect immediately on all devices. |
| Forgotten password | Staff profile → **Reset password**. Give the temporary password in person. |
| Lost two-factor phone | Staff profile → **Reset two-factor**, after confirming the person's identity. |
| Patient wants portal access | Patient page → **Portal → Invite**. Print the one-time activation slip (valid 72 hours). |
| Patient information request | **Information requests**, or log one from the patient page. Due dates follow your setting. |
| Data-protection incident | **Data protection → Breach register**. Any staff member can report one from **My account**. |
| Who did what | **Audit log** (filter by person, action and date). **Verify chain** proves nothing was altered or removed. |
| Reports | **Reports**: revenue by day, payments received, outstanding invoices, patient registrations, appointments by doctor, consultations by clinician, laboratory workload, medicines dispensed, inventory valuation, staff activity. CSV export needs `reports.export`. |

## 3. Good practice

- Give each person the **least access** they need. Don't use the Super Administrator account for daily work.
- Review the **Staff** list monthly and deactivate unused accounts.
- Read the **Audit log** for unusual access, such as many patient records opened outside working hours.
- **Download a backup** regularly to a location away from the server, and run a **restore test** monthly.
- Apply **Software updates** when Web Solute releases them. MediFlow backs up and rolls back automatically if anything fails.
- Keep `config/env.php` and the backup passphrase in safe, separate places.

## 4. Things MediFlow deliberately does not allow

- Deleting or silently editing signed clinical records. Use amendments, which keep the old value, who changed it and why.
- The same person entering and verifying a lab result, unless you turn that rule off in Operational settings.
- Billing the same item twice.
- Showing unverified results or clinician-only notes in the patient portal.
- Blocking clinical work because of the licence or the update service.

## 5. Getting help

See `TROUBLESHOOTING.md`. For support, contact Web Solute Integrated Ltd:
- websoluteintegratedltd@gmail.com · 09050742441 · https://websolute.com.ng/

Include the error **reference code** shown on screen, if there is one.
