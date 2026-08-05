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
}
