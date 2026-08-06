<?php use App\Core\Auth; use App\Core\Csrf; use App\Core\View; use App\Services\ElementInfo;
/** @var array $sample @var ?array $report @var ?array $job */
$processing = in_array($sample['status'], ['queued','processing','uploaded','extracting'], true);
?>

<div class="page-head">
    <div>
        <h1><?= View::e($sample['original_name']) ?></h1>
        <p class="sub">
            <?= View::e($sample['client_name']) ?>
            &middot; Unit <?= View::e($sample['tag'] ?? 'not linked') ?>
            <?php if (!empty($sample['asset_id'])): ?>
                (<a href="/units/<?= (int) $sample['asset_id'] ?>/trend">view trend</a>)
            <?php endif; ?>
            <?php if (!empty($sample['component_label'])): ?>
                &middot; <?= View::e($sample['component_label']) ?>
            <?php endif; ?>
            &middot; <?= View::e(ElementInfo::applicationLabel((string) ($sample['application'] ?? 'other'))) ?>
        </p>
    </div>
    <div class="page-actions">
        <a href="/samples/<?= (int) $sample['id'] ?>/file" class="btn" target="_blank" rel="noopener">Open original PDF</a>
        <?php if ($report): ?>
            <a href="/reports/<?= (int) $report['id'] ?>" class="btn btn-primary">View report</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($processing): ?>
    <div class="alert alert-info" data-poll-status>
        This sample is <strong><?= View::e($sample['status']) ?></strong>.
        The page refreshes automatically while analysis runs.
    </div>
<?php elseif ($sample['status'] === 'failed'): ?>
    <div class="alert alert-error">
        <strong>Analysis failed.</strong>
        <?= $job && $job['last_error'] ? View::e($job['last_error']) : 'Check the worker log for details.' ?>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-head"><h2>Sample details</h2></div>
    <div class="card-body">
        <div class="meta-grid">
            <div class="meta-item"><dt>Status</dt><dd><span class="badge badge--neutral"><?= View::e($sample['status']) ?></span></dd></div>
            <div class="meta-item"><dt>Laboratory</dt><dd><?= View::e($sample['lab_name'] ?? '—') ?></dd></div>
            <div class="meta-item"><dt>Lab sample no.</dt><dd class="mono"><?= View::e($sample['lab_sample_no'] ?? '—') ?></dd></div>
            <div class="meta-item"><dt>Sampled</dt><dd class="mono"><?= View::e($sample['sample_date'] ?? '—') ?></dd></div>
            <div class="meta-item"><dt>Machine hours</dt><dd class="mono"><?= $sample['machine_hours'] !== null ? (int) $sample['machine_hours'] : '—' ?></dd></div>
            <div class="meta-item"><dt>Oil hours</dt><dd class="mono"><?= $sample['oil_hours'] !== null ? (int) $sample['oil_hours'] : '—' ?></dd></div>
            <div class="meta-item"><dt>File size</dt><dd class="mono"><?= number_format((int) $sample['file_size'] / 1024) ?> KB</dd></div>
            <div class="meta-item"><dt>Pages</dt><dd class="mono"><?= $sample['page_count'] !== null ? (int) $sample['page_count'] : '—' ?></dd></div>
            <div class="meta-item"><dt>Uploaded</dt><dd class="mono"><?= View::e(date('Y-m-d H:i', strtotime((string) $sample['created_at']))) ?></dd></div>
        </div>
    </div>
</div>

<?php if (Auth::isStaff() && !empty($sample['extracted_text'])): ?>
<div class="card">
    <div class="card-head">
        <h3>Extracted text</h3>
        <span class="tiny muted">What the model actually read</span>
    </div>
    <div class="card-body">
        <pre class="tiny mono" style="max-height:340px;overflow:auto;background:#fafbfc;padding:.9rem;border:1px solid var(--line-soft);border-radius:4px;white-space:pre-wrap;margin:0;"><?= View::e(mb_substr((string) $sample['extracted_text'], 0, 6000)) ?></pre>
    </div>
</div>
<?php endif; ?>

<?php if (Auth::isStaff()): ?>
<div class="card">
    <div class="card-head"><h3>Actions</h3></div>
    <div class="card-body">
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
            <form method="post" action="/samples/<?= (int) $sample['id'] ?>/retry" class="inline">
                <?= Csrf::field() ?>
                <button type="submit" class="btn">Re-run analysis</button>
            </form>
            <?php if (Auth::canManageRow($sample)): ?>
                <form method="post" action="/samples/<?= (int) $sample['id'] ?>/delete" class="inline"
                      data-confirm="Email a confirmation code to delete this sample? You'll enter the code on the next screen.">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-danger">Delete sample…</button>
                </form>
            <?php endif; ?>
        </div>
        <p class="tiny muted mt-2 mb-0">
            Re-running charges another API call. Use it after fixing the unit link or its limits.
        </p>
    </div>
</div>
<?php endif; ?>
