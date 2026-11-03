<?php
declare(strict_types=1);

namespace MediFlow\Services;

use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Core\Security;
use MediFlow\Repositories\PatientRepository;

final class PatientService
{
    public const SEX = ['female' => 'Female', 'male' => 'Male', 'intersex' => 'Intersex', 'unknown' => 'Not recorded'];
    public const STATUS = ['active' => 'Active', 'deceased' => 'Deceased', 'archived' => 'Archived'];

    /** Validation rules shared by registration and edit. Kept to what reception needs (data minimisation). */
    public const RULES = [
        'first_name'    => 'required|max:80',
        'middle_name'   => 'max:80',
        'last_name'     => 'required|max:80',
        'sex'           => 'required|in:female,male,intersex,unknown',
        'date_of_birth' => 'date|not_future',
        'phone'         => 'phone|max:30',
        'email'         => 'email|max:190',
        'address'       => 'max:255',
        'city'          => 'max:80',
        'state'         => 'max:80',
        'nok_name'      => 'max:160',
        'nok_relationship' => 'max:60',
        'nok_phone'     => 'phone|max:30',
        'em_name'       => 'max:160',
        'em_relationship' => 'max:60',
        'em_phone'      => 'phone|max:30',
    ];

    public function __construct(private ?PatientRepository $repo = null)
    {
        $this->repo ??= new PatientRepository();
    }

    public function register(array $d): array
    {
        $db = Database::instance();
        [$id, $no] = $db->transaction(function () use ($d, $db) {
            $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) setting('patient.id_prefix', 'MF'))) ?: 'MF';
            $no = $prefix . '-' . str_pad((string) Sequence::next('patient', $db), 6, '0', STR_PAD_LEFT);
            $id = $this->repo->insert($this->row($d) + [
                'uuid' => Security::uuid4(), 'patient_no' => $no, 'status' => 'active', 'registered_by' => Auth::id(),
            ]);
            $this->saveContacts($id, $d);
            return [$id, $no];
        });
        AuditLogger::log('patient.registered', $id, 'patient', ['patient_no' => $no]);
        return [$id, $no];
    }

    public function update(array $patient, array $d): void
    {
        $row = $this->row($d);
        $changed = [];
        foreach ($row as $k => $v) {
            if ((string) ($patient[$k] ?? '') !== (string) ($v ?? '')) {
                $changed[] = $k;
            }
        }
        Database::instance()->transaction(function () use ($patient, $row, $d) {
            $this->repo->update((int) $patient['id'], $row);
            $this->saveContacts((int) $patient['id'], $d);
        });
        // Field names only — never the values (they are personal data).
        AuditLogger::log('patient.updated', (int) $patient['id'], 'patient', ['fields' => $changed]);
    }

    public function archive(array $patient, string $reason): void
    {
        $this->repo->update((int) $patient['id'], [
            'status' => 'archived', 'archived_at' => now_utc(), 'archived_by' => Auth::id(), 'archive_reason' => $reason,
        ]);
        AuditLogger::log('patient.archived', (int) $patient['id'], 'patient');
    }

    public function restore(array $patient): void
    {
        $this->repo->update((int) $patient['id'], ['status' => 'active', 'archived_at' => null, 'archived_by' => null, 'archive_reason' => null]);
        AuditLogger::log('patient.restored', (int) $patient['id'], 'patient');
    }

    public function markDeceased(array $patient): void
    {
        $this->repo->update((int) $patient['id'], ['status' => 'deceased']);
        AuditLogger::log('patient.marked_deceased', (int) $patient['id'], 'patient');
    }

    private function row(array $d): array
    {
        $row = [];
        foreach (PatientRepository::COLUMNS as $c) {
            $v = $d[$c] ?? null;
            $row[$c] = ($v === '' ? null : $v);
        }
        $row['email'] = $row['email'] ? mb_strtolower($row['email']) : null;
        $row['dob_estimated'] = !empty($d['dob_estimated']) && $row['date_of_birth'] ? 1 : 0;
        return $row;
    }

    private function saveContacts(int $patientId, array $d): void
    {
        foreach (['next_of_kin' => 'nok', 'emergency' => 'em'] as $type => $p) {
            $name = trim((string) ($d[$p . '_name'] ?? ''));
            $phone = trim((string) ($d[$p . '_phone'] ?? ''));
            $this->repo->saveContact($patientId, $type, $name === '' && $phone === '' ? null : [
                'name' => $name, 'relationship' => $d[$p . '_relationship'] ?? '', 'phone' => $phone, 'address' => '',
            ]);
        }
    }
}
