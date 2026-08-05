<?php use App\Core\Auth; use App\Core\Csrf; use App\Core\View;
/** @var array $sites */ ?>

<div class="page-head">
    <div>
        <h1>Sites</h1>
        <p class="sub">A client's locations. Each unit belongs to a site, and access can be granted per site.</p>
    </div>
    <div class="page-actions"><a href="/sites/new" class="btn btn-accent">Add a site</a></div>
</div>

<div class="card">
    <?php if (empty($sites)): ?>
        <div class="empty">
            <strong>No sites yet</strong>
            Add a site, then assign units to it.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Client</th>
                        <th>Site</th>
                        <th>Location</th>
                        <th>Units</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($sites as $s): ?>
                    <tr>
                        <td class="muted"><?= View::e($s['client_name']) ?></td>
                        <td><strong><?= View::e($s['name']) ?></strong>
                            <?php if (!empty($s['code'])): ?>
                                <div class="tiny mono"><?= View::e($s['code']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="muted">
                            <?php
                            $loc = array_filter([$s['city'] ?? '', $s['region'] ?? '', $s['country'] ?? '']);
                            echo $loc ? View::e(implode(', ', $loc)) : '—';
                            ?>
                        </td>
                        <td class="num"><?= (int) $s['unit_count'] ?></td>
                        <td>
                            <span class="badge badge--<?= (int) $s['is_active'] === 1 ? 'ok' : 'neutral' ?>">
                                <?= (int) $s['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td class="shrink">
                            <div class="row-actions">
                                <a href="/sites/<?= (int) $s['id'] ?>/edit" class="btn btn-sm">Edit</a>
                                <?php if (Auth::isAdmin()): ?>
                                    <form method="post" action="/sites/<?= (int) $s['id'] ?>/delete" class="inline"
                                          data-confirm="Delete site <?= View::e($s['name']) ?>? Its units stay but become unassigned.">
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
