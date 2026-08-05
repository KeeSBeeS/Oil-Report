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
use App\Repositories\AssetRepository;
use App\Repositories\ClientRepository;
use App\Repositories\SampleRepository;
use App\Services\AuditService;
use App\Services\ElementInfo;
use App\Services\JobQueue;
use App\Services\UploadService;
use RuntimeException;

final class SampleController
{
    public function index(): void
    {
        Auth::requireLogin();

        $scope   = Auth::accessScope();
        $filters = [
            'client_id' => Request::queryInt('client_id'),
            'status'    => Request::query('status'),
            'severity'  => Request::query('severity'),
        ];

        View::render('admin/samples', [
            'samples' => (new SampleRepository())->listing($scope, array_filter($filters)),
            'clients' => Auth::isStaff() ? (new ClientRepository())->all() : [],
            'filters' => $filters,
        ], 'Samples');
    }

    public function showUpload(): void
    {
        Auth::requireStaff();

        View::render('admin/upload', [
            'clients'      => (new ClientRepository())->all(true),
            'assets'       => (new AssetRepository())->forClient(null, null),
            'applications' => ElementInfo::applications(),
        ], 'Upload a sample');
    }

    public function upload(): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $userId = (int) Auth::id();
        $max    = (int) Config::get('upload.max_per_hour', 40);

        if (!RateLimiter::allow('upload:user:' . $userId, $max, 3600)) {
            Response::abort(429, 'You have reached the hourly upload limit. Try again shortly.');
        }

        $clientId = Request::postInt('client_id');
        $assetId  = Request::postInt('asset_id');

        if (!$clientId) {
            Session::flash('error', 'Choose the client this sample belongs to.');
            Response::redirect('/samples/upload');
        }

        // Verify the asset actually belongs to the chosen client, and capture
        // its full location chain so the sample inherits it for hierarchical
        // scoping (site / plant / section, whichever the unit has).
        $siteId = $plantId = $sectionId = null;
        if ($assetId) {
            $asset = (new AssetRepository())->find($assetId, null);
            if ($asset === null || (int) $asset['client_id'] !== $clientId) {
                Session::flash('error', 'That unit does not belong to the selected client.');
                Response::redirect('/samples/upload');
            }
            $siteId    = $asset['site_id']    !== null ? (int) $asset['site_id']    : null;
            $plantId   = $asset['plant_id']   !== null ? (int) $asset['plant_id']   : null;
            $sectionId = $asset['section_id'] !== null ? (int) $asset['section_id'] : null;
        }

        try {
            $stored = (new UploadService())->store($_FILES['pdf'] ?? []);
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/samples/upload');
        }

        $samples = new SampleRepository();

        // Warn on an exact duplicate but still allow it - resubmission is legitimate.
        $duplicate = $samples->findByHash($stored['sha256'], $clientId);

        // Application for THIS sample. One lab PDF can cover several components
        // (gearbox, trunnion, motor bearing), so it is recorded per sample and
        // falls back to the unit's own application when left blank.
        $application = (string) Request::post('application', '');
        if ($application !== '' && !array_key_exists($application, ElementInfo::applications())) {
            $application = '';
        }

        $sampleId = $samples->create([
            'client_id'       => $clientId,
            'site_id'         => $siteId,
            'plant_id'        => $plantId,
            'section_id'      => $sectionId,
            'asset_id'        => $assetId,
            'application'     => $application,
            'component_label' => (string) Request::post('component_label', ''),
            'uploaded_by'     => $userId,
            'lab_name'        => Request::post('lab_name'),
            'lab_sample_no'   => Request::post('lab_sample_no'),
            // Sample date is read from the lab PDF during analysis; this optional
            // field only pre-fills it when the operator already knows it.
            'sample_date'     => Request::post('sample_date') ?: null,
            'received_date'   => Request::post('received_date') ?: null,
            'original_name' => $stored['original_name'],
            'stored_name'   => $stored['stored_name'],
            'file_size'     => $stored['size'],
            'file_sha256'   => $stored['sha256'],
            'status'        => 'queued',
        ]);

        JobQueue::push($sampleId, 'analyse');
        AuditService::log('sample_uploaded', 'sample', $sampleId, $stored['original_name']);

        if ($duplicate) {
            Session::flash('warning', sprintf(
                'Heads up: an identical file was uploaded on %s. This is now queued as a separate sample.',
                date('j M Y', strtotime((string) $duplicate['created_at']))
            ));
        }

        Session::flash('success', 'Uploaded. Analysis usually completes within a couple of minutes.');
        Response::redirect('/samples/' . $sampleId);
    }

    public function show(array $params): void
    {
        Auth::requireLogin();

        $sample = (new SampleRepository())->find($params['id'], Auth::accessScope());
        if ($sample === null) {
            Response::abort(404, 'That sample does not exist, or you do not have access to it.');
        }

        $report = (new \App\Repositories\ReportRepository())->findBySample((int) $sample['id'], Auth::accessScope());

        View::render('admin/sample_detail', [
            'sample' => $sample,
            'report' => $report,
            'job'    => Auth::isStaff() ? JobQueue::forSample((int) $sample['id']) : null,
        ], 'Sample ' . $sample['id']);
    }

    public function retry(array $params): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $sample = (new SampleRepository())->find($params['id'], null);
        if ($sample === null) {
            Response::abort(404, 'That sample does not exist.');
        }

        $job = JobQueue::forSample((int) $sample['id']);
        if ($job) {
            JobQueue::retry((int) $job['id']);
        } else {
            JobQueue::push((int) $sample['id'], 'analyse');
        }

        (new SampleRepository())->setStatus((int) $sample['id'], 'queued');
        AuditService::log('sample_requeued', 'sample', (int) $sample['id']);

        Session::flash('success', 'Queued for another attempt.');
        Response::redirect('/samples/' . $sample['id']);
    }

    /** Stream the original uploaded PDF. Never exposes the storage path. */
    public function download(array $params): void
    {
        Auth::requireLogin();

        $sample = (new SampleRepository())->find($params['id'], Auth::accessScope());
        if ($sample === null) {
            Response::abort(404, 'That file does not exist, or you do not have access to it.');
        }

        $path = Config::get('paths.uploads') . '/' . basename((string) $sample['stored_name']);
        if (!is_file($path)) {
            Response::abort(404, 'The stored file is missing.');
        }

        AuditService::log('sample_downloaded', 'sample', (int) $sample['id']);
        $this->stream($path, (string) $sample['original_name']);
    }

    private function stream(string $path, string $downloadName): never
    {
        $downloadName = preg_replace('/[^\w.\- ]+/u', '_', $downloadName) ?: 'report.pdf';

        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="' . $downloadName . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');

        readfile($path);
        exit;
    }

    public function delete(array $params): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        $repo   = new SampleRepository();
        $sample = $repo->find($params['id'], null);
        if ($sample === null) {
            Response::abort(404, 'That sample does not exist.');
        }

        $path = Config::get('paths.uploads') . '/' . basename((string) $sample['stored_name']);
        if (is_file($path)) {
            @unlink($path);
        }

        $repo->delete((int) $sample['id']);
        AuditService::log('sample_deleted', 'sample', (int) $sample['id']);

        Session::flash('success', 'Sample deleted.');
        Response::redirect('/samples');
    }
}
