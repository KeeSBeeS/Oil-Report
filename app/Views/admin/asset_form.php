<?php use App\Core\View; use App\Core\Csrf;
/** @var ?array $asset @var array $clients @var array $sites @var array $applications @var array $history */
$isNew  = $asset === null;
$action = $isNew ? '/units' : '/units/' . (int) $asset['id'];
$history = $history ?? [];
$sites   = $sites ?? [];
$currentSite = (int) ($asset['site_id'] ?? 0);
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
                    <label for="site_id">Site</label>
                    <select id="site_id" name="site_id" data-current="<?= $currentSite ?>">
                        <option value="">— No site —</option>
                        <?php foreach ($sites as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"
                                    data-client="<?= (int) $s['client_id'] ?>"
                                <?= $currentSite === (int) $s['id'] ? 'selected' : '' ?>>
                                <?= View::e($s['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="hint">Which location this unit is at. Add sites under <a href="/sites">Sites</a>.</p>
                </div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="tag">Unit tag</label>
                    <input type="text" id="tag" name="tag" required
                           value="<?= View::e($asset['tag'] ?? '') ?>" placeholder="e.g. EX-204">
                    <p class="hint">Must be unique for this client.</p>
                </div>
                <div class="field"></div>
            </div>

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
// Show only the sites belonging to the currently selected client.
(function () {
    var client = document.getElementById('client_id');
    var site   = document.getElementById('site_id');
    if (!client || !site) return;
    function sync() {
        var cid = client.value;
        var keep = site.getAttribute('data-current');
        Array.prototype.forEach.call(site.options, function (o) {
            if (!o.value) return; // the "no site" option
            var match = o.getAttribute('data-client') === cid;
            o.hidden = !match;
            if (!match && o.selected) { site.value = ''; }
        });
    }
    client.addEventListener('change', sync);
    sync();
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
