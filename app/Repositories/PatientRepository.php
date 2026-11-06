<?php
declare(strict_types=1);

namespace MediFlow\Repositories;

use MediFlow\Core\Database;

/** Patient demographics + contacts + document metadata. No clinical data here. */
final class PatientRepository
{
    public const COLUMNS = ['first_name', 'middle_name', 'last_name', 'sex', 'date_of_birth', 'dob_estimated', 'phone', 'email', 'address', 'city', 'state'];

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    /** @return array{rows: array, total: int} */
    public function search(string $q, string $status, int $page, int $perPage = 25): array
    {
        $where = [];
        $params = [];
        if ($q !== '') {
            $digits = preg_replace('/\D/', '', $q);
            $parts = [
                'p.patient_no = ?',
                "CONCAT(p.first_name, ' ', p.last_name) LIKE ?",
                "CONCAT(p.last_name, ' ', p.first_name) LIKE ?",
            ];
            array_push($params, strtoupper($q), '%' . $q . '%', '%' . $q . '%');
            if (strlen((string) $digits) >= 4) {
                $parts[] = "REPLACE(REPLACE(REPLACE(p.phone, ' ', ''), '-', ''), '+', '') LIKE ?";
                $params[] = '%' . $digits . '%';
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }
        if ($status === 'online_unverified') {
            $where[] = "p.self_registered = 1 AND p.identity_verified_at IS NULL AND p.status = 'active'";
        } elseif ($status !== '') {
            $where[] = 'p.status = ?';
            $params[] = $status;
        } else {
            $where[] = "p.status <> 'archived'";
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $total = (int) $this->db->value("SELECT COUNT(*) FROM patients p $w", $params);
        $offset = max(0, ($page - 1) * $perPage);
        $rows = $this->db->all(
            "SELECT p.id, p.patient_no, p.first_name, p.middle_name, p.last_name, p.sex, p.date_of_birth, p.dob_estimated, p.phone, p.status, p.created_at,
                    (SELECT MAX(a.starts_at) FROM appointments a WHERE a.patient_id = p.id AND a.status IN ('completed','checked_in','in_progress')) AS last_visit
             FROM patients p $w ORDER BY " . ($q !== '' ? 'p.last_name, p.first_name' : 'p.id DESC') . " LIMIT $perPage OFFSET $offset",
            $params
        );
        return ['rows' => $rows, 'total' => $total];
    }

    public function find(int $id): ?array
    {
        return $this->db->one(
            "SELECT p.*, CONCAT(u.first_name, ' ', u.last_name) AS registered_by_name, CONCAT(a.first_name, ' ', a.last_name) AS archived_by_name
             FROM patients p LEFT JOIN users u ON u.id = p.registered_by LEFT JOIN users a ON a.id = p.archived_by WHERE p.id = ?",
            [$id]
        );
    }

    public function possibleDuplicates(array $d, ?int $exceptId = null): array
    {
        $conds = ['(p.first_name = ? AND p.last_name = ? AND (p.date_of_birth = ? OR p.date_of_birth IS NULL OR ? IS NULL))'];
        $params = [$d['first_name'], $d['last_name'], $d['date_of_birth'] ?: null, $d['date_of_birth'] ?: null];
        if (!empty($d['phone'])) {
            $conds[] = 'p.phone = ?';
            $params[] = $d['phone'];
        }
        $params[] = $exceptId ?? 0;
        return $this->db->all(
            'SELECT p.id, p.patient_no, p.first_name, p.last_name, p.date_of_birth, p.phone, p.status FROM patients p
             WHERE (' . implode(' OR ', $conds) . ') AND p.id <> ? LIMIT 5',
            $params
        );
    }

    public function insert(array $row): int
    {
        return $this->db->insert('patients', $row + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
    }

    public function update(int $id, array $row): void
    {
        $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
        $this->db->run("UPDATE patients SET $sets, updated_at = UTC_TIMESTAMP() WHERE id = ?", [...array_values($row), $id]);
    }

    public function contacts(int $patientId): array
    {
        $out = [];
        foreach ($this->db->all('SELECT * FROM patient_contacts WHERE patient_id = ? ORDER BY id', [$patientId]) as $c) {
            $out[$c['type']] = $c;
        }
        return $out;
    }

    /** One contact per type: insert, update, or remove when the form row is left blank. */
    public function saveContact(int $patientId, string $type, ?array $c): void
    {
        $existing = $this->db->value('SELECT id FROM patient_contacts WHERE patient_id = ? AND type = ?', [$patientId, $type]);
        if ($c === null) {
            if ($existing) {
                $this->db->run('DELETE FROM patient_contacts WHERE id = ?', [$existing]);
            }
            return;
        }
        if ($existing) {
            $this->db->run(
                'UPDATE patient_contacts SET name = ?, relationship = ?, phone = ?, address = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
                [$c['name'], $c['relationship'] ?: null, $c['phone'], $c['address'] ?: null, $existing]
            );
        } else {
            $this->db->insert('patient_contacts', [
                'patient_id' => $patientId, 'type' => $type, 'name' => $c['name'], 'relationship' => $c['relationship'] ?: null,
                'phone' => $c['phone'], 'address' => $c['address'] ?: null, 'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
        }
    }

    public function documents(int $patientId): array
    {
        return $this->db->all(
            "SELECT d.*, CONCAT(u.first_name, ' ', u.last_name) AS uploaded_by_name FROM patient_documents d
             LEFT JOIN users u ON u.id = d.uploaded_by WHERE d.patient_id = ? AND d.deleted_at IS NULL ORDER BY d.id DESC",
            [$patientId]
        );
    }

    public function document(int $patientId, int $docId): ?array
    {
        return $this->db->one('SELECT * FROM patient_documents WHERE id = ? AND patient_id = ? AND deleted_at IS NULL', [$docId, $patientId]);
    }

    public function insertDocument(array $row): int
    {
        return $this->db->insert('patient_documents', $row + ['created_at' => now_utc()]);
    }

    public function softDeleteDocument(int $docId, int $userId): void
    {
        $this->db->run('UPDATE patient_documents SET deleted_at = UTC_TIMESTAMP(), deleted_by = ? WHERE id = ?', [$userId, $docId]);
    }

    public function count(): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM patients WHERE status <> 'archived'");
    }

    /** Registrations per month for the last $months months (hospital-local months approximated in UTC). */
    public function registrationsByMonth(int $months = 6): array
    {
        $rows = $this->db->run(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS n FROM patients
             WHERE created_at >= DATE_FORMAT(UTC_TIMESTAMP() - INTERVAL ? MONTH, '%Y-%m-01') GROUP BY ym",
            [$months - 1]
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        $out = [];
        $cursor = local_now()->modify('first day of this month');
        for ($i = $months - 1; $i >= 0; $i--) {
            $m = $cursor->modify("-$i month");
            $out[$m->format('M Y')] = (int) ($rows[$m->format('Y-m')] ?? 0);
        }
        return $out;
    }

    public function recent(int $limit = 6): array
    {
        return $this->db->all('SELECT id, patient_no, first_name, last_name, sex, date_of_birth, created_at FROM patients ORDER BY id DESC LIMIT ' . (int) $limit);
    }
}
