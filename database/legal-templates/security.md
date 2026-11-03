## How this system protects information
This statement describes the security features of the MediFlow software used by {{hospital_name}}. [Add your organisational measures — staff training, physical security, hosting provider certifications — and review it with your IT lead.]

## Access control
- Every staff member has a personal account and a role. The server checks the role's permissions for every page and action.
- Passwords are stored with Argon2id hashing. Repeated failed sign-ins are temporarily locked out.
- Optional two-factor sign-in with authenticator-app codes. [State which roles must use it.]
- Patients use a separate portal account that can see only their own released information.

## Records and audit
- An append-only, tamper-evident audit log records sign-ins, record access and changes.
- Clinical records are never silently edited or deleted; corrections are recorded as amendments.

## Data in transit and at rest
- The system should be served only over HTTPS. [Confirm HTTPS is enforced on this installation.]
- Uploaded documents are stored outside the public web folder and served only to authorised staff.
- Payment card details are handled by Paystack and are never stored.
- Backups are encrypted with AES-256-GCM using a key derived from a passphrase held by the hospital. [State backup frequency and off-site storage arrangements.]

## Software integrity
Software updates are digitally signed by {{vendor}} and verified before installation, with automatic rollback if an update fails.

## Reporting a concern
Contact {{dpo_name}} at {{dpo_email}}.
