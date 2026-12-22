<?php

declare(strict_types=1);

namespace App\Core;

final class View
{
    private const BASE = __DIR__ . '/../Views/';

    /** A view may set $layout and page variables ($title, $styles, …); all of them reach the layout. */
    public static function render(string $template, array $data = []): string
    {
        [$content, $vars] = self::renderFile($template, $data);
        $layout = $vars['layout'] ?? null;
        if (is_string($layout)) {
            unset($vars['layout']);
            [$content] = self::renderFile($layout, ['content' => $content] + $vars + $data);
        }
        return $content;
    }

    public static function partial(string $template, array $data = []): string
    {
        return self::renderFile($template, $data)[0];
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private static function renderFile(string $__template, array $__data): array
    {
        $__file = self::BASE . str_replace('.', '/', $__template) . '.php';
        if (!is_file($__file)) {
            throw new \RuntimeException("View not found: $__template");
        }
        extract($__data, EXTR_SKIP);
        ob_start();
        include $__file;
        $__out = (string) ob_get_clean();
        $__vars = get_defined_vars();
        unset($__vars['__template'], $__vars['__data'], $__vars['__file'], $__vars['__out']);
        return [$__out, $__vars];
    }
}
