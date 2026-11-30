<?php use App\Core\Csrf; use App\Core\View; use App\Services\ElementInfo;
/** @var ?array $client @var array $users @var array $assets */
$isNew  = $client === null;
$action = $isNew ? '/clients' : '/clients/' . (int) $client['id'];
?>

<div class="page-head">
    <div>
        <h1><?= $isNew ? 'Add a client' : View::e($client['name']) ?></h1>
        <p class="sub"><?= $isNew ? 'Create the tenancy first, then add its units and users.' : 'Client details, letterhead and linked records.' ?></p>
    </div>
    <div class="page-actions"><a href="/clients" class="btn">Back to clients</a></div>
</div>

<div class="card" style="max-width:760px;">
    <div class="card-head"><h2>Details</h2></div>
    <div class="card-body">
        <form method="post" action="<?= $action ?>" enctype="multipart/form-data">
            <?= Csrf::field() ?>

            <div class="field">
                <label for="name">Client name</label>
                <input type="text" id="name" name="name" required
                       value="<?= View::e($client['name'] ?? '') ?>">
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="contact_email">Contact email</label>
                    <input type="email" id="contact_email" name="contact_email"
                           value="<?= View::e($client['contact_email'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="contact_phone">Contact phone</label>
                    <input type="text" id="contact_phone" name="contact_phone"
                           value="<?= View::e($client['contact_phone'] ?? '') ?>">
                </div>
            </div>

            <div class="field">
                <label for="address">Address</label>
                <textarea id="address" name="address" rows="2"><?= View::e($client['address'] ?? '') ?></textarea>
            </div>

            <?php if (!$isNew): ?>
                <div class="grid-2">
                    <div class="field">
                        <label for="letterhead">Letterhead image</label>
                        <input type="file" id="letterhead" name="letterhead" accept="image/png,image/jpeg">
                        <p class="hint">
                            Optional. PNG or JPG under 5 MB. Shown small, next to the report title,
                            when the client has no logo. Reports always use the letterhead from Settings.
                            <?= !empty($client['letterhead_path']) ? 'One is already set; uploading replaces it.' : '' ?>
                        </p>
                    </div>
                    <div class="field">
                        <label for="logo">Logo</label>
                        <input type="file" id="logo" name="logo" accept="image/png,image/jpeg">
                        <p class="hint">Optional. Shown next to the report title on this client's reports.</p>
                    </div>
                </div>
            <?php endif; ?>

            <div class="field">
                <label class="checkbox">
                    <input type="checkbox" name="is_active" value="1"
                        <?= $isNew || (int) ($client['is_active'] ?? 1) === 1 ? 'checked' : '' ?>>
                    <span>Active — inactive clients cannot be selected for new uploads</span>
                </label>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $isNew ? 'Create client' : 'Save changes' ?></button>
                <a href="/clients" class="btn">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php if (!$isNew): ?>
    <div class="card">
        <div class="card-head">
            <h2>Users</h2>
            <a href="/users/new" class="btn btn-sm">Add a user</a>
        </div>
        <?php if (empty($users)): ?>
            <div class="empty">
                <strong>No users yet</strong>
                This client cannot sign in until you add a user linked to them.
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Last signed in</th></tr></thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><strong><?= View::e($u['full_name']) ?></strong></td>
                            <td class="muted"><?= View::e($u['email']) ?></td>
                            <td><span class="badge badge--neutral"><?= View::e(str_replace('_',' ',(string) $u['role'])) ?></span></td>
                            <td class="mono muted tiny">
                                <?= $u['last_login_at'] ? View::e(date('Y-m-d H:i', strtotime((string) $u['last_login_at']))) : 'Never' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>Units</h2>
            <a href="/assets/new" class="btn btn-sm">Add a unit</a>
        </div>
        <?php if (empty($assets)): ?>
            <div class="empty">
                <strong>No units yet</strong>
                Samples uploaded without a linked unit fall back to generic limits.
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Tag</th><th>Description</th><th>Application</th><th>Lubricant</th></tr></thead>
                    <tbody>
                    <?php foreach ($assets as $a): ?>
                        <tr>
                            <td><strong><?= View::e($a['tag']) ?></strong></td>
                            <td class="muted"><?= View::e($a['description'] ?? '—') ?></td>
                            <td><?= View::e(ElementInfo::applicationLabel((string) $a['application'])) ?></td>
                            <td class="muted"><?= View::e(trim(($a['oil_type'] ?? '') . ' ' . ($a['oil_grade'] ?? '')) ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
