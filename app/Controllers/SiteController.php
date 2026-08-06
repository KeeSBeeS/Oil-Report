<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repositories\ClientRepository;
use App\Repositories\SiteRepository;
use App\Services\AuditService;

final class SiteController
{
    public function index(): void
    {
        Auth::requireStaff();
        View::render('admin/sites', [
            'sites' => (new SiteRepository())->allWithClient(),
        ], 'Sites');
    }

    public function create(): void
    {
        Auth::requireStaff();
        View::render('admin/site_form', [
            'site'    => null,
            'clients' => (new ClientRepository())->all(true),
        ], 'Add a site');
    }

    public function store(): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $data = $this->formData();
        if ($data === null) {
            Response::redirect('/sites/new');
        }

        $repo = new SiteRepository();
        if ($repo->nameExists((int) $data['client_id'], (string) $data['name'])) {
            Session::flash('error', 'That client already has a site with this name.');
            Response::redirect('/sites/new');
        }

        $id = $repo->create($data);
        AuditService::log('site_created', 'site', $id, (string) $data['name']);
        Session::flash('success', 'Site added.');
        Response::redirect('/sites');
    }

    public function edit(array $params): void
    {
        Auth::requireStaff();

        $site = (new SiteRepository())->find((int) $params['id'], null);
        if ($site === null) {
            Response::abort(404, 'That site does not exist.');
        }

        View::render('admin/site_form', [
            'site'    => $site,
            'clients' => (new ClientRepository())->all(true),
        ], 'Edit ' . $site['name']);
    }

    public function update(array $params): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $repo = new SiteRepository();
        $site = $repo->find((int) $params['id'], null);
        if ($site === null) {
            Response::abort(404, 'That site does not exist.');
        }

        $data = $this->formData();
        if ($data === null) {
            Response::redirect('/sites/' . (int) $site['id'] . '/edit');
        }

        // Name stays unique within the (unchanged) client.
        if ($repo->nameExists((int) $site['client_id'], (string) $data['name'], (int) $site['id'])) {
            Session::flash('error', 'That client already has a site with this name.');
            Response::redirect('/sites/' . (int) $site['id'] . '/edit');
        }

        // Client is fixed after creation to keep units/samples consistent.
        $data['client_id'] = (int) $site['client_id'];
        $repo->update((int) $site['id'], $data);

        AuditService::log('site_updated', 'site', (int) $site['id']);
        Session::flash('success', 'Site saved.');
        Response::redirect('/sites');
    }

    public function delete(array $params): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        $repo = new SiteRepository();
        $site = $repo->find((int) $params['id'], null);
        if ($site === null) {
            Response::abort(404, 'That site does not exist.');
        }

        $repo->delete((int) $site['id']);
        AuditService::log('site_deleted', 'site', (int) $site['id'], (string) $site['name']);

        Session::flash('success', 'Site deleted. Its units remain but are no longer assigned to a site.');
        Response::redirect('/sites');
    }

    /** @return array<string,mixed>|null */
    private function formData(): ?array
    {
        $clientId = Request::postInt('client_id');
        $name     = trim((string) Request::post('name', ''));

        if (!$clientId || $name === '') {
            Session::flash('error', 'Choose a client and enter a site name.');
            return null;
        }

        return [
            'client_id' => $clientId,
            'name'      => $name,
            'code'      => Request::post('code'),
            'country'   => Request::post('country'),
            'region'    => Request::post('region'),
            'city'      => Request::post('city'),
            'address'   => Request::post('address'),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
    }
}
