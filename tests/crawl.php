<?php
declare(strict_types=1);

/**
 * Link crawler: signs in (staff and, if available, a portal patient) and follows every same-site link it can reach,
 * reporting broken pages (4xx/5xx other than intended 403s), dead controls (href="#", empty actions) and leftover
 * placeholder text. Read-only: it never submits forms and never follows sign-out or download/export links.
 */

require __DIR__ . '/lib.php';
$o = opts() + getopt('', ['patient::', 'patient-password::']);
boot($o['root']);

$basePath = (string) parse_url($o['base'], PHP_URL_PATH);
$skip = '#/logout|/export|/download|/receipt|/slip|/branding/logo|/reports/export|\.(css|js|svg|png|jpg|pdf)$#';

$crawl = static function (Http $h, string $start, string $who) use ($basePath, $skip): void {
    T::section("Crawl as $who");
    $queue = [$start];
    $seen = [$start => true];
    $pages = 0;
    while ($queue && $pages < 600) {
        $path = array_shift($queue);
        $h->get($path);
        $pages++;
        $code = $h->status;
        if ($code >= 500 || $code === 404 || ($code >= 400 && $code !== 403)) {
            T::ok(false, "$who GET $path", "HTTP $code");
            continue;
        }
        if ($code !== 200) {
            continue;
        }
        T::$pass++;
        if (preg_match('/href="#"(?![^>]*(data-|aria-controls|role="button"))/', $h->body)) {
            T::ok(false, "$who $path has a dead href=\"#\" link");
        }
        if (preg_match('/\b(lorem ipsum|coming soon|TODO|FIXME|not implemented)\b/i', strip_tags($h->body), $m)) {
            T::ok(false, "$who $path contains placeholder text", $m[0]);
        }
        if (preg_match('/<form[^>]*action=""/', $h->body)) {
            T::ok(false, "$who $path has a form with an empty action");
        }
        if (preg_match('/Warning:|Notice:|Fatal error|Stack trace/', $h->body)) {
            T::ok(false, "$who $path shows a PHP error");
        }
        preg_match_all('/href="([^"]+)"/', $h->body, $m);
        foreach ($m[1] as $href) {
            $href = html_entity_decode($href);
            if (preg_match('#^(https?:|mailto:|tel:|otpauth:|\#|javascript:)#', $href)) {
                continue;
            }
            $href = strtok($href, '#');
            if ($basePath !== '' && str_starts_with($href, $basePath)) {
                $href = substr($href, strlen($basePath));
            }
            if ($href === '' || $href[0] !== '/' || preg_match($skip, $href)) {
                continue;
            }
            // Avoid crawling every page of long lists: collapse page/date query variants.
            $key = preg_replace('/([?&](page|date|from|to|q)=)[^&]*/', '$1*', $href);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $queue[] = $href;
            }
        }
    }
    echo "  $pages pages visited\n";
};

$staff = new Http($o['base']);
T::ok($staff->login($o['admin'] ?? '', $o['password'] ?? ''), 'administrator signs in');
$crawl($staff, '/dashboard', 'administrator');

if (!empty($o['patient'])) {
    $p = new Http($o['base']);
    $p->get('/portal/login');
    $p->post('/portal/login', ['identifier' => $o['patient'], 'email' => $o['patient'], 'patient_no' => $o['patient'], 'password' => $o['patient-password'] ?? ''], true);
    $crawl($p, '/portal/home', 'patient');
}

$anon = new Http($o['base']);
$crawl($anon, '/', 'visitor');
T::finish();
