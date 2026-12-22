<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Auth\Accounts;
use App\Services\Auth\Auth;
use App\Services\Data\ApiUsage;
use App\Services\Data\PoiRatings;
use App\Services\Data\RouteRepository;

/** Registration, forgotten password and the rider's profile. */
final class AccountController extends Controller
{
    private const REGISTRATIONS_PER_IP = 5;
    private const MAILS_PER_IP = 10;
    private const EXPIRED = 'Platnost formuláře vypršela, zkus to znovu.';

    public function registerForm(Request $request): Response
    {
        if (Auth::user()) {
            return Response::redirect(url('/profil'));
        }
        AuthController::notePendingTrip($request);
        return $this->registerView();
    }

    public function register(Request $request): Response
    {
        $email = mb_strtolower(trim((string) $request->input('email', '')));
        $name = self::line($request->input('name', ''), 40);
        $password = (string) $request->input('password', '');
        $error = match (true) {
            !Csrf::check($request) => self::EXPIRED,
            // Hidden field, only robots fill it in.
            (string) $request->input('web', '') !== '' => 'Registraci se nepodařilo dokončit.',
            $name === '' => 'Vyplň přezdívku.',
            strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL) => 'Tohle nevypadá jako e-mail.',
            default => Accounts::passwordProblem($password),
        };
        $bucket = self::bucket('reg', $request);
        if ($error === null && ApiUsage::today($bucket) >= self::REGISTRATIONS_PER_IP) {
            $error = 'Z tvého připojení dnes vzniklo příliš mnoho účtů. Zkus to zítra.';
        }
        if ($error === null) {
            ApiUsage::add($bucket);
            $id = Accounts::create($email, $password, $name);
            if ($id === null) {
                $error = 'S tímhle e-mailem už účet existuje. Přihlas se, nebo si nech poslat nové heslo.';
            }
        }
        if ($error !== null) {
            return $this->registerView($error, $email, $name);
        }
        $sent = Accounts::sendVerification($id, $email);
        Auth::login($id);
        Session::remember();
        $response = $this->afterLogin($id);
        $this->flash($sent
            ? 'Účet je hotový, vítej! Na ' . $email . ' jsem poslal odkaz k potvrzení e-mailu.'
            : 'Účet je hotový, vítej! Potvrzovací e-mail se ale nepodařilo odeslat, zkus to později v profilu.');
        return $response;
    }

    private function registerView(?string $error = null, string $email = '', string $name = ''): Response
    {
        return $this->view('auth.register', ['title' => 'Registrace', 'canonical' => '/registrace', 'error' => $error, 'email' => $email, 'name' => $name], $error ? 422 : 200);
    }

    public function verify(Request $request, array $params): Response
    {
        $id = Accounts::checkToken($params['token'], 'verify', true);
        if ($id !== null) {
            Accounts::markVerified($id);
            $this->flash('E-mail je potvrzený. Můžeš hodnotit místa a dávat trasy do hitparády.');
        } else {
            $this->flash('Odkaz už neplatí. Nový si nech poslat v profilu.', 'error');
        }
        return Response::redirect(url(Auth::user() ? '/profil' : '/prihlaseni'), 303);
    }

    public function resendVerification(Request $request): Response
    {
        $user = Auth::user();
        if ($user === null) {
            return $this->toLogin('/profil');
        }
        if (Csrf::check($request) && !$user['verified'] && $this->mayMail($request)) {
            $ok = Accounts::sendVerification($user['id'], $user['email']);
            $this->flash($ok ? 'Odkaz je na cestě, mrkni i do spamu.' : 'E-mail se nepodařilo odeslat, zkus to později.', $ok ? 'info' : 'error');
        }
        return Response::redirect(url('/profil'), 303);
    }

    public function forgotForm(Request $request): Response
    {
        return $this->view('auth.forgot', ['title' => 'Zapomenuté heslo', 'error' => null, 'sent' => false]);
    }

    public function forgot(Request $request): Response
    {
        if (!Csrf::check($request)) {
            return $this->view('auth.forgot', ['title' => 'Zapomenuté heslo', 'error' => self::EXPIRED, 'sent' => false], 403);
        }
        // The same answer whether the account exists or not.
        $user = Accounts::findByEmail((string) $request->input('email', ''));
        if ($user !== null && $this->mayMail($request)) {
            Accounts::sendReset((int) $user['id'], $user['email']);
        }
        return $this->view('auth.forgot', ['title' => 'Zapomenuté heslo', 'error' => null, 'sent' => true]);
    }

    public function resetForm(Request $request, array $params): Response
    {
        $valid = Accounts::checkToken($params['token'], 'reset', false) !== null;
        return $this->resetView($params['token'], $valid);
    }

    public function reset(Request $request, array $params): Response
    {
        $password = (string) $request->input('password', '');
        $error = Csrf::check($request) ? Accounts::passwordProblem($password) : self::EXPIRED;
        if ($error !== null) {
            return $this->resetView($params['token'], true, $error);
        }
        $id = Accounts::checkToken($params['token'], 'reset', true);
        if ($id === null) {
            return $this->resetView($params['token'], false);
        }
        Accounts::setPassword($id, $password);
        Accounts::markVerified($id); // the link proved the mailbox
        Auth::login($id);
        Session::remember();
        $this->flash('Nové heslo je nastavené.');
        return $this->afterLogin($id);
    }

    private function resetView(string $token, bool $valid, ?string $error = null): Response
    {
        return $this->view('auth.reset', ['title' => 'Nové heslo', 'token' => $token, 'valid' => $valid, 'error' => $error], $error || !$valid ? 422 : 200)
            ->withHeader('Referrer-Policy', 'no-referrer');
    }

    // --------------------------------------------------------------- profile

    public function profile(Request $request): Response
    {
        $user = Auth::user();
        if ($user === null) {
            return $this->toLogin('/profil');
        }
        return $this->view('account.profile', [
            'title'    => 'Můj profil',
            'totals'   => RouteRepository::totals($user['id']),
            'rated'    => PoiRatings::byUser($user['id']),
            'settings' => json_decode((string) ($user['settings'] ?? ''), true),
            'styles'   => [],
        ]);
    }

    /** All forms on the profile page; "akce" says which one. */
    public function saveProfile(Request $request): Response
    {
        $user = Auth::user();
        if ($user === null) {
            return $this->toLogin('/profil');
        }
        if (!Csrf::check($request)) {
            $this->flash(self::EXPIRED, 'error');
            return Response::redirect(url('/profil'), 303);
        }
        $email = $user['email'];
        $wrongPassword = function () use ($request, $user, $email): bool {
            if (Auth::isLocked($request->ip(), $email)) {
                $this->flash('Příliš mnoho pokusů. Zkus to za 15 minut.', 'error');
                return true;
            }
            if (!Auth::passwordMatches($user['id'], (string) $request->input('current', ''))) {
                Auth::fail($request->ip(), $email);
                $this->flash('Současné heslo nesedí.', 'error');
                return true;
            }
            return false;
        };
        switch ($request->input('akce')) {
            case 'udaje':
                $name = self::line($request->input('name', ''), 40);
                if ($name === '') {
                    $this->flash('Vyplň přezdívku.', 'error');
                    break;
                }
                Accounts::updateProfile($user['id'], $name, self::line($request->input('bike', ''), 80));
                $this->flash('Uloženo.');
                break;
            case 'nastaveni':
                Accounts::saveSettings($user['id'], null);
                $this->flash('Plánovač zase začne s původním nastavením.');
                break;
            case 'heslo':
                $new = (string) $request->input('password', '');
                if ($problem = Accounts::passwordProblem($new)) {
                    $this->flash($problem, 'error');
                } elseif (!$wrongPassword()) {
                    Accounts::setPassword($user['id'], $new);
                    Auth::login($user['id']);
                    Session::remember();
                    $this->flash('Heslo je změněné, ostatní zařízení jsou odhlášená.');
                }
                break;
            case 'smazat':
                if ($user['role'] === 'owner') {
                    $this->flash('Účet správce smazat nejde.', 'error');
                } elseif (!$wrongPassword()) {
                    Accounts::delete($user['id']);
                    Auth::logout();
                    return Response::redirect(url('/'), 303);
                }
                break;
        }
        return Response::redirect(url('/profil'), 303);
    }

    // --------------------------------------------------------------- helpers

    private function mayMail(Request $request): bool
    {
        $bucket = self::bucket('mail', $request);
        if (ApiUsage::today($bucket) >= self::MAILS_PER_IP) {
            return false;
        }
        ApiUsage::add($bucket);
        return true;
    }

    private static function bucket(string $name, Request $request): string
    {
        return $name . '-' . substr(hash('sha256', 'mt|' . $request->ip()), 0, 15);
    }

    /** One trimmed line of text without control characters. */
    public static function line(mixed $value, int $max): string
    {
        $value = is_string($value) ? mb_convert_encoding($value, 'UTF-8', 'UTF-8') : '';
        return mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $value)), 0, $max);
    }
}
