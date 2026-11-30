<?php
use App\Core\Csrf;
use App\Core\View;

/** @var array $limits @var array $applications @var array $clients @var string $selected */
$e = static fn($v): string => View::e($v);

// Group by application for the tabbed view.
$byApp = [];
foreach ($limits as $l) {
    $byApp[$l['application']][] = $l;
}
$current = $byApp[$selected] ?? [];

$fmt = static fn($v): string => ($v === null || $v === '') ? '—' : rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');

$clientNames = [];
foreach ($clients as $c) {
    $clientNames[(int) $c['id']] = $c['name'];
}
?>

<div class="page-head">
    <div>
        <h1>Condemning limits</h1>
        <p class="sub">Every status flag and severity rating is calculated from these values, not by the model.</p>
    </div>
</div>

<div class="alert alert-warning">
    <strong>The seeded limits are generic starting points, not authoritative values.</strong>
    Per ASTM D7720, limits should be derived statistically from your own fleet history or taken
    from the equipment manufacturer's manual. Review every value before you rely on a report commercially.
</div>

<div class="card">
    <div class="card-body">
        <form method="get" action="/limits" class="filters">
            <div class="field">
                <label for="application">Application</label>
                <select id="application" name="application" onchange="this.form.submit()">
                    <?php foreach ($applications as $key => $label): ?>
                        <option value="<?= $e($key) ?>" <?= $selected === $key ? 'selected' : '' ?>>
                            <?= $e($label) ?> (<?= count($byApp[$key] ?? []) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <noscript><button type="submit" class="btn">Show</button></noscript>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h2><?= $e($applications[$selected] ?? $selected) ?></h2>
        <span class="tiny muted">Client-specific rows override the global default</span>
    </div>

    <?php if (empty($current)): ?>
        <div class="empty">
            <strong>No limits for this application</strong>
            Samples on these units will report every parameter as "no limit".
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Parameter</th>
                        <th>Category</th>
                        <th>Unit</th>
                        <th>Direction</th>
                        <th class="num">Caution</th>
                        <th class="num">Critical</th>
                        <th>Scope</th>
                        <th>Source</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($current as $l): ?>
                    <tr>
                        <td><strong class="mono"><?= $e($l['parameter']) ?></strong></td>
                        <td class="muted tiny"><?= $e(str_replace('_', ' ', (string) $l['category'])) ?></td>
                        <td class="muted tiny"><?= $e($l['unit']) ?></td>
                        <td class="muted tiny"><?= $e($l['direction']) ?></td>
                        <td class="num">
                            <?php if ($l['direction'] === 'lower'): ?>
                                <?= $e($fmt($l['caution_min'])) ?>
                            <?php else: ?>
                                <?= $e($fmt($l['caution_max'])) ?>
                            <?php endif; ?>
                        </td>
                        <td class="num">
                            <?php if ($l['direction'] === 'lower'): ?>
                                <?= $e($fmt($l['critical_min'])) ?>
                            <?php else: ?>
                                <?= $e($fmt($l['critical_max'])) ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($l['client_id']): ?>
                                <span class="badge badge--caution"><?= $e($clientNames[(int) $l['client_id']] ?? 'Client') ?></span>
                            <?php else: ?>
                                <span class="badge badge--neutral">Global</span>
                            <?php endif; ?>
                        </td>
                        <td class="tiny muted"><?= $e($l['source'] ?? '—') ?></td>
                        <td class="shrink">
                            <form method="post" action="/limits/<?= (int) $l['id'] ?>/delete" class="inline"
                                  data-confirm="Delete the limit for <?= $e($l['parameter']) ?>?">
                                <?= Csrf::field() ?>
                                <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card" style="max-width:860px;">
    <div class="card-head"><h2>Add or update a limit</h2></div>
    <div class="card-body">
        <form method="post" action="/limits">
            <?= Csrf::field() ?>

            <div class="grid-3">
                <div class="field">
                    <label for="l_application">Application</label>
                    <select id="l_application" name="application" required>
                        <?php foreach ($applications as $key => $label): ?>
                            <option value="<?= $e($key) ?>" <?= $selected === $key ? 'selected' : '' ?>>
                                <?= $e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="l_parameter">Parameter</label>
                    <input type="text" id="l_parameter" name="parameter" required placeholder="Fe, Si, visc40, tbn">
                    <p class="hint">Element symbol or property key. Must match what the extractor returns.</p>
                </div>
                <div class="field">
                    <label for="l_client">Scope</label>
                    <select id="l_client" name="client_id">
                        <option value="">Global default</option>
                        <?php foreach ($clients as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= $e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-3">
                <div class="field">
                    <label for="l_category">Category</label>
                    <select id="l_category" name="category" required>
                        <option value="wear_metal">Wear metal</option>
                        <option value="contaminant">Contaminant</option>
                        <option value="additive">Additive</option>
                        <option value="fluid_property">Fluid property</option>
                    </select>
                </div>
                <div class="field">
                    <label for="l_unit">Unit</label>
                    <input type="text" id="l_unit" name="unit" value="ppm" required>
                </div>
                <div class="field">
                    <label for="l_direction">Direction</label>
                    <select id="l_direction" name="direction" required>
                        <option value="upper">Upper — flag when the value rises</option>
                        <option value="lower">Lower — flag when the value falls</option>
                        <option value="band">Band — flag outside a range</option>
                    </select>
                </div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="l_caution_max">Caution (upper)</label>
                    <input type="number" id="l_caution_max" name="caution_max" step="any">
                </div>
                <div class="field">
                    <label for="l_critical_max">Critical (upper)</label>
                    <input type="number" id="l_critical_max" name="critical_max" step="any">
                </div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="l_caution_min">Caution (lower)</label>
                    <input type="number" id="l_caution_min" name="caution_min" step="any">
                    <p class="hint">Use for TBN, breakdown voltage, RPVOT — anything where falling is bad.</p>
                </div>
                <div class="field">
                    <label for="l_critical_min">Critical (lower)</label>
                    <input type="number" id="l_critical_min" name="critical_min" step="any">
                </div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="l_source">Source</label>
                    <input type="text" id="l_source" name="source" placeholder="e.g. Cat SOS guidance, ASTM D7720">
                    <p class="hint">Printed on the report. Record where the number came from.</p>
                </div>
                <div class="field">
                    <label for="l_notes">Notes</label>
                    <input type="text" id="l_notes" name="notes">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save limit</button>
            </div>
            <p class="tiny muted mt-2 mb-0">
                Saving a parameter that already exists for the same application and scope updates it.
            </p>
        </form>
    </div>
</div>
