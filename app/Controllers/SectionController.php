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
use App\Repositories\SectionRepository;
use App\Repositories\SiteRepository;
use App\Services\AuditService;

final class SectionController
{
    public function index(): void
    {
        Auth::requireStaff();
        View::render('admin/sections', [
            'sections' => (new SectionRepository())->allWithContext(),
        ], 'Sections');
    }

    public function create(): void
    {
        Auth::requireStaff();
        View::render('admin/section_form', [
            'section' => null,
            'clients' => (new ClientRepository())->all(true),
            'sites'   => (new SiteRepository())->allBrief(),
            'plants'  => (new PlantRepository())->allBrief(),
        ], 'Add a section');
    }

    public function store(): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $data = $this->formData();
        if ($data === null) {
            Response::redirect('/sections/new');
        }

        $repo = new SectionRepository();
        if ($repo->nameExists((int) $data['plant_id'], (string) $data['name'])) {
            Session::flash('error', 'That plant already has a section with this name.');
            Response::redirect('/sections/new');
        }

        $id = $repo->create($data);
        AuditService::log('section_created', 'section', $id, (string) $data['name']);
        Session::flash('success', 'Section added.');
        Response::redirect('/sections');
    }

    public function edit(array $params): void
    {
        Auth::requireStaff();

        $section = (new SectionRepository())->find((int) $params['id'], null);
        if ($section === null) {
            Response::abort(404, 'That section does not exist.');
        }

        View::render('admin/section_form', [
            'section' => $section,
            'clients' => (new ClientRepository())->all(true),
            'sites'   => (new SiteRepository())->allBrief(),
            'plants'  => (new PlantRepository())->allBrief(),
        ], 'Edit ' . $section['name']);
    }

    public function update(array $params): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $repo    = new SectionRepository();
        $section = $repo->find((int) $params['id'], null);
        if ($section === null) {
            Response::abort(404, 'That section does not exist.');
        }

        $name = trim((string) Request::post('name', ''));
        if ($name === '') {
            Session::flash('error', 'Enter a section name.');
            Response::redirect('/sections/' . (int) $section['id'] . '/edit');
        }
        if ($repo->nameExists((int) $section['plant_id'], $name, (int) $section['id'])) {
            Session::flash('error', 'That plant already has a section with this name.');
            Response::redirect('/sections/' . (int) $section['id'] . '/edit');
        }

        $repo->update((int) $section['id'], [
            'name'      => $name,
            'code'      => Request::post('code'),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ]);

        AuditService::log('section_updated', 'section', (int) $section['id']);
        Session::flash('success', 'Section saved.');
        Response::redirect('/sections');
    }

    public function delete(array $params): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        $repo    = new SectionRepository();
        $section = $repo->find((int) $params['id'], null);
        if ($section === null) {
            Response::abort(404, 'That section does not exist.');
        }

        $repo->delete((int) $section['id']);
        AuditService::log('section_deleted', 'section', (int) $section['id'], (string) $section['name']);

        Session::flash('success', 'Section deleted. Units are detached but kept.');
        Response::redirect('/sections');
    }

    /** @return array<string,mixed>|null */
    private function formData(): ?array
    {
        $plantId = Request::postInt('plant_id');
        $name    = trim((string) Request::post('name', ''));

        if (!$plantId || $name === '') {
            Session::flash('error', 'Choose a plant and enter a section name.');
            return null;
        }

        // Site + client are derived from (and validated against) the plant.
        $plant = (new PlantRepository())->find($plantId, null);
        if ($plant === null) {
            Session::flash('error', 'That plant does not exist.');
            return null;
        }

        return [
            'client_id' => (int) $plant['client_id'],
            'site_id'   => (int) $plant['site_id'],
            'plant_id'  => $plantId,
            'name'      => $name,
            'code'      => Request::post('code'),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
    }
}
