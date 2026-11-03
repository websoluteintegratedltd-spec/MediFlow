<?php
declare(strict_types=1);

namespace MediFlow\Clinical;

use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Sequence;
use RuntimeException;

/**
 * Laboratory workflow: requested → collected → in progress (results entered) → completed (all verified).
 * A result is visible to clinicians as "preliminary" once entered and as final once verified. When the
 * lab.independent_verification setting is on (default), the person verifying must differ from the person
 * who entered the result. Verified results are corrected only through a recorded amendment.
 */
final class LabService
{
    public const PRIORITIES = ['routine' => 'Routine', 'urgent' => 'Urgent', 'stat' => 'STAT (immediate)'];
    public const FLAG_LABELS = ['normal' => 'Normal', 'low' => 'Low', 'high' => 'High', 'critical_low' => 'Critical low', 'critical_high' => 'Critical high', 'abnormal' => 'Abnormal'];

    /** Common test names only. Reference ranges are deliberately NOT supplied — each lab enters its own validated ranges. */
    public const STARTER_TESTS = [
        ['FBC', 'Full blood count', 'Haematology', 'EDTA whole blood', 'text'],
        ['HB', 'Haemoglobin', 'Haematology', 'EDTA whole blood', 'numeric'],
        ['PCV', 'Packed cell volume', 'Haematology', 'EDTA whole blood', 'numeric'],
        ['WBC', 'White blood cell count', 'Haematology', 'EDTA whole blood', 'numeric'],
        ['PLT', 'Platelet count', 'Haematology', 'EDTA whole blood', 'numeric'],
        ['ESR', 'Erythrocyte sedimentation rate', 'Haematology', 'Citrated blood', 'numeric'],
        ['BGRP', 'Blood group & Rhesus', 'Haematology', 'EDTA whole blood', 'text'],
        ['GENO', 'Haemoglobin genotype', 'Haematology', 'EDTA whole blood', 'choice'],
        ['MPRDT', 'Malaria parasite (RDT)', 'Parasitology', 'Whole blood', 'choice'],
        ['MPFILM', 'Malaria parasite (blood film)', 'Parasitology', 'Whole blood', 'text'],
        ['FBS', 'Fasting blood sugar', 'Chemistry', 'Fluoride plasma', 'numeric'],
        ['RBS', 'Random blood sugar', 'Chemistry', 'Fluoride plasma', 'numeric'],
        ['HBA1C', 'HbA1c', 'Chemistry', 'EDTA whole blood', 'numeric'],
        ['UREA', 'Urea', 'Chemistry', 'Serum', 'numeric'],
        ['CREAT', 'Creatinine', 'Chemistry', 'Serum', 'numeric'],
        ['NA', 'Sodium', 'Chemistry', 'Serum', 'numeric'],
        ['K', 'Potassium', 'Chemistry', 'Serum', 'numeric'],
        ['ALT', 'ALT', 'Chemistry', 'Serum', 'numeric'],
        ['AST', 'AST', 'Chemistry', 'Serum', 'numeric'],
        ['TCHOL', 'Total cholesterol', 'Chemistry', 'Serum', 'numeric'],
        ['URIN', 'Urinalysis', 'Urine', 'Urine', 'text'],
        ['UPT', 'Urine pregnancy test', 'Urine', 'Urine', 'choice'],
        ['WIDAL', 'Widal test', 'Serology', 'Serum', 'text'],
        ['HIV', 'HIV screening', 'Serology', 'Whole blood / serum', 'choice'],
        ['HBSAG', 'Hepatitis B surface antigen', 'Serology', 'Serum', 'choice'],
        ['HCV', 'Hepatitis C antibody', 'Serology', 'Serum', 'choice'],
        ['VDRL', 'VDRL / syphilis screen', 'Serology', 'Serum', 'choice'],
        ['STOOL', 'Stool microscopy', 'Microbiology', 'Stool', 'text'],
        ['UMCS', 'Urine microscopy, culture & sensitivity', 'Microbiology', 'Urine', 'text'],
    ];

    public function __construct(private ?LabRepository $repo = null, private ?ClinicalRepository $clinical = null)
    {
        $this->repo ??= new LabRepository();
        $this->clinical ??= new ClinicalRepository();
    }

    public function order(array $patient, ?array $consultation, array $testIds, string $priority, string $clinicalInfo): int
    {
        ClinicalService::assertWritable($patient);
        if ($patient['status'] !== 'active') {
            throw new RuntimeException('Laboratory requests can only be made for active patients.');
        }
        if (!isset(self::PRIORITIES[$priority])) {
            $priority = 'routine';
        }
        $tests = [];
        foreach (array_unique(array_map('intval', $testIds)) as $tid) {
            $t = $this->repo->test($tid);
            if ($t && $t['is_active']) {
                $tests[] = $t;
            }
        }
        if (!$tests) {
            throw new RuntimeException('Select at least one test.');
        }
        $db = Database::instance();
        $id = $db->transaction(function () use ($patient, $consultation, $tests, $priority, $clinicalInfo, $db) {
            $id = $this->repo->insertOrder([
                'ref' => 'LAB-' . str_pad((string) Sequence::next('lab_order', $db), 6, '0', STR_PAD_LEFT),
                'patient_id' => (int) $patient['id'], 'consultation_id' => $consultation ? (int) $consultation['id'] : null,
                'requested_by' => (int) Auth::id(), 'priority' => $priority, 'clinical_info' => mb_substr(trim($clinicalInfo), 0, 255) ?: null,
            ]);
            foreach ($tests as $t) {
                // Snapshot name/unit/range so later catalogue edits never change what this report says.
                $this->repo->insertResult([
                    'lab_order_id' => $id, 'lab_test_id' => (int) $t['id'], 'test_name' => $t['name'], 'unit' => $t['unit'],
                    'ref_low' => $t['ref_low'], 'ref_high' => $t['ref_high'], 'reference_text' => $t['reference_text'],
                ]);
            }
            return $id;
        });
        AuditLogger::log('lab.order_created', $id, 'lab_order', ['patient_id' => (int) $patient['id'], 'tests' => count($tests), 'priority' => $priority]);

        // Bill each priced test once (origin = lab_result:ID). Never blocks the request.
        foreach ($this->repo->results($id) as $r) {
            $price = (int) ($this->repo->test((int) $r['lab_test_id'])['price_minor'] ?? 0);
            \MediFlow\Billing\BillingService::chargeQuietly((int) $patient['id'], 'lab_result:' . (int) $r['id'], 'laboratory', $r['test_name'], 1, $price);
        }
        return $id;
    }

    public function collect(array $order): void
    {
        if ($order['status'] !== 'requested') {
            throw new RuntimeException('The sample has already been collected or the request is closed.');
        }
        $this->repo->updateOrder((int) $order['id'], ['status' => 'collected', 'collected_at' => now_utc(), 'collected_by' => Auth::id()]);
        AuditLogger::log('lab.sample_collected', (int) $order['id'], 'lab_order');
    }

    public function enterResult(array $order, array $result, string $value, string $comment): void
    {
        if (in_array($order['status'], ['requested', 'cancelled', 'completed'], true)) {
            throw new RuntimeException($order['status'] === 'requested' ? 'Record sample collection before entering results.' : 'This request is closed.');
        }
        if (!in_array($result['status'], ['pending', 'entered'], true)) {
            throw new RuntimeException('This result is already verified. Use “Amend” to correct it.');
        }
        [$numeric, $flag, $value] = $this->interpret($result, $value);
        $this->repo->updateResult((int) $result['id'], [
            'result_value' => $value, 'result_numeric' => $numeric, 'flag' => $flag, 'comment' => mb_substr(trim($comment), 0, 255) ?: null,
            'status' => 'entered', 'entered_by' => Auth::id(), 'entered_at' => now_utc(),
        ]);
        if ($order['status'] === 'collected') {
            $this->repo->updateOrder((int) $order['id'], ['status' => 'in_progress']);
        }
        AuditLogger::log('lab.result_entered', (int) $order['id'], 'lab_order', ['result_id' => (int) $result['id'], 'flag' => $flag]);
    }

    public function verify(array $order, array $result): void
    {
        if ($result['status'] !== 'entered') {
            throw new RuntimeException('Only entered, unverified results can be verified.');
        }
        if ((string) setting('lab.independent_verification', '1') === '1' && (int) $result['entered_by'] === Auth::id()) {
            throw new RuntimeException('Independent verification is required: a different person must verify a result you entered.');
        }
        Database::instance()->transaction(function () use ($order, $result) {
            $this->repo->updateResult((int) $result['id'], ['status' => 'verified', 'verified_by' => Auth::id(), 'verified_at' => now_utc()]);
            $open = array_filter($this->repo->results((int) $order['id']), static fn ($r) => !in_array($r['status'], ['verified', 'cancelled'], true));
            if (!$open) {
                $this->repo->updateOrder((int) $order['id'], ['status' => 'completed']);
            }
        });
        AuditLogger::log('lab.result_verified', (int) $order['id'], 'lab_order', ['result_id' => (int) $result['id']]);
        if (($this->repo->order((int) $order['id'])['status'] ?? '') === 'completed') {
            \MediFlow\Portal\Notifier::patient((int) $order['patient_id'], 'lab_results', 'Your test results are ready', 'Results for request ' . $order['ref'] . ' have been released.', '/portal/results/' . (int) $order['id']);
        }
    }

    public function amend(array $order, array $result, string $value, string $comment, string $reason): void
    {
        if ($result['status'] !== 'verified') {
            throw new RuntimeException('Only verified results are amended; unverified results can simply be re-entered.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw new RuntimeException('Give a reason for the amendment (at least 5 characters).');
        }
        [$numeric, $flag, $value] = $this->interpret($result, $value);
        if ($value === $result['result_value'] && trim($comment) === (string) $result['comment']) {
            throw new RuntimeException('Nothing was changed.');
        }
        Database::instance()->transaction(function () use ($order, $result, $value, $numeric, $flag, $comment, $reason) {
            $this->clinical->addAmendment([
                'patient_id' => (int) $order['patient_id'], 'entity_type' => 'lab_result', 'entity_id' => (int) $result['id'],
                'field' => 'result', 'previous_value' => $result['result_value'] . ($result['comment'] ? ' — ' . $result['comment'] : ''),
                'new_value' => $value . (trim($comment) !== '' ? ' — ' . trim($comment) : ''), 'reason' => mb_substr(trim($reason), 0, 255),
                'amended_by' => (int) Auth::id(),
            ]);
            $this->repo->updateResult((int) $result['id'], [
                'result_value' => $value, 'result_numeric' => $numeric, 'flag' => $flag, 'comment' => mb_substr(trim($comment), 0, 255) ?: null,
                'amended' => 1, 'verified_by' => Auth::id(), 'verified_at' => now_utc(),
            ]);
        });
        AuditLogger::log('lab.result_amended', (int) $order['id'], 'lab_order', ['result_id' => (int) $result['id']]);
    }

    public function cancel(array $order, string $reason): void
    {
        if (in_array($order['status'], ['completed', 'cancelled'], true) || (int) $order['verified_count'] > 0) {
            throw new RuntimeException('A request with verified results cannot be cancelled.');
        }
        if ((int) $order['requested_by'] !== Auth::id() && !Auth::can('lab.process')) {
            throw new RuntimeException('Only the requesting clinician or laboratory staff can cancel this request.');
        }
        if (mb_strlen(trim($reason)) < 3) {
            throw new RuntimeException('Give a reason for cancelling.');
        }
        Database::instance()->transaction(function () use ($order, $reason) {
            $this->repo->updateOrder((int) $order['id'], ['status' => 'cancelled', 'cancel_reason' => mb_substr(trim($reason), 0, 255), 'cancelled_by' => Auth::id()]);
            foreach ($this->repo->results((int) $order['id']) as $r) {
                $this->repo->updateResult((int) $r['id'], ['status' => 'cancelled']);
            }
        });
        AuditLogger::log('lab.order_cancelled', (int) $order['id'], 'lab_order');

        // Release charges still on a draft bill; issued bills need the accounts team.
        $unreleased = 0;
        foreach ($this->repo->results((int) $order['id']) as $r) {
            try {
                if (!(new \MediFlow\Billing\BillingService())->removeByOrigin('lab_result:' . (int) $r['id'])) {
                    $unreleased++;
                }
            } catch (\Throwable $e) {
                error_log('[MediFlow billing] could not release lab charge: ' . $e->getMessage());
                $unreleased++;
            }
        }
        if ($unreleased) {
            AuditLogger::log('billing.refund_review_needed', (int) $order['patient_id'], 'patient', ['lab_order_id' => (int) $order['id'], 'lines' => $unreleased]);
        }
    }

    /** @return array{0:?string,1:?string,2:string} numeric value, flag, display value */
    private function interpret(array $result, string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            throw new RuntimeException('Enter a result value.');
        }
        if ($result['result_type'] === 'numeric') {
            $norm = str_replace(',', '.', $value);
            if (!is_numeric($norm)) {
                throw new RuntimeException("{$result['test_name']}: enter a number.");
            }
            $n = (float) $norm;
            return [(string) $n, self::flag($n, $result), rtrim(rtrim(number_format($n, 4, '.', ''), '0'), '.')];
        }
        if ($result['result_type'] === 'choice') {
            $choices = array_filter(array_map('trim', explode(',', (string) $result['choices'])));
            if ($choices && !in_array($value, $choices, true)) {
                throw new RuntimeException("{$result['test_name']}: choose one of " . implode(', ', $choices) . '.');
            }
        }
        return [null, null, mb_substr($value, 0, 255)];
    }

    /** Flag against the snapshotted range. With no range configured there is no flag — never a false "normal". */
    public static function flag(float $n, array $r): ?string
    {
        if ($r['critical_low'] !== null && $n <= (float) $r['critical_low']) { return 'critical_low'; }
        if ($r['critical_high'] !== null && $n >= (float) $r['critical_high']) { return 'critical_high'; }
        if ($r['ref_low'] !== null && $n < (float) $r['ref_low']) { return 'low'; }
        if ($r['ref_high'] !== null && $n > (float) $r['ref_high']) { return 'high'; }
        return ($r['ref_low'] === null && $r['ref_high'] === null) ? null : 'normal';
    }

    /** Add starter test names that are not already in the catalogue (no ranges). */
    public function importStarter(): int
    {
        $added = 0;
        foreach (self::STARTER_TESTS as [$code, $name, $cat, $specimen, $type]) {
            if ($this->repo->codeExists($code)) {
                continue;
            }
            $this->repo->saveTest(null, [
                'code' => $code, 'name' => $name, 'category' => $cat, 'specimen' => $specimen, 'result_type' => $type,
                'choices' => $type === 'choice' ? (in_array($code, ['GENO'], true) ? 'AA,AS,AC,SS,SC,CC' : 'Positive,Negative,Invalid') : null,
                'is_active' => 1,
            ]);
            $added++;
        }
        AuditLogger::log('lab.catalogue_imported', null, 'lab_test', ['added' => $added]);
        return $added;
    }
}
