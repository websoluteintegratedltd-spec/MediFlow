<?php
declare(strict_types=1);

namespace MediFlow\Inpatient;

use MediFlow\Core\Database;

final class InpatientRepository
{
    private const ADMISSION = "SELECT a.*, p.patient_no, p.first_name, p.last_name, p.sex, p.date_of_birth, p.status AS patient_status,
            w.name AS ward_name, w.daily_rate_minor, w.type AS ward_type, b.label AS bed_label,
            CONCAT(d.first_name, ' ', d.last_name) AS doctor_name, dep.name AS department_name,
            CONCAT(x.first_name, ' ', x.last_name) AS discharged_by_name
        FROM admissions a JOIN patients p ON p.id = a.patient_id JOIN wards w ON w.id = a.ward_id
        LEFT JOIN beds b ON b.id = a.bed_id JOIN users d ON d.id = a.admitting_doctor_id
        LEFT JOIN departments dep ON dep.id = a.department_id LEFT JOIN users x ON x.id = a.discharged_by";

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function db(): Database
    {
        return $this->db;
    }

    /** Wards with bed counts by status. */
    public function wards(bool $activeOnly = false): array
    {
        return $this->db->all(
            "SELECT w.*, dep.name AS department_name,
                    (SELECT COUNT(*) FROM beds b WHERE b.ward_id = w.id) AS beds_total,
                    (SELECT COUNT(*) FROM beds b WHERE b.ward_id = w.id AND b.status = 'occupied') AS beds_occupied,
                    (SELECT COUNT(*) FROM beds b WHERE b.ward_id = w.id AND b.status = 'available') AS beds_available
             FROM wards w LEFT JOIN departments dep ON dep.id = w.department_id"
            . ($activeOnly ? ' WHERE w.is_active = 1' : '') . ' ORDER BY w.is_active DESC, w.name'
        );
    }

    public function ward(int $id): ?array
    {
        return $this->db->one('SELECT * FROM wards WHERE id = ?', [$id]);
    }

    /** Every bed of a ward with its current occupant, if any. */
    public function beds(int $wardId): array
    {
        return $this->db->all(
            "SELECT b.*, a.id AS admission_id, a.ref AS admission_ref, a.admitted_at, p.id AS patient_id, p.patient_no, p.first_name, p.last_name, p.sex, p.date_of_birth
             FROM beds b LEFT JOIN admissions a ON a.bed_id = b.id AND a.status = 'admitted' LEFT JOIN patients p ON p.id = a.patient_id
             WHERE b.ward_id = ? ORDER BY LENGTH(b.label), b.label",
            [$wardId]
        );
    }

    public function availableBeds(): array
    {
        return $this->db->all("SELECT b.id, b.label, w.id AS ward_id, w.name AS ward_name, w.gender, w.daily_rate_minor FROM beds b JOIN wards w ON w.id = b.ward_id
                               WHERE b.status = 'available' AND w.is_active = 1 ORDER BY w.name, LENGTH(b.label), b.label");
    }

    public function admission(int $id): ?array
    {
        return $this->db->one(self::ADMISSION . ' WHERE a.id = ?', [$id]);
    }

    public function openAdmissionFor(int $patientId): ?array
    {
        return $this->db->one(self::ADMISSION . " WHERE a.patient_id = ? AND a.status = 'admitted'", [$patientId]);
    }

    public function admissionsFor(int $patientId): array
    {
        return $this->db->all(self::ADMISSION . ' WHERE a.patient_id = ? ORDER BY a.admitted_at DESC LIMIT 50', [$patientId]);
    }

    public function current(?int $wardId = null): array
    {
        return $this->db->all(self::ADMISSION . " WHERE a.status = 'admitted'" . ($wardId ? ' AND a.ward_id = ?' : '') . ' ORDER BY w.name, b.label', $wardId ? [$wardId] : []);
    }

    public function discharged(string $fromUtc, string $toUtc): array
    {
        return $this->db->all(self::ADMISSION . " WHERE a.status = 'discharged' AND a.discharged_at >= ? AND a.discharged_at < ? ORDER BY a.discharged_at DESC LIMIT 300", [$fromUtc, $toUtc]);
    }

    public function moves(int $admissionId): array
    {
        return $this->db->all(
            "SELECT m.*, fw.name AS from_ward, tw.name AS to_ward, fb.label AS from_bed, tb.label AS to_bed, CONCAT(u.first_name, ' ', u.last_name) AS moved_by_name
             FROM bed_moves m LEFT JOIN wards fw ON fw.id = m.from_ward_id JOIN wards tw ON tw.id = m.to_ward_id
             LEFT JOIN beds fb ON fb.id = m.from_bed_id LEFT JOIN beds tb ON tb.id = m.to_bed_id LEFT JOIN users u ON u.id = m.moved_by
             WHERE m.admission_id = ? ORDER BY m.moved_at",
            [$admissionId]
        );
    }

    public function counts(): array
    {
        return $this->db->one("SELECT (SELECT COUNT(*) FROM admissions WHERE status = 'admitted') AS inpatients,
            (SELECT COUNT(*) FROM beds b JOIN wards w ON w.id = b.ward_id WHERE w.is_active = 1) AS beds,
            (SELECT COUNT(*) FROM beds b JOIN wards w ON w.id = b.ward_id WHERE w.is_active = 1 AND b.status = 'available') AS available") ?? [];
    }
}
