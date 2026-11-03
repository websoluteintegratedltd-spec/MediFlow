<?php
declare(strict_types=1);

namespace MediFlow\Pharmacy;

use MediFlow\Auth\Auth;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Sequence;
use RuntimeException;

/**
 * Stock changes always happen in a transaction that updates the batch AND appends to stock_movements,
 * so the on-hand figure can be reconciled line-by-line against the ledger.
 */
final class InventoryService
{
    public const ADJUST_REASONS = ['count_correction' => 'Stock-count correction', 'damaged' => 'Damaged / broken', 'returned_by_patient' => 'Returned by patient (unopened)', 'other' => 'Other'];

    public function __construct(private ?PharmacyRepository $repo = null)
    {
        $this->repo ??= new PharmacyRepository();
    }

    /** @param array<int, array{medicine_id:string, batch_no:string, expiry_date:string, quantity:string, unit_cost:string}> $lines */
    public function receive(?int $supplierId, string $supplierInvoice, string $receivedOn, array $lines, string $notes): int
    {
        if (!valid_date($receivedOn) || $receivedOn > local_now()->format('Y-m-d')) {
            throw new RuntimeException('Enter a valid date received (not in the future).');
        }
        if ($supplierId !== null && !$this->repo->supplier($supplierId)) {
            throw new RuntimeException('Select a valid supplier.');
        }
        $today = local_now()->format('Y-m-d');
        $clean = [];
        foreach ($lines as $i => $l) {
            if (!is_array($l) || trim((string) ($l['medicine_id'] ?? '')) === '') {
                continue;
            }
            $n = $i + 1;
            $med = $this->repo->medicine((int) $l['medicine_id']);
            if (!$med) {
                throw new RuntimeException("Line $n: select a medicine.");
            }
            $qty = filter_var($l['quantity'] ?? '', FILTER_VALIDATE_INT);
            if ($qty === false || $qty < 1 || $qty > 1000000) {
                throw new RuntimeException("Line $n ({$med['generic_name']}): enter a whole quantity of at least 1.");
            }
            $batch = trim((string) ($l['batch_no'] ?? ''));
            if ($batch === '' || mb_strlen($batch) > 60) {
                throw new RuntimeException("Line $n ({$med['generic_name']}): enter the batch/lot number printed on the pack.");
            }
            if (!valid_date($l['expiry_date'] ?? '') || $l['expiry_date'] <= $today) {
                throw new RuntimeException("Line $n ({$med['generic_name']}): the expiry date must be in the future. Expired stock must not be received into usable inventory.");
            }
            $cost = to_minor((string) ($l['unit_cost'] ?? '0')) ?? throw new RuntimeException("Line $n: enter a valid unit cost.");
            $clean[] = ['med' => $med, 'qty' => $qty, 'batch' => $batch, 'expiry' => $l['expiry_date'], 'cost' => $cost];
        }
        if (!$clean) {
            throw new RuntimeException('Add at least one medicine line.');
        }
        $db = $this->repo->db();
        $id = $db->transaction(function () use ($db, $clean, $supplierId, $supplierInvoice, $receivedOn, $notes) {
            $ref = 'GRN-' . str_pad((string) Sequence::next('stock_receipt', $db), 6, '0', STR_PAD_LEFT);
            $total = array_sum(array_map(static fn ($c) => $c['qty'] * $c['cost'], $clean));
            $rid = $db->insert('stock_receipts', [
                'ref' => $ref, 'supplier_id' => $supplierId, 'supplier_invoice' => mb_substr(trim($supplierInvoice), 0, 60) ?: null,
                'received_on' => $receivedOn, 'total_cost_minor' => $total, 'notes' => mb_substr(trim($notes), 0, 255) ?: null,
                'received_by' => (int) Auth::id(), 'created_at' => now_utc(),
            ]);
            foreach ($clean as $c) {
                $bid = $db->insert('stock_batches', [
                    'medicine_id' => (int) $c['med']['id'], 'receipt_id' => $rid, 'batch_no' => $c['batch'], 'expiry_date' => $c['expiry'],
                    'quantity_received' => $c['qty'], 'quantity_on_hand' => $c['qty'], 'unit_cost_minor' => $c['cost'],
                    'created_at' => now_utc(), 'updated_at' => now_utc(),
                ]);
                $this->repo->movement((int) $c['med']['id'], $bid, 'receipt', $c['qty'], $ref, null, (int) Auth::id());
            }
            return $rid;
        });
        AuditLogger::log('inventory.stock_received', $id, 'stock_receipt', ['lines' => count($clean)]);
        return $id;
    }

    public function adjust(int $batchId, int $delta, string $reasonKey, string $note): void
    {
        if ($delta === 0) {
            throw new RuntimeException('Enter a non-zero adjustment.');
        }
        if (!isset(self::ADJUST_REASONS[$reasonKey])) {
            throw new RuntimeException('Choose a reason.');
        }
        if ($reasonKey === 'other' && mb_strlen(trim($note)) < 5) {
            throw new RuntimeException('Explain the adjustment (at least 5 characters).');
        }
        $this->repo->db()->transaction(function () use ($batchId, $delta, $reasonKey, $note) {
            $b = $this->repo->batch($batchId, true) ?? throw new RuntimeException('Batch not found.');
            $new = (int) $b['quantity_on_hand'] + $delta;
            if ($new < 0) {
                throw new RuntimeException('The adjustment would make stock negative (on hand: ' . (int) $b['quantity_on_hand'] . ').');
            }
            $this->repo->db()->run('UPDATE stock_batches SET quantity_on_hand = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$new, $batchId]);
            $this->repo->movement((int) $b['medicine_id'], $batchId, $delta > 0 ? 'adjust_in' : 'adjust_out', $delta, null,
                mb_substr(self::ADJUST_REASONS[$reasonKey] . (trim($note) !== '' ? ': ' . trim($note) : ''), 0, 255), (int) Auth::id());
        });
        AuditLogger::log('inventory.adjusted', $batchId, 'stock_batch', ['delta' => $delta, 'reason' => $reasonKey]);
    }

    /** Quarantine, recall or release a batch. Recalled/quarantined stock cannot be dispensed. */
    public function setStatus(int $batchId, string $status, string $reason): void
    {
        if (!in_array($status, ['available', 'quarantined', 'recalled'], true)) {
            throw new RuntimeException('Invalid status.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw new RuntimeException('Give a reason (e.g. NAFDAC recall notice reference).');
        }
        $b = $this->repo->batch($batchId) ?? throw new RuntimeException('Batch not found.');
        if ($b['status'] === 'recalled' && $status !== 'recalled') {
            throw new RuntimeException('A recalled batch cannot be released back into use.');
        }
        $this->repo->db()->run('UPDATE stock_batches SET status = ?, status_reason = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$status, mb_substr(trim($reason), 0, 255), $batchId]);
        AuditLogger::log('inventory.batch_' . $status, $batchId, 'stock_batch', ['from' => $b['status']]);
    }

    /** Remove expired or recalled stock from inventory (it stays in the ledger). */
    public function writeOff(int $batchId, string $reason): void
    {
        $this->repo->db()->transaction(function () use ($batchId, $reason) {
            $b = $this->repo->batch($batchId, true) ?? throw new RuntimeException('Batch not found.');
            $expired = $b['expiry_date'] < local_now()->format('Y-m-d');
            if (!$expired && $b['status'] !== 'recalled') {
                throw new RuntimeException('Only expired or recalled batches are written off here. Use an adjustment for other losses.');
            }
            if ((int) $b['quantity_on_hand'] === 0) {
                throw new RuntimeException('Nothing left to write off.');
            }
            $this->repo->db()->run('UPDATE stock_batches SET quantity_on_hand = 0, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$batchId]);
            $this->repo->movement((int) $b['medicine_id'], $batchId, $b['status'] === 'recalled' ? 'recall_writeoff' : 'expired_writeoff',
                -(int) $b['quantity_on_hand'], null, mb_substr(trim($reason) ?: 'Disposed', 0, 255), (int) Auth::id());
        });
        AuditLogger::log('inventory.written_off', $batchId, 'stock_batch');
    }
}
