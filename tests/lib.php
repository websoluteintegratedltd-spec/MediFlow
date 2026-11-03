<?php
declare(strict_types=1);

/**
 * Minimal helpers for MediFlow's acceptance tests (developer tooling — not shipped to hospitals).
 * Tests drive a real installation over HTTP, exactly as a browser would, and read its database for setup/assertions.
 *
 * Common options:  --base=http://localhost/hospital-a/mediflow   --root=C:/xampp/htdocs/hospital-a/mediflow
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

function opts(): array
{
    $o = getopt('', ['base:', 'root:', 'admin::', 'password::']);
    if (empty($o['base']) || empty($o['root'])) {
        fwrite(STDERR, "Usage: php " . basename($_SERVER['argv'][0]) . " --base=URL --root=PATH [--admin=email --password=pw]\n");
        exit(2);
    }
    $o['base'] = rtrim($o['base'], '/');
    $o['root'] = rtrim(str_replace('\\', '/', $o['root']), '/');
    return $o;
}

/** Boot the target installation's code so tests can use its Database (its own config/env.php). */
function boot(string $root): void
{
    define('MF_ROOT', $root);
    require $root . '/app/bootstrap.php';
    ini_set('display_errors', 'stderr'); // the app's bootstrap hides errors; tests must show them
    set_exception_handler(static function (\Throwable $e): void {
        fwrite(STDERR, "
UNCAUGHT " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "
");
        T::$fail++;
        T::finish();
    });
}

final class T
{
    public static int $pass = 0;
    public static int $fail = 0;
    public static array $failures = [];

    public static function ok(bool $cond, string $label, string $detail = ''): bool
    {
        if ($cond) {
            self::$pass++;
            echo "  ok   $label\n";
        } else {
            self::$fail++;
            self::$failures[] = $label . ($detail !== '' ? " — $detail" : '');
            echo "  FAIL $label" . ($detail !== '' ? " — $detail" : '') . "\n";
        }
        return $cond;
    }

    public static function section(string $name): void
    {
        echo "\n== $name\n";
    }

    public static function finish(): never
    {
        echo "\n" . self::$pass . ' passed, ' . self::$fail . " failed\n";
        foreach (self::$failures as $f) {
            echo "  - $f\n";
        }
        exit(self::$fail ? 1 : 0);
    }
}

final class Http
{
    private string $jar;
    public int $status = 0;
    public string $body = '';
    public ?string $location = null;
    public array $headers = [];

    public function __construct(private string $base, private string $ua = 'MediFlow-tests/1.0')
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'mfjar');
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    public function get(string $path, bool $follow = false): self
    {
        return $this->request('GET', $path, null, $follow);
    }

    public function post(string $path, array $fields, bool $follow = false, bool $withToken = true): self
    {
        if ($withToken && !array_key_exists('_token', $fields)) {
            $fields['_token'] = $this->token();
        }
        return $this->request('POST', $path, $fields, $follow);
    }

    /**
     * Load $page, find the form whose action contains $actionContains, keep its defaults (hidden fields, CSRF token,
     * selected options, checked boxes, existing values), apply $fields, and submit it.
     */
    public function submit(string $page, string $actionContains, array $fields = [], bool $follow = true): self
    {
        $this->get($page, true);
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML($this->body);
        libxml_clear_errors();
        $xp = new DOMXPath($doc);
        foreach ($xp->query('//form[@action]') as $form) {
            $action = html_entity_decode($form->getAttribute('action'));
            // "/billing/services$" = the action must END with this path (exact form), otherwise "contains".
            $exact = str_ends_with($actionContains, '$');
            $needle = rtrim($actionContains, '$');
            if ($exact ? !str_ends_with(strtok($action, '?'), $needle) : !str_contains($action, $needle)) {
                continue;
            }
            $data = [];
            foreach ($xp->query('.//input[@name] | .//textarea[@name] | .//select[@name]', $form) as $el) {
                $name = $el->getAttribute('name');
                $type = strtolower($el->getAttribute('type'));
                if ($el->nodeName === 'select') {
                    $sel = $xp->query('.//option[@selected]', $el)->item(0) ?? $xp->query('.//option', $el)->item(0); // browsers send the first option
                    $data[$name] = $sel ? $sel->getAttribute('value') : '';
                } elseif ($el->nodeName === 'textarea') {
                    $data[$name] = $el->textContent;
                } elseif (in_array($type, ['checkbox', 'radio'], true)) {
                    if ($el->hasAttribute('checked')) {
                        $data[$name] = $el->getAttribute('value') ?: 'on';
                    }
                } elseif (!in_array($type, ['submit', 'button', 'file'], true)) {
                    $data[$name] = $el->getAttribute('value');
                }
            }
            if (isset($fields['_button'])) {
                [$bn, $bv] = $fields['_button'];
                $data[$bn] = $bv;
                unset($fields['_button']);
            }
            foreach ($fields as $k => $v) {
                if ($v === null) {
                    unset($data[$k]);
                } else {
                    $data[$k] = $v;
                }
            }
            $path = preg_replace('#^https?://[^/]+#', '', $action);
            $basePath = (string) parse_url($this->base, PHP_URL_PATH);
            if ($basePath !== '' && str_starts_with($path, $basePath)) {
                $path = substr($path, strlen($basePath));
            }
            return $this->request('POST', $path, $data, $follow, $page);
        }
        throw new RuntimeException("No form with action containing '$actionContains' on $page (HTTP {$this->status})");
    }

    public function token(): string
    {
        if (!preg_match('/name="_token" value="([^"]+)"/', $this->body, $m)) {
            $this->get('/login');
            if (!preg_match('/name="_token" value="([^"]+)"/', $this->body, $m)) {
                $this->get('/dashboard', true);
                preg_match('/name="_token" value="([^"]+)"/', $this->body, $m);
            }
        }
        return $m[1] ?? '';
    }

    public function login(string $email, string $password): bool
    {
        $this->get('/login');
        $this->post('/login', ['email' => $email, 'password' => $password]);
        return $this->status === 302 && (str_contains((string) $this->location, '/dashboard') || str_contains((string) $this->location, '/account'));
    }

    /** First flash / validation message on the current page. */
    public function flash(): string
    {
        // Toasts (the message for the action just taken) first, then inline alerts.
        if (preg_match('/class="toast toast-(success|error|warning|info)"[^>]*>\s*([^<]+)/s', $this->body, $m)
            || preg_match('/class="alert alert-(success|error|warning|info)"[^>]*>(?:\s*<svg.*?<\/svg>\s*<div>)?\s*([^<]+)/s', $this->body, $m)) {
            $msg = $m[1] . ': ' . trim(html_entity_decode($m[2]));
            if (preg_match_all('/class="field-error"[^>]*>([^<]+)/', $this->body, $fe)) {
                $msg .= ' [' . implode(' | ', array_map('trim', $fe[1])) . ']';
            }
            return $msg;
        }
        return '';
    }

    public function request(string $method, string $path, ?array $fields, bool $follow, ?string $referer = null): self
    {
        $ch = curl_init($this->base . $path);
        $opts = [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_USERAGENT => $this->ua, CURLOPT_TIMEOUT => 120,
            CURLOPT_REFERER => $this->base . ($referer ?? $path),
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $multipart = (bool) array_filter($fields ?? [], static fn ($v) => $v instanceof CURLFile);
            $opts[CURLOPT_POSTFIELDS] = $multipart ? $fields : http_build_query($fields ?? []);
        }
        curl_setopt_array($ch, $opts);
        $raw = (string) curl_exec($ch);
        $this->status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hsize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $head = substr($raw, 0, $hsize);
        $this->body = substr($raw, $hsize);
        // With redirects followed, several header blocks precede the body; keep the last.
        $blocks = preg_split("/\r\n\r\n(?=HTTP\/)/", trim($head));
        $this->headers = [];
        foreach (explode("\r\n", (string) end($blocks)) as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $this->headers[strtolower(trim($k))] = trim($v);
            }
        }
        $this->location = $this->headers['location'] ?? null;
        return $this;
    }
}

/** Create (or reuse) an active staff user with the given role directly in the database. */
function ensure_user(string $roleSlug, string $email, string $password): int
{
    $db = MediFlow\Core\Database::instance();
    $id = $db->value('SELECT id FROM users WHERE email = ?', [$email]);
    if ($id) {
        return (int) $id;
    }
    $roleId = (int) $db->value('SELECT id FROM roles WHERE slug = ?', [$roleSlug]);
    return $db->insert('users', [
        'uuid' => sprintf('%08x-%04x-4%03x-a%03x-%012x', random_int(0, 0xffffffff), random_int(0, 0xffff), random_int(0, 0xfff), random_int(0, 0xfff), random_int(0, 0xffffffffffff)),
        'role_id' => $roleId, 'first_name' => ucfirst(str_replace('_', ' ', $roleSlug)), 'last_name' => 'Tester', 'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_ARGON2ID), 'status' => 'active', 'session_version' => 1,
        'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
    ]);
}
