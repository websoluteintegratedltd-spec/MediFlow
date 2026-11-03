<?php
declare(strict_types=1);

namespace MediFlow\Services;

use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Repositories\PatientRepository;
use RuntimeException;

/**
 * Patient documents. Files are stored outside any web-served path under random names, the real type is
 * sniffed from content (never trusted from the extension or browser), and every download goes through an
 * authorised, audited controller action.
 */
final class DocumentService
{
    public const MAX_BYTES = 10 * 1024 * 1024;
    public const ALLOWED = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    public const CATEGORIES = [
        'identification' => 'Identification', 'referral' => 'Referral letter', 'consent' => 'Consent form',
        'external_report' => 'External report / result', 'insurance' => 'Insurance / HMO', 'other' => 'Other',
    ];

    public function __construct(private ?PatientRepository $repo = null)
    {
        $this->repo ??= new PatientRepository();
    }

    public function store(array $patient, array $file, string $category, string $title): int
    {
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException('The file is larger than the server allows.');
        }
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('The file could not be uploaded. Please try again.');
        }
        $limit = $this->maxBytes();
        if ($file['size'] <= 0 || $file['size'] > $limit) {
            throw new RuntimeException('Files must be smaller than ' . round($limit / 1048576) . ' MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::ALLOWED[$mime])) {
            throw new RuntimeException('Only PDF, JPEG, PNG or WebP files are accepted.');
        }
        if ($mime === 'application/pdf') {
            $head = (string) file_get_contents($file['tmp_name'], false, null, 0, 1024);
            if (!str_starts_with($head, '%PDF-')) {
                throw new RuntimeException('The PDF appears to be damaged.');
            }
        } elseif (!@getimagesize($file['tmp_name'])) {
            throw new RuntimeException('The image appears to be damaged.');
        }
        if (!isset(self::CATEGORIES[$category])) {
            $category = 'other';
        }

        $rel = 'patients/' . $patient['uuid'] . '/' . bin2hex(random_bytes(16)) . '.' . self::ALLOWED[$mime];
        $abs = Config::storagePath('uploads/' . $rel);
        if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0750, true)) {
            throw new RuntimeException('Document storage is not writable. Contact your administrator.');
        }
        if (!move_uploaded_file($file['tmp_name'], $abs)) {
            throw new RuntimeException('The file could not be saved.');
        }
        @chmod($abs, 0640);

        $original = mb_substr(preg_replace('/[^\w.\- ()]+/u', '_', basename((string) $file['name'])) ?: 'document', 0, 200);
        $id = $this->repo->insertDocument([
            'patient_id' => (int) $patient['id'], 'category' => $category, 'title' => $title ?: $original,
            'original_name' => $original, 'stored_path' => $rel, 'mime' => $mime, 'size_bytes' => (int) $file['size'],
            'sha256' => hash_file('sha256', $abs), 'uploaded_by' => Auth::id(),
        ]);
        AuditLogger::log('patient.document_uploaded', (int) $patient['id'], 'patient', ['document_id' => $id, 'category' => $category]);
        return $id;
    }

    /** Resolve a stored path safely (blocks traversal even if the DB row were tampered with). */
    public static function absolutePath(string $rel): ?string
    {
        if (!preg_match('#^patients/[0-9a-f\-]{36}/[0-9a-f]{32}\.(pdf|jpg|png|webp)$#', $rel)) {
            return null;
        }
        $abs = Config::storagePath('uploads/' . $rel);
        return is_file($abs) ? $abs : null;
    }

    public function maxBytes(): int
    {
        $ini = static function (string $k): int {
            $v = trim((string) ini_get($k));
            $n = (int) $v;
            return match (strtolower(substr($v, -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
        };
        return min(self::MAX_BYTES, $ini('upload_max_filesize') ?: PHP_INT_MAX, $ini('post_max_size') ?: PHP_INT_MAX);
    }
}
