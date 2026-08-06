<?php
declare(strict_types=1);

/**
 * Front controller. This is the ONLY PHP file inside public_html.
 * Everything else lives above the web root.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Controllers\AssetController;
use App\Controllers\AuthController;
use App\Controllers\ClientController;
use App\Controllers\SiteController;
use App\Controllers\PlantController;
use App\Controllers\SectionController;
use App\Controllers\DashboardController;
use App\Controllers\ReportController;
use App\Controllers\SampleController;
use App\Controllers\SettingsController;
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
$router->post('/samples/bulk-delete',         [SampleController::class, 'requestBulkDelete']);
$router->get('/samples/bulk-delete',          [SampleController::class, 'confirmBulkForm']);
$router->post('/samples/bulk-delete/confirm', [SampleController::class, 'confirmBulkDelete']);
$router->get('/samples/upload',          [SampleController::class, 'showUpload']);
$router->post('/samples/upload',         [SampleController::class, 'upload']);
$router->get('/samples/{id}',            [SampleController::class, 'show']);
$router->get('/samples/{id}/file',       [SampleController::class, 'download']);
$router->post('/samples/{id}/retry',     [SampleController::class, 'retry']);
$router->post('/samples/{id}/delete',          [SampleController::class, 'requestDelete']);
$router->get('/samples/{id}/delete',           [SampleController::class, 'confirmDeleteForm']);
$router->post('/samples/{id}/delete/confirm',  [SampleController::class, 'confirmDelete']);

// Reports
$router->get('/reports',                 [ReportController::class, 'index']);
$router->post('/reports/bulk-delete',         [ReportController::class, 'requestBulkDelete']);
$router->get('/reports/bulk-delete',          [ReportController::class, 'confirmBulkForm']);
$router->post('/reports/bulk-delete/confirm', [ReportController::class, 'confirmBulkDelete']);
$router->get('/reports/{id}',            [ReportController::class, 'show']);
$router->get('/reports/{id}/print',      [ReportController::class, 'printView']);
$router->get('/reports/{id}/pdf',        [ReportController::class, 'pdf']);
$router->get('/reports/{id}/review',     [ReportController::class, 'review']);
$router->post('/reports/{id}/review',    [ReportController::class, 'saveReview']);
$router->post('/reports/{id}/release',   [ReportController::class, 'release']);
$router->post('/reports/{id}/unrelease', [ReportController::class, 'unrelease']);
$router->post('/reports/{id}/delete',         [ReportController::class, 'requestDelete']);
$router->get('/reports/{id}/delete',          [ReportController::class, 'confirmDeleteForm']);
$router->post('/reports/{id}/delete/confirm', [ReportController::class, 'confirmDelete']);

// Clients
$router->get('/clients',              [ClientController::class, 'index']);
$router->get('/clients/new',          [ClientController::class, 'create']);
$router->post('/clients',             [ClientController::class, 'store']);
$router->get('/clients/{id}/edit',    [ClientController::class, 'edit']);
$router->post('/clients/{id}',        [ClientController::class, 'update']);
$router->post('/clients/{id}/delete', [ClientController::class, 'delete']);

// Assets (units)
$router->get('/units',              [AssetController::class, 'index']);
$router->get('/units/new',          [AssetController::class, 'create']);
$router->post('/units',             [AssetController::class, 'store']);
$router->get('/units/{id}/edit',    [AssetController::class, 'edit']);
$router->get('/units/{id}/trend',   [AssetController::class, 'trend']);
$router->post('/units/{id}',        [AssetController::class, 'update']);
$router->post('/units/{id}/delete', [AssetController::class, 'delete']);

// Sites (locations within a client)
$router->get('/sites',              [SiteController::class, 'index']);
$router->get('/sites/new',          [SiteController::class, 'create']);
$router->post('/sites',             [SiteController::class, 'store']);
$router->get('/sites/{id}/edit',    [SiteController::class, 'edit']);
$router->post('/sites/{id}',        [SiteController::class, 'update']);
$router->post('/sites/{id}/delete', [SiteController::class, 'delete']);

// Plants (subdivision of a site)
$router->get('/plants',              [PlantController::class, 'index']);
$router->get('/plants/new',          [PlantController::class, 'create']);
$router->post('/plants',             [PlantController::class, 'store']);
$router->get('/plants/{id}/edit',    [PlantController::class, 'edit']);
$router->post('/plants/{id}',        [PlantController::class, 'update']);
$router->post('/plants/{id}/delete', [PlantController::class, 'delete']);

// Sections (subdivision of a plant)
$router->get('/sections',              [SectionController::class, 'index']);
$router->get('/sections/new',          [SectionController::class, 'create']);
$router->post('/sections',             [SectionController::class, 'store']);
$router->get('/sections/{id}/edit',    [SectionController::class, 'edit']);
$router->post('/sections/{id}',        [SectionController::class, 'update']);
$router->post('/sections/{id}/delete', [SectionController::class, 'delete']);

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
$router->get('/settings/logo',       [SettingsController::class, 'logo']);
$router->get('/limits',              [SettingsController::class, 'limits']);
$router->post('/limits',             [SettingsController::class, 'saveLimit']);
$router->post('/limits/{id}/delete', [SettingsController::class, 'deleteLimit']);

// Applications (equipment types)
$router->get('/applications',              [SettingsController::class, 'applications']);
$router->post('/applications/save',        [SettingsController::class, 'saveApplication']);
$router->post('/applications/{id}/delete', [SettingsController::class, 'deleteApplication']);
$router->get('/audit',               [SettingsController::class, 'audit']);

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
