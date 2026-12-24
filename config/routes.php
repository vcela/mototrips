<?php

declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\AdminController;
use App\Controllers\ApiController;
use App\Controllers\AuthController;
use App\Controllers\PlannerController;
use App\Controllers\SiteController;
use App\Controllers\TripController;
use App\Core\Router;
use App\Services\Stats\Stats;

return static function (Router $r): void {
    $r->get('/', [PlannerController::class, 'index']);
    $r->get('/napoveda', [PlannerController::class, 'help']);
    $r->get('/co-prinese-registrace', [SiteController::class, 'benefits']);
    $r->get('/hitparada', [SiteController::class, 'chart']);
    $r->get('/soukromi', [SiteController::class, 'privacy']);
    $r->get('/sitemap.xml', [SiteController::class, 'sitemap']);
    $r->get('/llms.txt', [SiteController::class, 'llms']);

    $r->get('/prihlaseni', [AuthController::class, 'form']);
    $r->post('/prihlaseni', [AuthController::class, 'login']);
    $r->post('/odhlaseni', [AuthController::class, 'logout']);
    $r->get('/registrace', [AccountController::class, 'registerForm']);
    $r->post('/registrace', [AccountController::class, 'register']);
    $r->get('/overit-email/{token}', [AccountController::class, 'verify']);
    $r->post('/overit-email', [AccountController::class, 'resendVerification']);
    $r->get('/zapomenute-heslo', [AccountController::class, 'forgotForm']);
    $r->post('/zapomenute-heslo', [AccountController::class, 'forgot']);
    $r->get('/nove-heslo/{token}', [AccountController::class, 'resetForm']);
    $r->post('/nove-heslo/{token}', [AccountController::class, 'reset']);
    $r->get('/profil', [AccountController::class, 'profile']);
    $r->post('/profil', [AccountController::class, 'saveProfile']);

    $r->get('/moje-trasy', [TripController::class, 'mine']);
    $r->get('/trasa/{token}', [TripController::class, 'show']);
    $r->post('/trasa/{token}', [TripController::class, 'act']);
    $r->get('/trasa/{token}/gpx', [TripController::class, 'gpx']);
    $r->get('/trasa/{token}/nahled.png', [TripController::class, 'image']);

    $r->get('/statistiky', [AdminController::class, 'stats']);
    $r->get('/sprava', [AdminController::class, 'index']);
    $r->post('/sprava', [AdminController::class, 'migrate']);
    $r->post('/sprava/data', [AdminController::class, 'importData']);

    $r->get('/api/segments', [ApiController::class, 'segments']);
    $r->get('/api/pois', [ApiController::class, 'pois']);
    $r->get('/api/geocode', [ApiController::class, 'geocode']);
    $r->get('/api/photo', [ApiController::class, 'photo']);
    $r->get('/api/rating', [ApiController::class, 'rating']);
    $r->post('/api/rating', [ApiController::class, 'rating']);
    $r->post('/api/generate', [ApiController::class, 'generate']);
    $r->post('/api/stop', [ApiController::class, 'stop']);
    $r->post('/api/trips', [ApiController::class, 'saveTrip']);
    $r->post('/api/navsteva', [Stats::class, 'collect']);
};
