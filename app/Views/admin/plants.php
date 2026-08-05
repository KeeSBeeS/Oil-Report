<?php use App\Core\Auth; use App\Core\Csrf; use App\Core\View;
/** @var array $plants */ ?>

<div class="page-head">
    <div>
        <h1>Plants</h1>
        <p class="sub">A plant is a subdivision of a site. Sections live inside plants.</p>
    </div>
    <div class="page-actions"><a href="/plants/new" class="btn btn-accent">Add a plant</a></div>
</div>

<div class="card">
    <?php if (empty($plants)): ?>
        <div class="empty">
            <strong>No plants yet</strong>
            Add a site first, then a plant within it.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr><th>Client</th><th>Site</th><th>Plant</th><th>Sections</th><th>Units</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($plants as $p): ?>
                    <tr>
                        <td class="muted"><?= View::e($p['client_name']) ?></td>
                        <td class="muted"><?= View::e($p['site_name']) ?></td>
                        <td><strong><?= View::e($p['name']) ?></strong>
                            <?php if (!empty($p['code'])): ?><div class="tiny mono"><?= View::e($p['code']) ?></div><?php endif; ?>
                        </td>
                        <td class="num"><?= (int) $p['section_count'] ?></td>
                        <td class="num"><?= (int) $p['unit_count'] ?></td>
                        <td>
                            <span class="badge badge--<?= (int) $p['is_active'] === 1 ? 'ok' : 'neutral' ?>">
                                <?= (int) $p['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td class="shrink">
                            <div class="row-actions">
                                <a href="/plants/<?= (int) $p['id'] ?>/edit" class="btn btn-sm">Edit</a>
                                <?php if (Auth::isAdmin()): ?>
                                    <form method="post" action="/plants/<?= (int) $p['id'] ?>/delete" class="inline"
                                          data-confirm="Delete plant <?= View::e($p['name']) ?>? Its sections are removed and units detached.">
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
