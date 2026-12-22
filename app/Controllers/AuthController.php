<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Auth\Auth;

final class AuthController extends Controller
{
    public function form(Request $request): Response
    {
        if (Auth::user()) {
            return Response::redirect(url('/'));
        }
        self::notePendingTrip($request);
        return $this->view('auth.login', ['title' => 'Přihlášení', 'error' => null, 'email' => '']);
    }

    public function login(Request $request): Response
    {
        $email = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');
        $data = ['title' => 'Přihlášení', 'email' => $email];

        if (!Csrf::check($request)) {
            return $this->view('auth.login', $data + ['error' => 'Platnost formuláře vypršela, zkus to znovu.'], 403);
        }
        if (Auth::isLocked($request->ip(), mb_strtolower($email))) {
            return $this->view('auth.login', $data + ['error' => 'Příliš mnoho pokusů. Zkus to za 15 minut.'], 429);
        }
        if (!Auth::attempt($email, $password, $request->ip())) {
            return $this->view('auth.login', $data + ['error' => 'E-mail nebo heslo nesedí.'], 422);
        }
        if ($request->input('remember')) {
            Session::remember();
        }
        return $this->afterLogin((int) Auth::user()['id']);
    }

    /** /prihlaseni?trasa=<id> and /registrace?trasa=<id>: the generated trip is saved right after login. */
    public static function notePendingTrip(Request $request): void
    {
        $id = (string) $request->query('trasa', '');
        if (preg_match('/^[a-f0-9]{16}$/', $id)) {
            Session::start();
            Session::set('pending_trip', $id);
        }
    }

    public function logout(Request $request): Response
    {
        if (Csrf::check($request)) {
            Auth::logout();
        }
        return Response::redirect(url('/prihlaseni'), 303);
    }
}
