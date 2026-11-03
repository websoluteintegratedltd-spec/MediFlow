<?php
declare(strict_types=1);

namespace MediFlow\Services;

use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Core\Request;

/**
 * Append-only audit trail with a SHA-256 hash chain: each row's hash covers its own content and the
 * previous row's hash, so editing or deleting a historic row breaks verification from that point on.
 * Callers must not pass passwords, tokens or clinical content in $meta — only identifiers and field names.
 */
final class AuditLogger
{
    private const SENSITIVE_KEYS = ['password', 'pass', 'secret', 'token', 'key', 'db_pass', 'card', 'cvv', 'note', 'notes', 'diagnosis'];

    public static function log(string $action, ?int $entityId = null, ?string $entityType = null, array $meta = [], ?int $userId = null): void
    {
        try {
            $db = Database::instance();
            $userId ??= self::currentUserId();
            $meta = self::scrub($meta);
            $row = [
                'user_id'     => $userId,
                'action'      => mb_substr($action, 0, 100),
                'entity_type' => $entityType,
                'entity_id'   => $entityId !== null ? (string) $entityId : null,
                'ip'          => Request::ip(),
                'user_agent'  => Request::userAgent(),
                'meta'        => $meta ? json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
                'created_at'  => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
            ];

            $db->transaction(function (Database $db) use ($row) {
                // Lock the tail row so concurrent writers chain correctly.
                $prev = (string) ($db->value('SELECT hash FROM audit_logs ORDER BY id DESC LIMIT 1 FOR UPDATE') ?? str_repeat('0', 64));
                $row['prev_hash'] = $prev;
                $row['hash'] = self::hashRow($row);
                $db->insert('audit_logs', $row);
            });
        } catch (\Throwable $e) {
            // Auditing must never take the hospital offline, but a failure must be visible to administrators.
            error_log('[MediFlow audit] failed to write "' . $action . '": ' . $e->getMessage());
        }
    }

    public static function hashRow(array $row): string
    {
        return hash_hmac('sha256', implode('|', [
            $row['prev_hash'], $row['user_id'] ?? '', $row['action'], $row['entity_type'] ?? '', $row['entity_id'] ?? '',
            $row['ip'] ?? '', $row['meta'] ?? '', $row['created_at'],
        ]), (string) Config::get('app.key', ''));
    }

    /** Walk the chain; returns the id of the first broken row, or null if intact. */
    public static function verifyChain(int $limit = 50000): ?int
    {
        $db   = Database::instance();
        $prev = str_repeat('0', 64);
        foreach ($db->run('SELECT * FROM audit_logs ORDER BY id ASC LIMIT ' . (int) $limit) as $row) {
            $row['created_at'] = (new \DateTimeImmutable($row['created_at']))->format('Y-m-d H:i:s.u');
            if ($row['prev_hash'] !== $prev || !hash_equals($row['hash'], self::hashRow($row))) {
                return (int) $row['id'];
            }
            $prev = $row['hash'];
        }
        return null;
    }

    private static function scrub(array $meta): array
    {
        foreach ($meta as $k => $v) {
            // Compare whole name segments ("db_pass" → db, pass) so e.g. "keys" or "email_hash" are kept.
            $segments = is_string($k) ? preg_split('/[_\.\-]/', strtolower($k)) : [];
            if ($segments && !in_array('hash', $segments, true) && array_intersect($segments, self::SENSITIVE_KEYS)) {
                $meta[$k] = '[redacted]';
                continue;
            }
            if (is_array($v)) {
                $meta[$k] = self::scrub($v);
            }
        }
        return $meta;
    }

    private static function currentUserId(): ?int
    {
        try {
            return isset($_SESSION['uid']) ? Auth::id() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
