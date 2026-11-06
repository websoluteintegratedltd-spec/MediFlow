<?php
declare(strict_types=1);

namespace MediFlow\Billing;

use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Sequence;
use RuntimeException;

/**
 * Invoices, discounts and payments.
 *
 * - Charges from clinical modules land on the patient's open DRAFT invoice. Each has a unique "origin"
 *   (e.g. lab_result:12), so the same service can never be billed twice.
 * - Issuing locks the lines. Payments can only be taken up to the outstanding balance.
 * - Discounts need the billing.discount permission: anyone else's request waits for an authoriser,
 *   and nobody approves their own request.
 * - Every operation that changes money locks the invoice row (SELECT … FOR UPDATE) inside a transaction.
 */
final class BillingService
{
    public const CATEGORIES = ['consultation' => 'Consultation', 'laboratory' => 'Laboratory', 'pharmacy' => 'Pharmacy', 'procedure' => 'Procedure', 'admission' => 'Admission', 'other' => 'Other'];
    public const METHODS = ['cash' => 'Cash', 'pos' => 'POS / card terminal', 'transfer' => 'Bank transfer', 'paystack' => 'Paystack (online)', 'insurance' => 'Insurance / HMO', 'other' => 'Other'];
    public const STATUS = ['draft' => 'Draft', 'issued' => 'Unpaid', 'partially_paid' => 'Part-paid', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];

    public function __construct(private ?BillingRepository $repo = null)
    {
        $this->repo ??= new BillingRepository();
    }

    /**
     * Add a charge to the patient's open draft invoice (created if needed). Idempotent per $origin.
     * @return int|null invoice item id, or null when a charge with this origin already exists
     */
    public function charge(int $patientId, ?string $origin, string $category, string $description, int $quantity, int $unitMinor): ?int
    {
        if ($quantity < 1 || $unitMinor < 0) {
            throw new RuntimeException('Invalid charge.');
        }
        $db = $this->repo->db();
        $ownTx = !$db->pdo()->inTransaction();
        if ($ownTx) {
            $db->pdo()->beginTransaction();
        }
        try {
            if ($origin !== null && $this->repo->itemByOrigin($origin)) {
                if ($ownTx) {
                    $db->pdo()->commit();
                }
                return null;
            }
            $invoice = $this->repo->openDraftFor($patientId) ?? ['id' => $this->repo->insertInvoice([
                'invoice_no' => 'INV-' . str_pad((string) Sequence::next('invoice', $db), 6, '0', STR_PAD_LEFT),
                'patient_id' => $patientId, 'currency' => currency_code(), 'created_by' => Auth::id(),
            ])];
            try {
                $itemId = $db->insert('invoice_items', [
                    'invoice_id' => (int) $invoice['id'], 'category' => isset(self::CATEGORIES[$category]) ? $category : 'other',
                    'origin' => $origin, 'description' => mb_substr($description, 0, 255), 'quantity' => $quantity,
                    'unit_price_minor' => $unitMinor, 'line_total_minor' => $quantity * $unitMinor, 'added_by' => Auth::id(), 'created_at' => now_utc(),
                ]);
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? 0) === 1062) { // duplicate origin raced in: already billed
                    if ($ownTx) {
                        $db->pdo()->rollBack();
                    }
                    return null;
                }
                throw $e;
            }
            $this->repo->recalc((int) $invoice['id']);
            if ($ownTx) {
                $db->pdo()->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx && $db->pdo()->inTransaction()) {
                $db->pdo()->rollBack();
            }
            throw $e;
        }
        AuditLogger::log('billing.charge_added', (int) $invoice['id'], 'invoice', ['item_id' => $itemId, 'origin' => $origin, 'category' => $category]);
        return $itemId;
    }

    /**
     * Charging must never block patient care: a billing failure from a clinical workflow is logged
     * for the accounts team instead of stopping the consultation, lab request or dispensing.
     */
    public static function chargeQuietly(int $patientId, string $origin, string $category, string $description, int $quantity, int $unitMinor): void
    {
        if ($unitMinor <= 0) {
            return; // no price configured: nothing to bill
        }
        try {
            (new self())->charge($patientId, $origin, $category, $description, $quantity, $unitMinor);
        } catch (\Throwable $e) {
            error_log('[MediFlow billing] charge failed for ' . $origin . ': ' . $e->getMessage());
            AuditLogger::log('billing.charge_failed', $patientId, 'patient', ['origin' => $origin]);
        }
    }

    /** Remove a charge that is still on a draft invoice (e.g. a cancelled lab request). Returns false if already issued. */
    public function removeByOrigin(string $origin): bool
    {
        return $this->repo->db()->transaction(function () use ($origin) {
            $item = $this->repo->itemByOrigin($origin);
            if (!$item) {
                return true;
            }
            $inv = $this->repo->invoice((int) $item['invoice_id'], true);
            if ($inv['status'] !== 'draft') {
                return false;
            }
            $this->repo->db()->run('DELETE FROM invoice_items WHERE id = ?', [(int) $item['id']]);
            $this->repo->recalc((int) $inv['id']);
            AuditLogger::log('billing.charge_removed', (int) $inv['id'], 'invoice', ['origin' => $origin]);
            return true;
        });
    }

    public function addLine(array $invoice, string $category, string $description, int $quantity, int $unitMinor): void
    {
        $this->repo->db()->transaction(function () use ($invoice, $category, $description, $quantity, $unitMinor) {
            $inv = $this->lockDraft((int) $invoice['id']);
            $this->repo->db()->insert('invoice_items', [
                'invoice_id' => (int) $inv['id'], 'category' => isset(self::CATEGORIES[$category]) ? $category : 'other', 'origin' => null,
                'description' => mb_substr($description, 0, 255), 'quantity' => $quantity, 'unit_price_minor' => $unitMinor,
                'line_total_minor' => $quantity * $unitMinor, 'added_by' => Auth::id(), 'created_at' => now_utc(),
            ]);
            $this->repo->recalc((int) $inv['id']);
        });
        AuditLogger::log('billing.line_added', (int) $invoice['id'], 'invoice', ['amount_minor' => $quantity * $unitMinor]);
    }

    public function removeLine(array $invoice, int $itemId): void
    {
        $this->repo->db()->transaction(function () use ($invoice, $itemId) {
            $inv = $this->lockDraft((int) $invoice['id']);
            $item = $this->repo->item((int) $inv['id'], $itemId) ?? throw new RuntimeException('Line not found.');
            $this->repo->db()->run('DELETE FROM invoice_items WHERE id = ?', [(int) $item['id']]);
            $this->repo->recalc((int) $inv['id']);
        });
        AuditLogger::log('billing.line_removed', (int) $invoice['id'], 'invoice', ['item_id' => $itemId]);
    }

    public function createManual(int $patientId): int
    {
        $db = $this->repo->db();
        $id = $db->transaction(fn () => $this->repo->openDraftFor($patientId)['id'] ?? $this->repo->insertInvoice([
            'invoice_no' => 'INV-' . str_pad((string) Sequence::next('invoice', $db), 6, '0', STR_PAD_LEFT),
            'patient_id' => $patientId, 'currency' => currency_code(), 'created_by' => Auth::id(),
        ]));
        return (int) $id;
    }

    public function issue(array $invoice): void
    {
        $this->repo->db()->transaction(function () use ($invoice) {
            $inv = $this->lockDraft((int) $invoice['id']);
            if (!$this->repo->items((int) $inv['id'])) {
                throw new RuntimeException('Add at least one line before issuing the invoice.');
            }
            $this->repo->updateInvoice((int) $inv['id'], ['status' => 'issued', 'issued_at' => now_utc(), 'issued_by' => Auth::id()]);
            $this->repo->recalc((int) $inv['id']);
        });
        AuditLogger::log('billing.invoice_issued', (int) $invoice['id'], 'invoice');
        \MediFlow\Portal\Notifier::patient((int) $invoice['patient_id'], 'bill', 'New bill ' . $invoice['invoice_no'], null, '/portal/bills/' . (int) $invoice['id']);
    }

    public function cancel(array $invoice, string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new RuntimeException('Give a reason for cancelling (at least 5 characters).');
        }
        $this->repo->db()->transaction(function () use ($invoice, $reason) {
            $inv = $this->repo->invoice((int) $invoice['id'], true);
            if ($inv['status'] === 'cancelled') {
                throw new RuntimeException('The invoice is already cancelled.');
            }
            if ((int) $inv['paid_minor'] > 0) {
                throw new RuntimeException('This invoice has payments. Reverse them first (with authorisation) before cancelling.');
            }
            $this->repo->updateInvoice((int) $inv['id'], ['status' => 'cancelled', 'cancelled_at' => now_utc(), 'cancelled_by' => Auth::id(), 'cancel_reason' => mb_substr(trim($reason), 0, 255)]);
            // Free the origins so the services can be billed again on a corrected invoice.
            $this->repo->db()->run("UPDATE invoice_items SET origin = NULL WHERE invoice_id = ?", [(int) $inv['id']]);
        });
        AuditLogger::log('billing.invoice_cancelled', (int) $invoice['id'], 'invoice');
    }

    /** @return string 'approved' or 'pending' */
    public function requestDiscount(array $invoice, string $kind, string $value, string $reason): string
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new RuntimeException('Give a reason for the discount (at least 5 characters).');
        }
        return $this->repo->db()->transaction(function () use ($invoice, $kind, $value, $reason) {
            $inv = $this->repo->invoice((int) $invoice['id'], true);
            if (!in_array($inv['status'], ['draft', 'issued', 'partially_paid'], true)) {
                throw new RuntimeException('Discounts can only be applied to unpaid invoices.');
            }
            $remaining = (int) $inv['subtotal_minor'] - (int) $inv['discount_minor'];
            if ($kind === 'percent') {
                if (!is_numeric($value) || (float) $value <= 0 || (float) $value > 100) {
                    throw new RuntimeException('Enter a percentage between 0 and 100.');
                }
                $amount = intdiv((int) $inv['subtotal_minor'] * (int) round((float) $value * 100), 10000);
            } else {
                $amount = to_minor($value) ?? throw new RuntimeException('Enter a valid amount.');
                $value = minor_to_input($amount);
            }
            if ($amount <= 0 || $amount > $remaining) {
                throw new RuntimeException('The discount must be more than zero and no more than ' . money($remaining) . '.');
            }
            $paidAfter = (int) $inv['subtotal_minor'] - (int) $inv['discount_minor'] - $amount;
            if ((int) $inv['paid_minor'] > $paidAfter) {
                throw new RuntimeException('This discount would make the invoice overpaid.');
            }
            $auto = Auth::can('billing.discount');
            $id = $this->repo->db()->insert('invoice_discounts', [
                'invoice_id' => (int) $inv['id'], 'kind' => $kind === 'percent' ? 'percent' : 'amount', 'value' => $value, 'amount_minor' => $amount,
                'reason' => mb_substr(trim($reason), 0, 255), 'status' => $auto ? 'approved' : 'pending', 'requested_by' => (int) Auth::id(),
                'decided_by' => $auto ? Auth::id() : null, 'decided_at' => $auto ? now_utc() : null, 'created_at' => now_utc(),
            ]);
            $this->repo->recalc((int) $inv['id']);
            AuditLogger::log($auto ? 'billing.discount_applied' : 'billing.discount_requested', (int) $inv['id'], 'invoice', ['discount_id' => $id, 'amount_minor' => $amount]);
            return $auto ? 'approved' : 'pending';
        });
    }

    public function decideDiscount(array $invoice, int $discountId, bool $approve, string $note): void
    {
        $this->repo->db()->transaction(function () use ($invoice, $discountId, $approve, $note) {
            $inv = $this->repo->invoice((int) $invoice['id'], true);
            $d = $this->repo->discount((int) $inv['id'], $discountId) ?? throw new RuntimeException('Discount request not found.');
            if ($d['status'] !== 'pending') {
                throw new RuntimeException('This request has already been decided.');
            }
            if ((int) $d['requested_by'] === Auth::id()) {
                throw new RuntimeException('You cannot authorise your own discount request.');
            }
            if ($approve) {
                $remaining = (int) $inv['subtotal_minor'] - (int) $inv['discount_minor'];
                if ((int) $d['amount_minor'] > $remaining || (int) $inv['paid_minor'] > $remaining - (int) $d['amount_minor'] || in_array($inv['status'], ['paid', 'cancelled'], true)) {
                    throw new RuntimeException('The invoice has changed and this discount no longer fits. Reject it and request again.');
                }
            }
            $this->repo->db()->run(
                'UPDATE invoice_discounts SET status = ?, decided_by = ?, decided_at = UTC_TIMESTAMP(), decision_note = ? WHERE id = ?',
                [$approve ? 'approved' : 'rejected', Auth::id(), mb_substr(trim($note), 0, 255) ?: null, $discountId]
            );
            $this->repo->recalc((int) $inv['id']);
        });
        AuditLogger::log($approve ? 'billing.discount_approved' : 'billing.discount_rejected', (int) $invoice['id'], 'invoice', ['discount_id' => $discountId]);
    }

    /** Record a payment received at the counter (cash/POS/transfer). Paystack payments use recordVerifiedPaystack(). */
    public function recordPayment(array $invoice, int $amountMinor, string $method, string $reference, string $notes): int
    {
        if (!isset(self::METHODS[$method]) || in_array($method, ['paystack', 'insurance'], true)) {
            throw new RuntimeException('Choose a valid payment method. Online payments are recorded automatically after Paystack verification.');
        }
        if (in_array($method, ['pos', 'transfer'], true) && trim($reference) === '') {
            throw new RuntimeException('Enter the POS or transfer reference so the payment can be reconciled.');
        }
        return $this->insertPayment((int) $invoice['id'], $amountMinor, $method, $reference, $notes, (int) Auth::id());
    }

    /** Money received from an insurer/HMO against a claim (InsuranceService records the claim side). */
    public function recordInsurancePayment(int $invoiceId, int $amountMinor, string $claimRef, string $reference): int
    {
        return $this->insertPayment($invoiceId, $amountMinor, 'insurance', $claimRef . ($reference !== '' ? ' / ' . $reference : ''), 'Insurance claim ' . $claimRef, (int) Auth::id());
    }

    /** Called only after the server has verified the transaction with Paystack. */
    public function recordVerifiedPaystack(int $invoiceId, int $amountMinor, string $reference, ?int $actorId): int
    {
        return $this->insertPayment($invoiceId, $amountMinor, 'paystack', $reference, 'Verified with Paystack', $actorId);
    }

    public function reversePayment(array $payment, string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new RuntimeException('Give a reason for the reversal (at least 5 characters).');
        }
        $this->repo->db()->transaction(function () use ($payment, $reason) {
            $this->repo->invoice((int) $payment['invoice_id'], true);
            $p = $this->repo->db()->one('SELECT * FROM payments WHERE id = ? FOR UPDATE', [(int) $payment['id']]);
            if ($p['status'] !== 'successful') {
                throw new RuntimeException('This payment is already reversed.');
            }
            $this->repo->db()->run(
                "UPDATE payments SET status = 'reversed', reversed_by = ?, reversed_at = UTC_TIMESTAMP(), reversal_reason = ? WHERE id = ?",
                [Auth::id(), mb_substr(trim($reason), 0, 255), (int) $p['id']]
            );
            $this->repo->recalc((int) $p['invoice_id']);
        });
        AuditLogger::log('billing.payment_reversed', (int) $payment['invoice_id'], 'invoice', ['payment_id' => (int) $payment['id'], 'amount_minor' => (int) $payment['amount_minor']]);
    }

    private function insertPayment(int $invoiceId, int $amountMinor, string $method, string $reference, string $notes, ?int $actorId): int
    {
        $db = $this->repo->db();
        $ownTx = !$db->pdo()->inTransaction();
        if ($ownTx) {
            $db->pdo()->beginTransaction();
        }
        try {
            $inv = $this->repo->invoice($invoiceId, true) ?? throw new RuntimeException('Invoice not found.');
            if ($inv['status'] === 'cancelled') {
                throw new RuntimeException('This invoice is cancelled.');
            }
            if ($inv['status'] === 'draft') {
                if (!$this->repo->items($invoiceId)) {
                    throw new RuntimeException('The invoice has no lines.');
                }
                // Taking money finalises the bill.
                $this->repo->updateInvoice($invoiceId, ['status' => 'issued', 'issued_at' => now_utc(), 'issued_by' => $actorId]);
                $inv = $this->repo->invoice($invoiceId, true);
            }
            $balance = (int) $inv['total_minor'] - (int) $inv['paid_minor'];
            if ($method !== 'insurance') {
                // The part claimed from an insurer is not the patient's to pay.
                $balance -= $this->repo->pendingClaims($invoiceId);
            }
            if ($amountMinor <= 0) {
                throw new RuntimeException('Enter an amount greater than zero.');
            }
            if ($amountMinor > $balance) {
                throw new RuntimeException('The amount is more than the outstanding balance of ' . money(max(0, $balance)) . ($method !== 'insurance' && $this->repo->pendingClaims($invoiceId) ? ' (the rest is claimed from the insurer)' : '') . '.');
            }
            $id = $db->insert('payments', [
                'receipt_no' => 'RCT-' . str_pad((string) Sequence::next('receipt', $db), 6, '0', STR_PAD_LEFT),
                'invoice_id' => $invoiceId, 'patient_id' => (int) $inv['patient_id'], 'amount_minor' => $amountMinor, 'method' => $method,
                'reference' => mb_substr(trim($reference), 0, 100) ?: null, 'status' => 'successful', 'received_by' => $actorId,
                'received_at' => now_utc(), 'notes' => mb_substr(trim($notes), 0, 255) ?: null, 'created_at' => now_utc(),
            ]);
            $this->repo->recalc($invoiceId);
            if ($ownTx) {
                $db->pdo()->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx && $db->pdo()->inTransaction()) {
                $db->pdo()->rollBack();
            }
            throw $e;
        }
        AuditLogger::log('billing.payment_recorded', $invoiceId, 'invoice', ['payment_id' => $id, 'method' => $method, 'amount_minor' => $amountMinor], $actorId);
        return $id;
    }

    private function lockDraft(int $invoiceId): array
    {
        $inv = $this->repo->invoice($invoiceId, true) ?? throw new RuntimeException('Invoice not found.');
        if ($inv['status'] !== 'draft') {
            throw new RuntimeException('Only draft invoices can be changed. This invoice has been issued.');
        }
        return $inv;
    }
}
