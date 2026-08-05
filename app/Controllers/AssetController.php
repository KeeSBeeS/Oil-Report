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
use App\Services\AuditService;
use App\Services\ElementInfo;

final class AssetController
{
    public function index(): void
    {
        Auth::requireLogin();

        $scope = Auth::accessScope();
        View::render('admin/assets', [
            'assets'       => (new AssetRepository())->forClient(Request::queryInt('client_id'), $scope),
            'clients'      => Auth::isStaff() ? (new ClientRepository())->all() : [],
            'applications' => ElementInfo::applications(),
        ], 'Units');
    }

    /**
     * Trend view for one unit: every analysed sample in date order, so
     * improvement or degradation is visible across samples rather than one
     * report at a time.
     */
    public function trend(array $params): void
    {
        Auth::requireLogin();

        $scope = Auth::accessScope();
        $asset = (new AssetRepository())->find($params['id'], $scope);
        if ($asset === null) {
            Response::abort(404, 'That unit does not exist, or you do not have access to it.');
        }

        $history = (new \App\Repositories\SampleRepository())
            ->historyForAsset((int) $asset['id'], $scope);

        View::render('admin/trend', [
            'asset'   => $asset,
            'history' => $history,
            'trend'   => \App\Services\TrendService::series($history),
        ], 'Trend - ' . $asset['tag']);
    }

    public function create(): void
    {
        Auth::requireStaff();
        View::render('admin/asset_form', array_merge([
            'asset'        => null,
            'applications' => ElementInfo::applications(),
            'history'      => [],
        ], $this->locationLists()), 'Add a unit');
    }

    /** Cascading location pickers shared by the add/edit unit form. */
    private function locationLists(): array
    {
        return [
            'clients'  => (new ClientRepository())->all(true),
            'sites'    => (new \App\Repositories\SiteRepository())->allBrief(),
            'plants'   => (new \App\Repositories\PlantRepository())->allBrief(),
            'sections' => (new \App\Repositories\SectionRepository())->allBrief(),
        ];
    }

    public function store(): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $data = $this->formData();
        if ($data === null) {
            Response::redirect('/units/new');
        }

        $id = (new AssetRepository())->create($data);
        AuditService::log('asset_created', 'asset', $id, $data['tag']);

        Session::flash('success', 'Unit added.');
        Response::redirect('/units');
    }

    public function edit(array $params): void
    {
        Auth::requireStaff();

        $asset = (new AssetRepository())->find($params['id'], null);
        if ($asset === null) {
            Response::abort(404, 'That unit does not exist.');
        }

        View::render('admin/asset_form', array_merge([
            'asset'        => $asset,
            'applications' => ElementInfo::applications(),
            'history'      => (new AssetRepository())->history((int) $asset['id']),
        ], $this->locationLists()), 'Edit ' . $asset['tag']);
    }

    public function update(array $params): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $repo  = new AssetRepository();
        $asset = $repo->find($params['id'], null);
        if ($asset === null) {
            Response::abort(404, 'That unit does not exist.');
        }

        $data = $this->formData();
        if ($data === null) {
            Response::redirect('/units/' . (int) $asset['id'] . '/edit');
        }

        $repo->update((int) $asset['id'], $data);
        AuditService::log('asset_updated', 'asset', (int) $asset['id']);

        Session::flash('success', 'Unit saved.');
        Response::redirect('/units');
    }

    public function delete(array $params): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        $repo  = new AssetRepository();
        $asset = $repo->find($params['id'], null);
        if ($asset === null) {
            Response::abort(404, 'That unit does not exist.');
        }

        $repo->delete((int) $asset['id']);
        AuditService::log('asset_deleted', 'asset', (int) $asset['id']);

        Session::flash('success', 'Unit deleted.');
        Response::redirect('/units');
    }

    private function formData(): ?array
    {
        $clientId = Request::postInt('client_id');
        $tag      = (string) Request::post('tag', '');

        if (!$clientId || $tag === '') {
            Session::flash('error', 'Choose a client and enter a unit tag.');
            return null;
        }

        $application = (string) Request::post('application', 'other');
        if (!array_key_exists($application, ElementInfo::applications())) {
            $application = 'other';
        }

        // Placement is optional, but consistent: resolve from the deepest level
        // the user chose and derive its ancestors, so the denormalised site /
        // plant / section always agree. Anything not belonging to the chosen
        // client is dropped.
        $siteId    = Request::postInt('site_id') ?: null;
        $plantId   = Request::postInt('plant_id') ?: null;
        $sectionId = Request::postInt('section_id') ?: null;

        $site = $plant = $section = null;

        if ($sectionId !== null) {
            $section = (new \App\Repositories\SectionRepository())->find($sectionId, null);
            if ($section !== null && (int) $section['client_id'] === $clientId) {
                $siteId  = (int) $section['site_id'];
                $plantId = (int) $section['plant_id'];
            } else {
                $section = null; $sectionId = null;
            }
        }
        if ($sectionId === null && $plantId !== null) {
            $plant = (new \App\Repositories\PlantRepository())->find($plantId, null);
            if ($plant !== null && (int) $plant['client_id'] === $clientId) {
                $siteId = (int) $plant['site_id'];
            } else {
                $plant = null; $plantId = null;
            }
        }
        if ($plantId === null && $siteId !== null) {
            $site = (new \App\Repositories\SiteRepository())->find($siteId, null);
            if ($site === null || (int) $site['client_id'] !== $clientId) {
                $siteId = null;
            }
        }

        return [
            'client_id'       => $clientId,
            'site_id'         => $siteId,
            'plant_id'        => $plantId,
            'section_id'      => $sectionId,
            'tag'             => $tag,
            'description'     => Request::post('description'),
            'manufacturer'    => Request::post('manufacturer'),
            'model'           => Request::post('model'),
            'application'     => $application,
            'component_type'  => Request::post('component_type'),
            'oil_type'        => Request::post('oil_type'),
            'oil_grade'       => Request::post('oil_grade'),
            'sump_capacity_l' => (string) Request::post('sump_capacity_l', ''),
            'is_active'       => isset($_POST['is_active']) ? 1 : 0,
        ];
    }
}
