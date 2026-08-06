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
use App\Repositories\ClientRepository;
use App\Repositories\ReportRepository;
use App\Services\AuditService;
use App\Services\ReportRenderer;
use RuntimeException;

final class ReportController
{
    public function index(): void
    {
        Auth::requireLogin();

        $scope   = Auth::accessScope();
        $filters = array_filter([
            'status'    => Request::query('status'),
            'severity'  => Request::query('severity'),
            'client_id' => Request::queryInt('client_id'),
        ]);

        View::render('admin/reports', [
            'reports' => (new ReportRepository())->listing($scope, $filters),
            'clients' => Auth::isStaff() ? (new ClientRepository())->all() : [],
            'filters' => $filters,
        ], 'Reports');
    }

    public function show(array $params): void
    {
        Auth::requireLogin();

        $report = (new ReportRepository())->find($params['id'], Auth::accessScope());
        if ($report === null) {
            Response::abort(404, 'That report does not exist, or it has not been released to you yet.');
        }

        $analysis = json_decode((string) $report['analysis_json'], true) ?: [];

        View::render('reports/view', [
            'report'   => $report,
            'analysis' => $analysis,
        ], 'Report ' . ($report['report_no'] ?? $report['id']));
    }

    /** Clean printable HTML, also used as the PDF source. */
    public function printView(array $params): void
    {
        Auth::requireLogin();

        $report = (new ReportRepository())->find($params['id'], Auth::accessScope());
        if ($report === null) {
            Response::abort(404, 'That report is not available.');
        }

        AuditService::log('report_printed', 'report', (int) $report['id']);

        header('Content-Type: text/html; charset=utf-8');
        echo (new ReportRenderer())->html($report, false);
        exit;
    }

    public function pdf(array $params): void
    {
        Auth::requireLogin();

        $repo   = new ReportRepository();
        $report = $repo->find($params['id'], Auth::accessScope());
        if ($report === null) {
            Response::abort(404, 'That report is not available.');
        }

        $dir = (string) Config::get('paths.reports');

        // Serve the cached PDF if we already rendered one.
        if (!empty($report['pdf_path'])) {
            $path = $dir . '/' . basename((string) $report['pdf_path']);
            if (is_file($path)) {
                $this->streamPdf($path, $report);
            }
        }

        // Otherwise render on demand. Catch every failure (mPDF throws its own
        // exception types, and a bad image or low memory can raise an Error), so
        // a rendering problem degrades to the Print view instead of a blank 500.
        try {
            $path = (new ReportRenderer())->toPdf($report);
            $repo->setPdfPath((int) $report['id'], basename($path));
            AuditService::log('report_pdf_downloaded', 'report', (int) $report['id']);
            $this->streamPdf($path, $report);
        } catch (\Throwable $e) {
            error_log(sprintf(
                'PDF render failed for report %d: %s @ %s:%d',
                (int) $report['id'], $e->getMessage(), $e->getFile(), $e->getLine()
            ));
            $msg = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'The PDF could not be generated.';
            // Show the underlying reason to staff so it can be diagnosed quickly;
            // clients just get the friendly fallback.
            if (Auth::isStaff() && !($e instanceof RuntimeException)) {
                $msg .= ' (' . $e->getMessage() . ')';
            }
            Session::flash('error', $msg . ' You can still use the Print view to save it as a PDF.');
            Response::redirect('/reports/' . (int) $report['id']);
        }
    }

    private function streamPdf(string $path, array $report): never
    {
        $name = sprintf(
            'Oil-Analysis-%s-%s.pdf',
            preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($report['report_no'] ?? $report['id'])),
            preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($report['tag'] ?? 'unit'))
        );

        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');

        readfile($path);
        exit;
    }

    // -----------------------------------------------------------------
    // Review workflow (staff only)
    // -----------------------------------------------------------------

    public function review(array $params): void
    {
        Auth::requireStaff();

        $report = (new ReportRepository())->find($params['id'], null);
        if ($report === null) {
            Response::abort(404, 'That report does not exist.');
        }

        View::render('admin/review', [
            'report'       => $report,
            'analysis'     => json_decode((string) $report['analysis_json'], true) ?: [],
            'applications' => \App\Services\ElementInfo::applications(),
        ], 'Review report');
    }

    public function saveReview(array $params): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $repo   = new ReportRepository();
        $report = $repo->find($params['id'], null);
        if ($report === null) {
            Response::abort(404, 'That report does not exist.');
        }

        $analysis = json_decode((string) $report['analysis_json'], true) ?: [];

        // The analyst may edit the narrative, never the measured values.
        $analysis['summary']     = (string) Request::post('summary', $analysis['summary'] ?? '');
        $analysis['next_sample'] = (string) Request::post('next_sample', $analysis['next_sample'] ?? '');

        $findings = [];
        foreach ((array) ($_POST['finding_heading'] ?? []) as $i => $heading) {
            $heading = trim((string) $heading);
            $detail  = trim((string) ($_POST['finding_detail'][$i] ?? ''));
            if ($heading !== '' || $detail !== '') {
                $findings[] = ['heading' => $heading, 'detail' => $detail];
            }
        }
        $analysis['findings'] = $findings;

        $recs = [];
        foreach ((array) ($_POST['rec_action'] ?? []) as $i => $action) {
            $action = trim((string) $action);
            if ($action === '') {
                continue;
            }
            $priority = (string) ($_POST['rec_priority'][$i] ?? 'routine');
            if (!in_array($priority, ['immediate','high','routine','monitor'], true)) {
                $priority = 'routine';
            }
            $recs[] = ['action' => $action, 'priority' => $priority];
        }
        $analysis['recommendations'] = $recs;

        $analysis['reviewed'] = true;

        $severity = (string) Request::post('severity', (string) $report['severity']);
        if (!in_array($severity, ['normal','monitor','caution','critical'], true)) {
            $severity = (string) $report['severity'];
        }

        // ---- correct the application, and optionally re-apply its limits ----
        // Recalculating is deterministic and needs no model call: the measured
        // values are already stored, only the limits change.
        $application = (string) Request::post('application', '');
        $applications = \App\Services\ElementInfo::applications();

        if ($application !== '' && array_key_exists($application, $applications)) {
            $previousApp = (string) ($analysis['application'] ?? '');

            if ($application !== $previousApp) {
                (new \App\Repositories\SampleRepository())
                    ->setApplication((int) $report['sample_id'], $application);
                AuditService::log(
                    'report_application_corrected',
                    'report',
                    (int) $report['id'],
                    $previousApp . ' -> ' . $application
                );
            }

            if (Request::post('reevaluate') !== null || isset($_POST['reevaluate'])) {
                $recomputed = (new \App\Services\ReEvaluator())->forApplication(
                    $analysis,
                    $application,
                    (int) $report['client_id']
                );
                $analysis = $recomputed['analysis'];
                // The recalculated rating wins over the posted one: the point of
                // re-evaluating is to trust the limits, not the stale dropdown.
                $severity = $recomputed['severity'];

                AuditService::log(
                    're_evaluated',
                    'report',
                    (int) $report['id'],
                    'application=' . $application . ' severity=' . $severity
                );
                Session::flash(
                    'success',
                    'Limits for ' . ($applications[$application] ?? $application)
                    . ' were re-applied. Severity is now ' . strtoupper($severity) . '.'
                );
            }

            $analysis['application'] = $application;
        }

        $repo->saveEdits((int) $report['id'], $analysis, $severity, Request::post('analyst_notes'));
        AuditService::log('report_edited', 'report', (int) $report['id']);

        $action = (string) Request::post('action', 'save');

        // A released report cannot be approved or released again - it must be
        // withdrawn first. Ignore those actions (the buttons are hidden too).
        if (($report['status'] ?? '') === 'released' && in_array($action, ['approve', 'release'], true)) {
            $action = 'save';
            Session::flash('warning', 'This report is already released. Withdraw it first to make changes.');
        }

        if ($action === 'approve') {
            $repo->setStatus((int) $report['id'], 'approved', Auth::id());
            AuditService::log('report_approved', 'report', (int) $report['id']);
            Session::flash('success', 'Report approved. Release it when you are ready for the client to see it.');
        } elseif ($action === 'release') {
            $repo->setStatus((int) $report['id'], 'released', Auth::id());
            AuditService::log('report_released', 'report', (int) $report['id']);
            Session::flash('success', 'Report released. The client can now view it.');
        } else {
            Session::flash('success', 'Changes saved.');
        }

        // Regenerate the cached PDF so it matches the edits.
        if (!empty($report['pdf_path'])) {
            $old = Config::get('paths.reports') . '/' . basename((string) $report['pdf_path']);
            if (is_file($old)) {
                @unlink($old);
            }
            $repo->setPdfPath((int) $report['id'], '');
        }

        Response::redirect($action === 'save' ? '/reports/' . (int) $report['id'] . '/review' : '/reports');
    }

    public function release(array $params): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $repo   = new ReportRepository();
        $report = $repo->find($params['id'], null);
        if ($report === null) {
            Response::abort(404, 'That report does not exist.');
        }

        $repo->setStatus((int) $report['id'], 'released', Auth::id());
        AuditService::log('report_released', 'report', (int) $report['id']);

        Session::flash('success', 'Report released to the client.');
        Response::redirect('/reports');
    }

    public function unrelease(array $params): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $repo   = new ReportRepository();
        $report = $repo->find($params['id'], null);
        if ($report === null) {
            Response::abort(404, 'That report does not exist.');
        }

        $repo->setStatus((int) $report['id'], 'pending_review');
        AuditService::log('report_withdrawn', 'report', (int) $report['id']);

        Session::flash('success', 'Report withdrawn from the client portal.');
        Response::redirect('/reports');
    }

    // -----------------------------------------------------------------
    // Deletion (admin only, confirmed by an emailed code) - mirrors samples
    // -----------------------------------------------------------------

    /** Step 1: generate a one-time code, email it to the admin, show the form. */
    public function requestDelete(array $params): void
    {
        Auth::requireLogin();
        Csrf::verifyOrDie();

        $repo   = new ReportRepository();
        $report = $repo->find($params['id'], null);
        if ($report === null) {
            Response::abort(404, 'That report does not exist.');
        }
        if (!Auth::canManageRow($report)) {
            Response::abort(403, 'You do not have permission to delete this report.');
        }

        $id    = (int) $report['id'];
        $email = (string) (Auth::user()['email'] ?? '');

        if (!RateLimiter::allow('delcode:user:' . (int) Auth::id(), 6, 3600)) {
            Session::flash('error', 'Too many delete requests. Try again later.');
            Response::redirect('/reports/' . $id);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Session::set('report_del_code_' . $id, [
            'hash'  => hash('sha256', $code),
            'exp'   => time() + 900,
            'tries' => 0,
        ]);

        try {
            \App\Services\Mailer::send(
                $email,
                'Confirmation code to delete a report',
                "You (or someone using your account) asked to delete a report from the Oil Analysis platform.\n\n"
                . "Report: " . ($report['report_no'] ?? ('#' . $id))
                . (!empty($report['tag']) ? " (unit {$report['tag']})" : '') . "\n"
                . "Confirmation code: {$code}\n\n"
                . "Enter this code on the confirmation page within 15 minutes to complete the deletion.\n"
                . "If you did not request this, ignore this email and the report stays put."
            );
        } catch (RuntimeException $e) {
            Session::set('report_del_code_' . $id, null);
            error_log('Report delete-code email failed: ' . $e->getMessage());
            Session::flash('error', 'Could not email the confirmation code: ' . $e->getMessage());
            Response::redirect('/reports/' . $id);
        }

        AuditService::log('report_delete_requested', 'report', $id, 'code emailed to ' . $email);
        Session::flash('success', 'A confirmation code was emailed to ' . $this->maskEmail($email) . '.');
        Response::redirect('/reports/' . $id . '/delete');
    }

    /** Step 2: show the code-entry form. */
    public function confirmDeleteForm(array $params): void
    {
        Auth::requireLogin();

        $report = (new ReportRepository())->find($params['id'], null);
        if ($report === null) {
            Response::abort(404, 'That report does not exist.');
        }
        if (!Auth::canManageRow($report)) {
            Response::abort(403, 'You do not have permission to delete this report.');
        }

        $pending = Session::get('report_del_code_' . (int) $report['id']);
        if (!is_array($pending) || ($pending['exp'] ?? 0) < time()) {
            Session::flash('warning', 'Start the deletion again to get a fresh code.');
            Response::redirect('/reports/' . (int) $report['id']);
        }

        View::render('admin/report_delete_confirm', [
            'report' => $report,
            'email'  => $this->maskEmail((string) (Auth::user()['email'] ?? '')),
        ], 'Confirm deletion');
    }

    /** Step 3: verify the code and delete the report (its parent sample stays). */
    public function confirmDelete(array $params): void
    {
        Auth::requireLogin();
        Csrf::verifyOrDie();

        $repo   = new ReportRepository();
        $report = $repo->find($params['id'], null);
        if ($report === null) {
            Response::abort(404, 'That report does not exist.');
        }
        if (!Auth::canManageRow($report)) {
            Response::abort(403, 'You do not have permission to delete this report.');
        }
        $id  = (int) $report['id'];
        $key = 'report_del_code_' . $id;

        $pending = Session::get($key);
        if (!is_array($pending) || ($pending['exp'] ?? 0) < time()) {
            Session::set($key, null);
            Session::flash('error', 'That code has expired. Start the deletion again.');
            Response::redirect('/reports/' . $id);
        }

        $tries = (int) ($pending['tries'] ?? 0) + 1;
        if ($tries > 5) {
            Session::set($key, null);
            Session::flash('error', 'Too many incorrect codes. Start the deletion again.');
            Response::redirect('/reports/' . $id);
        }

        $entered = preg_replace('/\D/', '', (string) Request::post('code', ''));
        if (!hash_equals((string) $pending['hash'], hash('sha256', (string) $entered))) {
            $pending['tries'] = $tries;
            Session::set($key, $pending);
            Session::flash('error', 'That code is not correct. ' . (5 - $tries + 1) . ' attempt(s) left.');
            Response::redirect('/reports/' . $id . '/delete');
        }

        // Remove the cached PDF, then the report row (the sample is untouched).
        if (!empty($report['pdf_path'])) {
            $pdf = Config::get('paths.reports') . '/' . basename((string) $report['pdf_path']);
            if (is_file($pdf)) {
                @unlink($pdf);
            }
        }
        $repo->delete($id);
        Session::set($key, null);
        AuditService::log('report_deleted', 'report', $id, 'confirmed by emailed code');

        Session::flash('success', 'Report deleted. The sample it came from is still available.');
        Response::redirect('/reports');
    }

    // -----------------------------------------------------------------
    // Bulk delete (select many -> one emailed code -> delete)
    // -----------------------------------------------------------------

    public function requestBulkDelete(): void
    {
        Auth::requireLogin();
        Csrf::verifyOrDie();

        $ids  = array_values(array_unique(array_map('intval', (array) ($_POST['ids'] ?? []))));
        $rows = (new ReportRepository())->findForBulk($ids);
        $allowed = [];
        foreach ($rows as $r) {
            if (Auth::canManageRow($r)) {
                $allowed[] = (int) $r['id'];
            }
        }
        if ($allowed === []) {
            Session::flash('error', 'Select at least one report you are allowed to delete.');
            Response::redirect('/reports');
        }

        if (!RateLimiter::allow('delcode:user:' . (int) Auth::id(), 6, 3600)) {
            Session::flash('error', 'Too many delete requests. Try again later.');
            Response::redirect('/reports');
        }

        $email = (string) (Auth::user()['email'] ?? '');
        $code  = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Session::set('bulk_del_reports', [
            'ids' => $allowed, 'hash' => hash('sha256', $code), 'exp' => time() + 900, 'tries' => 0,
        ]);

        try {
            \App\Services\Mailer::send(
                $email,
                'Confirmation code to delete ' . count($allowed) . ' report(s)',
                "You asked to delete " . count($allowed) . " report(s) from the Oil Analysis platform.\n\n"
                . "Confirmation code: {$code}\n\n"
                . "Enter it on the confirmation page within 15 minutes to complete the deletion."
            );
        } catch (RuntimeException $e) {
            Session::set('bulk_del_reports', null);
            error_log('Bulk report delete-code email failed: ' . $e->getMessage());
            Session::flash('error', 'Could not email the confirmation code: ' . $e->getMessage());
            Response::redirect('/reports');
        }

        AuditService::log('report_bulk_delete_requested', 'report', null, count($allowed) . ' selected');
        Session::flash('success', 'A confirmation code was emailed to ' . $this->maskEmail($email) . '.');
        Response::redirect('/reports/bulk-delete');
    }

    public function confirmBulkForm(): void
    {
        Auth::requireLogin();
        $pending = Session::get('bulk_del_reports');
        if (!is_array($pending) || ($pending['exp'] ?? 0) < time() || empty($pending['ids'])) {
            Session::flash('warning', 'Start the deletion again to get a fresh code.');
            Response::redirect('/reports');
        }
        View::render('admin/bulk_delete_confirm', [
            'kind'   => 'report',
            'count'  => count($pending['ids']),
            'action' => '/reports/bulk-delete/confirm',
            'cancel' => '/reports',
            'email'  => $this->maskEmail((string) (Auth::user()['email'] ?? '')),
        ], 'Confirm deletion');
    }

    public function confirmBulkDelete(): void
    {
        Auth::requireLogin();
        Csrf::verifyOrDie();

        $key     = 'bulk_del_reports';
        $pending = Session::get($key);
        if (!is_array($pending) || ($pending['exp'] ?? 0) < time() || empty($pending['ids'])) {
            Session::set($key, null);
            Session::flash('error', 'That code has expired. Start the deletion again.');
            Response::redirect('/reports');
        }

        $tries = (int) ($pending['tries'] ?? 0) + 1;
        if ($tries > 5) {
            Session::set($key, null);
            Session::flash('error', 'Too many incorrect codes. Start the deletion again.');
            Response::redirect('/reports');
        }
        $entered = preg_replace('/\D/', '', (string) Request::post('code', ''));
        if (!hash_equals((string) $pending['hash'], hash('sha256', (string) $entered))) {
            $pending['tries'] = $tries;
            Session::set($key, $pending);
            Session::flash('error', 'That code is not correct. ' . (5 - $tries + 1) . ' attempt(s) left.');
            Response::redirect('/reports/bulk-delete');
        }

        $repo    = new ReportRepository();
        $rows    = $repo->findForBulk($pending['ids']);
        $deleted = 0;
        foreach ($rows as $r) {
            if (!Auth::canManageRow($r)) {
                continue;
            }
            if (!empty($r['pdf_path'])) {
                $pdf = Config::get('paths.reports') . '/' . basename((string) $r['pdf_path']);
                if (is_file($pdf)) {
                    @unlink($pdf);
                }
            }
            $repo->delete((int) $r['id']);
            $deleted++;
        }
        Session::set($key, null);
        AuditService::log('report_bulk_deleted', 'report', null, $deleted . ' deleted');

        Session::flash('success', $deleted . ' report(s) deleted. Their samples are still available.');
        Response::redirect('/reports');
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
