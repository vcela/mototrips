<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\SecurityHeaders;
use App\Core\View;
use App\Services\Stats\Stats;

include __DIR__ . '/ctr-bots.php';

// On the server the app lives outside the docroot; app-root.php (not in git) returns its path.
$root = is_file(__DIR__ . '/../app/bootstrap.php') ? dirname(__DIR__) : require __DIR__ . '/app-root.php';
require $root . '/app/bootstrap.php';

SecurityHeaders::apply();

$router = new Router();
(require APP_ROOT . '/config/routes.php')($router);

$request = new Request();
try {
    $response = $router->dispatch($request);
} catch (\Throwable $e) {
    error_log((string) $e);
    if (config('debug')) {
        throw $e;
    }
    $response = Response::html(View::render('errors.500', ['title' => 'Chyba serveru', 'httpStatus' => 500]), 500);
}

$response->send();
Stats::logCrawler($request, $response);
