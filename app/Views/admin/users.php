<?php use App\Core\Auth; use App\Core\Csrf; use App\Core\View;
/** @var array $users */ ?>

<div class="page-head">
    <div>
        <h1>Users</h1>
        <p class="sub">Admins and analysts see every client. Client users see only their own released reports.</p>
    </div>
    <div class="page-actions"><a href="/users/new" class="btn btn-accent">Add a user</a></div>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Client</th>
                    <th>Status</th>
                    <th>Last signed in</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td>
                        <strong><?= View::e($u['full_name']) ?></strong>
                        <?php if ((int) $u['id'] === (int) Auth::id()): ?>
                            <span class="tiny muted">(you)</span>
                        <?php endif; ?>
                    </td>
                    <td class="muted"><?= View::e($u['email']) ?></td>
                    <td>
                        <span class="badge badge--<?= $u['role'] === 'admin' ? 'caution' : 'neutral' ?>">
                            <?= View::e(str_replace('_', ' ', (string) $u['role'])) ?>
                        </span>
                    </td>
                    <td class="muted"><?= View::e($u['client_name'] ?? '—') ?></td>
                    <td>
                        <?php if ((int) $u['is_active'] !== 1): ?>
                            <span class="badge badge--neutral">Disabled</span>
                        <?php elseif (!empty($u['locked_until']) && strtotime((string) $u['locked_until']) > time()): ?>
                            <span class="badge badge--critical">Locked</span>
                        <?php elseif ((int) $u['must_change_pw'] === 1): ?>
                            <span class="badge badge--caution">Must change password</span>
                        <?php else: ?>
                            <span class="badge badge--ok">Active</span>
                        <?php endif; ?>
                    </td>
                    <td class="mono muted tiny">
                        <?= $u['last_login_at'] ? View::e(date('Y-m-d H:i', strtotime((string) $u['last_login_at']))) : 'Never' ?>
                    </td>
                    <td class="shrink">
                        <div class="row-actions">
                            <a href="/users/<?= (int) $u['id'] ?>/edit" class="btn btn-sm">Edit</a>
                            <?php if ((int) $u['id'] !== (int) Auth::id()): ?>
                                <form method="post" action="/users/<?= (int) $u['id'] ?>/delete" class="inline"
                                      data-confirm="Delete <?= View::e($u['email']) ?>? This cannot be undone.">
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
</div>
