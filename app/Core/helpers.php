<?php

declare(strict_types=1);

use App\Core\Csrf;

function config(string $key, mixed $default = null): mixed
{
    return $GLOBALS['config'][$key] ?? $default;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    return rtrim((string) config('base', ''), '/') . '/' . ltrim($path, '/');
}

function absolute_url(string $path = '/'): string
{
    return rtrim((string) config('url', ''), '/') . '/' . ltrim($path, '/');
}

/** Asset URL with an mtime cache-buster. */
function asset(string $path): string
{
    $rel = ltrim($path, '/');
    $file = dirname(__DIR__, 2) . '/public/assets/' . $rel;
    $v = is_file($file) ? '?v=' . filemtime($file) : '';
    return url('assets/' . $rel) . $v;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        || ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

function icon(string $name, string $class = 'icon'): string
{
    return '<svg class="' . e($class) . '" aria-hidden="true" focusable="false"><use href="'
        . e(asset('img/icons.svg')) . '#' . e($name) . '"></use></svg>';
}
