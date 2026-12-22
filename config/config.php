<?php

declare(strict_types=1);

use App\Core\Env;

return [
    'env'      => Env::get('APP_ENV', 'production'),
    'debug'    => Env::bool('APP_DEBUG', false),
    'base'     => rtrim(Env::has('APP_BASE') ? (Env::get('APP_BASE') ?? '') : '/mototrips', '/'),
    'url'      => rtrim(Env::get('APP_URL', 'https://www.andyhocestopisy.cz/mototrips') ?? '', '/'),
    'ors_key'  => Env::get('ORS_API_KEY', ''),
    'mapy_key' => Env::get('MAPY_API_KEY', ''),
    'mail_from'   => Env::get('MAIL_FROM', 'noreply@andyhocestopisy.cz'),
    'smtp_host'   => Env::get('SMTP_HOST', ''),
    'smtp_port'   => (int) Env::get('SMTP_PORT', '465'),
    'smtp_secure' => Env::get('SMTP_SECURE', 'ssl'),
    'smtp_user'   => Env::get('SMTP_USER', ''),
    'smtp_pass'   => Env::get('SMTP_PASS', ''),
    'avg_kmh'  => (float) Env::get('AVG_SPEED_KMH', '50'),
];
