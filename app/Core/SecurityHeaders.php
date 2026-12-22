<?php

declare(strict_types=1);

namespace App\Core;

final class SecurityHeaders
{
    public static function apply(): void
    {
        if (headers_sent()) {
            return;
        }
        $csp = implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "script-src 'self' https://report.czech-this.com",
            "style-src 'self'",
            "font-src 'self'",
            "img-src 'self' data: blob: https://api.mapy.com https://tile.openstreetmap.org https://upload.wikimedia.org https://thumb.wikimedia.org",
            "connect-src 'self' https://report.czech-this.com",
            "manifest-src 'self'",
        ]);
        header_remove('X-Powered-By');
        header('Content-Security-Policy: ' . $csp);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(self), camera=(), microphone=(), payment=(), usb=(), browsing-topics=()');
        if (is_https() && Env::bool('HSTS', false)) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }
}
