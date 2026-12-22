<?php

declare(strict_types=1);

use App\Core\Env;

define('APP_ROOT', dirname(__DIR__));

if (is_file(APP_ROOT . '/vendor/autoload.php')) {
    require APP_ROOT . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class): void {
        if (str_starts_with($class, 'App\\')) {
            $file = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    });
    require APP_ROOT . '/app/Core/helpers.php';
}

Env::load(APP_ROOT . '/.env');
$GLOBALS['config'] = require APP_ROOT . '/config/config.php';

error_reporting(E_ALL);
ini_set('display_errors', config('debug') ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/logs/php-error.log');
date_default_timezone_set('Europe/Prague');
