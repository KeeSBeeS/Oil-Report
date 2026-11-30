<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Version;
use App\Core\View;
use App\Updates\History;
use App\Updates\RecoveryKey;
use App\Updates\Server;
use App\Updates\UpdateLog;
use App\Updates\Updates;
use RuntimeException;

/**
 * Settings → Updates (administrators): install new releases from GitHub and
 * switch between installed ones. The work itself is done by App\Updates\Updater.
 */
final class UpdateController
{
    /**
     * How often the finish step waits 3 seconds for the new version to take over.
     */
    private const FINISH_ATTEMPTS = 30;

    private Server $server;

    public function __construct()
    {
        $this->server = Updates::server();
    }

    public function index(): void
    {
        Auth::requireAdmin();

        if (! $this->server->available()) {
            View::render('admin/updates', ['available' => false, 'version' => Version::current()], 'Updates');

            return;
        }

        $updater = Updates::updater($this->server);

        // An update that hasn't been finished (the browser never reached the
        // finish step) is finished as soon as the new version is running.
        $pending = $updater->pending();
        if ($pending && $pending['to'] === Version::current()) {
            Response::redirect('/settings/updates/finish?token='.urlencode((string) $pending['token']));
        }

        // The recovery key is created on the first visit and shown only this once.
        $recoveryKey = new RecoveryKey($this->server);
        $newRecoveryKey = Session::get('recovery_key');
        Session::forget('recovery_key');
        if (! $recoveryKey->exists()) {
            $newRecoveryKey = $recoveryKey->create();
            UpdateLog::record('recovery_key_created', Auth::user());
        }

        $updater->acknowledgeFailure(Auth::user());

        $history = new History($this->server);
        $current = $this->server->current();
        $installed = [];
        foreach ($this->server->installed() as $version) {
            $installed[] = [
                'version' => $version,
                'current' => $version === $current,
                'can_switch' => $version !== $current && $this->server->hasUpdateManager($version),
                'has_backup' => $history->backupLeaving($version) !== null,
            ];
        }

        $check = Updates::check($this->server);
        $github = Updates::github($this->server);

        // Still on the old version: look again shortly, until the switch shows.
        if ($pending) {
            header('Refresh: 5');
        }

        View::render('admin/updates', [
            'available' => true,
            'version' => Version::current(),
            'current' => $current,
            'last' => $check->last(),
            'update' => $check->available(),
            'hasToken' => $github->hasToken(),
            'repository' => $github->repository(),
            'pending' => $pending,
            'failure' => $updater->lastFailure(),
            'installed' => $installed,
            'history' => $history->all(),
            'newRecoveryKey' => is_string($newRecoveryKey) ? $newRecoveryKey : null,
            'home' => $this->server->home(),
        ], 'Updates');
    }

    public function check(): void
    {
        $this->guard();

        $result = Updates::check($this->server)->run();
        Session::flash($result['error'] ? 'error' : 'success', $result['error'] ?? 'Checked for updates just now.');
        Response::redirect('/settings/updates');
    }

    public function saveToken(): void
    {
        $this->guard();

        $token = trim((string) Request::post('token', ''));
        if ($token === '' || strlen($token) > 255 || preg_match('/\s/', $token)) {
            Session::flash('error', 'Paste the whole token, without spaces.');
            Response::redirect('/settings/updates');
        }
        if ($problem = Updates::github($this->server)->checkToken($token)) {
            Session::flash('error', $problem);
            Response::redirect('/settings/updates');
        }

        Updates::saveToken($this->server, $token);
        UpdateLog::record('github_token_saved', Auth::user());
        Session::flash('success', 'GitHub token saved. Now press "Check for updates".');
        Response::redirect('/settings/updates');
    }

    public function removeToken(): void
    {
        $this->guard();

        Updates::saveToken($this->server, null);
        UpdateLog::record('github_token_removed', Auth::user());
        Session::flash('success', 'GitHub token removed.');
        Response::redirect('/settings/updates');
    }

    public function install(): void
    {
        $this->guard();

        $version = (string) Request::post('version', '');
        try {
            $release = Updates::github($this->server)->find($version)
                ?? throw new RuntimeException("$version was not found on GitHub.");
            $token = Updates::updater($this->server)->start($release, Auth::user());
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/settings/updates');
        }

        // This next request is handled by the new version.
        Response::redirect('/settings/updates/finish?token='.urlencode($token));
    }

    public function finish(): void
    {
        Auth::requireAdmin();
        if (! $this->server->available()) {
            Response::redirect('/settings/updates');
        }

        $token = (string) Request::query('token', '');
        $updater = Updates::updater($this->server);

        // Right after switching, the server can keep running the old version
        // for a moment (shared hosts cache PHP files). Wait for the new one.
        $pending = $updater->pending();
        if ($pending && hash_equals((string) $pending['token'], $token) && Version::current() !== $pending['to']) {
            $attempt = (int) Request::queryInt('attempt', 0);
            if ($attempt < self::FINISH_ATTEMPTS) {
                header('Refresh: 3;url=/settings/updates/finish?token='.urlencode($token).'&attempt='.($attempt + 1));
                View::render('admin/updates_finishing', ['version' => $pending['to']], 'Finishing the update');

                return;
            }

            Session::flash('error', "The server is still running {$pending['from']}. "
                ."Open this page again in a few minutes to finish the update to {$pending['to']}; "
                .'if it never switches, Oil Analysis undoes the update by itself.');
            Response::redirect('/settings/updates');
        }

        try {
            $problem = $updater->finish($token, Auth::user());
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/settings/updates');
        }

        $problem
            ? Session::flash('error', 'The update was undone, so nothing changed. Reason: '.$problem)
            : Session::flash('success', 'Oil Analysis is now running '.Version::current().'.');
        Response::redirect('/settings/updates');
    }

    public function rollback(): void
    {
        $this->guard();

        $version = (string) Request::post('version', '');
        $mode = (string) Request::post('mode', '');
        if (! in_array($mode, ['database', 'code'], true)) {
            Session::flash('error', 'Choose whether to switch with the database or the code only.');
            Response::redirect('/settings/updates');
        }

        try {
            Updates::updater($this->server)->rollback($version, $mode === 'database', Auth::user());
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/settings/updates');
        }

        Session::flash('success', "Oil Analysis is now running $version"
            .($mode === 'database' ? ', with the database as that version left it.' : '.'));
        Response::redirect('/settings/updates');
    }

    public function newRecoveryKey(): void
    {
        $this->guard();

        $key = (new RecoveryKey($this->server))->create();
        UpdateLog::record('recovery_key_created', Auth::user());
        Session::set('recovery_key', $key);
        Response::redirect('/settings/updates');
    }

    public function dismiss(): void
    {
        $this->guard();

        Updates::updater($this->server)->dismissFailure();
        Response::redirect('/settings/updates');
    }

    /**
     * Every change: administrators only, a valid form token, and only on the server.
     */
    private function guard(): void
    {
        Auth::requireAdmin();
        Csrf::verifyOrDie();
        if (! $this->server->available()) {
            Session::flash('error', 'Updates only work on the server.');
            Response::redirect('/settings/updates');
        }
    }
}
