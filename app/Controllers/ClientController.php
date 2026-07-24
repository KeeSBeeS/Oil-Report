<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repositories\AssetRepository;
use App\Repositories\ClientRepository;
use App\Repositories\UserRepository;
use App\Services\AuditService;
use App\Services\UploadService;
use RuntimeException;

final class ClientController
{
    public function index(): void
    {
        Auth::requireStaff();
        View::render('admin/clients', [
            'clients' => (new ClientRepository())->all(),
        ], 'Clients');
    }

    public function create(): void
    {
        Auth::requireStaff();
        View::render('admin/client_form', [
            'client' => null,
            'users'  => [],
            'assets' => [],
        ], 'Add a client');
    }

    public function store(): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $name = (string) Request::post('name', '');
        if ($name === '') {
            Session::flash('error', 'Enter the client name.');
            Response::redirect('/clients/new');
        }

        $id = (new ClientRepository())->create([
            'name'          => $name,
            'contact_email' => Request::post('contact_email'),
            'contact_phone' => Request::post('contact_phone'),
            'address'       => Request::post('address'),
            'is_active'     => isset($_POST['is_active']) ? 1 : 0,
        ]);

        AuditService::log('client_created', 'client', $id, $name);
        Session::flash('success', 'Client added.');
        Response::redirect('/clients/' . $id . '/edit');
    }

    public function edit(array $params): void
    {
        Auth::requireStaff();

        $client = (new ClientRepository())->find($params['id'], null);
        if ($client === null) {
            Response::abort(404, 'That client does not exist.');
        }

        View::render('admin/client_form', [
            'client' => $client,
            'users'  => (new UserRepository())->forClient((int) $client['id']),
            'assets' => (new AssetRepository())->forClient((int) $client['id'], null),
        ], 'Edit ' . $client['name']);
    }

    public function update(array $params): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $repo   = new ClientRepository();
        $client = $repo->find($params['id'], null);
        if ($client === null) {
            Response::abort(404, 'That client does not exist.');
        }

        $repo->update((int) $client['id'], [
            'name'          => (string) Request::post('name', (string) $client['name']),
            'contact_email' => Request::post('contact_email'),
            'contact_phone' => Request::post('contact_phone'),
            'address'       => Request::post('address'),
            'is_active'     => isset($_POST['is_active']) ? 1 : 0,
        ]);

        // Optional letterhead / logo upload.
        $uploader   = new UploadService();
        $letterhead = null;
        $logo       = null;

        try {
            if (!empty($_FILES['letterhead']['name'])) {
                $letterhead = $uploader->storeLetterhead($_FILES['letterhead'], (int) $client['id'], 'letterhead');
            }
            if (!empty($_FILES['logo']['name'])) {
                $logo = $uploader->storeLetterhead($_FILES['logo'], (int) $client['id'], 'logo');
            }
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/clients/' . (int) $client['id'] . '/edit');
        }

        if ($letterhead !== null || $logo !== null) {
            $repo->setLetterhead((int) $client['id'], $letterhead, $logo);
        }

        AuditService::log('client_updated', 'client', (int) $client['id']);
        Session::flash('success', 'Client saved.');
        Response::redirect('/clients/' . (int) $client['id'] . '/edit');
    }

    public function delete(array $params): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        $repo   = new ClientRepository();
        $client = $repo->find($params['id'], null);
        if ($client === null) {
            Response::abort(404, 'That client does not exist.');
        }

        $repo->delete((int) $client['id']);
        AuditService::log('client_deleted', 'client', (int) $client['id'], (string) $client['name']);

        Session::flash('success', 'Client deleted along with its users, units, samples and reports.');
        Response::redirect('/clients');
    }
}
