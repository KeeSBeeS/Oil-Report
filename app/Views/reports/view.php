<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;
use App\Services\ElementInfo;

/** @var array $report @var array $analysis */
$e = static fn($v): string => View::e($v);
$severity = (string) $report['severity'];
$meta     = $analysis['sample'] ?? [];

$fmt = static function ($v): string {
    if ($v === null || $v === '') {
        return '—';
    }
    if (is_numeric($v)) {
        return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    }
    return (string) $v;
};

$copy = [
    'normal'   => 'No action required.',
    'monitor'  => 'Monitor at the next scheduled interval.',
    'caution'  => 'Action is recommended before the next service.',
    'critical' => 'Immediate action is required.',
];

$block = static function (array $rows, string $heading) use ($e, $fmt): void {
    if (empty($rows)) {
        return;
    }
    ?>
    <div class="card">
        <div class="card-head"><h3><?= $e($heading) ?></h3></div>
        <div class="table-wrap">
            <table class="data results">
                <thead>
                    <tr>
                        <th>Parameter</th>
                        <th class="num">Result</th>
                        <th class="num">Caution</th>
                        <th class="num">Critical</th>
                        <th>Status</th>
                        <th>Probable source</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr class="st-<?= $e($row['status'] ?? 'ok') ?>">
                        <td>
                            <strong><?= $e($row['label'] ?? $row['parameter']) ?></strong>
                            <span class="tiny muted"><?= $e($row['parameter']) ?></span>
                        </td>
                        <td class="num">
                            <?= $e($fmt($row['value'] ?? null)) ?>
                            <span class="tiny muted"><?= $e($row['unit'] ?? '') ?></span>
                        </td>
                        <td class="num muted"><?= $e($fmt($row['caution_at'] ?? null)) ?></td>
                        <td class="num muted"><?= $e($fmt($row['critical_at'] ?? null)) ?></td>
                        <td>
                            <span class="badge badge--<?= $e($row['status'] ?? 'ok') ?>">
                                <?= $e(str_replace('_', ' ', (string) ($row['status'] ?? 'ok'))) ?>
                            </span>
                        </td>
                        <td class="tiny muted"><?= $e($row['probable_source'] ?? ($row['limit_source'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
};
?>

<div class="page-head">
    <div>
        <h1>Report <span class="mono"><?= $e($report['report_no'] ?? ('#' . $report['id'])) ?></span></h1>
        <p class="sub">
            <?= $e($report['client_name']) ?>
            &middot; Unit <?= $e($report['tag'] ?? '—') ?>
            &middot; <?= $e(ElementInfo::applicationLabel((string) ($report['application'] ?? 'other'))) ?>
        </p>
    </div>
    <div class="page-actions">
        <a href="/reports/<?= (int) $report['id'] ?>/print" class="btn" target="_blank" rel="noopener">Print view</a>
        <a href="/reports/<?= (int) $report['id'] ?>/pdf" class="btn btn-primary">Download PDF</a>
        <?php if (Auth::isStaff()): ?>
            <a href="/reports/<?= (int) $report['id'] ?>/review" class="btn btn-accent">Review &amp; edit</a>
        <?php endif; ?>
    </div>
</div>

<?php if (Auth::isStaff() && $report['status'] !== 'released'): ?>
    <div class="alert alert-warning">
        This report is <strong><?= $e(str_replace('_', ' ', (string) $report['status'])) ?></strong>
        and is not visible to the client yet.
    </div>
<?php endif; ?>

<div class="verdict verdict--<?= $e($severity) ?>">
    <div class="verdict-rail"></div>
    <div>
        <h2><?= $e($severity) ?></h2>
        <p><?= $e($copy[$severity] ?? '') ?></p>
        <?php if (!empty($analysis['severity_reason'])): ?>
            <p class="tiny muted mt-1"><?= $e($analysis['severity_reason']) ?></p>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="meta-grid">
            <div class="meta-item"><dt>Laboratory</dt><dd><?= $e($meta['lab_name'] ?? '—') ?></dd></div>
            <div class="meta-item"><dt>Lab sample no.</dt><dd class="mono"><?= $e($meta['sample_no'] ?? '—') ?></dd></div>
            <div class="meta-item"><dt>Sampled</dt><dd class="mono"><?= $e($meta['sample_date'] ?? '—') ?></dd></div>
            <div class="meta-item"><dt>Machine hours</dt><dd class="mono"><?= $e($fmt($meta['machine_hours'] ?? null)) ?></dd></div>
            <div class="meta-item"><dt>Oil hours</dt><dd class="mono"><?= $e($fmt($meta['oil_hours'] ?? null)) ?></dd></div>
            <div class="meta-item"><dt>Lubricant</dt><dd><?= $e(trim(($report['oil_type'] ?? '') . ' ' . ($report['oil_grade'] ?? '')) ?: '—') ?></dd></div>
        </div>
    </div>
</div>

<?php if (!empty($analysis['summary'])): ?>
    <div class="card">
        <div class="card-head"><h2>Summary</h2></div>
        <div class="card-body">
            <p class="mb-0"><?= $e($analysis['summary']) ?></p>
        </div>
    </div>
<?php endif; ?>

<?php
$block($analysis['wear_metals']      ?? [], 'Wear metals');
$block($analysis['contamination']    ?? [], 'Contamination');
$block($analysis['fluid_properties'] ?? [], 'Fluid condition');
$block($analysis['additives']        ?? [], 'Additive elements');
?>

<?php if (!empty($analysis['particle_count']['iso_code'])): ?>
    <div class="card">
        <div class="card-head"><h3>Cleanliness</h3></div>
        <div class="card-body">
            <div class="meta-grid">
                <div class="meta-item"><dt>ISO 4406 code</dt><dd class="mono"><?= $e($analysis['particle_count']['iso_code']) ?></dd></div>
                <div class="meta-item"><dt>&gt;4 µm</dt><dd class="mono"><?= $e($fmt($analysis['particle_count']['c4'] ?? null)) ?></dd></div>
                <div class="meta-item"><dt>&gt;6 µm</dt><dd class="mono"><?= $e($fmt($analysis['particle_count']['c6'] ?? null)) ?></dd></div>
                <div class="meta-item"><dt>&gt;14 µm</dt><dd class="mono"><?= $e($fmt($analysis['particle_count']['c14'] ?? null)) ?></dd></div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($analysis['findings'])): ?>
    <div class="card">
        <div class="card-head"><h2>Findings</h2></div>
        <div class="card-body">
            <?php foreach ($analysis['findings'] as $f): ?>
                <div class="finding">
                    <h4><?= $e($f['heading'] ?? '') ?></h4>
                    <p><?= $e($f['detail'] ?? '') ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($analysis['recommendations'])): ?>
    <div class="card">
        <div class="card-head"><h2>Recommended actions</h2></div>
        <div class="card-body">
            <ul class="rec-list">
                <?php foreach ($analysis['recommendations'] as $r): ?>
                    <li class="rec-item">
                        <span class="badge prio--<?= $e($r['priority'] ?? 'routine') ?>">
                            <?= $e($r['priority'] ?? 'routine') ?>
                        </span>
                        <span><?= $e($r['action'] ?? '') ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (!empty($analysis['next_sample'])): ?>
                <p class="small mt-2 mb-0"><strong>Next sample:</strong> <?= $e($analysis['next_sample']) ?></p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($analysis['data_gaps'])): ?>
    <div class="notice">
        <strong>Limitations of this analysis</strong>
        <ul class="mb-0 mt-1" style="padding-left:1.1rem;">
            <?php foreach ($analysis['data_gaps'] as $gap): ?>
                <li><?= $e($gap) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if (Auth::isStaff()): ?>
    <div class="card mt-2">
        <div class="card-head"><h3>Provenance</h3></div>
        <div class="card-body">
            <div class="meta-grid">
                <div class="meta-item"><dt>Model</dt><dd class="mono"><?= $e($report['ai_model'] ?? '—') ?></dd></div>
                <div class="meta-item"><dt>Prompt version</dt><dd class="mono"><?= $e($report['prompt_version'] ?? '—') ?></dd></div>
                <div class="meta-item"><dt>Tokens</dt><dd class="mono"><?= (int) $report['tokens_prompt'] ?> / <?= (int) $report['tokens_output'] ?></dd></div>
                <div class="meta-item"><dt>Reviewed by</dt><dd><?= $e($report['reviewer_name'] ?? 'Not yet reviewed') ?></dd></div>
                <div class="meta-item"><dt>Source PDF</dt>
                    <dd><a href="/samples/<?= (int) $report['sample_id'] ?>/file" target="_blank" rel="noopener">Open original</a></dd>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (Auth::isStaff() || Auth::canManageRow($report)): ?>
    <div class="mt-2" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;">
        <?php if (Auth::isStaff() && $report['status'] === 'released'): ?>
            <form method="post" action="/reports/<?= (int) $report['id'] ?>/unrelease" class="inline"
                  data-confirm="Withdraw this report from the client portal?">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-danger btn-sm">Withdraw from client</button>
            </form>
        <?php endif; ?>
        <?php if (Auth::canManageRow($report)): ?>
            <form method="post" action="/reports/<?= (int) $report['id'] ?>/delete" class="inline"
                  data-confirm="Email a confirmation code to delete this report? You'll enter the code on the next screen.">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-danger btn-sm">Delete report…</button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>
