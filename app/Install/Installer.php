<?php
declare(strict_types=1);

namespace MediFlow\Install;

use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Core\Migrator;
use MediFlow\Core\Request;
use MediFlow\Core\Security;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\SettingsService;
use PDO;
use RuntimeException;

/**
 * Performs the installation once the wizard has collected everything:
 * write private config → migrate → hospital profile → first Super Administrator → lock.
 */
final class Installer
{
    public const KEY_FILE = '/storage/install-key.php';

    /**
     * Installer key: a one-time secret written to the server's file system. Typing it proves the person
     * installing has access to the hosting account, so a stranger who finds a freshly uploaded copy
     * cannot install it (and become its administrator) first.
     */
    public static function installerKey(): string
    {
        $file = MF_ROOT . self::KEY_FILE;
        if (is_file($file) && preg_match('/KEY:([A-Z0-9\-]{29})/', (string) file_get_contents($file), $m)) {
            return $m[1];
        }
        $key = implode('-', str_split(strtoupper(bin2hex(random_bytes(12))), 4));
        $body = "<?php exit; ?>\n# MediFlow installer key — open this file in cPanel File Manager and copy the key below.\n# This file is deleted automatically when installation completes.\nKEY:$key\n";
        if (@file_put_contents($file, $body, LOCK_EX) === false) {
            throw new RuntimeException('Could not write the installer key to /storage. Check folder permissions.');
        }
        @chmod($file, 0640);
        return $key;
    }

    /** @return array{0: PDO, 1: string} connection and server version */
    public static function testDatabase(array $db): array
    {
        try {
            $pdo = Database::connect($db);
        } catch (\PDOException $e) {
            // Map common errors to plain language; never echo the password back.
            $code = (int) ($e->errorInfo[1] ?? 0);
            $msg = match (true) {
                $code === 1045 => 'Access denied: check the database username and password, and that the user is assigned to the database in cPanel.',
                $code === 1049 => 'The database does not exist. Create it in cPanel → MySQL Databases first.',
                $code === 1044 => 'The user does not have privileges on this database. Assign ALL PRIVILEGES in cPanel.',
                $code === 2002 || str_contains($e->getMessage(), 'getaddrinfo') => 'Could not reach the database server. On cPanel the host is usually "localhost".',
                default => 'Database connection failed (error ' . ($code ?: 'unknown') . ').',
            };
            throw new RuntimeException($msg);
        }
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        [$ok, $label] = Requirements::databaseVersion($version);
        if (!$ok) {
            throw new RuntimeException("Unsupported database server: $label.");
        }
        $existing = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('schema_migrations','users','audit_logs')")->fetchColumn();
        if ($existing > 0 && (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'")->fetchColumn() > 0) {
            $hasUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            if ($hasUsers > 0) {
                throw new RuntimeException('This database already contains a MediFlow installation with user accounts. Use an empty database — existing hospital data is never overwritten by the installer.');
            }
        }
        // Privilege smoke test: can we create/drop a table?
        try {
            $pdo->exec('CREATE TABLE IF NOT EXISTS mf_install_probe (id INT) ENGINE=InnoDB');
            $pdo->exec('DROP TABLE mf_install_probe');
        } catch (\PDOException) {
            throw new RuntimeException('The database user cannot create tables. Grant ALL PRIVILEGES on this database in cPanel.');
        }
        return [$pdo, $label];
    }

    /**
     * @param array $state wizard state: db, hospital (form fields), logo, admin
     */
    public static function install(array $state): void
    {
        $db = $state['db'];
        [$pdo] = self::testDatabase($db);

        $appKey = base64_encode(random_bytes(32));
        $installId = Security::uuid4();
        $env = [
            'app' => [
                'key'             => $appKey,
                'installation_id' => $installId,
                'installed_at'    => gmdate('c'),
                'url'             => (Request::isHttps() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . Request::basePath(),
                'timezone'        => $state['hospital']['timezone'],
                'force_https'     => Request::isHttps(),
                'debug'           => false,
            ],
            'db' => [
                'host' => $db['host'], 'port' => (int) $db['port'], 'name' => $db['name'],
                'user' => $db['user'], 'pass' => $db['pass'],
            ],
        ];

        // 1. Schema first: if migrations fail we have not yet written config, so the installer can simply be retried.
        (new Migrator($pdo))->migrate();

        // 2. Private configuration.
        self::writeEnv($env);
        Config::load();

        $database = Database::instance();

        // 3. Hospital profile.
        $values = [];
        foreach (SettingsService::profileFields() as $field => [$key]) {
            $v = $state['hospital'][$field] ?? '';
            $values[$key] = $v === '' ? null : $v;
        }
        $values['hospital.logo'] = $state['logo'] ?? null;
        $values['privacy.ai_external_processing'] = '0';
        SettingsService::setMany($values, null, $database);

        // 4. First Super Administrator.
        $a = $state['admin'];
        $userId = $database->transaction(function (Database $d) use ($a) {
            $roleId = (int) $d->value("SELECT id FROM roles WHERE slug = 'super_admin'");
            return $d->insert('users', [
                'uuid'                => Security::uuid4(),
                'role_id'             => $roleId,
                'first_name'          => $a['first_name'],
                'last_name'           => $a['last_name'],
                'email'               => mb_strtolower($a['email']),
                'password_hash'       => $a['password_hash'],
                'status'              => 'active',
                'password_changed_at' => gmdate('Y-m-d H:i:s'),
                'created_at'          => gmdate('Y-m-d H:i:s'),
                'updated_at'          => gmdate('Y-m-d H:i:s'),
            ]);
        });

        AuditLogger::log('system.installed', null, 'installation', ['installation_id' => $installId, 'version' => Config::get('app.version')], $userId);

        // 5. Lock the installer.
        $lock = Config::storagePath('installed.lock');
        if (@file_put_contents($lock, json_encode(['installed_at' => gmdate('c'), 'installation_id' => $installId, 'version' => Config::get('app.version')]), LOCK_EX) === false) {
            throw new RuntimeException('Installation finished but the lock file could not be written. Check /storage permissions.');
        }
        @unlink(MF_ROOT . self::KEY_FILE);
    }

    private static function writeEnv(array $env): void
    {
        $file = Config::envFile();
        $php = "<?php\n// MediFlow installation configuration — generated " . gmdate('c') . " UTC.\n"
            . "// PRIVATE: contains database credentials and the application key. Never share or commit this file.\n"
            . "// Software updates never overwrite this file.\n"
            . 'return ' . var_export($env, true) . ";\n";
        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, $php, LOCK_EX) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException('Could not write config/env.php. Make the /config folder writable and try again.');
        }
        @chmod($file, 0640);
    }
}
