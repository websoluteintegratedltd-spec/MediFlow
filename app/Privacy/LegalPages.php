<?php
declare(strict_types=1);

namespace MediFlow\Privacy;

use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;

/**
 * Hospital-configurable legal pages. Defaults are DRAFT templates: they describe how MediFlow itself works
 * (which is factual) and leave the hospital's legal positions as bracketed items to complete with a lawyer
 * or Data Protection Officer. Nothing is published until the hospital reviews and publishes it — MediFlow
 * does not claim that installing it makes a hospital compliant.
 */
final class LegalPages
{
    public const PAGES = [
        'privacy'        => 'Privacy Policy',
        'terms'          => 'Terms of Service',
        'refunds'        => 'Refund and Cancellation Policy',
        'cookies'        => 'Cookie Policy',
        'acceptable-use' => 'Acceptable Use Policy',
        'dpa'            => 'Data Processing Agreement',
        'security'       => 'Security and Data Protection Statement',
    ];

    public static function get(string $slug): ?array
    {
        if (!isset(self::PAGES[$slug])) {
            return null;
        }
        $row = Database::instance()->one('SELECT * FROM legal_pages WHERE slug = ?', [$slug]);
        return $row ?: ['slug' => $slug, 'title' => self::PAGES[$slug], 'body' => self::template($slug), 'is_published' => 0, 'version' => 0, 'updated_at' => null, 'updated_by' => null];
    }

    public static function all(): array
    {
        $out = [];
        foreach (array_keys(self::PAGES) as $slug) {
            $out[$slug] = self::get($slug);
        }
        return $out;
    }

    public static function published(): array
    {
        return Database::instance()->run('SELECT slug, title FROM legal_pages WHERE is_published = 1 ORDER BY FIELD(slug, ' . implode(',', array_map(static fn ($s) => "'$s'", array_keys(self::PAGES))) . ')')->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    public static function save(string $slug, string $title, string $body, bool $publish): void
    {
        $db = Database::instance();
        $existing = $db->one('SELECT * FROM legal_pages WHERE slug = ?', [$slug]);
        if ($existing) {
            $changed = $existing['body'] !== $body || $existing['title'] !== $title;
            $db->run('UPDATE legal_pages SET title = ?, body = ?, is_published = ?, version = version + ?, updated_by = ?, updated_at = UTC_TIMESTAMP() WHERE slug = ?',
                [$title, $body, $publish ? 1 : 0, $changed ? 1 : 0, Auth::id(), $slug]);
        } else {
            $db->insert('legal_pages', ['slug' => $slug, 'title' => $title, 'body' => $body, 'is_published' => $publish ? 1 : 0, 'version' => 1, 'updated_by' => Auth::id(), 'updated_at' => now_utc()]);
        }
        AuditLogger::log('privacy.legal_page_saved', null, 'legal_page', ['slug' => $slug, 'published' => $publish]);
    }

    /** Placeholders filled from hospital settings at display time, so pages stay correct if details change. */
    public static function fill(string $body): string
    {
        return strtr($body, [
            '{{hospital_name}}' => hospital_name(),
            '{{hospital_address}}' => ((string) setting('hospital.address', '') ?: '[address]'),
            '{{hospital_email}}' => ((string) setting('hospital.email', '') ?: '[email]'),
            '{{hospital_phone}}' => ((string) setting('hospital.phone', '') ?: '[phone]'),
            '{{dpo_name}}' => ((string) setting('privacy.dpo_name', '') ?: '[Data Protection Officer — to be appointed]'),
            '{{dpo_email}}' => ((string) setting('privacy.dpo_email', '') ?: (string) setting('hospital.email', '[email]')),
            '{{vendor}}' => (string) Config::get('app.vendor'),
            '{{vendor_url}}' => (string) Config::get('app.vendor_url'),
            '{{vendor_email}}' => (string) Config::get('app.vendor_email'),
            '{{today}}' => local_now()->format('j F Y'),
        ]);
    }

    /**
     * Render a safe Markdown subset: ## / ### headings, paragraphs, "- " lists, **bold**, and [text](https://…) links.
     * Everything is escaped first, so stored pages can never inject HTML or script.
     */
    public static function render(string $markdown): string
    {
        $html = '';
        $list = false;
        $para = [];
        $flush = static function () use (&$para, &$html) {
            if ($para) {
                $html .= '<p>' . implode(' ', $para) . "</p>\n";
                $para = [];
            }
        };
        foreach (preg_split('/\R/', $markdown) as $raw) {
            $line = self::inline(e(rtrim($raw)));
            if (preg_match('/^(#{2,3})\s+(.+)$/', $line, $m)) {
                $flush();
                if ($list) { $html .= "</ul>\n"; $list = false; }
                $tag = strlen($m[1]) === 2 ? 'h2' : 'h3';
                $html .= "<$tag>{$m[2]}</$tag>\n";
            } elseif (preg_match('/^\s*-\s+(.+)$/', $line, $m)) {
                $flush();
                if (!$list) { $html .= "<ul>\n"; $list = true; }
                $html .= "<li>{$m[1]}</li>\n";
            } elseif (trim($line) === '') {
                $flush();
                if ($list) { $html .= "</ul>\n"; $list = false; }
            } else {
                if ($list) { $html .= "</ul>\n"; $list = false; }
                $para[] = $line;
            }
        }
        $flush();
        return $html . ($list ? "</ul>\n" : '');
    }

    private static function inline(string $escaped): string
    {
        $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $escaped);
        // Links: only http(s) URLs; text and URL are already HTML-escaped.
        return (string) preg_replace('#\[([^\]]+)\]\((https?://[^\s)]+)\)#', '<a href="$2" rel="noopener noreferrer">$1</a>', (string) $s);
    }

    public static function template(string $slug): string
    {
        $file = MF_ROOT . '/database/legal-templates/' . $slug . '.md';
        return is_file($file) ? (string) file_get_contents($file) : '';
    }
}
