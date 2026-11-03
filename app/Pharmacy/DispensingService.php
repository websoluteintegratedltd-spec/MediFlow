<?php
declare(strict_types=1);

namespace MediFlow\Pharmacy;

use MediFlow\Auth\Auth;
use MediFlow\Billing\BillingService;
use MediFlow\Clinical\PrescriptionRepository;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Sequence;
use RuntimeException;

/**
 * Dispensing against a prescription:
 *  - stock is taken first-expiry-first-out from usable batches only (never expired, quarantined or recalled);
 *  - batch rows are locked for the transaction, so two pharmacists cannot sell the same last packs;
 *  - each dispensed line is charged to the patient's bill AFTER the stock transaction commits
 *    (billing problems are logged, never block handing over medicine).
 */
final class DispensingService
{
    public function __construct(private ?PharmacyRepository $repo = null)
    {
        $this->repo ??= new PharmacyRepository();
    }

    /**
     * @param array<int, array{medicine_id:string, quantity:string}> $lines keyed by prescription_item_id
     * @return int dispensation id
     */
    /** Every line has a whole-number prescribed quantity and at least that much has been dispensed against it. */
    private function fullySupplied(int $rxId): bool
    {
        $rows = $this->repo->db()->all(
            'SELECT i.quantity, COALESCE((SELECT SUM(d.quantity) FROM dispensation_items d WHERE d.prescription_item_id = i.id), 0) AS supplied
             FROM prescription_items i WHERE i.prescription_id = ?',
            [$rxId]
        );
        foreach ($rows as $r) {
            if (!preg_match('/^\s*(\d+)\s*$/', (string) $r['quantity'], $m) || (int) $r['supplied'] < (int) $m[1]) {
                return false;
            }
        }
        return (bool) $rows;
    }

    public function dispense(array $rx, array $lines, bool $complete, string $notes): int
    {
        if (!in_array($rx['status'], ['active', 'partially_dispensed'], true)) {
            throw new RuntimeException($rx['status'] === 'cancelled' ? 'This prescription was cancelled. Do not dispense.' : 'This prescription is already fully dispensed.');
        }
        $itemsById = [];
        foreach ($rx['items'] as $it) {
            $itemsById[(int) $it['id']] = $it;
        }
        $wanted = [];
        foreach ($lines as $itemId => $l) {
            $qty = filter_var($l['quantity'] ?? '', FILTER_VALIDATE_INT);
            if (($l['quantity'] ?? '') === '' || $qty === 0) {
                continue; // not dispensing this line now
            }
            if (!isset($itemsById[(int) $itemId])) {
                throw new RuntimeException('Unknown prescription line.');
            }
            if ($qty === false || $qty < 1 || $qty > 10000) {
                throw new RuntimeException("Enter a whole quantity for {$itemsById[(int) $itemId]['drug_name']}.");
            }
            $med = $this->repo->medicine((int) ($l['medicine_id'] ?? 0));
            if (!$med || !$med['is_active']) {
                throw new RuntimeException("Choose the stock item to dispense for {$itemsById[(int) $itemId]['drug_name']}.");
            }
            $wanted[] = ['item' => $itemsById[(int) $itemId], 'med' => $med, 'qty' => $qty];
        }
        if (!$wanted && !$complete) {
            throw new RuntimeException('Enter a quantity for at least one medicine.');
        }

        $today = local_now()->format('Y-m-d');
        $db = $this->repo->db();
        $charges = [];
        $id = $db->transaction(function () use ($db, $rx, $wanted, $complete, $notes, $today, &$charges) {
            $locked = $db->one('SELECT status FROM prescriptions WHERE id = ? FOR UPDATE', [(int) $rx['id']]);
            if (!in_array($locked['status'], ['active', 'partially_dispensed'], true)) {
                throw new RuntimeException('This prescription changed while you were working (now ' . $locked['status'] . '). Reload the page.');
            }
            $did = $db->insert('dispensations', [
                'ref' => 'DSP-' . str_pad((string) Sequence::next('dispensation', $db), 6, '0', STR_PAD_LEFT),
                'prescription_id' => (int) $rx['id'], 'patient_id' => (int) $rx['patient_id'], 'dispensed_by' => (int) Auth::id(),
                'notes' => mb_substr(trim($notes), 0, 255) ?: null, 'created_at' => now_utc(),
            ]);
            foreach ($wanted as $w) {
                $need = $w['qty'];
                $batches = $this->repo->fefo((int) $w['med']['id'], $today);
                $available = array_sum(array_map(static fn ($b) => (int) $b['quantity_on_hand'], $batches));
                if ($available < $need) {
                    throw new RuntimeException("Not enough usable stock of {$w['med']['generic_name']}: $available in date, $need requested. Expired, quarantined and recalled batches are excluded.");
                }
                foreach ($batches as $b) {
                    if ($need === 0) {
                        break;
                    }
                    $take = min($need, (int) $b['quantity_on_hand']);
                    $db->run('UPDATE stock_batches SET quantity_on_hand = quantity_on_hand - ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$take, (int) $b['id']]);
                    $diId = $db->insert('dispensation_items', [
                        'dispensation_id' => $did, 'prescription_item_id' => (int) $w['item']['id'], 'medicine_id' => (int) $w['med']['id'],
                        'batch_id' => (int) $b['id'], 'quantity' => $take, 'unit_price_minor' => (int) $w['med']['price_minor'],
                    ]);
                    $this->repo->movement((int) $w['med']['id'], (int) $b['id'], 'dispense', -$take, 'RX ' . $rx['ref'], null, (int) Auth::id());
                    $charges[] = [$diId, $w['med'], $take];
                    $need -= $take;
                }
                // Link the prescription line to the catalogue item actually used.
                $db->run('UPDATE prescription_items SET medicine_id = ? WHERE id = ? AND medicine_id IS NULL', [(int) $w['med']['id'], (int) $w['item']['id']]);
            }
            // Fully supplied also completes it, so a forgotten tick does not leave the prescription in the queue
            // (and "partly collected" in the patient's portal). Only whole-number quantities can be judged this way.
            $complete = $complete || $this->fullySupplied((int) $rx['id']);
            $db->run('UPDATE prescriptions SET status = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$complete ? 'dispensed' : 'partially_dispensed', (int) $rx['id']]);
            return $did;
        });

        foreach ($charges as [$diId, $med, $qty]) {
            BillingService::chargeQuietly((int) $rx['patient_id'], 'dispense_item:' . $diId, 'pharmacy',
                trim($med['generic_name'] . ' ' . ($med['strength'] ?? '')) . ' (' . $rx['ref'] . ')', $qty, (int) $med['price_minor']);
        }
        AuditLogger::log('pharmacy.dispensed', (int) $rx['id'], 'prescription', ['dispensation_id' => $id, 'lines' => count($wanted), 'complete' => $complete]);
        return $id;
    }

    public static function prescription(int $id): ?array
    {
        return (new PrescriptionRepository())->find($id);
    }
}
