<?php
declare(strict_types=1);

namespace MediFlow\Core;

/** Plain-PHP templates. Templates must escape with e(); a view never queries the database. */
final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): void
    {
        $content = self::fetch($template, $data);
        if ($layout === null) {
            echo $content;
            return;
        }
        echo self::fetch($layout, $data + ['content' => $content]);
    }

    public static function fetch(string $template, array $data = []): string
    {
        $file = MF_ROOT . '/views/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $template");
        }
        // Include inside a closure so this method's own locals ($template, $data, $file) can never
        // shadow or be shadowed by template variables with the same names.
        $render = static function (string $__file, array $__vars): void {
            extract($__vars, EXTR_SKIP);
            include $__file;
        };
        ob_start();
        try {
            $render($file, $data);
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    public static function partial(string $template, array $data = []): void
    {
        echo self::fetch('partials/' . $template, $data);
    }
}
