<?php use App\Core\View; use App\Core\Csrf;
/** @var ?array $section @var array $clients @var array $sites @var array $plants */
$isNew  = $section === null;
$action = $isNew ? '/sections' : '/sections/' . (int) $section['id'];
$sites  = $sites ?? [];
$plants = $plants ?? [];
?>

<div class="page-head">
    <div>
        <h1><?= $isNew ? 'Add a section' : View::e($section['name']) ?></h1>
        <p class="sub">A section belongs to a plant. Units/equipment belong to a section.</p>
    </div>
    <div class="page-actions"><a href="/sections" class="btn">Back to sections</a></div>
</div>

<div class="card" style="max-width:760px;">
    <div class="card-body">
        <form method="post" action="<?= $action ?>">
            <?= Csrf::field() ?>

            <?php if ($isNew): ?>
                <div class="grid-3">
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
                        <select id="site_id">
                            <option value="">Choose a site</option>
                            <?php foreach ($sites as $s): ?>
                                <option value="<?= (int) $s['id'] ?>" data-client="<?= (int) $s['client_id'] ?>">
                                    <?= View::e($s['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="plant_id">Plant</label>
                        <select id="plant_id" name="plant_id" required>
                            <option value="">Choose a plant</option>
                            <?php foreach ($plants as $p): ?>
                                <option value="<?= (int) $p['id'] ?>"
                                        data-client="<?= (int) $p['client_id'] ?>"
                                        data-site="<?= (int) $p['site_id'] ?>">
                                    <?= View::e($p['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            <?php else: ?>
                <div class="grid-3">
                    <div class="field"><label>Client</label>
                        <input type="text" value="<?= View::e($section['client_name']) ?>" disabled></div>
                    <div class="field"><label>Site</label>
                        <input type="text" value="<?= View::e($section['site_name']) ?>" disabled></div>
                    <div class="field"><label>Plant</label>
                        <input type="text" value="<?= View::e($section['plant_name']) ?>" disabled></div>
                </div>
                <p class="hint">Client, site and plant cannot be changed after creation.</p>
            <?php endif; ?>

            <div class="grid-2">
                <div class="field">
                    <label for="name">Section name</label>
                    <input type="text" id="name" name="name" required
                           value="<?= View::e($section['name'] ?? '') ?>" placeholder="e.g. Milling">
                    <p class="hint">Must be unique within its plant.</p>
                </div>
                <div class="field">
                    <label for="code">Section code</label>
                    <input type="text" id="code" name="code" value="<?= View::e($section['code'] ?? '') ?>" placeholder="optional">
                </div>
            </div>

            <div class="field">
                <label class="checkbox">
                    <input type="checkbox" name="is_active" value="1"
                        <?= $isNew || (int) ($section['is_active'] ?? 1) === 1 ? 'checked' : '' ?>>
                    <span>Active</span>
                </label>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $isNew ? 'Add section' : 'Save changes' ?></button>
                <a href="/sections" class="btn">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php if ($isNew): ?>
<script>
// Client -> Site -> Plant cascade.
(function () {
    var client = document.getElementById('client_id');
    var site   = document.getElementById('site_id');
    var plant  = document.getElementById('plant_id');
    if (!client || !site || !plant) return;

    function filter(sel, attr, val) {
        Array.prototype.forEach.call(sel.options, function (o) {
            if (!o.value) return;
            var match = o.getAttribute(attr) === val;
            o.hidden = !match;
            if (!match && o.selected) sel.value = '';
        });
    }
    function sync() {
        filter(site, 'data-client', client.value);
        // Plant must match the chosen site (and client).
        filter(plant, 'data-site', site.value);
    }
    client.addEventListener('change', sync);
    site.addEventListener('change', function () { filter(plant, 'data-site', site.value); });
    sync();
})();
</script>
<?php endif; ?>
