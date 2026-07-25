<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repositories\ClientRepository;
use App\Repositories\UserRepository;
use App\Services\AuditService;

final class UserController
{
    public function index(): void
    {
        Auth::requireAdmin();
        View::render('admin/users', [
            'users' => (new UserRepository())->all(),
        ], 'Users');
    }

    public function create(): void
    {
        Auth::requireAdmin();
        View::render('admin/user_form', [
            'user'    => null,
            'clients' => (new ClientRepository())->all(),
        ], 'Add a user');
    }

    public function store(): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        $repo  = new UserRepository();
        $email = strtolower((string) Request::post('email', ''));
        $name  = (string) Request::post('full_name', '');
        $role  = (string) Request::post('role', 'client_user');
        $pw    = (string) ($_POST['password'] ?? '');
        $min   = (int) Config::get('security.password_min_length', 12);

        $clientId = Request::postInt('client_id');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Enter a valid email address.');
            Response::redirect('/users/new');
        }
        if ($name === '') {
            Session::flash('error', 'Enter the person\'s name.');
            Response::redirect('/users/new');
        }
        if ($repo->emailExists($email)) {
            Session::flash('error', 'An account with that email address already exists.');
            Response::redirect('/users/new');
        }
        if (mb_strlen($pw) < $min) {
            Session::flash('error', "The password must be at least {$min} characters.");
            Response::redirect('/users/new');
        }
        if (!in_array($role, [Auth::ROLE_ADMIN, Auth::ROLE_ANALYST, Auth::ROLE_CLIENT], true)) {
            $role = Auth::ROLE_CLIENT;
        }

        // A client user without a client would see nothing - block it here.
        if ($role === Auth::ROLE_CLIENT && !$clientId) {
            Session::flash('error', 'Client users must be linked to a client.');
            Response::redirect('/users/new');
        }
        if ($role !== Auth::ROLE_CLIENT) {
            $clientId = null;
        }

        $id = $repo->create([
            'client_id'      => $clientId,
            'email'          => $email,
            'password'       => $pw,
            'full_name'      => $name,
            'role'           => $role,
            'is_active'      => isset($_POST['is_active']) ? 1 : 0,
            'must_change_pw' => isset($_POST['must_change_pw']) ? 1 : 0,
        ]);

        AuditService::log('user_created', 'user', $id, $email . ' role=' . $role);
        Session::flash('success', 'User added. Share the password with them over a secure channel.');
        Response::redirect('/users');
    }

    public function edit(array $params): void
    {
        Auth::requireAdmin();

        $user = (new UserRepository())->findById($params['id']);
        if ($user === null) {
            Response::abort(404, 'That user does not exist.');
        }

        View::render('admin/user_form', [
            'user'    => $user,
            'clients' => (new ClientRepository())->all(),
        ], 'Edit ' . $user['full_name']);
    }

    public function update(array $params): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        $repo = new UserRepository();
        $user = $repo->findById($params['id']);
        if ($user === null) {
            Response::abort(404, 'That user does not exist.');
        }

        $email    = strtolower((string) Request::post('email', (string) $user['email']));
        $role     = (string) Request::post('role', (string) $user['role']);
        $clientId = Request::postInt('client_id');
        $active   = isset($_POST['is_active']) ? 1 : 0;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Enter a valid email address.');
            Response::redirect('/users/' . (int) $user['id'] . '/edit');
        }
        if ($repo->emailExists($email, (int) $user['id'])) {
            Session::flash('error', 'Another account already uses that email address.');
            Response::redirect('/users/' . (int) $user['id'] . '/edit');
        }
        if (!in_array($role, [Auth::ROLE_ADMIN, Auth::ROLE_ANALYST, Auth::ROLE_CLIENT], true)) {
            $role = (string) $user['role'];
        }
        if ($role === Auth::ROLE_CLIENT && !$clientId) {
            Session::flash('error', 'Client users must be linked to a client.');
            Response::redirect('/users/' . (int) $user['id'] . '/edit');
        }
        if ($role !== Auth::ROLE_CLIENT) {
            $clientId = null;
        }

        // Do not let an admin lock themselves out.
        if ((int) $user['id'] === (int) Auth::id()) {
            if ($role !== Auth::ROLE_ADMIN || $active !== 1) {
                Session::flash('error', 'You cannot remove your own admin access or disable your own account.');
                Response::redirect('/users/' . (int) $user['id'] . '/edit');
            }
        }

        $repo->update((int) $user['id'], [
            'full_name' => (string) Request::post('full_name', (string) $user['full_name']),
            'email'     => $email,
            'role'      => $role,
            'client_id' => $clientId,
            'is_active' => $active,
        ]);

        // Optional password reset by the admin.
        $pw  = (string) ($_POST['password'] ?? '');
        $min = (int) Config::get('security.password_min_length', 12);
        if ($pw !== '') {
            if (mb_strlen($pw) < $min) {
                Session::flash('error', "The password must be at least {$min} characters.");
                Response::redirect('/users/' . (int) $user['id'] . '/edit');
            }
            $repo->updatePassword((int) $user['id'], password_hash($pw, PASSWORD_DEFAULT), false);
            AuditService::log('user_password_reset', 'user', (int) $user['id']);
        }

        AuditService::log('user_updated', 'user', (int) $user['id']);
        Session::flash('success', 'User saved.');
        Response::redirect('/users');
    }

    public function delete(array $params): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        $repo = new UserRepository();
        $user = $repo->findById($params['id']);
        if ($user === null) {
            Response::abort(404, 'That user does not exist.');
        }
        if ((int) $user['id'] === (int) Auth::id()) {
            Session::flash('error', 'You cannot delete your own account.');
            Response::redirect('/users');
        }

        $repo->delete((int) $user['id']);
        AuditService::log('user_deleted', 'user', (int) $user['id'], (string) $user['email']);

        Session::flash('success', 'User deleted.');
        Response::redirect('/users');
    }
}
