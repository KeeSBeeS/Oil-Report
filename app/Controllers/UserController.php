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
use App\Repositories\AccessGrantRepository;
use App\Repositories\AssetRepository;
use App\Repositories\ClientRepository;
use App\Repositories\PlantRepository;
use App\Repositories\SectionRepository;
use App\Repositories\SiteRepository;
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
        View::render('admin/user_form', array_merge([
            'user'    => null,
            'clients' => (new ClientRepository())->all(),
        ], $this->permissionData(null)), 'Add a user');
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

        $this->saveGrants($id, $role, $clientId);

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

        View::render('admin/user_form', array_merge([
            'user'    => $user,
            'clients' => (new ClientRepository())->all(),
        ], $this->permissionData((int) $user['id'])), 'Edit ' . $user['full_name']);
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

        $this->saveGrants((int) $user['id'], $role, $clientId);

        AuditService::log('user_updated', 'user', (int) $user['id']);
        Session::flash('success', 'User saved.');
        Response::redirect('/users');
    }

    /**
     * Persist the permission matrix for a user.
     *
     * Staff (admin/analyst) are global, so any grants are cleared. For a client
     * user we store exactly the nodes ticked in the matrix; if none were ticked
     * we fall back to a single whole-client grant for their home client, so a
     * client user is never left able to see nothing.
     */
    private function saveGrants(int $userId, string $role, ?int $clientId): void
    {
        $grants = new AccessGrantRepository();

        if ($role !== Auth::ROLE_CLIENT) {
            $grants->deleteForUser($userId);
            return;
        }

        $nodes = $this->collectGrantNodes();
        if ($nodes === [] && $clientId) {
            $nodes = [['type' => 'client', 'id' => $clientId]];
        }
        $grants->replaceForUser($userId, $nodes, Auth::id());
    }

    /**
     * Read and validate the ticked matrix nodes from the request.
     *
     * Each checkbox submits "type:id" (e.g. "site:12"). grants[] gives view
     * access; manage[] additionally grants the delete capability (and implies a
     * grant, so a node in manage[] is granted even if not in grants[]). Only
     * nodes that exist are kept, so a stale form can never create an orphan.
     *
     * @return array<int,array{type:string,id:int,level:string}>
     */
    private function collectGrantNodes(): array
    {
        $valid = [
            'client'  => $this->idSet((new ClientRepository())->all()),
            'site'    => $this->idSet((new SiteRepository())->allBrief()),
            'plant'   => $this->idSet((new PlantRepository())->allBrief()),
            'section' => $this->idSet((new SectionRepository())->allBrief()),
            'unit'    => $this->idSet((new AssetRepository())->forClient(null, null)),
        ];

        $parse = static function ($raw) use ($valid): array {
            $out = [];
            foreach (is_array($raw) ? $raw : [] as $token) {
                if (!is_string($token) || !str_contains($token, ':')) {
                    continue;
                }
                [$type, $idStr] = explode(':', $token, 2);
                $id = (int) $idStr;
                if ($id > 0 && isset($valid[$type][$id])) {
                    $out[$type . ':' . $id] = ['type' => $type, 'id' => $id];
                }
            }
            return $out;
        };

        $grants = $parse($_POST['grants'] ?? []);
        $manage = $parse($_POST['manage'] ?? []);

        // A managed node is granted even if its view box wasn't ticked.
        $nodes = $grants;
        foreach ($manage as $k => $n) {
            $nodes[$k] = $n;
        }
        foreach ($nodes as $k => &$n) {
            $n['level'] = isset($manage[$k]) ? 'manage' : 'view';
        }
        unset($n);

        return array_values($nodes);
    }

    /** @return array<int,true> id => true lookup from rows with an 'id' column */
    private function idSet(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['id']] = true;
        }
        return $out;
    }

    /**
     * Build the data the permission matrix needs: the full
     * client -> site -> plant -> section -> unit tree, plus the set of nodes
     * this user is already granted.
     *
     * @return array{sites:array,plants:array,sections:array,units:array,grantSet:array<string,bool>}
     */
    private function permissionData(?int $userId): array
    {
        $grantSet = $manageSet = [];
        if ($userId !== null) {
            foreach ((new AccessGrantRepository())->forUser($userId) as $g) {
                $k = $g['scope_type'] . ':' . (int) $g['scope_id'];
                $grantSet[$k] = true;
                if (($g['access_level'] ?? 'view') === 'manage') {
                    $manageSet[$k] = true;
                }
            }
        }

        return [
            'sites'     => (new SiteRepository())->allBrief(),
            'plants'    => (new PlantRepository())->allBrief(),
            'sections'  => (new SectionRepository())->allBrief(),
            'units'     => (new AssetRepository())->forClient(null, null),
            'grantSet'  => $grantSet,
            'manageSet' => $manageSet,
        ];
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
