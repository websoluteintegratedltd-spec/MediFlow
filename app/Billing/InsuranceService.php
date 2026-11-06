<?php
declare(strict_types=1);

namespace MediFlow\Billing;

use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Sequence;
use RuntimeException;

/**
 * Insurers / HMOs / NHIS / company schemes, patient cover and claims.
 *
 * Flow: an issued invoice for a covered patient → "Claim from insurer" creates a claim for the covered share
 * (coverage % of the unclaimed balance, editable) → the patient then owes only their own share → the claim is approved
 * (possibly for less) or rejected → payments from the insurer are recorded against the claim and post to the invoice as
 * "Insurance / HMO" payments. A rejected claim, or the unapproved part of a reduced approval, goes back to the patient.
 */
final class InsuranceService
{
    public const PAYER_TYPES = ['hmo' => 'HMO', 'nhis' => 'NHIS / state scheme', 'company' => 'Company / employer', 'other' => 'Other'];
    public const CLAIM_STATUS = ['submitted' => 'Submitted', 'approved' => 'Approved', 'partially_paid' => 'Part-paid', 'paid' => 'Paid', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    public static function payers(bool $activeOnly = false): array
    {
        return Database::instance()->all("SELECT y.*,
                (SELECT COUNT(*) FROM patient_coverages c WHERE c.payer_id = y.id AND c.status = 'active') AS members,
                (SELECT COALESCE(SUM(amount_minor - paid_minor), 0) FROM claims c WHERE c.payer_id = y.id AND c.status IN ('submitted','approved','partially_paid')) AS outstanding_minor
            FROM payers y" . ($activeOnly ? ' WHERE y.is_active = 1' : '') . ' ORDER BY y.is_active DESC, y.name');
    }

    public static function payer(int $id): ?array
    {
        return Database::instance()->one('SELECT * FROM payers WHERE id = ?', [$id]);
    }

    public function savePayer(?array $payer, array $d): int
    {
        $db = Database::instance();
        if ($db->value('SELECT id FROM payers WHERE name = ? AND id <> ?', [$d['name'], (int) ($payer['id'] ?? 0)])) {
            throw new RuntimeException('An insurer with that name already exists.');
        }
        $pct = (int) $d['default_coverage_percent'];
        if ($pct < 1 || $pct > 100) {
            throw new RuntimeException('Coverage must be between 1 and 100 percent.');
        }
        $row = ['name' => $d['name'], 'code' => $d['code'] ?: null, 'type' => $d['type'], 'contact_name' => $d['contact_name'] ?: null, 'phone' => $d['phone'] ?: null,
            'email' => $d['email'] ?: null, 'address' => $d['address'] ?: null, 'default_coverage_percent' => $pct, 'is_active' => $d['is_active'] ? 1 : 0, 'updated_at' => now_utc()];
        if ($payer) {
            $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
            $db->run("UPDATE payers SET $sets WHERE id = ?", [...array_values($row), (int) $payer['id']]);
            AuditLogger::log('insurance.payer_updated', (int) $payer['id'], 'payer');
            return (int) $payer['id'];
        }
        $id = $db->insert('payers', $row + ['created_at' => now_utc()]);
        AuditLogger::log('insurance.payer_created', $id, 'payer');
        return $id;
    }

    // ---------- patient cover ----------

    public static function coverages(int $patientId): array
    {
        return Database::instance()->all('SELECT c.*, y.name AS payer_name, y.type AS payer_type FROM patient_coverages c JOIN payers y ON y.id = c.payer_id
            WHERE c.patient_id = ? ORDER BY c.status, c.id DESC', [$patientId]);
    }

    /** The cover that applies today, if any. */
    public static function activeCoverage(int $patientId): ?array
    {
        $today = local_now()->format('Y-m-d');
        return Database::instance()->one("SELECT c.*, y.name AS payer_name FROM patient_coverages c JOIN payers y ON y.id = c.payer_id
            WHERE c.patient_id = ? AND c.status = 'active' AND y.is_active = 1 AND (c.valid_from IS NULL OR c.valid_from <= ?) AND (c.valid_to IS NULL OR c.valid_to >= ?)
            ORDER BY c.id DESC LIMIT 1", [$patientId, $today, $today]);
    }

    public function addCoverage(int $patientId, array $d): int
    {
        $payer = self::payer((int) $d['payer_id']) ?? throw new RuntimeException('Choose the insurer.');
        if (!$payer['is_active']) {
            throw new RuntimeException('That insurer is inactive.');
        }
        if (trim($d['member_no']) === '') {
            throw new RuntimeException('Enter the membership / enrolee number.');
        }
        $pct = $d['coverage_percent'] !== '' ? (int) $d['coverage_percent'] : (int) $payer['default_coverage_percent'];
        if ($pct < 1 || $pct > 100) {
            throw new RuntimeException('Coverage must be between 1 and 100 percent.');
        }
        if ($d['valid_from'] && $d['valid_to'] && $d['valid_to'] < $d['valid_from']) {
            throw new RuntimeException('The end date is before the start date.');
        }
        $id = Database::instance()->insert('patient_coverages', [
            'patient_id' => $patientId, 'payer_id' => (int) $payer['id'], 'member_no' => mb_substr(trim($d['member_no']), 0, 60), 'plan_name' => trim($d['plan_name']) ?: null,
            'coverage_percent' => $pct, 'valid_from' => $d['valid_from'] ?: null, 'valid_to' => $d['valid_to'] ?: null, 'status' => 'active',
            'notes' => trim((string) ($d['notes'] ?? '')) ?: null, 'created_by' => Auth::id(), 'created_at' => now_utc(), 'updated_at' => now_utc(),
        ]);
        AuditLogger::log('insurance.coverage_added', $patientId, 'patient', ['coverage_id' => $id, 'payer_id' => (int) $payer['id']]);
        return $id;
    }

    public function endCoverage(int $coverageId): void
    {
        $c = Database::instance()->one('SELECT * FROM patient_coverages WHERE id = ?', [$coverageId]) ?? throw new RuntimeException('Not found.');
        Database::instance()->run("UPDATE patient_coverages SET status = 'inactive', updated_at = UTC_TIMESTAMP() WHERE id = ?", [$coverageId]);
        AuditLogger::log('insurance.coverage_ended', (int) $c['patient_id'], 'patient', ['coverage_id' => $coverageId]);
    }

    // ---------- claims ----------

    public static function claimsForInvoice(int $invoiceId): array
    {
        return Database::instance()->all('SELECT c.*, y.name AS payer_name FROM claims c JOIN payers y ON y.id = c.payer_id WHERE c.invoice_id = ? ORDER BY c.id', [$invoiceId]);
    }

    public static function claim(int $id): ?array
    {
        return Database::instance()->one("SELECT c.*, y.name AS payer_name, i.invoice_no, i.total_minor, p.patient_no, p.first_name, p.last_name, cv.member_no
            FROM claims c JOIN payers y ON y.id = c.payer_id JOIN invoices i ON i.id = c.invoice_id JOIN patients p ON p.id = c.patient_id
            LEFT JOIN patient_coverages cv ON cv.id = c.coverage_id WHERE c.id = ?", [$id]);
    }

    public static function claims(array $f): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($f['status'])) {
            $where[] = 'c.status = ?';
            $params[] = $f['status'];
        }
        if (!empty($f['payer'])) {
            $where[] = 'c.payer_id = ?';
            $params[] = (int) $f['payer'];
        }
        return Database::instance()->all("SELECT c.*, y.name AS payer_name, i.invoice_no, p.patient_no, p.first_name, p.last_name
            FROM claims c JOIN payers y ON y.id = c.payer_id JOIN invoices i ON i.id = c.invoice_id JOIN patients p ON p.id = c.patient_id
            WHERE " . implode(' AND ', $where) . ' ORDER BY c.submitted_at DESC LIMIT 300', $params);
    }

    /** Suggested claim: cover % of what is neither paid nor already claimed. */
    public static function suggestion(array $invoice, ?array $coverage): int
    {
        $open = (int) $invoice['total_minor'] - (int) $invoice['paid_minor'] - (new BillingRepository())->pendingClaims((int) $invoice['id']);
        return $coverage ? (int) floor(max(0, $open) * (int) $coverage['coverage_percent'] / 100) : 0;
    }

    public function createClaim(array $invoice, int $amountMinor, string $authCode): int
    {
        if (!in_array($invoice['status'], ['issued', 'partially_paid'], true)) {
            throw new RuntimeException('Only issued, unpaid bills can be claimed. Issue the invoice first.');
        }
        $coverage = self::activeCoverage((int) $invoice['patient_id']) ?? throw new RuntimeException('This patient has no active insurance cover today.');
        $db = Database::instance();
        return $db->transaction(function () use ($db, $invoice, $amountMinor, $authCode, $coverage) {
            $inv = (new BillingRepository())->invoice((int) $invoice['id'], true);
            $open = (int) $inv['total_minor'] - (int) $inv['paid_minor'] - (new BillingRepository())->pendingClaims((int) $inv['id']);
            if ($amountMinor <= 0 || $amountMinor > $open) {
                throw new RuntimeException('The claim must be more than zero and at most ' . money(max(0, $open)) . ' (the unpaid, unclaimed balance).');
            }
            $id = $db->insert('claims', [
                'ref' => 'CLM-' . str_pad((string) Sequence::next('claim', $db), 6, '0', STR_PAD_LEFT),
                'payer_id' => (int) $coverage['payer_id'], 'patient_id' => (int) $inv['patient_id'], 'invoice_id' => (int) $inv['id'], 'coverage_id' => (int) $coverage['id'],
                'amount_minor' => $amountMinor, 'status' => 'submitted', 'authorization_code' => mb_substr(trim($authCode), 0, 60) ?: null,
                'created_by' => Auth::id(), 'submitted_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
            AuditLogger::log('insurance.claim_created', (int) $inv['id'], 'invoice', ['claim_id' => $id, 'amount_minor' => $amountMinor]);
            return $id;
        });
    }

    /** Approve (optionally for a smaller amount) or reject. The difference returns to the patient's share. */
    public function decide(array $claim, bool $approve, ?int $approvedMinor, string $note): void
    {
        if (!in_array($claim['status'], ['submitted', 'approved'], true) || (int) $claim['paid_minor'] > 0 && !$approve) {
            throw new RuntimeException('This claim can no longer be changed.');
        }
        if (!$approve && mb_strlen(trim($note)) < 3) {
            throw new RuntimeException('Record the insurer\'s reason for rejecting.');
        }
        $amount = (int) $claim['amount_minor'];
        if ($approve && $approvedMinor !== null) {
            if ($approvedMinor <= 0 || $approvedMinor > $amount) {
                throw new RuntimeException('The approved amount must be more than zero and not more than the amount claimed.');
            }
            $amount = $approvedMinor;
        }
        Database::instance()->run('UPDATE claims SET status = ?, amount_minor = ?, decision_note = ?, decided_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [$approve ? 'approved' : 'rejected', $amount, mb_substr(trim($note), 0, 255) ?: null, (int) $claim['id']]);
        AuditLogger::log($approve ? 'insurance.claim_approved' : 'insurance.claim_rejected', (int) $claim['invoice_id'], 'invoice', ['claim_id' => (int) $claim['id'], 'amount_minor' => $amount]);
    }

    public function recordPayment(array $claim, int $amountMinor, string $reference): int
    {
        if (!in_array($claim['status'], ['submitted', 'approved', 'partially_paid'], true)) {
            throw new RuntimeException('This claim is not open for payment.');
        }
        $db = Database::instance();
        return $db->transaction(function () use ($db, $claim, $amountMinor, $reference) {
            $c = $db->one('SELECT * FROM claims WHERE id = ? FOR UPDATE', [(int) $claim['id']]);
            $left = (int) $c['amount_minor'] - (int) $c['paid_minor'];
            if ($amountMinor <= 0 || $amountMinor > $left) {
                throw new RuntimeException('Enter an amount between 0 and ' . money($left) . ' (still due on this claim).');
            }
            $pid = (new BillingService())->recordInsurancePayment((int) $c['invoice_id'], $amountMinor, (string) $c['ref'], $reference);
            $paid = (int) $c['paid_minor'] + $amountMinor;
            $db->run('UPDATE claims SET paid_minor = ?, status = ?, decided_at = COALESCE(decided_at, UTC_TIMESTAMP()), updated_at = UTC_TIMESTAMP() WHERE id = ?',
                [$paid, $paid >= (int) $c['amount_minor'] ? 'paid' : 'partially_paid', (int) $c['id']]);
            AuditLogger::log('insurance.claim_paid', (int) $c['invoice_id'], 'invoice', ['claim_id' => (int) $c['id'], 'amount_minor' => $amountMinor]);
            return $pid;
        });
    }

    public function cancel(array $claim, string $reason): void
    {
        if ($claim['status'] !== 'submitted' || (int) $claim['paid_minor'] > 0) {
            throw new RuntimeException('Only a submitted claim with no payments can be cancelled.');
        }
        Database::instance()->run("UPDATE claims SET status = 'cancelled', decision_note = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?", [mb_substr(trim($reason), 0, 255) ?: 'Cancelled', (int) $claim['id']]);
        AuditLogger::log('insurance.claim_cancelled', (int) $claim['invoice_id'], 'invoice', ['claim_id' => (int) $claim['id']]);
    }
}
