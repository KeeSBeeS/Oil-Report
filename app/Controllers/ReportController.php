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

        $scope   = Auth::clientScope();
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

        $report = (new ReportRepository())->find($params['id'], Auth::clientScope());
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

        $report = (new ReportRepository())->find($params['id'], Auth::clientScope());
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
        $report = $repo->find($params['id'], Auth::clientScope());
        if ($report === null) {
            Response::abort(404, 'That report is not available.');
        }

        $dir = (string) Config::get('paths.reports');
        $renderer = new ReportRenderer();

        // Serve the cached PDF while it is still current: its name changes
        // with the report, the letterhead and the layout.
        if (!empty($report['pdf_path']) && basename((string) $report['pdf_path']) === $renderer->fileName($report)) {
            $path = $dir . '/' . basename((string) $report['pdf_path']);
            if (is_file($path)) {
                $this->streamPdf($path, $report);
            }
        }

        // Otherwise render on demand, and remove the out-of-date copy.
        try {
            $path = $renderer->toPdf($report);
            if (!empty($report['pdf_path']) && basename((string) $report['pdf_path']) !== basename($path)) {
                @unlink($dir . '/' . basename((string) $report['pdf_path']));
            }
            $repo->setPdfPath((int) $report['id'], basename($path));
            AuditService::log('report_pdf_downloaded', 'report', (int) $report['id']);
            $this->streamPdf($path, $report);
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage() . ' Use Print view in the meantime.');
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
            'report'   => $report,
            'analysis' => json_decode((string) $report['analysis_json'], true) ?: [],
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

        $repo->saveEdits((int) $report['id'], $analysis, $severity, Request::post('analyst_notes'));
        AuditService::log('report_edited', 'report', (int) $report['id']);

        $action = (string) Request::post('action', 'save');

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
