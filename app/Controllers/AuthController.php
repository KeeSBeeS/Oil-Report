<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repositories\UserRepository;

final class AuthController
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            Response::redirect('/');
        }
        View::render('auth/login', [], 'Sign in');
    }

    public function login(): void
    {
        Csrf::verifyOrDie();

        $ip = Request::ip();
        if (!RateLimiter::allow('login:' . $ip, 15, 900)) {
            Response::abort(429, 'Too many sign-in attempts from this address. Wait 15 minutes.');
        }

        $email    = (string) Request::post('email', '');
        $password = (string) ($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            Session::flash('error', 'Enter your email address and password.');
            Response::redirect('/login');
        }

        $result = Auth::attempt($email, $password);

        if (!$result['ok']) {
            Session::flash('error', $result['error']);
            Response::redirect('/login');
        }

        $intended = (string) Session::get('intended', '');
        Auth::login($result['user']);
        Session::set('intended', $intended);
        Session::flash('success', 'Signed in.');

        Response::redirect((int) $result['user']['must_change_pw'] === 1 ? '/account/password' : Auth::pullIntended());
    }

    public function logout(): void
    {
        Csrf::verifyOrDie();
        Auth::logout();
        Session::start();
        Session::flash('success', 'Signed out.');
        Response::redirect('/login');
    }

    public function showChangePassword(): void
    {
        Auth::requireLogin();
        View::render('auth/change_password', [], 'Change password');
    }

    public function changePassword(): void
    {
        Auth::requireLogin();
        Csrf::verifyOrDie();

        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $user = Auth::user();
        $min  = (int) Config::get('security.password_min_length', 12);

        if (!password_verify($current, (string) $user['password_hash'])) {
            Session::flash('error', 'Your current password is not correct.');
            Response::redirect('/account/password');
        }
        if (mb_strlen($new) < $min) {
            Session::flash('error', "Your new password must be at least {$min} characters.");
            Response::redirect('/account/password');
        }
        if ($new !== $confirm) {
            Session::flash('error', 'The new passwords do not match.');
            Response::redirect('/account/password');
        }
        if ($new === $current) {
            Session::flash('error', 'Choose a password you have not used before.');
            Response::redirect('/account/password');
        }

        (new UserRepository())->setPassword((int) $user['id'], $new);
        \App\Services\AuditService::log('password_changed', 'user', (int) $user['id']);

        Session::regenerate();
        Session::flash('success', 'Your password has been changed.');
        Response::redirect(Auth::pullIntended());
    }
}
