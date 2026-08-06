<?php
use App\Core\Auth;
use App\Core\View;
use App\Services\ElementInfo;

/** @var array $severity @var array $sampleStats @var array $recent @var ?array $queue @var int $pending */
$total = array_sum($severity);
?>

<div class="page-head">
    <div>
        <h1>Dashboard</h1>
        <p class="sub">
            <?php if (Auth::isStaff()): ?>
                Condition summary across every client.
            <?php else: ?>
                Condition summary for your equipment.
            <?php endif; ?>
        </p>
    </div>
    <?php if (Auth::isStaff()): ?>
        <div class="page-actions">
            <a href="/samples/upload" class="btn btn-accent">Upload a sample</a>
        </div>
    <?php endif; ?>
</div>

<?php if (Auth::isStaff() && $pending > 0): ?>
    <div class="alert alert-warning">
        <strong><?= (int) $pending ?></strong>
        report<?= $pending === 1 ? '' : 's' ?> waiting for review.
        <a href="/reports?status=pending_review">Review now</a>
    </div>
<?php endif; ?>

<div class="metrics">
    <?php foreach (['critical' => 'Critical', 'caution' => 'Caution', 'monitor' => 'Monitor', 'normal' => 'Normal'] as $key => $label): ?>
        <div class="metric metric--<?= View::e($key) ?>">
            <div class="metric-value"><?= (int) ($severity[$key] ?? 0) ?></div>
            <div class="metric-label"><?= View::e($label) ?></div>
        </div>
    <?php endforeach; ?>

    <div class="metric">
        <div class="metric-value"><?= (int) $total ?></div>
        <div class="metric-label">Total reports</div>
    </div>
</div>

<?php if (Auth::isStaff() && $queue !== null): ?>
    <div class="card">
        <div class="card-head">
            <h2>Processing queue</h2>
            <span class="tiny muted">Drained by cron every minute</span>
        </div>
        <div class="card-body">
            <div class="meta-grid">
                <div class="meta-item">
                    <dt>Queued</dt>
                    <dd class="mono"><?= (int) $queue['queued'] ?></dd>
                </div>
                <div class="meta-item">
                    <dt>Running</dt>
                    <dd class="mono"><?= (int) $queue['running'] ?></dd>
                </div>
                <div class="meta-item">
                    <dt>Completed</dt>
                    <dd class="mono"><?= (int) $queue['done'] ?></dd>
                </div>
                <div class="meta-item">
                    <dt>Failed</dt>
                    <dd class="mono" style="<?= $queue['failed'] > 0 ? 'color:var(--critical);' : '' ?>">
                        <?= (int) $queue['failed'] ?>
                    </dd>
                </div>
            </div>
            <?php if ((int) $queue['failed'] > 0): ?>
                <p class="tiny muted mt-2 mb-0">
                    Failed jobs can be retried from the sample page.
                    If they keep failing, check <code>storage/logs/worker.log</code>.
                </p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-head">
        <h2>Latest reports</h2>
        <a href="/reports" class="btn btn-sm">View all</a>
    </div>

    <?php if (empty($recent)): ?>
        <div class="empty">
            <strong>No reports yet</strong>
            <?php if (Auth::isStaff()): ?>
                Upload a laboratory PDF to generate the first one.
            <?php else: ?>
                Reports will appear here once your analyst releases them.
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Report</th>
                        <th>Unit</th>
                        <th>Application</th>
                        <?php if (Auth::isStaff()): ?><th>Client</th><?php endif; ?>
                        <th>Sampled</th>
                        <th>Severity</th>
                        <?php if (Auth::isStaff()): ?><th>Status</th><?php endif; ?>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($recent as $r): ?>
                    <tr>
                        <td class="mono"><?= View::e($r['report_no'] ?? ('#' . $r['id'])) ?></td>
                        <td><strong><?= View::e($r['tag'] ?? '—') ?></strong></td>
                        <td class="muted"><?= View::e(ElementInfo::applicationLabel((string) ($r['application'] ?? 'other'))) ?></td>
                        <?php if (Auth::isStaff()): ?>
                            <td class="muted"><?= View::e($r['client_name']) ?></td>
                        <?php endif; ?>
                        <td class="mono muted">
                            <?= $r['sample_date'] ? View::e(date('Y-m-d', strtotime((string) $r['sample_date']))) : '—' ?>
                        </td>
                        <td>
                            <span class="badge badge--<?= View::e($r['severity']) ?>"><?= View::e($r['severity']) ?></span>
                        </td>
                        <?php if (Auth::isStaff()): ?>
                            <td><span class="badge badge--neutral"><?= View::e(str_replace('_', ' ', (string) $r['status'])) ?></span></td>
                        <?php endif; ?>
                        <td class="shrink">
                            <a href="/reports/<?= (int) $r['id'] ?>" class="btn btn-sm">Open</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
