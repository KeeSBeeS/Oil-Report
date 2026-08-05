<?php use App\Core\Auth; use App\Core\Csrf; use App\Core\View;
/** @var array $sections */ ?>

<div class="page-head">
    <div>
        <h1>Sections</h1>
        <p class="sub">A section is a subdivision of a plant. Units/equipment belong to a section.</p>
    </div>
    <div class="page-actions"><a href="/sections/new" class="btn btn-accent">Add a section</a></div>
</div>

<div class="card">
    <?php if (empty($sections)): ?>
        <div class="empty">
            <strong>No sections yet</strong>
            Add a plant first, then a section within it.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr><th>Client</th><th>Site</th><th>Plant</th><th>Section</th><th>Units</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($sections as $s): ?>
                    <tr>
                        <td class="muted"><?= View::e($s['client_name']) ?></td>
                        <td class="muted"><?= View::e($s['site_name']) ?></td>
                        <td class="muted"><?= View::e($s['plant_name']) ?></td>
                        <td><strong><?= View::e($s['name']) ?></strong>
                            <?php if (!empty($s['code'])): ?><div class="tiny mono"><?= View::e($s['code']) ?></div><?php endif; ?>
                        </td>
                        <td class="num"><?= (int) $s['unit_count'] ?></td>
                        <td>
                            <span class="badge badge--<?= (int) $s['is_active'] === 1 ? 'ok' : 'neutral' ?>">
                                <?= (int) $s['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td class="shrink">
                            <div class="row-actions">
                                <a href="/sections/<?= (int) $s['id'] ?>/edit" class="btn btn-sm">Edit</a>
                                <?php if (Auth::isAdmin()): ?>
                                    <form method="post" action="/sections/<?= (int) $s['id'] ?>/delete" class="inline"
                                          data-confirm="Delete section <?= View::e($s['name']) ?>? Units are detached but kept.">
                                        <?= Csrf::field() ?>
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
