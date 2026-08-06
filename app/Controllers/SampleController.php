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

    /**
     * Step 1 of deletion: generate a one-time code, email it to the acting
     * administrator, and send them to the confirmation screen. Nothing is
     * deleted yet.
     */
    public function requestDelete(array $params): void
    {
        Auth::requireLogin();
        Csrf::verifyOrDie();

        $repo   = new SampleRepository();
        $sample = $repo->find($params['id'], null);
        if ($sample === null) {
            Response::abort(404, 'That sample does not exist.');
        }
        if (!Auth::canManageRow($sample)) {
            Response::abort(403, 'You do not have permission to delete this sample.');
        }

        $id    = (int) $sample['id'];
        $admin = Auth::user() ?? [];
        $email = (string) ($admin['email'] ?? '');

        // Throttle code requests so the mailbox can't be flooded.
        if (!RateLimiter::allow('delcode:user:' . (int) Auth::id(), 6, 3600)) {
            Session::flash('error', 'Too many delete requests. Try again later.');
            Response::redirect('/samples/' . $id);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Session::set('del_code_' . $id, [
            'hash' => hash('sha256', $code),
            'exp'  => time() + 900,          // 15 minutes
            'tries' => 0,
        ]);

        try {
            \App\Services\Mailer::send(
                $email,
                'Confirmation code to delete a sample',
                "You (or someone using your account) asked to delete a sample from the Oil Analysis platform.\n\n"
                . "Sample: #{$id}" . (!empty($sample['original_name']) ? " ({$sample['original_name']})" : '') . "\n"
                . "Confirmation code: {$code}\n\n"
                . "Enter this code on the confirmation page within 15 minutes to complete the deletion.\n"
                . "If you did not request this, ignore this email and the sample stays put."
            );
        } catch (RuntimeException $e) {
            Session::set('del_code_' . $id, null);
            error_log('Delete-code email failed: ' . $e->getMessage());
            Session::flash('error', 'Could not email the confirmation code: ' . $e->getMessage());
            Response::redirect('/samples/' . $id);
        }

        AuditService::log('sample_delete_requested', 'sample', $id, 'code emailed to ' . $email);
        Session::flash('success', 'A confirmation code was emailed to ' . $this->maskEmail($email) . '.');
        Response::redirect('/samples/' . $id . '/delete');
    }

    /** Step 2: show the code-entry form (must have a pending, unexpired code). */
    public function confirmDeleteForm(array $params): void
    {
        Auth::requireLogin();

        $sample = (new SampleRepository())->find($params['id'], null);
        if ($sample === null) {
            Response::abort(404, 'That sample does not exist.');
        }
        if (!Auth::canManageRow($sample)) {
            Response::abort(403, 'You do not have permission to delete this sample.');
        }

        $pending = Session::get('del_code_' . (int) $sample['id']);
        if (!is_array($pending) || ($pending['exp'] ?? 0) < time()) {
            Session::flash('warning', 'Start the deletion again to get a fresh code.');
            Response::redirect('/samples/' . (int) $sample['id']);
        }

        View::render('admin/sample_delete_confirm', [
            'sample' => $sample,
            'email'  => $this->maskEmail((string) (Auth::user()['email'] ?? '')),
        ], 'Confirm deletion');
    }

    /** Step 3: verify the code and delete. */
    public function confirmDelete(array $params): void
    {
        Auth::requireLogin();
        Csrf::verifyOrDie();

        $repo   = new SampleRepository();
        $sample = $repo->find($params['id'], null);
        if ($sample === null) {
            Response::abort(404, 'That sample does not exist.');
        }
        if (!Auth::canManageRow($sample)) {
            Response::abort(403, 'You do not have permission to delete this sample.');
        }
        $id  = (int) $sample['id'];
        $key = 'del_code_' . $id;

        $pending = Session::get($key);
        if (!is_array($pending) || ($pending['exp'] ?? 0) < time()) {
            Session::set($key, null);
            Session::flash('error', 'That code has expired. Start the deletion again.');
            Response::redirect('/samples/' . $id);
        }

        // Cap attempts so a code can't be brute-forced.
        $tries = (int) ($pending['tries'] ?? 0) + 1;
        if ($tries > 5) {
            Session::set($key, null);
            Session::flash('error', 'Too many incorrect codes. Start the deletion again.');
            Response::redirect('/samples/' . $id);
        }

        $entered = preg_replace('/\D/', '', (string) Request::post('code', ''));
        if (!hash_equals((string) $pending['hash'], hash('sha256', (string) $entered))) {
            $pending['tries'] = $tries;
            Session::set($key, $pending);
            Session::flash('error', 'That code is not correct. ' . (5 - $tries + 1) . ' attempt(s) left.');
            Response::redirect('/samples/' . $id . '/delete');
        }

        // Code good - delete the sample, its stored PDF upload and cascade.
        $path = Config::get('paths.uploads') . '/' . basename((string) $sample['stored_name']);
        if (is_file($path)) {
            @unlink($path);
        }
        $repo->delete($id);
        Session::set($key, null);
        AuditService::log('sample_deleted', 'sample', $id, 'confirmed by emailed code');

        Session::flash('success', 'Sample deleted.');
        Response::redirect('/samples');
    }

    // -----------------------------------------------------------------
    // Bulk delete (select many -> one emailed code -> delete)
    // -----------------------------------------------------------------

    public function requestBulkDelete(): void
    {
        Auth::requireLogin();
        Csrf::verifyOrDie();

        $ids  = array_values(array_unique(array_map('intval', (array) ($_POST['ids'] ?? []))));
        $rows = (new SampleRepository())->findForBulk($ids);
        // Keep only the ones this user is actually allowed to delete.
        $allowed = [];
        foreach ($rows as $r) {
            if (Auth::canManageRow($r)) {
                $allowed[] = (int) $r['id'];
            }
        }
        if ($allowed === []) {
            Session::flash('error', 'Select at least one sample you are allowed to delete.');
            Response::redirect('/samples');
        }

        if (!RateLimiter::allow('delcode:user:' . (int) Auth::id(), 6, 3600)) {
            Session::flash('error', 'Too many delete requests. Try again later.');
            Response::redirect('/samples');
        }

        $email = (string) (Auth::user()['email'] ?? '');
        $code  = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Session::set('bulk_del_samples', [
            'ids' => $allowed, 'hash' => hash('sha256', $code), 'exp' => time() + 900, 'tries' => 0,
        ]);

        try {
            \App\Services\Mailer::send(
                $email,
                'Confirmation code to delete ' . count($allowed) . ' sample(s)',
                "You asked to delete " . count($allowed) . " sample(s) from the Oil Analysis platform.\n\n"
                . "Confirmation code: {$code}\n\n"
                . "Enter it on the confirmation page within 15 minutes to complete the deletion."
            );
        } catch (RuntimeException $e) {
            Session::set('bulk_del_samples', null);
            error_log('Bulk sample delete-code email failed: ' . $e->getMessage());
            Session::flash('error', 'Could not email the confirmation code: ' . $e->getMessage());
            Response::redirect('/samples');
        }

        AuditService::log('sample_bulk_delete_requested', 'sample', null, count($allowed) . ' selected');
        Session::flash('success', 'A confirmation code was emailed to ' . $this->maskEmail($email) . '.');
        Response::redirect('/samples/bulk-delete');
    }

    public function confirmBulkForm(): void
    {
        Auth::requireLogin();
        $pending = Session::get('bulk_del_samples');
        if (!is_array($pending) || ($pending['exp'] ?? 0) < time() || empty($pending['ids'])) {
            Session::flash('warning', 'Start the deletion again to get a fresh code.');
            Response::redirect('/samples');
        }
        View::render('admin/bulk_delete_confirm', [
            'kind'    => 'sample',
            'count'   => count($pending['ids']),
            'action'  => '/samples/bulk-delete/confirm',
            'resend'  => '',
            'cancel'  => '/samples',
            'email'   => $this->maskEmail((string) (Auth::user()['email'] ?? '')),
        ], 'Confirm deletion');
    }

    public function confirmBulkDelete(): void
    {
        Auth::requireLogin();
        Csrf::verifyOrDie();

        $key     = 'bulk_del_samples';
        $pending = Session::get($key);
        if (!is_array($pending) || ($pending['exp'] ?? 0) < time() || empty($pending['ids'])) {
            Session::set($key, null);
            Session::flash('error', 'That code has expired. Start the deletion again.');
            Response::redirect('/samples');
        }

        $tries = (int) ($pending['tries'] ?? 0) + 1;
        if ($tries > 5) {
            Session::set($key, null);
            Session::flash('error', 'Too many incorrect codes. Start the deletion again.');
            Response::redirect('/samples');
        }
        $entered = preg_replace('/\D/', '', (string) Request::post('code', ''));
        if (!hash_equals((string) $pending['hash'], hash('sha256', (string) $entered))) {
            $pending['tries'] = $tries;
            Session::set($key, $pending);
            Session::flash('error', 'That code is not correct. ' . (5 - $tries + 1) . ' attempt(s) left.');
            Response::redirect('/samples/bulk-delete');
        }

        // Re-authorise each id at delete time (grants may have changed).
        $repo    = new SampleRepository();
        $rows    = $repo->findForBulk($pending['ids']);
        $deleted = 0;
        foreach ($rows as $r) {
            if (!Auth::canManageRow($r)) {
                continue;
            }
            $path = Config::get('paths.uploads') . '/' . basename((string) $r['stored_name']);
            if (is_file($path)) {
                @unlink($path);
            }
            $repo->delete((int) $r['id']);
            $deleted++;
        }
        Session::set($key, null);
        AuditService::log('sample_bulk_deleted', 'sample', null, $deleted . ' deleted');

        Session::flash('success', $deleted . ' sample(s) deleted.');
        Response::redirect('/samples');
    }

    private function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) {
            return 'your email address';
        }
        [$local, $domain] = explode('@', $email, 2);
        $shown = $local === '' ? '' : $local[0] . str_repeat('*', max(1, mb_strlen($local) - 1));
        return $shown . '@' . $domain;
    }
}
