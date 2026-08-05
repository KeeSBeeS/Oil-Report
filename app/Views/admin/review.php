<?php
use App\Core\Csrf;
use App\Core\View;
use App\Services\ElementInfo;

/** @var array $report @var array $analysis */
$e = static fn($v): string => View::e($v);

$fmt = static function ($v): string {
    if ($v === null || $v === '') {
        return '—';
    }
    if (is_numeric($v)) {
        return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    }
    return (string) $v;
};

$findings = $analysis['findings'] ?? [];
$recs     = $analysis['recommendations'] ?? [];

// Always give the analyst one spare blank row of each.
$findings[] = ['heading' => '', 'detail' => ''];
$recs[]     = ['action' => '', 'priority' => 'routine'];

$flagged = [];
foreach (['wear_metals', 'contamination', 'fluid_properties'] as $group) {
    foreach (($analysis[$group] ?? []) as $row) {
        if (in_array($row['status'] ?? 'ok', ['caution', 'critical'], true)) {
            $flagged[] = $row;
        }
    }
}
?>

<div class="page-head">
    <div>
        <h1>Review report <span class="mono"><?= $e($report['report_no'] ?? ('#' . $report['id'])) ?></span></h1>
        <p class="sub">
            <?= $e($report['client_name']) ?>
            &middot; Unit <?= $e($report['tag'] ?? '—') ?>
            &middot; <?= $e(ElementInfo::applicationLabel((string) ($report['application'] ?? 'other'))) ?>
        </p>
    </div>
    <div class="page-actions">
        <a href="/samples/<?= (int) $report['sample_id'] ?>/file" class="btn" target="_blank" rel="noopener">
            Open source PDF
        </a>
        <a href="/reports/<?= (int) $report['id'] ?>" class="btn">View as client sees it</a>
    </div>
</div>

<div class="notice mb-2">
    <strong>Check the numbers against the source PDF before approving.</strong>
    Measured values were transcribed by the model and cannot be edited here — if a value is wrong,
    fix the source or re-run the analysis. The summary, findings and recommendations below are yours to edit.
</div>

<!-- ============ what was flagged ============ -->
<?php if (!empty($flagged)): ?>
    <div class="card">
        <div class="card-head">
            <h2>Flagged parameters</h2>
            <span class="tiny muted">Calculated from your limits table, not by the model</span>
        </div>
        <div class="table-wrap">
            <table class="data results">
                <thead>
                    <tr>
                        <th>Parameter</th>
                        <th class="num">Result</th>
                        <th class="num">Caution</th>
                        <th class="num">Critical</th>
                        <th>Status</th>
                        <th>Limit source</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($flagged as $row): ?>
                    <tr class="st-<?= $e($row['status']) ?>">
                        <td>
                            <strong><?= $e($row['label'] ?? $row['parameter']) ?></strong>
                            <span class="tiny muted"><?= $e($row['parameter']) ?></span>
                        </td>
                        <td class="num"><?= $e($fmt($row['value'] ?? null)) ?>
                            <span class="tiny muted"><?= $e($row['unit'] ?? '') ?></span></td>
                        <td class="num muted"><?= $e($fmt($row['caution_at'] ?? null)) ?></td>
                        <td class="num muted"><?= $e($fmt($row['critical_at'] ?? null)) ?></td>
                        <td><span class="badge badge--<?= $e($row['status']) ?>"><?= $e($row['status']) ?></span></td>
                        <td class="tiny muted"><?= $e($row['limit_source'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-success">
        No parameter exceeded its configured limit. Overall condition is
        <strong><?= $e($report['severity']) ?></strong>.
    </div>
<?php endif; ?>

<?php if (!empty($analysis['data_gaps'])): ?>
    <div class="alert alert-warning">
        <strong>Gaps in this analysis</strong>
        <ul class="mb-0 mt-1" style="padding-left:1.1rem;">
            <?php foreach ($analysis['data_gaps'] as $gap): ?>
                <li><?= $e($gap) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<!-- ============ the editable form ============ -->
<form method="post" action="/reports/<?= (int) $report['id'] ?>/review">
    <?= Csrf::field() ?>

    <div class="card">
        <div class="card-head"><h2>Application</h2></div>
        <div class="card-body">
            <div class="field" style="max-width:360px;">
                <label for="application">Application used for the limits</label>
                <select id="application" name="application">
                    <?php
                    $currentApp = (string) ($analysis['application'] ?? $report['application'] ?? 'other');
                    foreach (($applications ?? []) as $code => $label): ?>
                        <option value="<?= $e($code) ?>" <?= $currentApp === $code ? 'selected' : '' ?>>
                            <?= $e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="hint">
                    If the wrong application was chosen at upload, correct it here and tick the box
                    below before releasing. The measured values do not change &mdash; only the
                    limits they are judged against &mdash; so this costs no extra analysis.
                </p>
                <label class="checkbox">
                    <input type="checkbox" name="reevaluate" value="1">
                    <span><strong>Re-apply the limits</strong> for the selected application and
                          recalculate every status flag and the severity</span>
                </label>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>Overall condition</h2></div>
        <div class="card-body">
            <div class="field" style="max-width:280px;">
                <label for="severity">Severity rating</label>
                <select id="severity" name="severity">
                    <?php foreach (['normal','monitor','caution','critical'] as $s): ?>
                        <option value="<?= $s ?>" <?= $report['severity'] === $s ? 'selected' : '' ?>>
                            <?= ucfirst($s) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="hint">
                    This was calculated from your limits. Override only when you have a
                    specific reason, and record that reason in your notes below.
                </p>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>Summary</h2></div>
        <div class="card-body">
            <div class="field">
                <label for="summary">Analyst summary</label>
                <textarea id="summary" name="summary" rows="4"><?= $e($analysis['summary'] ?? '') ?></textarea>
                <p class="hint">Two to four sentences. This is the first thing the client reads.</p>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>Findings</h2>
            <button type="button" class="btn btn-sm" data-add-row="#findings-list">Add a finding</button>
        </div>
        <div class="card-body" id="findings-list">
            <?php foreach ($findings as $f): ?>
                <div class="finding-row">
                    <div class="field">
                        <label>Heading</label>
                        <input type="text" name="finding_heading[]" value="<?= $e($f['heading'] ?? '') ?>">
                    </div>
                    <div class="field">
                        <label>Detail</label>
                        <textarea name="finding_detail[]" rows="3"><?= $e($f['detail'] ?? '') ?></textarea>
                    </div>
                    <hr style="border:0;border-top:1px solid var(--line-soft);margin:0 0 1rem;">
                </div>
            <?php endforeach; ?>

            <div class="finding-row" data-row-template hidden>
                <div class="field">
                    <label>Heading</label>
                    <input type="text" name="finding_heading[]" disabled>
                </div>
                <div class="field">
                    <label>Detail</label>
                    <textarea name="finding_detail[]" rows="3" disabled></textarea>
                </div>
                <hr style="border:0;border-top:1px solid var(--line-soft);margin:0 0 1rem;">
            </div>

            <p class="tiny muted mb-0">Leave a row blank to drop it.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>Recommended actions</h2>
            <button type="button" class="btn btn-sm" data-add-row="#recs-list">Add an action</button>
        </div>
        <div class="card-body" id="recs-list">
            <?php foreach ($recs as $r): ?>
                <div class="rec-row">
                    <div class="grid-2">
                        <div class="field">
                            <label>Action</label>
                            <input type="text" name="rec_action[]" value="<?= $e($r['action'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label>Priority</label>
                            <select name="rec_priority[]">
                                <?php foreach (['immediate','high','routine','monitor'] as $p): ?>
                                    <option value="<?= $p ?>" <?= ($r['priority'] ?? 'routine') === $p ? 'selected' : '' ?>>
                                        <?= ucfirst($p) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="rec-row" data-row-template hidden>
                <div class="grid-2">
                    <div class="field">
                        <label>Action</label>
                        <input type="text" name="rec_action[]" disabled>
                    </div>
                    <div class="field">
                        <label>Priority</label>
                        <select name="rec_priority[]" disabled>
                            <?php foreach (['immediate','high','routine','monitor'] as $p): ?>
                                <option value="<?= $p ?>"><?= ucfirst($p) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="field mt-1">
                <label for="next_sample">Next sample</label>
                <input type="text" id="next_sample" name="next_sample"
                       value="<?= $e($analysis['next_sample'] ?? '') ?>"
                       placeholder="e.g. Resample at the next 250-hour service">
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>Internal notes</h2></div>
        <div class="card-body">
            <div class="field">
                <label for="analyst_notes">Analyst notes</label>
                <textarea id="analyst_notes" name="analyst_notes" rows="3"><?= $e($report['analyst_notes'] ?? '') ?></textarea>
                <p class="hint">
                    These appear on the released report. Use them to record a severity override
                    or anything the client should know that does not fit above.
                </p>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;">
                <button type="submit" name="action" value="save" class="btn">Save draft</button>
                <?php if (($report['status'] ?? '') !== 'released'): ?>
                    <button type="submit" name="action" value="approve" class="btn btn-primary">Approve</button>
                    <button type="submit" name="action" value="release" class="btn btn-accent">Approve and release</button>
                <?php else: ?>
                    <span class="badge badge--ok" style="align-self:center;">Released</span>
                <?php endif; ?>
                <a href="/reports" class="btn">Cancel</a>
            </div>
            <?php if (($report['status'] ?? '') === 'released'): ?>
                <p class="tiny muted mt-2 mb-0">
                    This report is already released. To change it, withdraw it from the report page first.
                </p>
            <?php endif; ?>
            <p class="tiny muted mt-2 mb-0">
                Approving records you as the reviewer. Releasing also makes the report
                visible to the client's own login.
            </p>
        </div>
    </div>
</form>
