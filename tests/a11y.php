<?php
if (PHP_SAPI !== 'cli') {
    exit;
}
// Static accessibility checks on saved HTML pages: php a11y.php file1.html [file2.html ...]
// Checks: <html lang>, <title>, one <h1>, labelled form controls, img alt, named buttons/links, duplicate ids.
$total = 0;
foreach (array_slice($argv, 1) as $file) {
    $html = file_get_contents($file);
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML($html);
    libxml_clear_errors();
    $xp = new DOMXPath($doc);
    $issues = [];
    if (!$xp->query('//html[@lang]')->length) $issues[] = 'html has no lang';
    if (!trim((string) $xp->evaluate('string(//title)'))) $issues[] = 'empty <title>';
    $h1 = $xp->query('//h1')->length;
    if ($h1 !== 1) $issues[] = "$h1 <h1> elements";
    $ids = [];
    foreach ($xp->query('//*[@id]') as $el) { $ids[$el->getAttribute('id')][] = 1; }
    foreach ($ids as $id => $n) if (count($n) > 1) $issues[] = "duplicate id \"$id\"";
    foreach ($xp->query('//input[not(@type="hidden")] | //select | //textarea') as $el) {
        $id = $el->getAttribute('id');
        $ok = $el->getAttribute('aria-label') || $el->getAttribute('aria-labelledby')
            || ($id && $xp->query('//label[@for="' . $id . '"]')->length)
            || $xp->query('ancestor::label', $el)->length;
        if (!$ok) $issues[] = 'unlabelled ' . $el->nodeName . ' name="' . $el->getAttribute('name') . '"';
    }
    foreach ($xp->query('//img[not(@alt)]') as $el) $issues[] = 'img without alt: ' . $el->getAttribute('src');
    foreach ($xp->query('//button | //a[@href]') as $el) {
        $name = trim($el->textContent) . $el->getAttribute('aria-label') . $el->getAttribute('title');
        foreach ($xp->query('.//img[@alt]', $el) as $img) $name .= $img->getAttribute('alt');
        if ($name === '') $issues[] = 'unnamed ' . $el->nodeName . ' ' . ($el->getAttribute('href') ?: $el->getAttribute('class'));
    }
    $total += count($issues);
    printf("%-28s %s\n", basename($file), $issues ? implode('; ', array_unique($issues)) : 'OK');
}
exit($total ? 1 : 0);
