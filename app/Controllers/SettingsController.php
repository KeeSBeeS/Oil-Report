<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repositories\ClientRepository;
use App\Repositories\LimitRepository;
use App\Services\AuditService;
use App\Services\ElementInfo;
use App\Services\Ai\AiSettings;
use App\Services\JobQueue;
use App\Services\ReportLetterhead;
use App\Services\ReportRenderer;
use App\Services\UploadService;

final class SettingsController
{
    public function index(): void
    {
        Auth::requireAdmin();

        $settings = $this->allSettings();
        $uploaded = ReportLetterhead::uploadedImage($settings);

        View::render('admin/settings', [
            'settings'   => $settings,
            'queue'      => JobQueue::stats(),
            'letterhead' => ReportLetterhead::dataUri($uploaded ?? ReportLetterhead::STANDARD_IMAGE),
            'customLetterhead' => $uploaded !== null,
        ], 'Settings');
    }

    public function save(): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        $allowed = ['report_prefix', 'require_review', 'ai_model'];
        if (!array_key_exists('ai_model', $_POST)) {
            unset($allowed[2]);
        }
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $_POST)) {
                // Unchecked checkboxes do not post at all.
                if ($key === 'require_review') {
                    $this->set($key, '0');
                }
                continue;
            }
            $value = $key === 'require_review' ? '1' : (string) Request::post($key, '');
            $this->set($key, $value);
        }

        $this->saveAi();

        // Report letterhead: empty fields use the standard details.
        foreach (ReportLetterhead::MAX_LENGTH as $key => $max) {
            if (array_key_exists($key, $_POST)) {
                $this->set($key, mb_substr(trim((string) Request::post($key, '')), 0, $max));
            }
        }

        try {
            if (!empty($_FILES['letterhead']['name'])) {
                ReportLetterhead::useUploaded((new UploadService())->storeCompanyLetterhead($_FILES['letterhead']));
                AuditService::log('letterhead_uploaded', 'settings', null);
            } elseif (Request::post('remove_letterhead') === '1') {
                ReportLetterhead::removeUploaded();
                AuditService::log('letterhead_removed', 'settings', null);
            }
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/settings');
        }

        AuditService::log('settings_updated', 'settings', null);
        Session::flash('success', 'Settings saved.');
        Response::redirect('/settings');
    }

    /** AI for reading lab reports. A key field left empty keeps the saved key. */
    private function saveAi(): void
    {
        $provider = (string) Request::post('ai_provider', '');
        if (isset(AiSettings::PROVIDERS[$provider])) {
            $this->set('ai_provider', $provider);
        }
        $claudeModel = (string) Request::post('anthropic_model', '');
        if (isset(AiSettings::CLAUDE_MODELS[$claudeModel])) {
            $this->set('anthropic_model', $claudeModel);
        }
        foreach (['anthropic_api_key', 'openai_api_key'] as $key) {
            $value = trim((string) ($_POST[$key] ?? ''));
            if ($value !== '') {
                $this->set($key, mb_substr($value, 0, 300));
            }
            if (Request::post('remove_' . $key) === '1') {
                $this->set($key, '');
            }
        }

    }

    /** Check the saved AI key and model work, without analysing anything. */
    public function testAi(): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        // The Test button is part of the Settings form: what was typed is saved first.
        $this->saveAi();
        if (array_key_exists('ai_model', $_POST) && trim((string) Request::post('ai_model', '')) !== '') {
            $this->set('ai_model', (string) Request::post('ai_model', ''));
        }

        $settings = $this->allSettings();
        $name = AiSettings::PROVIDERS[AiSettings::provider($settings)];
        try {
            $problem = AiSettings::make($settings)->check();
        } catch (\RuntimeException $e) {
            $problem = $e->getMessage();
        }
        AuditService::log('ai_connection_tested', 'settings', null, $problem === null ? 'ok' : 'failed');

        $problem === null
            ? Session::flash('success', "$name works: the key and model were accepted.")
            : Session::flash('error', $problem);
        Response::redirect('/settings#ai');
    }

    /**
     * A sample report on the current letterhead, to check it without a real
     * report: the PDF when mPDF is installed, otherwise the print view.
     */
    public function letterheadPreview(): void
    {
        Auth::requireAdmin();

        $renderer = new ReportRenderer();
        $sample = ReportRenderer::sampleReport();
        if (class_exists(\Mpdf\Mpdf::class)) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="Sample-oil-analysis-report.pdf"');
            header('Cache-Control: no-store');
            echo $renderer->pdfBytes($sample);
            exit;
        }
        header('Content-Type: text/html; charset=utf-8');
        echo $renderer->html($sample, false);
        exit;
    }

    // -----------------------------------------------------------------
    // Limits
    // -----------------------------------------------------------------

    public function limits(): void
    {
        Auth::requireStaff();

        $application = (string) Request::query('application', 'diesel_engine');
        if (!array_key_exists($application, ElementInfo::applications())) {
            $application = 'diesel_engine';
        }

        View::render('admin/limits', [
            'limits'       => (new LimitRepository())->all(),
            'applications' => ElementInfo::applications(),
            'clients'      => (new ClientRepository())->all(),
            'selected'     => $application,
        ], 'Limits');
    }

    public function saveLimit(): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $id = Request::postInt('id');

        $data = [
            'client_id'    => Request::postInt('client_id'),
            'application'  => (string) Request::post('application', 'other'),
            'parameter'    => (string) Request::post('parameter', ''),
            'category'     => (string) Request::post('category', 'wear_metal'),
            'unit'         => (string) Request::post('unit', 'ppm'),
            'direction'    => (string) Request::post('direction', 'upper'),
            'caution_min'  => (string) Request::post('caution_min', ''),
            'caution_max'  => (string) Request::post('caution_max', ''),
            'critical_min' => (string) Request::post('critical_min', ''),
            'critical_max' => (string) Request::post('critical_max', ''),
            'source'       => Request::post('source'),
            'notes'        => Request::post('notes'),
        ];

        if ($data['parameter'] === '') {
            Session::flash('error', 'Enter the parameter, for example Fe or visc40.');
            Response::redirect('/limits');
        }
        if (!array_key_exists($data['application'], ElementInfo::applications())) {
            Session::flash('error', 'Choose a valid application.');
            Response::redirect('/limits');
        }
        if (!in_array($data['category'], ['wear_metal','contaminant','additive','fluid_property'], true)) {
            $data['category'] = 'wear_metal';
        }
        if (!in_array($data['direction'], ['upper','lower','band'], true)) {
            $data['direction'] = 'upper';
        }

        (new LimitRepository())->save($data, $id ?: null);
        AuditService::log($id ? 'limit_updated' : 'limit_created', 'limit', $id);

        Session::flash('success', 'Limit saved.');
        Response::redirect('/limits?application=' . urlencode($data['application']));
    }

    public function deleteLimit(array $params): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        (new LimitRepository())->delete($params['id']);
        AuditService::log('limit_deleted', 'limit', $params['id']);

        Session::flash('success', 'Limit deleted.');
        Response::redirect('/limits');
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function audit(): void
    {
        Auth::requireAdmin();
        View::render('admin/audit', [
            'entries' => AuditService::recent(300),
        ], 'Audit log');
    }

    // -----------------------------------------------------------------

    private function allSettings(): array
    {
        $rows = Database::select('SELECT key_name, value FROM settings');
        $out  = [];
        foreach ($rows as $r) {
            $out[$r['key_name']] = (string) $r['value'];
        }
        return $out;
    }

    private function set(string $key, string $value): void
    {
        Database::execute(
            'INSERT INTO settings (key_name, value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$key, $value]
        );
    }
}
