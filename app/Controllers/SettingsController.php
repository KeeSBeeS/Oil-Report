<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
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
use App\Services\JobQueue;

final class SettingsController
{
    public function index(): void
    {
        Auth::requireAdmin();

        View::render('admin/settings', [
            'settings' => $this->allSettings(),
            'queue'    => JobQueue::stats(),
        ], 'Settings');
    }

    public function save(): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();

        $allowed = [
            'company_name', 'company_email', 'company_phone', 'company_phone2',
            'company_website', 'company_address1', 'company_address2', 'company_address3',
            'report_prefix', 'require_review', 'ai_model', 'report_footer',
        ];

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

        // Platform logo: optional image, shown on generated report PDFs. Stored
        // in the same protected letterhead folder (never web-reachable).
        if (isset($_POST['remove_platform_logo'])) {
            $this->set('platform_logo_path', '');
        }
        if (!empty($_FILES['platform_logo']['name'])) {
            try {
                $name = (new \App\Services\UploadService())
                    ->storeLetterhead($_FILES['platform_logo'], 0, 'platform');
                $this->set('platform_logo_path', $name);
            } catch (\RuntimeException $e) {
                Session::flash('error', $e->getMessage());
                Response::redirect('/settings');
            }
        }

        AuditService::log('settings_updated', 'settings', null);
        Session::flash('success', 'Settings saved.');
        Response::redirect('/settings');
    }

    /**
     * Stream the current platform logo for the Settings preview. The image
     * lives in the protected letterhead folder, so it is served through PHP
     * rather than being web-reachable.
     */
    public function logo(): void
    {
        Auth::requireAdmin();

        $name = trim((string) ($this->allSettings()['platform_logo_path'] ?? ''));
        if ($name === '') {
            Response::abort(404, 'No platform logo is set.');
        }

        $path = (string) Config::get('paths.letterhead') . '/' . basename($name);
        if (!is_file($path) || !is_readable($path)) {
            Response::abort(404, 'The logo file is missing.');
        }

        $info = @getimagesize($path);
        $mime = $info['mime'] ?? 'application/octet-stream';

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=60');
        readfile($path);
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
    // Applications (equipment types)
    // -----------------------------------------------------------------

    public function applications(): void
    {
        Auth::requireStaff();

        View::render('admin/applications', [
            'applications' => (new \App\Repositories\ApplicationRepository())->all(),
        ], 'Applications');
    }

    public function saveApplication(): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $repo  = new \App\Repositories\ApplicationRepository();
        $id    = Request::postInt('id');
        $label = (string) Request::post('label', '');
        $order = (int) Request::post('sort_order', 100);

        if (trim($label) === '') {
            Session::flash('error', 'Enter a name for the application.');
            Response::redirect('/applications');
        }

        if ($id) {
            $repo->update($id, $label, $order, isset($_POST['is_active']));
            AuditService::log('application_updated', 'application', $id, $label);
            Session::flash('success', 'Application saved.');
        } else {
            $code = $repo->create($label, (string) Request::post('code', ''), $order);
            if ($code === null) {
                Session::flash('error', 'That application already exists, or the name '
                    . 'contains no usable characters.');
                Response::redirect('/applications');
            }
            AuditService::log('application_created', 'application', null, $code);
            Session::flash('success', 'Application "' . $label . '" added. Set its limits under Limits.');
        }

        Response::redirect('/applications');
    }

    public function deleteApplication(array $params): void
    {
        Auth::requireStaff();
        Csrf::verifyOrDie();

        $result = (new \App\Repositories\ApplicationRepository())->deleteOrDeactivate((int) $params['id']);
        AuditService::log('application_' . $result, 'application', (int) $params['id']);

        Session::flash(
            'success',
            $result === 'deleted'
                ? 'Application removed.'
                : 'That application is in use, so it was deactivated instead of deleted. '
                  . 'Existing units and reports keep working.'
        );
        Response::redirect('/applications');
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
