<?php use App\Core\Auth; use App\Core\Csrf; use App\Core\View; use App\Services\ElementInfo;
/** @var array $samples @var array $clients @var array $filters */
$canBulk = Auth::canManageAny();
?>

<div class="page-head">
    <div>
        <h1>Samples</h1>
        <p class="sub">Every uploaded laboratory report and its processing state.</p>
    </div>
    <?php if (Auth::isStaff()): ?>
        <div class="page-actions"><a href="/samples/upload" class="btn btn-accent">Upload a sample</a></div>
    <?php endif; ?>
</div>

<?php if (Auth::isStaff()): ?>
<div class="card">
    <div class="card-body">
        <form method="get" action="/samples" class="filters">
            <div class="field">
                <label for="f_client">Client</label>
                <select id="f_client" name="client_id">
                    <option value="">All clients</option>
                    <?php foreach ($clients as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= ($filters['client_id'] ?? null) == $c['id'] ? 'selected' : '' ?>>
                            <?= View::e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="f_status">Status</label>
                <select id="f_status" name="status">
                    <option value="">Any status</option>
                    <?php foreach (['uploaded','queued','processing','analysed','failed'] as $s): ?>
                        <option value="<?= $s ?>" <?= ($filters['status'] ?? '') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn">Apply</button>
            <a href="/samples" class="btn">Reset</a>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <?php if (empty($samples)): ?>
        <div class="empty">
            <strong>No samples match</strong>
            <?php if (Auth::isStaff()): ?>Upload a laboratory PDF to get started.<?php endif; ?>
        </div>
    <?php else: ?>
        <div data-bulk>
        <?php if ($canBulk): ?>
            <form method="post" action="/samples/bulk-delete" data-bulk-form hidden><?= Csrf::field() ?></form>
            <div style="display:flex;align-items:center;gap:.6rem;padding:.2rem .2rem .7rem;">
                <button type="button" class="btn btn-sm btn-danger" data-bulk-submit disabled>Delete selected…</button>
                <span class="tiny muted" data-bulk-count>None selected</span>
            </div>
        <?php endif; ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <?php if ($canBulk): ?><th class="shrink"><input type="checkbox" data-bulk-all aria-label="Select all"></th><?php endif; ?>
                        <th>File</th>
                        <th>Unit</th>
                        <?php if (Auth::isStaff()): ?><th>Client</th><?php endif; ?>
                        <th>Sampled</th>
                        <th>Status</th>
                        <th>Severity</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($samples as $s): ?>
                    <tr>
                        <?php if ($canBulk): ?>
                            <td class="shrink">
                                <?php if (Auth::canManageRow($s)): ?>
                                    <input type="checkbox" name="ids[]" value="<?= (int) $s['id'] ?>" data-bulk-item aria-label="Select sample">
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td>
                            <strong><?= View::e($s['original_name']) ?></strong>
                            <div class="tiny muted"><?= View::e(date('Y-m-d H:i', strtotime((string) $s['created_at']))) ?></div>
                        </td>
                        <td>
                            <?= View::e($s['tag'] ?? '—') ?>
                            <div class="tiny muted"><?= View::e(ElementInfo::applicationLabel((string) ($s['application'] ?? 'other'))) ?></div>
                        </td>
                        <?php if (Auth::isStaff()): ?><td class="muted"><?= View::e($s['client_name']) ?></td><?php endif; ?>
                        <td class="mono muted"><?= $s['sample_date'] ? View::e($s['sample_date']) : '—' ?></td>
                        <td>
                            <span class="badge badge--<?= $s['status'] === 'failed' ? 'critical' : 'neutral' ?>">
                                <?= View::e($s['status']) ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($s['severity']): ?>
                                <span class="badge badge--<?= View::e($s['severity']) ?>"><?= View::e($s['severity']) ?></span>
                            <?php else: ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td class="shrink">
                            <div class="row-actions">
                                <a href="/samples/<?= (int) $s['id'] ?>" class="btn btn-sm">Details</a>
                                <?php if ($s['report_id']): ?>
                                    <a href="/reports/<?= (int) $s['report_id'] ?>" class="btn btn-sm btn-primary">Report</a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        </div>
    <?php endif; ?>
</div>
