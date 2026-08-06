<?php use App\Core\View; use App\Core\Csrf;
/** @var ?array $asset @var array $clients @var array $sites @var array $plants @var array $sections @var array $applications @var array $history */
$isNew  = $asset === null;
$action = $isNew ? '/units' : '/units/' . (int) $asset['id'];
$history = $history ?? [];
$sites    = $sites ?? [];
$plants   = $plants ?? [];
$sections = $sections ?? [];
$curSite    = (int) ($asset['site_id'] ?? 0);
$curPlant   = (int) ($asset['plant_id'] ?? 0);
$curSection = (int) ($asset['section_id'] ?? 0);
?>

<div class="page-head">
    <div>
        <h1><?= $isNew ? 'Add a unit' : View::e($asset['tag']) ?></h1>
        <p class="sub">The application determines which condemning limits are applied to its samples.</p>
    </div>
    <div class="page-actions"><a href="/units" class="btn">Back to units</a></div>
</div>

<div class="card" style="max-width:760px;">
    <div class="card-body">
        <form method="post" action="<?= $action ?>">
            <?= Csrf::field() ?>

            <div class="grid-2">
                <div class="field">
                    <label for="client_id">Client</label>
                    <select id="client_id" name="client_id" required>
                        <option value="">Choose a client</option>
                        <?php foreach ($clients as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"
                                <?= (int) ($asset['client_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                                <?= View::e($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="tag">Unit tag</label>
                    <input type="text" id="tag" name="tag" required
                           value="<?= View::e($asset['tag'] ?? '') ?>" placeholder="e.g. EX-204">
                    <p class="hint">Must be unique for this client.</p>
                </div>
            </div>

            <fieldset class="field" style="border:1px solid var(--border,#d7dbe0);border-radius:8px;padding:.6rem .8rem;">
                <legend class="tiny muted" style="padding:0 .3rem;">Location — Site › Plant › Section (choose as deep as applies)</legend>
                <div class="grid-3">
                    <div class="field">
                        <label for="site_id">Site</label>
                        <select id="site_id" name="site_id" data-current="<?= $curSite ?>">
                            <option value="">— None —</option>
                            <?php foreach ($sites as $s): ?>
                                <option value="<?= (int) $s['id'] ?>" data-client="<?= (int) $s['client_id'] ?>"
                                    <?= $curSite === (int) $s['id'] ? 'selected' : '' ?>>
                                    <?= View::e($s['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="plant_id">Plant</label>
                        <select id="plant_id" name="plant_id" data-current="<?= $curPlant ?>">
                            <option value="">— None —</option>
                            <?php foreach ($plants as $p): ?>
                                <option value="<?= (int) $p['id'] ?>"
                                        data-client="<?= (int) $p['client_id'] ?>"
                                        data-site="<?= (int) $p['site_id'] ?>"
                                    <?= $curPlant === (int) $p['id'] ? 'selected' : '' ?>>
                                    <?= View::e($p['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="section_id">Section</label>
                        <select id="section_id" name="section_id" data-current="<?= $curSection ?>">
                            <option value="">— None —</option>
                            <?php foreach ($sections as $se): ?>
                                <option value="<?= (int) $se['id'] ?>"
                                        data-client="<?= (int) $se['client_id'] ?>"
                                        data-site="<?= (int) $se['site_id'] ?>"
                                        data-plant="<?= (int) $se['plant_id'] ?>"
                                    <?= $curSection === (int) $se['id'] ? 'selected' : '' ?>>
                                    <?= View::e($se['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <p class="hint" style="margin-bottom:0;">Manage these under <a href="/sites">Sites</a>, <a href="/plants">Plants</a> and <a href="/sections">Sections</a>. Picking a plant or section fills in the levels above it.</p>
            </fieldset>

            <div class="field">
                <label for="description">Description</label>
                <input type="text" id="description" name="description"
                       value="<?= View::e($asset['description'] ?? '') ?>"
                       placeholder="e.g. Excavator, main engine">
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="manufacturer">Manufacturer</label>
                    <input type="text" id="manufacturer" name="manufacturer"
                           value="<?= View::e($asset['manufacturer'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="model">Model</label>
                    <input type="text" id="model" name="model"
                           value="<?= View::e($asset['model'] ?? '') ?>">
                </div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="application">Application</label>
                    <select id="application" name="application" required>
                        <?php foreach ($applications as $key => $label): ?>
                            <option value="<?= View::e($key) ?>"
                                <?= ($asset['application'] ?? 'other') === $key ? 'selected' : '' ?>>
                                <?= View::e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="hint">Choose carefully — this selects the limit set.</p>
                </div>
                <div class="field">
                    <label for="component_type">Component</label>
                    <input type="text" id="component_type" name="component_type"
                           value="<?= View::e($asset['component_type'] ?? '') ?>"
                           placeholder="e.g. Final drive, left">
                </div>
            </div>

            <div class="grid-3">
                <div class="field">
                    <label for="oil_type">Lubricant</label>
                    <input type="text" id="oil_type" name="oil_type"
                           value="<?= View::e($asset['oil_type'] ?? '') ?>"
                           placeholder="e.g. Shell Rimula">
                </div>
                <div class="field">
                    <label for="oil_grade">Grade</label>
                    <input type="text" id="oil_grade" name="oil_grade"
                           value="<?= View::e($asset['oil_grade'] ?? '') ?>"
                           placeholder="e.g. 15W-40">
                </div>
                <div class="field">
                    <label for="sump_capacity_l">Sump capacity (L)</label>
                    <input type="number" id="sump_capacity_l" name="sump_capacity_l" step="0.01" min="0"
                           value="<?= View::e($asset['sump_capacity_l'] ?? '') ?>">
                </div>
            </div>

            <div class="field">
                <label class="checkbox">
                    <input type="checkbox" name="is_active" value="1"
                        <?= $isNew || (int) ($asset['is_active'] ?? 1) === 1 ? 'checked' : '' ?>>
                    <span>Active</span>
                </label>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $isNew ? 'Add unit' : 'Save changes' ?></button>
                <a href="/units" class="btn">Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
// Cascade Client -> Site -> Plant -> Section. Each level only offers children
// of the level(s) above it; picking a deeper level auto-selects its ancestors.
(function () {
    var client  = document.getElementById('client_id');
    var site    = document.getElementById('site_id');
    var plant   = document.getElementById('plant_id');
    var section = document.getElementById('section_id');
    if (!client || !site || !plant || !section) return;

    function filter(sel, checks) {
        Array.prototype.forEach.call(sel.options, function (o) {
            if (!o.value) return;
            var ok = checks.every(function (c) {
                return !c.val || o.getAttribute(c.attr) === c.val;
            });
            o.hidden = !ok;
            if (!ok && o.selected) sel.value = '';
        });
    }
    function refresh() {
        filter(site,    [{ attr: 'data-client', val: client.value }]);
        filter(plant,   [{ attr: 'data-client', val: client.value }, { attr: 'data-site', val: site.value }]);
        filter(section, [{ attr: 'data-client', val: client.value }, { attr: 'data-site', val: site.value }, { attr: 'data-plant', val: plant.value }]);
    }
    // Selecting a deeper level fills in the ancestors above it.
    function ancestorsFrom(sel) {
        var o = sel.options[sel.selectedIndex];
        if (!o || !o.value) return;
        if (o.getAttribute('data-client')) client.value = o.getAttribute('data-client');
        if (o.getAttribute('data-site'))   site.value   = o.getAttribute('data-site');
        if (o.getAttribute('data-plant'))  plant.value  = o.getAttribute('data-plant');
        refresh();
    }

    client.addEventListener('change', refresh);
    site.addEventListener('change', refresh);
    plant.addEventListener('change', refresh);
    section.addEventListener('change', function () { ancestorsFrom(section); });
    plant.addEventListener('change', function () { ancestorsFrom(plant); });
    site.addEventListener('change', function () { ancestorsFrom(site); });
    refresh();
})();
</script>

<?php if (!$isNew && !empty($history)): ?>
    <div class="card">
        <div class="card-head">
            <h2>Sample history</h2>
            <span class="tiny muted">Most recent first</span>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Sampled</th><th>Machine hours</th><th>Oil hours</th><th>Severity</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td class="mono"><?= View::e($h['sample_date'] ?? '—') ?></td>
                        <td class="num"><?= $h['machine_hours'] !== null ? (int) $h['machine_hours'] : '—' ?></td>
                        <td class="num"><?= $h['oil_hours'] !== null ? (int) $h['oil_hours'] : '—' ?></td>
                        <td>
                            <?php if ($h['severity']): ?>
                                <span class="badge badge--<?= View::e($h['severity']) ?>"><?= View::e($h['severity']) ?></span>
                            <?php else: ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td class="shrink">
                            <a href="/samples/<?= (int) $h['id'] ?>" class="btn btn-sm">Open</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
