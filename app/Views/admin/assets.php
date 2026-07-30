<?php use App\Core\Auth; use App\Core\Csrf; use App\Core\View; use App\Services\ElementInfo;
/** @var array $assets @var array $clients @var array $applications */ ?>

<div class="page-head">
    <div>
        <h1>Units</h1>
        <p class="sub">Equipment under monitoring. The application decides which limits apply.</p>
    </div>
    <?php if (Auth::isStaff()): ?>
        <div class="page-actions"><a href="/units/new" class="btn btn-accent">Add a unit</a></div>
    <?php endif; ?>
</div>

<?php if (Auth::isStaff() && !empty($clients)): ?>
<div class="card">
    <div class="card-body">
        <form method="get" action="/units" class="filters">
            <div class="field">
                <label for="f_client">Client</label>
                <select id="f_client" name="client_id">
                    <option value="">All clients</option>
                    <?php foreach ($clients as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"
                            <?= (string) ($_GET['client_id'] ?? '') === (string) $c['id'] ? 'selected' : '' ?>>
                            <?= View::e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn">Apply</button>
            <a href="/units" class="btn">Reset</a>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <?php if (empty($assets)): ?>
        <div class="empty">
            <strong>No units yet</strong>
            <?php if (Auth::isStaff()): ?>
                Add the equipment you sample so reports use the right limits.
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Tag</th>
                        <th>Description</th>
                        <?php if (Auth::isStaff()): ?><th>Client</th><?php endif; ?>
                        <th>Application</th>
                        <th>Equipment</th>
                        <th>Lubricant</th>
                        <th>Status</th>
                        <?php if (Auth::isStaff()): ?><th></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($assets as $a): ?>
                    <tr>
                        <td><strong><?= View::e($a['tag']) ?></strong></td>
                        <td class="muted"><?= View::e($a['description'] ?? '—') ?></td>
                        <?php if (Auth::isStaff()): ?><td class="muted"><?= View::e($a['client_name']) ?></td><?php endif; ?>
                        <td><?= View::e(ElementInfo::applicationLabel((string) $a['application'])) ?></td>
                        <td class="muted tiny"><?= View::e(trim(($a['manufacturer'] ?? '') . ' ' . ($a['model'] ?? '')) ?: '—') ?></td>
                        <td class="muted tiny"><?= View::e(trim(($a['oil_type'] ?? '') . ' ' . ($a['oil_grade'] ?? '')) ?: '—') ?></td>
                        <td>
                            <span class="badge badge--<?= (int) $a['is_active'] === 1 ? 'ok' : 'neutral' ?>">
                                <?= (int) $a['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <?php if (Auth::isStaff()): ?>
                        <td class="shrink">
                            <div class="row-actions">
                                <a href="/units/<?= (int) $a['id'] ?>/trend" class="btn btn-sm">Trend</a>
                                <a href="/units/<?= (int) $a['id'] ?>/edit" class="btn btn-sm">Edit</a>
                                <?php if (Auth::isAdmin()): ?>
                                    <form method="post" action="/units/<?= (int) $a['id'] ?>/delete" class="inline"
                                          data-confirm="Delete unit <?= View::e($a['tag']) ?>? Its samples stay but lose their unit link.">
                                        <?= Csrf::field() ?>
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
