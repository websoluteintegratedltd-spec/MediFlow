<?php
declare(strict_types=1);

namespace MediFlow\Clinical;

use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Sequence;
use RuntimeException;

final class PrescriptionService
{
    public const ROUTES = ['oral' => 'Oral', 'iv' => 'Intravenous', 'im' => 'Intramuscular', 'sc' => 'Subcutaneous', 'topical' => 'Topical',
        'inhaled' => 'Inhaled', 'rectal' => 'Rectal', 'vaginal' => 'Vaginal', 'sublingual' => 'Sublingual', 'ophthalmic' => 'Eye', 'otic' => 'Ear', 'nasal' => 'Nasal', 'other' => 'Other'];
    public const MAX_ITEMS = 15;

    public function __construct(private ?PrescriptionRepository $repo = null, private ?ClinicalRepository $clinical = null)
    {
        $this->repo ??= new PrescriptionRepository();
        $this->clinical ??= new ClinicalRepository();
    }

    /**
     * Simple name match between prescribed drugs and the patient's recorded allergies. It is a safety prompt,
     * NOT a drug-interaction or cross-sensitivity check (e.g. it will not link amoxicillin to a penicillin allergy).
     * @return array<int, array{drug:string, allergen:string, severity:string, reaction:?string}>
     */
    public function allergyMatches(int $patientId, array $items): array
    {
        $matches = [];
        foreach ($this->clinical->allergies($patientId) as $a) {
            if (!in_array($a['category'], ['drug', 'other'], true)) {
                continue;
            }
            $allergen = mb_strtolower(trim($a['allergen']));
            foreach ($items as $it) {
                $drug = mb_strtolower($it['drug_name']);
                $hit = str_contains($drug, $allergen) || str_contains($allergen, $drug);
                foreach (preg_split('/[\s,\/\-()]+/', $allergen) ?: [] as $word) {
                    if (mb_strlen($word) >= 5 && str_contains($drug, $word)) {
                        $hit = true;
                    }
                }
                if ($hit) {
                    $matches[] = ['drug' => $it['drug_name'], 'allergen' => $a['allergen'], 'severity' => $a['severity'], 'reaction' => $a['reaction']];
                }
            }
        }
        return $matches;
    }

    /** @throws AllergyConflict when a recorded allergy matches and no override reason was given */
    public function create(array $patient, ?array $consultation, array $items, string $notes, string $overrideReason): int
    {
        ClinicalService::assertWritable($patient);
        if ($patient['status'] !== 'active') {
            throw new RuntimeException('Prescriptions can only be issued for active patients.');
        }
        if ($consultation && (int) $consultation['patient_id'] !== (int) $patient['id']) {
            throw new RuntimeException('The consultation belongs to another patient.');
        }
        $items = $this->cleanItems($items);
        $matches = $this->allergyMatches((int) $patient['id'], $items);
        if ($matches && mb_strlen(trim($overrideReason)) < 5) {
            throw new AllergyConflict($matches);
        }
        $db = Database::instance();
        $id = $db->transaction(fn () => $this->repo->insert([
            'ref'             => 'RX-' . str_pad((string) Sequence::next('prescription', $db), 6, '0', STR_PAD_LEFT),
            'patient_id'      => (int) $patient['id'],
            'consultation_id' => $consultation ? (int) $consultation['id'] : null,
            'prescriber_id'   => (int) Auth::id(),
            'notes'           => mb_substr(trim($notes), 0, 255) ?: null,
            'allergy_override_reason' => $matches ? mb_substr(trim($overrideReason), 0, 255) : null,
        ], $items));
        AuditLogger::log('clinical.prescription_issued', $id, 'prescription', [
            'patient_id' => (int) $patient['id'], 'items' => count($items), 'allergy_override' => (bool) $matches,
        ]);
        return $id;
    }

    public function cancel(array $rx, string $reason): void
    {
        if ($rx['status'] !== 'active') {
            throw new RuntimeException('Only active prescriptions can be cancelled.');
        }
        if ((int) $rx['prescriber_id'] !== Auth::id() && !Auth::can('clinical.amend')) {
            throw new RuntimeException('Only the prescriber or a clinician with amendment rights can cancel this prescription.');
        }
        if (mb_strlen(trim($reason)) < 3) {
            throw new RuntimeException('Give a reason for cancelling.');
        }
        $this->repo->cancel((int) $rx['id'], (int) Auth::id(), mb_substr(trim($reason), 0, 255));
        AuditLogger::log('clinical.prescription_cancelled', (int) $rx['id'], 'prescription');
    }

    private function cleanItems(array $raw): array
    {
        $items = [];
        foreach ($raw as $i => $r) {
            if (!is_array($r)) {
                continue;
            }
            $r = array_map(static fn ($v) => is_string($v) ? trim($v) : '', $r);
            if (($r['drug_name'] ?? '') === '') {
                continue; // blank row
            }
            $n = $i + 1;
            foreach (['dose' => 'dose', 'frequency' => 'frequency'] as $k => $label) {
                if (($r[$k] ?? '') === '') {
                    throw new RuntimeException("Line $n: enter the $label for {$r['drug_name']}.");
                }
            }
            if (!isset(self::ROUTES[$r['route'] ?? ''])) {
                throw new RuntimeException("Line $n: choose a route for {$r['drug_name']}.");
            }
            $items[] = [
                'drug_name' => mb_substr($r['drug_name'], 0, 150), 'strength' => mb_substr($r['strength'] ?? '', 0, 60) ?: null,
                'dosage_form' => mb_substr($r['dosage_form'] ?? '', 0, 40) ?: null, 'dose' => mb_substr($r['dose'], 0, 60),
                'route' => $r['route'], 'frequency' => mb_substr($r['frequency'], 0, 60), 'duration' => mb_substr($r['duration'] ?? '', 0, 60) ?: null,
                'quantity' => mb_substr($r['quantity'] ?? '', 0, 40) ?: null, 'instructions' => mb_substr($r['instructions'] ?? '', 0, 255) ?: null,
            ];
        }
        if (!$items) {
            throw new RuntimeException('Add at least one medicine.');
        }
        if (count($items) > self::MAX_ITEMS) {
            throw new RuntimeException('A prescription can have at most ' . self::MAX_ITEMS . ' items.');
        }
        return $items;
    }
}
