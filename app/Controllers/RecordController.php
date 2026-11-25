<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Core\Csrf;
use MediFlow\Core\Database;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Portal\ValidationFailed;
use MediFlow\Records\RecordConflict;
use MediFlow\Records\RecordService;
use MediFlow\Services\AuditLogger;

/** Records department: every kind of hospital record, with files, history, trash and offline drafts. */
final class RecordController extends Controller
{
    private const FIELDS = ['record_type_id', 'patient_no', 'title', 'record_date', 'reference_no', 'details', 'confidentiality'];

    public function index(Request $request): void
    {
        $status = in_array($request->query('status'), ['draft', 'deleted'], true) ? (string) $request->query('status') : 'active';
        if ($status === 'deleted' && !can('records.manage')) {
            Response::abort(403);
        }
        $f = ['status' => $status, 'type' => (int) $request->query('type', 0), 'q' => mb_substr(trim((string) $request->query('q', '')), 0, 80),
              'from' => (string) $request->query('from', ''), 'to' => (string) $request->query('to', ''), 'patient' => (int) $request->query('patient', 0)];
        $page = max(1, (int) $request->query('page', 1));
        $result = RecordService::search($f, $page);
        if ($f['q'] !== '') {
            AuditLogger::log('records.searched', null, 'record', ['results' => $result['total']]);
        }
        $db = Database::instance();
        $this->view('records/index', [
            'pageTitle' => 'Records', 'f' => $f, 'result' => $result, 'page' => $page, 'types' => RecordService::types(true),
            'counts' => [
                'active' => (int) $db->value("SELECT COUNT(*) FROM records WHERE status = 'active'" . (can('records.manage') ? '' : " AND confidentiality = 'normal'")),
                'draft' => (int) $db->value("SELECT COUNT(*) FROM records WHERE status = 'draft' AND created_by = ?", [(int) \MediFlow\Auth\Auth::id()]),
                'deleted' => can('records.manage') ? (int) $db->value("SELECT COUNT(*) FROM records WHERE status = 'deleted'") : 0,
            ],
        ]);
    }

    public function create(Request $request): void
    {
        $prefill = ['record_type_id' => (string) $request->query('type', ''), 'patient_no' => ''];
        if ($pid = (int) $request->query('patient', 0)) {
            $prefill['patient_no'] = (string) Database::instance()->value('SELECT patient_no FROM patients WHERE id = ?', [$pid]);
        }
        $this->view('records/form', ['pageTitle' => 'New record', 'r' => null, 'prefill' => $prefill, 'types' => RecordService::types(true), 'files' => []]);
    }

    public function store(Request $request): void
    {
        $this->persist($request, null);
    }

    public function show(Request $request, string $id): void
    {
        $r = $this->load((int) $id);
        AuditLogger::log('records.viewed', (int) $r['id'], 'record');
        $this->view('records/show', ['pageTitle' => 'Record ' . $r['ref'], 'r' => $r, 'files' => RecordService::files((int) $r['id']), 'history' => RecordService::history((int) $r['id'])]);
    }

    public function edit(Request $request, string $id): void
    {
        $r = $this->load((int) $id);
        if ($r['status'] === 'deleted') {
            Session::flash('error', 'Restore this record from the trash before editing it.');
            Response::redirect('/records/' . (int) $r['id']);
        }
        $this->view('records/form', ['pageTitle' => 'Edit ' . $r['ref'], 'r' => $r, 'prefill' => [], 'types' => RecordService::types(true), 'files' => RecordService::files((int) $r['id'])]);
    }

    public function update(Request $request, string $id): void
    {
        $this->persist($request, $this->load((int) $id));
    }

    public function delete(Request $request, string $id): void
    {
        $r = $this->load((int) $id);
        $this->act($r, fn () => (new RecordService())->delete($r, (string) $request->input('reason', '')), 'Moved to the trash. It can be restored from Records › Trash.');
    }

    public function restore(Request $request, string $id): void
    {
        $r = $this->load((int) $id);
        $this->act($r, fn () => (new RecordService())->restore($r), 'Record restored.');
    }

    public function purge(Request $request, string $id): void
    {
        $r = $this->load((int) $id);
        try {
            (new RecordService())->purge($r, (string) $request->input('confirm_ref', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/records/' . (int) $r['id']);
        }
        Session::flash('success', 'Record ' . $r['ref'] . ' was permanently deleted.');
        Response::redirect('/records?status=deleted');
    }

    public function download(Request $request, string $id, string $fileId): void
    {
        $r = $this->load((int) $id);
        $f = Database::instance()->one('SELECT * FROM record_files WHERE id = ? AND record_id = ? AND deleted_at IS NULL', [(int) $fileId, (int) $r['id']]) ?? Response::abort(404);
        $path = RecordService::absolutePath($f['stored_path']) ?? Response::abort(404, 'The file is missing from storage.');
        AuditLogger::log('records.file_downloaded', (int) $r['id'], 'record', ['file_id' => (int) $f['id']]);
        $inline = $request->query('view') === '1' && RecordService::inline($f['mime']);
        header_remove('Pragma');
        header('Content-Type: ' . $f['mime']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\w.\- ()]+/u', '_', $f['original_name']) . '"');
        header('X-Content-Type-Options: nosniff');
        header_remove('Content-Security-Policy');
        if ($f['mime'] !== 'application/pdf') {
            header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
        }
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    public function removeFile(Request $request, string $id, string $fileId): void
    {
        $r = $this->load((int) $id);
        $this->act($r, fn () => (new RecordService())->removeFile($r, (int) $fileId), 'File removed from the record (kept in secure storage for audit).', '#files');
    }

    public function export(Request $request): void
    {
        $f = ['status' => (string) $request->query('status', 'active'), 'type' => (int) $request->query('type', 0), 'q' => (string) $request->query('q', ''),
              'from' => (string) $request->query('from', ''), 'to' => (string) $request->query('to', '')];
        $rows = RecordService::search($f, 1, 5000)['rows'];
        AuditLogger::log('records.exported', null, 'record', ['rows' => count($rows)]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="records-' . gmdate('Ymd') . '.csv"');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Reference', 'Type', 'Title', 'Record date', 'Patient no', 'Patient', 'External ref', 'Confidentiality', 'Files', 'Last updated']);
        foreach ($rows as $r) {
            fputcsv($out, array_map(static fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, [
                $r['ref'], $r['type_name'], $r['title'], $r['record_date'], $r['patient_no'], $r['patient_no'] ? $r['last_name'] . ', ' . $r['first_name'] : '',
                $r['reference_no'], $r['confidentiality'], $r['file_count'], utc_to_local($r['updated_at'])->format('Y-m-d H:i'),
            ]));
        }
        exit;
    }

    // ---------- record types ----------

    public function types(Request $request): void
    {
        $this->view('records/types', ['pageTitle' => 'Record types', 'types' => RecordService::types()]);
    }

    public function saveType(Request $request, ?string $id = null): void
    {
        $type = $id ? (Database::instance()->one('SELECT * FROM record_types WHERE id = ?', [(int) $id]) ?? Response::abort(404)) : null;
        $d = $request->only(['name', 'code', 'description', 'retention_years']) + ['requires_patient' => $request->input('requires_patient') === '1',
            'is_active' => $type ? $request->input('is_active') === '1' : true];
        try {
            $tid = (new RecordService())->saveType($type, $d);
        } catch (ValidationFailed $e) {
            $this->failBack($e->errors, $d);
        }
        Session::flash('success', $type ? 'Record type updated.' : 'Record type added.');
        Response::redirect('/records/types#t' . $tid);
    }

    // ---------- offline drafts ----------

    /** Fresh CSRF token for the offline queue (the cached form's token may be stale). */
    public function token(Request $request): void
    {
        Response::json(['token' => Csrf::token(), 'user' => (int) \MediFlow\Auth\Auth::id()]);
    }

    /**
     * Upload endpoint for the browser (online saves and the offline queue). Always JSON:
     * 200 {ok, id, ref, status, url, duplicate} · 422 {errors} · 409 {conflict, version} · 400/404 {error}.
     */
    public function sync(Request $request): void
    {
        $recordId = (int) $request->input('record_id', 0);
        $record = $recordId ? RecordService::find($recordId) : null;
        if ($recordId && (!$record || !RecordService::canSee($record))) {
            Response::json(['error' => 'That record no longer exists or you cannot see it.'], 404);
        }
        $base = $request->input('base_version', '');
        try {
            $r = (new RecordService())->save($record, $request->only(self::FIELDS), $request->input('intent') === 'draft' ? 'draft' : 'final',
                $this->uploadedFiles(), (string) $request->input('client_uuid', '') ?: null, $base === '' ? null : (int) $base);
        } catch (ValidationFailed $e) {
            Response::json(['errors' => $e->errors], 422);
        } catch (RecordConflict $e) {
            Response::json(['conflict' => true, 'version' => $e->currentVersion, 'error' => $e->getMessage()], 409);
        } catch (\RuntimeException $e) {
            Response::json(['error' => $e->getMessage()], 400);
        }
        Response::json(['ok' => true, 'id' => $r['id'], 'ref' => $r['ref'], 'status' => $r['status'], 'duplicate' => $r['duplicate'], 'url' => url('/records/' . $r['id'])]);
    }

    // ---------- helpers ----------

    private function persist(Request $request, ?array $record): never
    {
        $intent = $request->input('intent') === 'draft' ? 'draft' : 'final';
        $d = $request->only(self::FIELDS);
        try {
            $r = (new RecordService())->save($record, $d, $intent, $this->uploadedFiles(), (string) $request->input('client_uuid', '') ?: null,
                $record ? (int) $request->input('base_version', $record['version']) : null);
        } catch (ValidationFailed $e) {
            $this->failBack($e->errors, $d);
        } catch (RecordConflict $e) {
            $this->failBack(['title' => $e->getMessage()], $d, 'Someone else changed this record while you were editing. Reload it and apply your changes again.');
        } catch (\RuntimeException $e) {
            $this->failBack(['files' => $e->getMessage()], $d, $e->getMessage());
        }
        Session::flash('success', $r['status'] === 'draft' ? 'Draft saved. File it when it is complete.' : 'Record ' . $r['ref'] . ' saved.');
        Response::redirect('/records/' . $r['id']);
    }

    /** @return array<int, array> */
    private function uploadedFiles(): array
    {
        $f = $_FILES['files'] ?? null;
        if (!$f || !is_array($f['name'])) {
            return [];
        }
        $out = [];
        foreach (array_keys($f['name']) as $i) {
            $out[] = ['name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        }
        return $out;
    }

    private function load(int $id): array
    {
        $r = RecordService::find($id) ?? Response::abort(404);
        if (!RecordService::canSee($r)) {
            AuditLogger::log('access.denied', $id, 'record', ['reason' => 'restricted record']);
            Response::abort(403, 'This record is restricted to the records department.');
        }
        return $r;
    }

    private function act(array $r, callable $fn, string $ok, string $anchor = ''): never
    {
        try {
            $fn();
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/records/' . (int) $r['id'] . $anchor);
        }
        Session::flash('success', $ok);
        Response::redirect('/records/' . (int) $r['id'] . $anchor);
    }
}
