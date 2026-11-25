<?php
declare(strict_types=1);

namespace MediFlow\Records;

use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Portal\ValidationFailed;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Sequence;
use RuntimeException;

/**
 * Records department: every kind of record the hospital keeps (case-note files, births, deaths, consents, incoming
 * referrals, medico-legal, correspondence, administrative…), with files, full version history and a restorable trash.
 *
 * Offline drafts: the browser queues records created or edited without a connection and uploads them later through
 * save() with a client UUID. The UUID makes a re-sent upload apply exactly once; the base version stops an offline
 * edit from silently overwriting a change someone else made in the meantime (RecordConflict).
 */
final class RecordService
{
    public const MAX_FILES = 10;
    public const MAX_BYTES = 15 * 1024 * 1024;
    /** Accepted content types (checked from the file's bytes, not its name) => stored extension. */
    public const ALLOWED = [
        'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'text/plain' => 'txt', 'text/csv' => 'csv',
    ];
    private const INLINE = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    // ---------- types ----------

    public static function types(bool $activeOnly = false): array
    {
        return Database::instance()->all('SELECT t.*, (SELECT COUNT(*) FROM records r WHERE r.record_type_id = t.id AND r.status <> \'deleted\') AS record_count
            FROM record_types t' . ($activeOnly ? ' WHERE t.is_active = 1' : '') . ' ORDER BY t.is_active DESC, t.name');
    }

    public function saveType(?array $type, array $d): int
    {
        $db = Database::instance();
        $name = trim((string) $d['name']);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new ValidationFailed(['name' => 'Give the record type a name (up to 120 characters).']);
        }
        if ($db->value('SELECT id FROM record_types WHERE name = ? AND id <> ?', [$name, (int) ($type['id'] ?? 0)])) {
            throw new ValidationFailed(['name' => 'A record type with that name already exists.']);
        }
        $years = trim((string) ($d['retention_years'] ?? ''));
        if ($years !== '' && (!ctype_digit($years) || (int) $years < 1 || (int) $years > 200)) {
            throw new ValidationFailed(['retention_years' => 'Retention must be a number of years (1–200), or empty.']);
        }
        $row = ['name' => $name, 'code' => mb_substr(trim((string) ($d['code'] ?? '')), 0, 20) ?: null, 'description' => mb_substr(trim((string) ($d['description'] ?? '')), 0, 255) ?: null,
            'requires_patient' => !empty($d['requires_patient']) ? 1 : 0, 'retention_years' => $years === '' ? null : (int) $years,
            'is_active' => !empty($d['is_active']) ? 1 : 0, 'updated_at' => now_utc()];
        if ($type) {
            $db->run('UPDATE record_types SET name = ?, code = ?, description = ?, requires_patient = ?, retention_years = ?, is_active = ?, updated_at = ? WHERE id = ?',
                [...array_values($row), (int) $type['id']]);
            AuditLogger::log('records.type_updated', (int) $type['id'], 'record_type');
            return (int) $type['id'];
        }
        $id = $db->insert('record_types', $row + ['created_at' => now_utc()]);
        AuditLogger::log('records.type_created', $id, 'record_type');
        return $id;
    }

    // ---------- reading ----------

    /** Restricted records are visible only to people who manage records. */
    public static function canSee(array $record): bool
    {
        if (can('records.manage')) {
            return true;
        }
        // Restricted records are for the records department; a draft is work in progress, so only its author sees it.
        return $record['confidentiality'] !== 'restricted' && ($record['status'] !== 'draft' || (int) $record['created_by'] === (int) Auth::id());
    }

    public static function find(int $id): ?array
    {
        return Database::instance()->one("SELECT r.*, t.name AS type_name, t.requires_patient, t.retention_years, p.patient_no, p.first_name, p.last_name,
                CONCAT(c.first_name, ' ', c.last_name) AS created_by_name, CONCAT(u.first_name, ' ', u.last_name) AS updated_by_name,
                CONCAT(d.first_name, ' ', d.last_name) AS deleted_by_name
            FROM records r JOIN record_types t ON t.id = r.record_type_id LEFT JOIN patients p ON p.id = r.patient_id
            LEFT JOIN users c ON c.id = r.created_by LEFT JOIN users u ON u.id = r.updated_by LEFT JOIN users d ON d.id = r.deleted_by
            WHERE r.id = ?", [$id]);
    }

    public static function files(int $recordId): array
    {
        return Database::instance()->all("SELECT f.*, CONCAT(u.first_name, ' ', u.last_name) AS uploaded_by_name FROM record_files f LEFT JOIN users u ON u.id = f.uploaded_by
            WHERE f.record_id = ? AND f.deleted_at IS NULL ORDER BY f.id", [$recordId]);
    }

    public static function history(int $recordId): array
    {
        return Database::instance()->all("SELECT v.*, CONCAT(u.first_name, ' ', u.last_name) AS changed_by_name FROM record_versions v LEFT JOIN users u ON u.id = v.changed_by
            WHERE v.record_id = ? ORDER BY v.id DESC LIMIT 100", [$recordId]);
    }

    /** @return array{rows: array, total: int, per_page: int} */
    public static function search(array $f, int $page, int $perPage = 30): array
    {
        $where = ['r.status = ?'];
        $params = [in_array($f['status'] ?? '', ['draft', 'deleted'], true) ? $f['status'] : 'active'];
        if (!can('records.manage')) {
            $where[] = "r.confidentiality = 'normal'";
        }
        if (!empty($f['type'])) {
            $where[] = 'r.record_type_id = ?';
            $params[] = (int) $f['type'];
        }
        if (!empty($f['patient'])) {
            $where[] = 'r.patient_id = ?';
            $params[] = (int) $f['patient'];
        }
        if (($f['status'] ?? '') === 'draft' && empty($f['all_drafts'])) {
            $where[] = 'r.created_by = ?'; // drafts are the author's work in progress
            $params[] = (int) Auth::id();
        }
        if (!empty($f['q'])) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], (string) $f['q']) . '%';
            $where[] = '(r.title LIKE ? OR r.ref = ? OR r.reference_no LIKE ? OR p.patient_no = ? OR CONCAT(p.first_name, \' \', p.last_name) LIKE ?)';
            array_push($params, $like, strtoupper((string) $f['q']), $like, strtoupper((string) $f['q']), $like);
        }
        if (!empty($f['from']) && valid_date($f['from'])) {
            $where[] = 'COALESCE(r.record_date, DATE(r.created_at)) >= ?';
            $params[] = $f['from'];
        }
        if (!empty($f['to']) && valid_date($f['to'])) {
            $where[] = 'COALESCE(r.record_date, DATE(r.created_at)) <= ?';
            $params[] = $f['to'];
        }
        $w = 'WHERE ' . implode(' AND ', $where);
        $db = Database::instance();
        $from = 'FROM records r JOIN record_types t ON t.id = r.record_type_id LEFT JOIN patients p ON p.id = r.patient_id';
        $total = (int) $db->value("SELECT COUNT(*) $from $w", $params);
        $rows = $db->all("SELECT r.*, t.name AS type_name, p.patient_no, p.first_name, p.last_name,
                (SELECT COUNT(*) FROM record_files f WHERE f.record_id = r.id AND f.deleted_at IS NULL) AS file_count
            $from $w ORDER BY r.updated_at DESC, r.id DESC LIMIT " . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage), $params);
        return ['rows' => $rows, 'total' => $total, 'per_page' => $perPage];
    }

    // ---------- writing ----------

    /**
     * Create ($record = null) or edit a record. $intent: 'draft' keeps a new record as a draft; 'final' files it.
     * Filed records never go back to draft. With $clientUuid (offline queue) a repeated upload returns the first result.
     * @param array<int, array> $files normalised $_FILES entries
     * @return array{id:int, ref:string, status:string, duplicate:bool}
     */
    public function save(?array $record, array $d, string $intent, array $files, ?string $clientUuid = null, ?int $baseVersion = null): array
    {
        $db = Database::instance();
        $clientUuid = $clientUuid !== null && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', strtolower($clientUuid)) ? strtolower($clientUuid) : null;

        // Idempotency: this exact upload was already applied (e.g. the connection dropped before the reply arrived).
        if ($clientUuid !== null) {
            $done = $record === null
                ? $db->one('SELECT id, ref, status FROM records WHERE client_uuid = ?', [$clientUuid])
                : $db->one('SELECT r.id, r.ref, r.status FROM record_versions v JOIN records r ON r.id = v.record_id WHERE v.client_uuid = ?', [$clientUuid]);
            if ($done) {
                return ['id' => (int) $done['id'], 'ref' => $done['ref'], 'status' => $done['status'], 'duplicate' => true];
            }
        }
        if ($record !== null && $record['status'] === 'deleted') {
            throw new RuntimeException('This record is in the trash. Restore it before editing.');
        }
        if ($record !== null && $baseVersion !== null && $baseVersion !== (int) $record['version']) {
            throw new RecordConflict((int) $record['version']);
        }
        $row = $this->validate($d);
        $checked = $this->checkFiles($files, $record ? count(self::files((int) $record['id'])) : 0);

        $moved = [];
        try {
            $result = $db->transaction(function () use ($db, $record, $row, $intent, $checked, $clientUuid, &$moved) {
                if ($record === null) {
                    $status = $intent === 'draft' ? 'draft' : 'active';
                    $id = $db->insert('records', $row + [
                        'ref' => 'REC-' . str_pad((string) Sequence::next('record', $db), 6, '0', STR_PAD_LEFT),
                        'status' => $status, 'version' => 1, 'client_uuid' => $clientUuid,
                        'created_by' => Auth::id(), 'updated_by' => Auth::id(), 'created_at' => now_utc(), 'updated_at' => now_utc(),
                    ]);
                    $action = 'created';
                } else {
                    $locked = $db->one('SELECT * FROM records WHERE id = ? FOR UPDATE', [(int) $record['id']]);
                    if ((int) $locked['version'] !== (int) $record['version']) {
                        throw new RecordConflict((int) $locked['version']);
                    }
                    $status = $locked['status'] === 'draft' && $intent === 'final' ? 'active' : $locked['status'];
                    $this->snapshot($locked, 'edit', $clientUuid);
                    $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
                    $db->run("UPDATE records SET $sets, status = ?, version = version + 1, updated_by = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?",
                        [...array_values($row), $status, Auth::id(), (int) $locked['id']]);
                    $id = (int) $locked['id'];
                    $action = $locked['status'] === 'draft' && $status === 'active' ? 'filed' : 'edited';
                }
                foreach ($checked as $f) {
                    $moved[] = $this->storeFile($id, $f);
                }
                return ['id' => $id, 'status' => $status, 'action' => $action];
            });
        } catch (\Throwable $e) {
            foreach ($moved as $abs) {
                @unlink($abs); // the database change was rolled back, so remove the files it would have referenced
            }
            if ($e instanceof \PDOException && ($e->errorInfo[1] ?? 0) === 1062 && $clientUuid !== null) {
                return $this->save($record, $d, $intent, [], $clientUuid, null); // raced with an identical upload: return that one
            }
            throw $e;
        }
        $ref = (string) $db->value('SELECT ref FROM records WHERE id = ?', [$result['id']]);
        AuditLogger::log('records.' . $result['action'], $result['id'], 'record', ['files' => count($checked), 'offline' => $clientUuid !== null]);
        return ['id' => $result['id'], 'ref' => $ref, 'status' => $result['status'], 'duplicate' => false];
    }

    /** Move to the trash (restorable). */
    public function delete(array $record, string $reason): void
    {
        if ($record['status'] === 'deleted') {
            throw new RuntimeException('This record is already in the trash.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw new RuntimeException('Give the reason for deleting this record.');
        }
        $db = Database::instance();
        $db->transaction(function () use ($db, $record, $reason) {
            $this->snapshot($record, 'delete', null);
            $db->run("UPDATE records SET status_before_delete = status, status = 'deleted', deleted_by = ?, deleted_at = UTC_TIMESTAMP(), delete_reason = ?,
                      version = version + 1, updated_at = UTC_TIMESTAMP() WHERE id = ?", [Auth::id(), mb_substr(trim($reason), 0, 255), (int) $record['id']]);
        });
        AuditLogger::log('records.deleted', (int) $record['id'], 'record');
    }

    public function restore(array $record): void
    {
        if ($record['status'] !== 'deleted') {
            throw new RuntimeException('This record is not in the trash.');
        }
        $db = Database::instance();
        $db->transaction(function () use ($db, $record) {
            $this->snapshot($record, 'restore', null);
            $db->run("UPDATE records SET status = COALESCE(status_before_delete, 'active'), status_before_delete = NULL, deleted_by = NULL, deleted_at = NULL,
                      delete_reason = NULL, version = version + 1, updated_by = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?", [Auth::id(), (int) $record['id']]);
        });
        AuditLogger::log('records.restored', (int) $record['id'], 'record');
    }

    /** Permanently remove a record that is already in the trash, with its files and history. The audit entry remains. */
    public function purge(array $record, string $confirmRef): void
    {
        if ($record['status'] !== 'deleted') {
            throw new RuntimeException('Only records in the trash can be deleted permanently.');
        }
        if (strtoupper(trim($confirmRef)) !== $record['ref']) {
            throw new RuntimeException('Type the record reference (' . $record['ref'] . ') to confirm permanent deletion.');
        }
        $db = Database::instance();
        $paths = $db->run('SELECT stored_path FROM record_files WHERE record_id = ?', [(int) $record['id']])->fetchAll(\PDO::FETCH_COLUMN);
        $db->transaction(function () use ($db, $record) {
            $db->run('DELETE FROM record_files WHERE record_id = ?', [(int) $record['id']]);
            $db->run('DELETE FROM record_versions WHERE record_id = ?', [(int) $record['id']]);
            $db->run('DELETE FROM records WHERE id = ?', [(int) $record['id']]);
        });
        foreach ($paths as $rel) {
            if ($abs = self::absolutePath((string) $rel)) {
                @unlink($abs);
            }
        }
        @rmdir(Config::storagePath('uploads/records/' . self::folder((int) $record['id'])));
        AuditLogger::log('records.purged', (int) $record['id'], 'record', ['ref' => $record['ref'], 'files' => count($paths)]);
    }

    public function removeFile(array $record, int $fileId): void
    {
        $db = Database::instance();
        $f = $db->one('SELECT * FROM record_files WHERE id = ? AND record_id = ? AND deleted_at IS NULL', [$fileId, (int) $record['id']])
            ?? throw new RuntimeException('File not found.');
        $db->run('UPDATE record_files SET deleted_at = UTC_TIMESTAMP(), deleted_by = ? WHERE id = ?', [Auth::id(), $fileId]);
        AuditLogger::log('records.file_removed', (int) $record['id'], 'record', ['file_id' => $fileId, 'name' => $f['original_name']]);
    }

    public static function absolutePath(string $rel): ?string
    {
        if (!preg_match('#^records/[0-9a-f]{32}/[0-9a-f]{32}\.(pdf|jpg|png|webp|docx|xlsx|txt|csv)$#', $rel)) {
            return null;
        }
        $abs = Config::storagePath('uploads/' . $rel);
        return is_file($abs) ? $abs : null;
    }

    public static function inline(string $mime): bool
    {
        return in_array($mime, self::INLINE, true);
    }

    public static function maxBytes(): int
    {
        $ini = static function (string $k): int {
            $v = trim((string) ini_get($k));
            $n = (int) $v;
            return match (strtolower(substr($v, -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
        };
        return min(self::MAX_BYTES, $ini('upload_max_filesize') ?: PHP_INT_MAX, $ini('post_max_size') ?: PHP_INT_MAX);
    }

    // ---------- internals ----------

    private function validate(array $d): array
    {
        $errors = [];
        $type = Database::instance()->one('SELECT * FROM record_types WHERE id = ? AND is_active = 1', [(int) ($d['record_type_id'] ?? 0)]);
        if (!$type) {
            $errors['record_type_id'] = 'Choose the type of record.';
        }
        $title = trim((string) ($d['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 190) {
            $errors['title'] = 'Give the record a title (up to 190 characters).';
        }
        $date = trim((string) ($d['record_date'] ?? ''));
        if ($date !== '' && (!valid_date($date) || $date > local_now()->format('Y-m-d'))) {
            $errors['record_date'] = 'Enter a valid date that is not in the future.';
        }
        $patientId = null;
        $no = strtoupper(trim((string) ($d['patient_no'] ?? '')));
        if ($no !== '') {
            $patientId = (int) Database::instance()->value("SELECT id FROM patients WHERE patient_no = ? AND status <> 'archived'", [$no]) ?: null;
            if (!$patientId) {
                $errors['patient_no'] = 'No patient has the number ' . $no . '.';
            }
        } elseif ($type && (int) $type['requires_patient']) {
            $errors['patient_no'] = 'This type of record belongs to a patient: enter their patient number.';
        }
        $details = (string) ($d['details'] ?? '');
        if (mb_strlen($details) > 60000) {
            $errors['details'] = 'The details are too long (60,000 characters at most). Attach a file instead.';
        }
        if (!mb_check_encoding($title . $details . ($d['reference_no'] ?? ''), 'UTF-8')) {
            $errors['details'] = 'The text contains invalid characters. Paste it as plain text.';
        }
        if ($errors) {
            throw new ValidationFailed($errors);
        }
        return [
            'record_type_id' => (int) $type['id'], 'patient_id' => $patientId, 'title' => $title, 'record_date' => $date ?: null,
            'reference_no' => mb_substr(trim((string) ($d['reference_no'] ?? '')), 0, 60) ?: null, 'details' => trim($details) ?: null,
            'confidentiality' => ($d['confidentiality'] ?? '') === 'restricted' ? 'restricted' : 'normal',
        ];
    }

    /** Validate every file before anything is written. @return array<int, array{tmp:string,name:string,mime:string,size:int}> */
    private function checkFiles(array $files, int $existing): array
    {
        $out = [];
        foreach ($files as $file) {
            $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $name = mb_substr(preg_replace('/[^\w.\- ()]+/u', '_', basename((string) ($file['name'] ?? 'file'))) ?: 'file', 0, 200);
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (int) $file['size'] > self::maxBytes()) {
                throw new ValidationFailed(['files' => "$name is too large (" . round(self::maxBytes() / 1048576) . ' MB at most per file).']);
            }
            if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || (int) $file['size'] <= 0) {
                throw new ValidationFailed(['files' => "$name could not be uploaded. Please try again."]);
            }
            $mime = $this->detect($file['tmp_name'], $name);
            if ($mime === null) {
                throw new ValidationFailed(['files' => "$name is not an accepted file type (PDF, JPEG, PNG, WebP, Word .docx, Excel .xlsx, text or CSV)."]);
            }
            $out[] = ['tmp' => $file['tmp_name'], 'name' => $name, 'mime' => $mime, 'size' => (int) $file['size']];
        }
        if ($existing + count($out) > self::MAX_FILES) {
            throw new ValidationFailed(['files' => 'A record can hold at most ' . self::MAX_FILES . ' files.']);
        }
        return $out;
    }

    /** Content-based type detection; Office files must be real OOXML packages (macro-enabled formats are refused). */
    private function detect(string $tmp, string $name): ?string
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $head = (string) file_get_contents($tmp, false, null, 0, 4096);
        if ($mime === 'application/pdf') {
            return str_starts_with($head, '%PDF-') ? $mime : null;
        }
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return @getimagesize($tmp) ? $mime : null;
        }
        if (in_array($ext, ['docx', 'xlsx'], true) && str_starts_with($head, "PK\x03\x04")) {
            $zip = (string) file_get_contents($tmp, false, null, 0, 65536);
            $ooxml = str_contains($zip, '[Content_Types].xml') && !str_contains($zip, 'vbaProject.bin');
            return $ooxml ? ($ext === 'docx' ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') : null;
        }
        if (in_array($ext, ['txt', 'csv'], true) && (str_starts_with($mime, 'text/') || $mime === 'application/csv') && mb_check_encoding($head, 'UTF-8') && !str_contains($head, "\0")) {
            return $ext === 'csv' ? 'text/csv' : 'text/plain';
        }
        return null;
    }

    private function storeFile(int $recordId, array $f): string
    {
        $rel = 'records/' . self::folder($recordId) . '/' . bin2hex(random_bytes(16)) . '.' . self::ALLOWED[$f['mime']];
        $abs = Config::storagePath('uploads/' . $rel);
        if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0750, true)) {
            throw new RuntimeException('Record storage is not writable. Contact your administrator.');
        }
        if (!move_uploaded_file($f['tmp'], $abs)) {
            throw new RuntimeException('The file ' . $f['name'] . ' could not be saved.');
        }
        @chmod($abs, 0640);
        Database::instance()->insert('record_files', [
            'record_id' => $recordId, 'original_name' => $f['name'], 'stored_path' => $rel, 'mime' => $f['mime'], 'size_bytes' => $f['size'],
            'sha256' => hash_file('sha256', $abs), 'uploaded_by' => Auth::id(), 'created_at' => now_utc(),
        ]);
        return $abs;
    }

    /** Folder name derived from the record id and the installation key: not guessable, stable for the record. */
    private static function folder(int $recordId): string
    {
        return substr(hash_hmac('sha256', 'record-files|' . $recordId, (string) Config::get('app.key', '')), 0, 32);
    }

    private function snapshot(array $record, string $action, ?string $clientUuid): void
    {
        $keep = array_intersect_key($record, array_flip(['record_type_id', 'patient_id', 'title', 'record_date', 'reference_no', 'details', 'confidentiality', 'status']));
        Database::instance()->insert('record_versions', [
            'record_id' => (int) $record['id'], 'version' => (int) $record['version'], 'action' => $action,
            'snapshot' => json_encode($keep, JSON_UNESCAPED_UNICODE), 'changed_by' => Auth::id(), 'client_uuid' => $clientUuid, 'created_at' => now_utc(),
        ]);
    }
}
