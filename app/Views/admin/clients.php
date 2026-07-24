<?php use App\Core\Auth; use App\Core\Csrf; use App\Core\View;
/** @var array $clients */ ?>

<div class="page-head">
    <div>
        <h1>Clients</h1>
        <p class="sub">Each client is a separate tenancy. Their users only ever see their own reports.</p>
    </div>
    <div class="page-actions"><a href="/clients/new" class="btn btn-accent">Add a client</a></div>
</div>

<div class="card">
    <?php if (empty($clients)): ?>
        <div class="empty">
            <strong>No clients yet</strong>
            Add a client before uploading samples.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Client</th>
                        <th>Contact</th>
                        <th>Letterhead</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($clients as $c): ?>
                    <tr>
                        <td><strong><?= View::e($c['name']) ?></strong></td>
                        <td class="muted">
                            <?= View::e($c['contact_email'] ?? '—') ?>
                            <?php if (!empty($c['contact_phone'])): ?>
                                <div class="tiny"><?= View::e($c['contact_phone']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($c['letterhead_path'])): ?>
                                <span class="badge badge--ok">Uploaded</span>
                            <?php else: ?>
                                <span class="badge badge--neutral">Not set</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge--<?= (int) $c['is_active'] === 1 ? 'ok' : 'neutral' ?>">
                                <?= (int) $c['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td class="shrink">
                            <div class="row-actions">
                                <a href="/clients/<?= (int) $c['id'] ?>/edit" class="btn btn-sm">Edit</a>
                                <?php if (Auth::isAdmin()): ?>
                                    <form method="post" action="/clients/<?= (int) $c['id'] ?>/delete" class="inline"
                                          data-confirm="Delete <?= View::e($c['name']) ?>? This also deletes their users, units, samples and reports. This cannot be undone.">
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
