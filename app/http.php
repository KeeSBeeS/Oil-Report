<?php
declare(strict_types=1);

/**
 * Handles one web request: routes and dispatch.
 *
 * Started by public_html/index.php in a development checkout, and on the
 * server by the front door in the web folder, which loads the release that
 * OAR_HOME/current.php names.
 */

require __DIR__ . '/bootstrap.php';

use App\Controllers\AssetController;
use App\Controllers\AuthController;
use App\Controllers\ClientController;
use App\Controllers\DashboardController;
use App\Controllers\ReportController;
use App\Controllers\SampleController;
use App\Controllers\SettingsController;
use App\Controllers\UpdateController;
use App\Controllers\UserController;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;

// ---------------------------------------------------------------------
// Force HTTPS before anything touches the session cookie.
// ---------------------------------------------------------------------
if (Config::get('security.force_https', true) && !Session::isHttps() && PHP_SAPI !== 'cli') {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $uri  = $_SERVER['REQUEST_URI'] ?? '/';
    if ($host !== '') {
        header('Location: https://' . $host . $uri, true, 301);
        exit;
    }
}

Response::securityHeaders();
Session::start();

// ---------------------------------------------------------------------
// Routes
// ---------------------------------------------------------------------
$router = new Router();

// Auth
$router->get('/login',              [AuthController::class, 'showLogin']);
$router->post('/login',             [AuthController::class, 'login']);
$router->post('/logout',            [AuthController::class, 'logout']);
$router->get('/account/password',   [AuthController::class, 'showChangePassword']);
$router->post('/account/password',  [AuthController::class, 'changePassword']);

// Dashboard
$router->get('/',                   [DashboardController::class, 'index']);

// Samples
$router->get('/samples',                 [SampleController::class, 'index']);
$router->get('/samples/upload',          [SampleController::class, 'showUpload']);
$router->post('/samples/upload',         [SampleController::class, 'upload']);
$router->get('/samples/{id}',            [SampleController::class, 'show']);
$router->get('/samples/{id}/file',       [SampleController::class, 'download']);
$router->post('/samples/{id}/retry',     [SampleController::class, 'retry']);
$router->post('/samples/{id}/delete',    [SampleController::class, 'delete']);

// Reports
$router->get('/reports',                 [ReportController::class, 'index']);
$router->get('/reports/{id}',            [ReportController::class, 'show']);
$router->get('/reports/{id}/print',      [ReportController::class, 'printView']);
$router->get('/reports/{id}/pdf',        [ReportController::class, 'pdf']);
$router->get('/reports/{id}/review',     [ReportController::class, 'review']);
$router->post('/reports/{id}/review',    [ReportController::class, 'saveReview']);
$router->post('/reports/{id}/release',   [ReportController::class, 'release']);
$router->post('/reports/{id}/unrelease', [ReportController::class, 'unrelease']);

// Clients
$router->get('/clients',              [ClientController::class, 'index']);
$router->get('/clients/new',          [ClientController::class, 'create']);
$router->post('/clients',             [ClientController::class, 'store']);
$router->get('/clients/{id}/edit',    [ClientController::class, 'edit']);
$router->post('/clients/{id}',        [ClientController::class, 'update']);
$router->post('/clients/{id}/delete', [ClientController::class, 'delete']);

// Assets (units)
$router->get('/assets',              [AssetController::class, 'index']);
$router->get('/assets/new',          [AssetController::class, 'create']);
$router->post('/assets',             [AssetController::class, 'store']);
$router->get('/assets/{id}/edit',    [AssetController::class, 'edit']);
$router->post('/assets/{id}',        [AssetController::class, 'update']);
$router->post('/assets/{id}/delete', [AssetController::class, 'delete']);

// Users
$router->get('/users',              [UserController::class, 'index']);
$router->get('/users/new',          [UserController::class, 'create']);
$router->post('/users',             [UserController::class, 'store']);
$router->get('/users/{id}/edit',    [UserController::class, 'edit']);
$router->post('/users/{id}',        [UserController::class, 'update']);
$router->post('/users/{id}/delete', [UserController::class, 'delete']);

// Settings, limits, audit
$router->get('/settings',            [SettingsController::class, 'index']);
$router->post('/settings',           [SettingsController::class, 'save']);
$router->get('/settings/letterhead/preview', [SettingsController::class, 'letterheadPreview']);
$router->post('/settings/ai/test',   [SettingsController::class, 'testAi']);
$router->get('/limits',              [SettingsController::class, 'limits']);
$router->post('/limits',             [SettingsController::class, 'saveLimit']);
$router->post('/limits/{id}/delete', [SettingsController::class, 'deleteLimit']);
$router->get('/audit',               [SettingsController::class, 'audit']);

// Updates (administrators): install new versions and switch between installed ones
$router->get('/settings/updates',                [UpdateController::class, 'index']);
$router->post('/settings/updates/check',         [UpdateController::class, 'check']);
$router->post('/settings/updates/token',         [UpdateController::class, 'saveToken']);
$router->post('/settings/updates/token/delete',  [UpdateController::class, 'removeToken']);
$router->post('/settings/updates/install',       [UpdateController::class, 'install']);
$router->get('/settings/updates/finish',         [UpdateController::class, 'finish']);
$router->post('/settings/updates/rollback',      [UpdateController::class, 'rollback']);
$router->post('/settings/updates/recovery-key',  [UpdateController::class, 'newRecoveryKey']);
$router->post('/settings/updates/dismiss',       [UpdateController::class, 'dismiss']);

// ---------------------------------------------------------------------
// Dispatch
// ---------------------------------------------------------------------
try {
    $router->dispatch(Request::method(), Request::path());
} catch (Throwable $e) {
    error_log('Unhandled: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

    if (Config::get('app.debug', false)) {
        http_response_code(500);
        echo '<pre>' . htmlspecialchars((string) $e, ENT_QUOTES, 'UTF-8') . '</pre>';
        exit;
    }

    Response::abort(500, 'Something went wrong on our side. The details have been logged.');
}
