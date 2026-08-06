<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Repositories\ReportRepository;
use App\Repositories\SampleRepository;
use App\Services\JobQueue;

final class DashboardController
{
    public function index(): void
    {
        Auth::requireLogin();

        $scope   = Auth::accessScope();
        $samples = new SampleRepository();
        $reports = new ReportRepository();

        View::render('dashboard', [
            'severity'    => $reports->severityCounts($scope),
            'sampleStats' => $samples->countByStatus($scope),
            'recent'      => $reports->listing($scope, [], 10),
            'queue'       => Auth::isStaff() ? JobQueue::stats() : null,
            'pending'     => Auth::isStaff() ? $reports->pendingReviewCount() : 0,
        ], 'Dashboard');
    }
}
