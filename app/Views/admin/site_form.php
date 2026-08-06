<?php use App\Core\View; use App\Core\Csrf;
/** @var ?array $site @var array $clients */
$isNew  = $site === null;
$action = $isNew ? '/sites' : '/sites/' . (int) $site['id'];
?>

<div class="page-head">
    <div>
        <h1><?= $isNew ? 'Add a site' : View::e($site['name']) ?></h1>
        <p class="sub">A physical location belonging to a client. Units are assigned to sites.</p>
    </div>
    <div class="page-actions"><a href="/sites" class="btn">Back to sites</a></div>
</div>

<div class="card" style="max-width:760px;">
    <div class="card-body">
        <form method="post" action="<?= $action ?>">
            <?= Csrf::field() ?>

            <div class="grid-2">
                <div class="field">
                    <label for="client_id">Client</label>
                    <?php if ($isNew): ?>
                        <select id="client_id" name="client_id" required>
                            <option value="">Choose a client</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?= (int) $c['id'] ?>"><?= View::e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="text" value="<?= View::e($site['client_name']) ?>" disabled>
                        <p class="hint">The client cannot be changed after a site is created.</p>
                    <?php endif; ?>
                </div>
                <div class="field">
                    <label for="name">Site name</label>
                    <input type="text" id="name" name="name" required
                           value="<?= View::e($site['name'] ?? '') ?>" placeholder="e.g. Rustenburg Plant">
                    <p class="hint">Must be unique for this client.</p>
                </div>
            </div>

            <div class="grid-3">
                <div class="field">
                    <label for="code">Site code</label>
                    <input type="text" id="code" name="code"
                           value="<?= View::e($site['code'] ?? '') ?>" placeholder="optional">
                </div>
                <div class="field">
                    <label for="city">City / town</label>
                    <input type="text" id="city" name="city" value="<?= View::e($site['city'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="region">Province / state</label>
                    <input type="text" id="region" name="region" value="<?= View::e($site['region'] ?? '') ?>">
                </div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="country">Country</label>
                    <input type="text" id="country" name="country"
                           value="<?= View::e($site['country'] ?? 'South Africa') ?>">
                </div>
                <div class="field">
                    <label for="address">Address</label>
                    <input type="text" id="address" name="address" value="<?= View::e($site['address'] ?? '') ?>">
                </div>
            </div>

            <div class="field">
                <label class="checkbox">
                    <input type="checkbox" name="is_active" value="1"
                        <?= $isNew || (int) ($site['is_active'] ?? 1) === 1 ? 'checked' : '' ?>>
                    <span>Active</span>
                </label>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $isNew ? 'Add site' : 'Save changes' ?></button>
                <a href="/sites" class="btn">Cancel</a>
            </div>
        </form>
    </div>
</div>
