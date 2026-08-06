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
use App\Repositories\PlantRepository;
use App\Repositories\SiteRepository;
use App\Services\AuditService;

final class PlantController
{
    public function index(): void
    {
        Auth::requireStaff();
        View::render('admin/plants', [
            'plants' => (new PlantRepository())->allWithContext(),
        ], 'Plants');
    }

    public function create(): void
    {
        Auth::requireStaff();
        View::render('admin/plant_form', [
            'plant'   => null,
            'clients' => (new ClientRepository())->all(true),
            'sites'   => (new SiteRepository())->allBrief(),
        ], 'Add a plant');
    }

    public function store(): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $data = $this->formData();
        if ($data === null) {
            Response::redirect('/plants/new');
        }

        $repo = new PlantRepository();
        if ($repo->nameExists((int) $data['site_id'], (string) $data['name'])) {
            Session::flash('error', 'That site already has a plant with this name.');
            Response::redirect('/plants/new');
        }

        $id = $repo->create($data);
        AuditService::log('plant_created', 'plant', $id, (string) $data['name']);
        Session::flash('success', 'Plant added.');
        Response::redirect('/plants');
    }

    public function edit(array $params): void
    {
        Auth::requireStaff();

        $plant = (new PlantRepository())->find((int) $params['id'], null);
        if ($plant === null) {
            Response::abort(404, 'That plant does not exist.');
        }

        View::render('admin/plant_form', [
            'plant'   => $plant,
            'clients' => (new ClientRepository())->all(true),
            'sites'   => (new SiteRepository())->allBrief(),
        ], 'Edit ' . $plant['name']);
    }

    public function update(array $params): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $repo  = new PlantRepository();
        $plant = $repo->find((int) $params['id'], null);
        if ($plant === null) {
            Response::abort(404, 'That plant does not exist.');
        }

        $name = trim((string) Request::post('name', ''));
        if ($name === '') {
            Session::flash('error', 'Enter a plant name.');
            Response::redirect('/plants/' . (int) $plant['id'] . '/edit');
        }
        // Site/client are fixed after creation to keep the hierarchy consistent.
        if ($repo->nameExists((int) $plant['site_id'], $name, (int) $plant['id'])) {
            Session::flash('error', 'That site already has a plant with this name.');
            Response::redirect('/plants/' . (int) $plant['id'] . '/edit');
        }

        $repo->update((int) $plant['id'], [
            'name'      => $name,
            'code'      => Request::post('code'),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ]);

        AuditService::log('plant_updated', 'plant', (int) $plant['id']);
        Session::flash('success', 'Plant saved.');
        Response::redirect('/plants');
    }

    public function delete(array $params): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        $repo  = new PlantRepository();
        $plant = $repo->find((int) $params['id'], null);
        if ($plant === null) {
            Response::abort(404, 'That plant does not exist.');
        }

        $repo->delete((int) $plant['id']);
        AuditService::log('plant_deleted', 'plant', (int) $plant['id'], (string) $plant['name']);

        Session::flash('success', 'Plant deleted, along with its sections. Units are detached but kept.');
        Response::redirect('/plants');
    }

    /** @return array<string,mixed>|null */
    private function formData(): ?array
    {
        $siteId = Request::postInt('site_id');
        $name   = trim((string) Request::post('name', ''));

        if (!$siteId || $name === '') {
            Session::flash('error', 'Choose a site and enter a plant name.');
            return null;
        }

        // The client is derived from (and validated against) the chosen site.
        $site = (new SiteRepository())->find($siteId, null);
        if ($site === null) {
            Session::flash('error', 'That site does not exist.');
            return null;
        }

        return [
            'client_id' => (int) $site['client_id'],
            'site_id'   => $siteId,
            'name'      => $name,
            'code'      => Request::post('code'),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
    }
}
