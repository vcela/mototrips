<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\Auth\Auth;
use App\Services\Data\ApiUsage;
use App\Services\Data\RouteRepository;

abstract class Controller
{
    /** Pages stay out of search engines unless they pass 'index' => true. */
    protected function view(string $template, array $data = [], int $status = 200): Response
    {
        $response = Response::html(View::render($template, $data + ['user' => Auth::user(), 'httpStatus' => $status]), $status)
            ->withHeader('Cache-Control', 'private, no-store');
        return empty($data['index']) ? $response->withHeader('X-Robots-Tag', 'noindex') : $response;
    }

    protected function notFound(): Response
    {
        return $this->view('errors.404', ['title' => 'Stránka nenalezena'], 404);
    }

    /** One-time message shown on the next page. */
    protected function flash(string $text, string $type = 'info'): void
    {
        Session::start();
        Session::set('flash', ['text' => $text, 'type' => $type]);
    }

    /** Sends a visitor to the login page and back again. */
    protected function toLogin(string $backTo): Response
    {
        Session::start();
        Session::set('after_login', $backTo);
        $this->flash('Nejdřív se přihlas nebo si založ účet.');
        return Response::redirect(url('/prihlaseni'), 303);
    }

    /** Where to go after login or registration; also saves the trip the visitor wanted to save. */
    protected function afterLogin(int $userId): Response
    {
        $tripId = Session::get('pending_trip');
        $back = Session::get('after_login');
        Session::forget('pending_trip');
        Session::forget('after_login');
        if (is_string($tripId) && ($token = RouteRepository::save($tripId, $userId))) {
            $this->flash('Trasa je uložená v tvých trasách.');
            return Response::redirect(url('/trasa/' . $token), 303);
        }
        return Response::redirect(url(is_string($back) ? $back : '/'), 303);
    }

    /**
     * The planner is public. Calls that spend API credits (geocoding, routing) need the page's CSRF token,
     * and everybody gets a daily allowance: visitors per IP, riders with a confirmed e-mail a bigger one.
     */
    protected function guardApi(Request $request, string $bucket, int $anonPerDay, int $userPerDay): ?Response
    {
        if (!Csrf::check($request)) {
            return Response::json(['error' => 'Platnost stránky vypršela, obnov ji (F5).'], 403);
        }
        $user = Auth::user();
        // Generating takes seconds; the map must not wait for the session lock meanwhile.
        Session::close();
        if (($user['role'] ?? '') === 'owner') {
            return null;
        }
        $verified = $user !== null && $user['verified'];
        // ponytail: per-IP day counters reuse mt_api_usage (provider = bucket + IP hash); own table if they need cleanup.
        $key = $bucket . '-' . substr(hash('sha256', $verified ? 'user|' . $user['id'] : 'mt|' . $request->ip()), 0, 16);
        if (ApiUsage::today($key) >= ($verified ? $userPerDay : $anonPerDay)) {
            return Response::json(['error' => match (true) {
                $verified      => 'Dnešní limit je vyčerpaný, zkus to zítra.',
                $user !== null => 'Dnešní limit je vyčerpaný. Potvrď svůj e-mail a dostaneš větší, nebo to zkus zítra.',
                default        => 'Dnešní limit pro nepřihlášené je vyčerpaný. Přihlas se, nebo to zkus zítra.',
            }], 429);
        }
        ApiUsage::add($key);
        return null;
    }
}
