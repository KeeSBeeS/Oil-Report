<?php use App\Core\Auth; use App\Core\Csrf; use App\Core\View; use App\Services\ElementInfo;
/** @var array $reports @var array $clients @var array $filters */
$canBulk = Auth::canManageAny();
?>

<div class="page-head">
    <div>
        <h1>Reports</h1>
        <p class="sub">
            <?php if (Auth::isStaff()): ?>
                Review, approve and release analysis reports.
            <?php else: ?>
                Analysis reports released to you.
            <?php endif; ?>
        </p>
    </div>
</div>

<?php if (Auth::isStaff()): ?>
<div class="card">
    <div class="card-body">
        <form method="get" action="/reports" class="filters">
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
                    <?php foreach (['pending_review','approved','released','archived'] as $s): ?>
                        <option value="<?= $s ?>" <?= ($filters['status'] ?? '') === $s ? 'selected' : '' ?>>
                            <?= ucfirst(str_replace('_',' ',$s)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="f_sev">Severity</label>
                <select id="f_sev" name="severity">
                    <option value="">Any severity</option>
                    <?php foreach (['critical','caution','monitor','normal'] as $s): ?>
                        <option value="<?= $s ?>" <?= ($filters['severity'] ?? '') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn">Apply</button>
            <a href="/reports" class="btn">Reset</a>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <?php if (empty($reports)): ?>
        <div class="empty">
            <strong>No reports match</strong>
            <?php if (!Auth::isStaff()): ?>Reports appear here once your analyst releases them.<?php endif; ?>
        </div>
    <?php else: ?>
        <div data-bulk>
        <?php if ($canBulk): ?>
            <form method="post" action="/reports/bulk-delete" data-bulk-form hidden><?= Csrf::field() ?></form>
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
                <?php foreach ($reports as $r): ?>
                    <tr>
                        <?php if ($canBulk): ?>
                            <td class="shrink">
                                <?php if (Auth::canManageRow($r)): ?>
                                    <input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" data-bulk-item aria-label="Select report">
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td class="mono"><?= View::e($r['report_no'] ?? ('#' . $r['id'])) ?></td>
                        <td><strong><?= View::e($r['tag'] ?? '—') ?></strong></td>
                        <td class="muted"><?= View::e(ElementInfo::applicationLabel((string) ($r['application'] ?? 'other'))) ?></td>
                        <?php if (Auth::isStaff()): ?><td class="muted"><?= View::e($r['client_name']) ?></td><?php endif; ?>
                        <td class="mono muted"><?= $r['sample_date'] ? View::e($r['sample_date']) : '—' ?></td>
                        <td><span class="badge badge--<?= View::e($r['severity']) ?>"><?= View::e($r['severity']) ?></span></td>
                        <?php if (Auth::isStaff()): ?>
                            <td><span class="badge badge--neutral"><?= View::e(str_replace('_',' ',(string) $r['status'])) ?></span></td>
                        <?php endif; ?>
                        <td class="shrink">
                            <div class="row-actions">
                                <a href="/reports/<?= (int) $r['id'] ?>" class="btn btn-sm">Open</a>
                                <?php if (Auth::isStaff()): ?>
                                    <?php if ($r['status'] === 'pending_review'): ?>
                                        <a href="/reports/<?= (int) $r['id'] ?>/review" class="btn btn-sm btn-accent">Review</a>
                                    <?php elseif ($r['status'] === 'approved'): ?>
                                        <form method="post" action="/reports/<?= (int) $r['id'] ?>/release" class="inline">
                                            <?= Csrf::field() ?>
                                            <button type="submit" class="btn btn-sm btn-primary">Release</button>
                                        </form>
                                    <?php endif; ?>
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
