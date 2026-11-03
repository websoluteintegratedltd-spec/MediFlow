-- MediFlow 0002 — default roles and permission catalogue.
-- Permissions for later modules are seeded now so role design is reviewed once, up front.

INSERT IGNORE INTO roles (slug, name, description, is_system, is_staff, created_at, updated_at) VALUES
('super_admin',     'Hospital Super Administrator', 'Full control of this installation, including roles, backups and updates.', 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('admin',           'Hospital Administrator',       'Manages staff, departments and hospital settings.',                       1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('doctor',          'Doctor',                       'Clinical care: consultations, diagnoses, prescriptions, lab requests.',     1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('nurse',           'Nurse',                        'Vital signs, nursing notes and patient flow.',                             1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('receptionist',    'Receptionist',                 'Patient registration and appointments. No clinical record access.',       1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('lab',             'Laboratory Personnel',         'Processes laboratory requests and enters results.',                        1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('pharmacist',      'Pharmacist',                   'Dispenses prescriptions and manages pharmacy stock.',                      1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('accountant',      'Accountant / Cashier',         'Billing and payments. No clinical notes access.',                          1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('records_officer', 'Medical Records Officer',      'Maintains patient records, retention and information requests.',          1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('patient',         'Patient',                      'Patient portal access to own authorised information only.',               1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP());

INSERT IGNORE INTO permissions (slug, module, description) VALUES
('dashboard.view',        'dashboard',   'View the dashboard'),
('patients.view',         'patients',    'View patient demographics'),
('patients.create',       'patients',    'Register patients'),
('patients.edit',         'patients',    'Edit patient demographics'),
('patients.archive',      'patients',    'Archive patient records'),
('patients.documents',    'patients',    'Upload and view patient documents'),
('appointments.view',     'appointments','View appointments'),
('appointments.manage',   'appointments','Create, reschedule and cancel appointments'),
('clinical.view',         'clinical',    'View clinical records'),
('clinical.write',        'clinical',    'Create consultations, notes, diagnoses and treatment plans'),
('clinical.amend',        'clinical',    'Amend completed clinical records (traceable)'),
('clinical.prescribe',    'clinical',    'Issue prescriptions'),
('vitals.record',         'clinical',    'Record vital signs'),
('lab.view',              'laboratory',  'View laboratory orders and results'),
('lab.request',           'laboratory',  'Request laboratory tests'),
('lab.process',           'laboratory',  'Collect samples and enter results'),
('lab.verify',            'laboratory',  'Verify and approve laboratory results'),
('lab.catalogue',         'laboratory',  'Manage the laboratory test catalogue'),
('pharmacy.view',         'pharmacy',    'View pharmacy and prescriptions queue'),
('pharmacy.dispense',     'pharmacy',    'Dispense medicines'),
('inventory.manage',      'pharmacy',    'Manage stock, suppliers and purchases'),
('billing.view',          'billing',     'View invoices and payments'),
('billing.manage',        'billing',     'Create and edit invoices'),
('billing.discount',      'billing',     'Authorise discounts'),
('payments.record',       'billing',     'Record and reconcile payments'),
('reports.view',          'reports',     'View reports'),
('reports.export',        'reports',     'Export reports'),
('staff.view',            'staff',       'View staff directory'),
('staff.manage',          'staff',       'Create, edit and deactivate staff accounts'),
('departments.manage',    'staff',       'Manage departments'),
('roles.manage',          'admin',       'Manage roles and permissions'),
('settings.manage',       'admin',       'Manage hospital profile and settings'),
('audit.view',            'admin',       'View the audit log'),
('backups.manage',        'admin',       'Create, download and restore backups'),
('updates.manage',        'admin',       'Apply software updates and manage licence'),
('privacy.manage',        'admin',       'Handle data-subject requests and privacy settings'),
('portal.access',         'portal',      'Use the patient portal');

-- super_admin: everything except the patient portal.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug <> 'portal.access' WHERE r.slug = 'super_admin';

-- admin: everything operational except roles, backups, updates and clinical content.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN (
 'dashboard.view','patients.view','patients.create','patients.edit','patients.archive','appointments.view','appointments.manage',
 'billing.view','reports.view','reports.export','staff.view','staff.manage','departments.manage','settings.manage','audit.view','privacy.manage','lab.catalogue','inventory.manage','pharmacy.view'
) WHERE r.slug = 'admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN (
 'dashboard.view','patients.view','patients.edit','patients.documents','appointments.view','appointments.manage','clinical.view','clinical.write','clinical.amend','clinical.prescribe','vitals.record','lab.view','lab.request','pharmacy.view','reports.view','staff.view'
) WHERE r.slug = 'doctor';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN (
 'dashboard.view','patients.view','patients.documents','appointments.view','clinical.view','vitals.record','lab.view','staff.view'
) WHERE r.slug = 'nurse';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN (
 'dashboard.view','patients.view','patients.create','patients.edit','appointments.view','appointments.manage','billing.view','staff.view'
) WHERE r.slug = 'receptionist';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN (
 'dashboard.view','patients.view','lab.view','lab.process','lab.verify','lab.catalogue'
) WHERE r.slug = 'lab';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN (
 'dashboard.view','patients.view','pharmacy.view','pharmacy.dispense','inventory.manage','reports.view'
) WHERE r.slug = 'pharmacist';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN (
 'dashboard.view','patients.view','billing.view','billing.manage','payments.record','reports.view','reports.export'
) WHERE r.slug = 'accountant';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN (
 'dashboard.view','patients.view','patients.create','patients.edit','patients.archive','patients.documents','clinical.view','appointments.view','reports.view','reports.export','privacy.manage'
) WHERE r.slug = 'records_officer';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = 'portal.access' WHERE r.slug = 'patient';
