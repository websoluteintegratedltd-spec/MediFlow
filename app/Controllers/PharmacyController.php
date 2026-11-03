<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Clinical\ClinicalRepository;
use MediFlow\Clinical\PrescriptionRepository;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Pharmacy\DispensingService;
use MediFlow\Pharmacy\InventoryService;
use MediFlow\Pharmacy\PharmacyRepository;
use MediFlow\Services\AuditLogger;

final class PharmacyController extends Controller
{
    private function dates(): array
    {
        $today = local_now()->format('Y-m-d');
        $soon = local_now()->modify('+' . max(1, (int) setting('pharmacy.expiry_warning_days', '90')) . ' days')->format('Y-m-d');
        return [$today, $soon];
    }

    public function index(Request $request): void
    {
        [$today, $soon] = $this->dates();
        $repo = new PharmacyRepository();
        $this->view('pharmacy/index', ['pageTitle' => 'Pharmacy', 'queue' => $repo->queue(), 'counts' => $repo->counts($today, $soon)]);
    }

    // ---------- dispensing ----------

    public function dispenseForm(Request $request, string $id): void
    {
        $rx = (new PrescriptionRepository())->find((int) $id) ?? Response::abort(404);
        $repo = new PharmacyRepository();
        [$today] = $this->dates();
        $meds = $repo->activeMedicines();
        $usable = [];
        foreach ($meds as $m) {
            $usable[(int) $m['id']] = $repo->usable((int) $m['id'], $today);
        }
        $this->view('pharmacy/dispense', [
            'pageTitle'    => 'Dispense ' . $rx['ref'],
            'rx'           => $rx,
            'allergies'    => (new ClinicalRepository())->allergies((int) $rx['patient_id']),
            'medicines'    => $meds,
            'usable'       => $usable,
            'dispensed'    => $repo->dispensedPerItem((int) $rx['id']),
            'history'      => $repo->dispensations((int) $rx['id']),
        ]);
    }

    public function dispense(Request $request, string $id): void
    {
        $rx = (new PrescriptionRepository())->find((int) $id) ?? Response::abort(404);
        $lines = $request->input('lines', []);
        try {
            (new DispensingService())->dispense($rx, is_array($lines) ? $lines : [], $request->input('complete') === '1', (string) $request->input('notes', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Session::setOld(['notes' => $request->input('notes')]);
            Response::redirect('/pharmacy/dispense/' . (int) $rx['id']);
        }
        Session::flash('success', 'Medicines dispensed and stock updated.' . (can('billing.view') ? ' Charges were added to the patient\'s bill.' : ''));
        Response::redirect('/pharmacy/dispense/' . (int) $rx['id']);
    }

    // ---------- stock & medicines ----------

    public function stock(Request $request): void
    {
        [$today, $soon] = $this->dates();
        $filter = in_array($request->query('filter'), ['low', 'expiring', 'blocked'], true) ? (string) $request->query('filter') : '';
        $q = mb_substr((string) $request->query('q', ''), 0, 60);
        $this->view('pharmacy/stock', [
            'pageTitle' => 'Medicines & stock', 'rows' => (new PharmacyRepository())->medicines($q, $filter, $today, $soon),
            'filter' => $filter, 'q' => $q, 'soon' => $soon,
        ]);
    }

    public function medicine(Request $request, string $id): void
    {
        $repo = new PharmacyRepository();
        $m = $repo->medicine((int) $id) ?? Response::abort(404);
        [$today, $soon] = $this->dates();
        $this->view('pharmacy/medicine', [
            'pageTitle' => $m['generic_name'], 'm' => $m, 'batches' => $repo->batches((int) $m['id']),
            'movements' => $repo->movements((int) $m['id']), 'today' => $today, 'soon' => $soon,
        ]);
    }

    public function medicineForm(Request $request): void
    {
        $this->view('pharmacy/medicine_form', ['pageTitle' => 'New medicine', 'm' => null]);
    }

    public function saveMedicine(Request $request, ?string $id = null): void
    {
        $repo = new PharmacyRepository();
        $m = $id ? ($repo->medicine((int) $id) ?? Response::abort(404)) : null;
        $d = $request->only(['code', 'generic_name', 'brand_name', 'strength', 'dosage_form', 'unit', 'category', 'reorder_level', 'price', 'is_active']);
        $d['code'] = strtoupper((string) $d['code']);
        $this->validate($d, [
            'code' => 'required|max:30|alpha_dash', 'generic_name' => 'required|max:150', 'brand_name' => 'max:150', 'strength' => 'max:60',
            'dosage_form' => 'max:40', 'unit' => 'required|max:30', 'category' => 'max:60', 'reorder_level' => 'required|integer',
        ], ['generic_name' => 'Generic name', 'reorder_level' => 'Re-order level']);
        $price = to_minor((string) $d['price']);
        $errors = [];
        if ($price === null) {
            $errors['price'] = 'Enter a valid selling price (0 if not charged).';
        }
        if ((int) $d['reorder_level'] < 0) {
            $errors['reorder_level'] = 'Re-order level cannot be negative.';
        }
        if ($repo->db()->value('SELECT 1 FROM medicines WHERE code = ? AND id <> ?', [$d['code'], (int) ($m['id'] ?? 0)])) {
            $errors['code'] = 'Another medicine already uses this code.';
        }
        if ($errors) {
            $this->failBack($errors, $d);
        }
        $row = [
            'code' => $d['code'], 'generic_name' => $d['generic_name'], 'brand_name' => $d['brand_name'] ?: null, 'strength' => $d['strength'] ?: null,
            'dosage_form' => $d['dosage_form'] ?: null, 'unit' => $d['unit'], 'category' => $d['category'] ?: null,
            'reorder_level' => (int) $d['reorder_level'], 'price_minor' => $price, 'is_active' => ($m === null || $d['is_active'] === '1') ? 1 : 0,
        ];
        if ($m) {
            $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
            $repo->db()->run("UPDATE medicines SET $sets, updated_at = UTC_TIMESTAMP() WHERE id = ?", [...array_values($row), (int) $m['id']]);
            $mid = (int) $m['id'];
        } else {
            $mid = $repo->db()->insert('medicines', $row + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
        }
        AuditLogger::log($m ? 'inventory.medicine_updated' : 'inventory.medicine_created', $mid, 'medicine', ['code' => $d['code']]);
        Session::flash('success', 'Medicine saved.');
        Response::redirect('/pharmacy/medicines/' . $mid);
    }

    public function batchAction(Request $request, string $id, string $action): void
    {
        $repo = new PharmacyRepository();
        $b = $repo->batch((int) $id) ?? Response::abort(404);
        $svc = new InventoryService($repo);
        try {
            match ($action) {
                'adjust'   => $svc->adjust((int) $b['id'], (int) $request->input('delta', '0'), (string) $request->input('reason', ''), (string) $request->input('note', '')),
                'status'   => $svc->setStatus((int) $b['id'], (string) $request->input('status', ''), (string) $request->input('reason', '')),
                'writeoff' => $svc->writeOff((int) $b['id'], (string) $request->input('reason', '')),
                default    => Response::abort(404),
            };
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/pharmacy/medicines/' . (int) $b['medicine_id'] . '#b' . (int) $b['id']);
        }
        Session::flash('success', 'Stock updated.');
        Response::redirect('/pharmacy/medicines/' . (int) $b['medicine_id'] . '#b' . (int) $b['id']);
    }

    // ---------- receiving & suppliers ----------

    public function receiveForm(Request $request): void
    {
        $repo = new PharmacyRepository();
        $this->view('pharmacy/receive', [
            'pageTitle' => 'Receive stock', 'medicines' => $repo->activeMedicines(), 'suppliers' => $repo->suppliers(true),
            'receipts' => $repo->receipts(20), 'lines' => Session::get('_grn_lines', [[]]),
        ]);
        Session::forget('_grn_lines');
    }

    public function receive(Request $request): void
    {
        $lines = $request->input('lines', []);
        $lines = is_array($lines) ? array_values($lines) : [];
        try {
            (new InventoryService())->receive(
                ctype_digit((string) $request->input('supplier_id', '')) ? (int) $request->input('supplier_id') : null,
                (string) $request->input('supplier_invoice', ''), (string) $request->input('received_on', ''), $lines, (string) $request->input('notes', '')
            );
        } catch (\RuntimeException $e) {
            Session::put('_grn_lines', $lines);
            $this->failBack([], $request->only(['supplier_id', 'supplier_invoice', 'received_on', 'notes']), $e->getMessage());
        }
        Session::flash('success', 'Stock received into inventory.');
        Response::redirect('/pharmacy/receive');
    }

    public function suppliers(Request $request): void
    {
        $this->view('pharmacy/suppliers', ['pageTitle' => 'Suppliers', 'suppliers' => (new PharmacyRepository())->suppliers()]);
    }

    public function saveSupplier(Request $request, ?string $id = null): void
    {
        $repo = new PharmacyRepository();
        $s = $id ? ($repo->supplier((int) $id) ?? Response::abort(404)) : null;
        $d = $this->validate($request->only(['name', 'contact_person', 'phone', 'email', 'address', 'is_active']), [
            'name' => 'required|max:150', 'contact_person' => 'max:120', 'phone' => 'phone|max:30', 'email' => 'email|max:190', 'address' => 'max:255',
        ]);
        if ($repo->db()->value('SELECT 1 FROM suppliers WHERE name = ? AND id <> ?', [$d['name'], (int) ($s['id'] ?? 0)])) {
            $this->failBack(['name' => 'A supplier with this name already exists.'], $d);
        }
        $row = ['name' => $d['name'], 'contact_person' => $d['contact_person'] ?: null, 'phone' => $d['phone'] ?: null,
            'email' => $d['email'] ?: null, 'address' => $d['address'] ?: null, 'is_active' => ($s === null || $d['is_active'] === '1') ? 1 : 0];
        if ($s) {
            $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
            $repo->db()->run("UPDATE suppliers SET $sets, updated_at = UTC_TIMESTAMP() WHERE id = ?", [...array_values($row), (int) $s['id']]);
        } else {
            $repo->db()->insert('suppliers', $row + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
        }
        AuditLogger::log('inventory.supplier_saved', $s ? (int) $s['id'] : null, 'supplier');
        Session::flash('success', 'Supplier saved.');
        Response::redirect('/pharmacy/suppliers');
    }
}
