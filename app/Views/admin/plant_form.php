<?php use App\Core\View; use App\Core\Csrf;
/** @var ?array $plant @var array $clients @var array $sites */
$isNew  = $plant === null;
$action = $isNew ? '/plants' : '/plants/' . (int) $plant['id'];
$sites  = $sites ?? [];
?>

<div class="page-head">
    <div>
        <h1><?= $isNew ? 'Add a plant' : View::e($plant['name']) ?></h1>
        <p class="sub">A plant belongs to a site. Sections belong to a plant.</p>
    </div>
    <div class="page-actions"><a href="/plants" class="btn">Back to plants</a></div>
</div>

<div class="card" style="max-width:720px;">
    <div class="card-body">
        <form method="post" action="<?= $action ?>">
            <?= Csrf::field() ?>

            <?php if ($isNew): ?>
                <div class="grid-2">
                    <div class="field">
                        <label for="client_id">Client</label>
                        <select id="client_id">
                            <option value="">Choose a client</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?= (int) $c['id'] ?>"><?= View::e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="site_id">Site</label>
                        <select id="site_id" name="site_id" required>
                            <option value="">Choose a site</option>
                            <?php foreach ($sites as $s): ?>
                                <option value="<?= (int) $s['id'] ?>" data-client="<?= (int) $s['client_id'] ?>">
                                    <?= View::e($s['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            <?php else: ?>
                <div class="grid-2">
                    <div class="field"><label>Client</label>
                        <input type="text" value="<?= View::e($plant['client_name']) ?>" disabled></div>
                    <div class="field"><label>Site</label>
                        <input type="text" value="<?= View::e($plant['site_name']) ?>" disabled>
                        <p class="hint">Client and site cannot be changed after creation.</p></div>
                </div>
            <?php endif; ?>

            <div class="grid-2">
                <div class="field">
                    <label for="name">Plant name</label>
                    <input type="text" id="name" name="name" required
                           value="<?= View::e($plant['name'] ?? '') ?>" placeholder="e.g. Concentrator">
                    <p class="hint">Must be unique within its site.</p>
                </div>
                <div class="field">
                    <label for="code">Plant code</label>
                    <input type="text" id="code" name="code" value="<?= View::e($plant['code'] ?? '') ?>" placeholder="optional">
                </div>
            </div>

            <div class="field">
                <label class="checkbox">
                    <input type="checkbox" name="is_active" value="1"
                        <?= $isNew || (int) ($plant['is_active'] ?? 1) === 1 ? 'checked' : '' ?>>
                    <span>Active</span>
                </label>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $isNew ? 'Add plant' : 'Save changes' ?></button>
                <a href="/plants" class="btn">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php if ($isNew): ?>
<script>
// Filter the site list to the chosen client.
(function () {
    var client = document.getElementById('client_id');
    var site   = document.getElementById('site_id');
    if (!client || !site) return;
    function sync() {
        var cid = client.value;
        Array.prototype.forEach.call(site.options, function (o) {
            if (!o.value) return;
            var match = o.getAttribute('data-client') === cid;
            o.hidden = !match;
            if (!match && o.selected) site.value = '';
        });
    }
    client.addEventListener('change', sync);
    sync();
})();
</script>
<?php endif; ?>
