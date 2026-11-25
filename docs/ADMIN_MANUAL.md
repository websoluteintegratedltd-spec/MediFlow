# Administrator manual

For the hospital's Super Administrator and Administrators. Menu names are shown in **bold**. What each role can do is listed in `ROLES.md`.

## 1. First-day setup (in this order)

1. **Hospital settings:**
   - name, logo, address, contacts, registration number, currency, time zone, date format;
   - under **Operational settings**: patient portal on/off, online patient sign-up on/off, prescriptions in the portal, the second-person lab verification rule, and the medicine expiry warning period.
2. **Email** (strongly recommended). Choose how MediFlow sends email, then click **Send test email**. With email set up:
   - patients confirm their address when they sign up;
   - patients and staff can reset forgotten passwords themselves;
   - patients who agreed to reminders get appointment, result and bill notices.

   The options are **Server mail** (works on most cPanel hosts with no set-up) or **SMTP** (a mailbox from cPanel → Email Accounts, or your email provider). Emails never contain clinical details.
3. **Departments** — e.g. General Outpatients, Paediatrics, Laboratory, Pharmacy.
4. **Staff:**
   - create one account per person with the right role and department; never share accounts;
   - the person receives a temporary password and must change it at first sign-in;
   - add each doctor's weekly availability on their staff profile, so booking offers free time slots.
5. **Roles & permissions:**
   - review the default roles and adjust them if your hospital works differently;
   - under **Required two-factor sign-in**, require it at least for administrators.
6. **Billing → Services:** add billable services and prices, then link the consultation fee service. Consultations, lab results, dispensed medicines and inpatient bed nights are then charged automatically, and never twice.
7. **Lab test catalogue:** tests, units, reference ranges (used to flag results high or low), critical limits and prices.
8. **Medicines & stock:**
   - add medicines, then **Receive stock** with batch numbers and expiry dates;
   - dispensing always uses the batch that expires first, and never expired, quarantined or recalled batches.
9. **Wards and beds** (if you admit patients):
   - create each ward with its type, whether it is mixed or single-sex, its department and its **nightly bed rate**;
   - add beds (e.g. prefix `A-` gives A-1, A-2…).
10. **Insurance / HMO** (if you accept insurance):
    - add each insurer with its default coverage percentage;
    - record a patient's cover (membership number, %, validity) on their patient page.
11. **Payment settings** (Super Administrator only): Paystack public and secret keys. They are optional. The secret key is stored encrypted, and payments are recorded only after server-side verification.
12. **Backups:** set the passphrase, the schedule and the cron job; run a backup and a restore test. See `BACKUP_RESTORE.md`.
13. **Data protection:** DPO details, legal pages, record of processing. See `PRIVACY_CONFIG.md`.
14. **Licence:** paste the licence from Web Solute. It is needed only for software updates. Everything else works without it.

## 2. How people sign in

The site's home page asks people who they are:

| Person | How |
|---|---|
| **Patients** | **Patient sign in** with their email or patient number. New patients can **Create an account** (if online sign-up is on). Patients given an activation code at the front desk use **Activate your account**. |
| **Staff**, including administrators and super administrators | **Staff sign in** with their work email. Accounts are created by an administrator; there is no public staff sign-up. |

### Patients who signed up online

Online sign-up always creates a **new, empty** patient record. It is never automatically connected to an existing record, even if the details match. Otherwise anyone who knew a patient's name and date of birth could read their history.

At the person's first visit, open their record. It shows **"Online registration — identity not yet confirmed"**, and **Patients → filter "Online sign-ups awaiting ID check"** lists them all. Check photo ID, then:
- **New patient** → **Confirm identity**, recording which ID you checked.
- **Already a patient here** → enter their existing patient number and **Link to existing record**. The portal account moves to the existing record, the requests the patient made online move with it, and the empty duplicate is archived. If the online record already holds clinical or billing entries, MediFlow refuses to merge it automatically; ask your medical records officer to review both records.

## 3. Everyday administration

| Task | Where |
|---|---|
| Someone joins | **Staff → New staff member** |
| Someone leaves | Staff profile → **Deactivate** on their last day. Their records and audit history are kept. |
| Suspected misuse | Staff profile → **Suspend** while it is investigated. It takes effect immediately on all devices. |
| Staff forgot password | With email set up, they use **Forgotten your password?** on the staff sign-in page. Otherwise: Staff profile → **Reset password**, and give the temporary password in person. |
| The only Super Administrator is locked out | On the server (SSH or cPanel Terminal): `php bin/reset-password.php their@email` prints a one-time password; add `--disable-2fa` if their phone is lost. No outside help is needed. |
| Lost two-factor phone | Staff profile → **Reset two-factor**, after confirming the person's identity. |
| Patient wants portal access | They can create an account themselves, or: Patient page → **Patient portal** section → **Give portal access**, then print the one-time activation slip (valid 72 hours). |
| Patient forgot portal password | With email set up, **Forgotten your password?** on the patient sign-in page. Otherwise issue a new activation code from their patient page. |
| Admit a patient | Patient page or consultation → **Admit**, then choose a free bed. Single-sex wards need a recorded reason to place the other sex. |
| Move or discharge | **Inpatients** → the admission. Doctors discharge with a summary, which becomes a printable discharge summary in the patient's portal. Beds go to "Being cleaned" until a nurse marks them available. |
| Letters and certificates | Patient page → **Letters & certificates**: referral letters, medical certificates, sick notes, medical reports. Issued documents can't be edited; revoke and reissue to correct one. |
| Bill an insurer | Open the issued invoice → **Claim from insurer**. The patient then owes only their share. Record the insurer's approval or rejection and their payment on the claim. **Insurance / HMO → Export claims (CSV)** produces a file to send to the insurer. |
| Records department | **Records**: case-note files, births, deaths, consent forms, incoming referrals, medico-legal records, correspondence, administrative records and your own types (**Record types**). Attach PDFs, images, Word, Excel, text or CSV files (15 MB each, 10 per record). **Save draft** keeps a record unfinished; **Save and file record** files it. Edits keep the previous version in the record's **History**. **Restricted** records are visible to the records department only. Deleting moves a record to **Trash** (with a reason) where it can be restored; only Super Administrators can delete permanently, by typing the record number. |
| Working without internet | On a records form, saving while the connection is down keeps the record on that device, encrypted, and it uploads automatically when the connection returns (see "Records offline" below). |
| Patient information request | **Information requests**, or log one from the patient page. Due dates follow your setting. |
| Data-protection incident | **Data protection → Breach register**. Any staff member can report one from **My account**. |
| Who did what | **Audit log** (filter by person, action and date). **Verify integrity** proves nothing was altered or removed. |
| Reports | **Reports**: revenue by day (by payment method, including insurance), payments received, outstanding invoices, patient registrations, appointments by doctor, consultations by clinician, laboratory workload, medicines dispensed, inventory valuation, staff activity. CSV export needs `reports.export`. |

### Records offline

- **Who:** staff who can create records (Records Officer, Super Administrator, or any role given `records.manage`). Turn it off with the setting `records.offline_drafts` = `0`.
- **Needs HTTPS.** Browsers only allow offline storage on secure sites. Without HTTPS the forms still work online.
- **How it works:**
  - while someone types, the form is kept on the device every second or so, so a dropped connection or a closed tab loses nothing;
  - **Save draft** / **Save and file record** while offline puts the record in **Saved on this device** (on the Records page and the New record form). It uploads by itself when the connection returns, or with **Upload now**;
  - the **New record** form opens without a connection once it has been opened online on that device. Other pages need a connection.
- **Safety:**
  - the copy on the device is encrypted with a key that the browser creates for that staff member and cannot export; only that person's sign-in uploads it;
  - an upload that is repeated after a broken connection never creates a second record;
  - if someone else changed the record in the meantime, the upload is stopped and marked **Changed on the server**, so nobody's changes are overwritten silently.
- **Signing out** with records still on the device shows a warning. They stay encrypted on the device and upload the next time the same person signs in there. On shared computers, anyone using the same browser profile can see that unsent records exist, but not what they contain.

## 4. Good practice

- Give each person the **least access** they need. Don't use the Super Administrator account for daily work.
- Review the **Staff** list monthly and deactivate unused accounts.
- Check the **Online sign-ups awaiting ID check** list and the **Email → Recent messages** log regularly.
- Read the **Audit log** for unusual access, such as many patient records opened outside working hours.
- **Download a backup** regularly to a location away from the server, and run a **restore test** monthly.
- Apply **Software updates** when Web Solute releases them. MediFlow backs up and rolls back automatically if anything fails.
- Keep `config/env.php` and the backup passphrase in safe, separate places.

## 5. Things MediFlow deliberately does not allow

- Deleting or silently editing signed clinical records. Use amendments, which keep the old value, who changed it and why.
- The same person entering and verifying a lab result, unless you turn that rule off in Operational settings.
- Billing the same item, or the same bed night, twice.
- Connecting an online sign-up to existing medical records without staff checking ID.
- Two open admissions for one patient, or two patients in one bed. The database itself refuses both.
- Patients paying the part of a bill that has been claimed from their insurer.
- Showing unverified results, clinician-only notes or revoked documents in the patient portal.
- Blocking clinical work because of the licence or the update service.

## 6. Getting help

See `TROUBLESHOOTING.md`. The hospital can run MediFlow on its own; Web Solute is needed only for licences and software updates. For support, contact Web Solute Integrated Ltd:
- websoluteintegratedltd@gmail.com · 09050742441 · https://websolute.com.ng/

Include the error **reference code** shown on screen, if there is one.
