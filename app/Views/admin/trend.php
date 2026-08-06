<?php use App\Core\View; use App\Services\ElementInfo;
/** @var array $asset @var array $history @var array $trend */
$e = static fn($v): string => View::e($v);

$fmt = static function ($v): string {
    if ($v === null || $v === '') {
        return '—';
    }
    return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
};

$groups = [
    'wear_metals'      => 'Wear metals',
    'contamination'    => 'Contamination',
    'fluid_properties' => 'Fluid condition',
    'cleanliness'      => 'Cleanliness (ISO 4406)',
    'additives'        => 'Additive elements',
];

// Parameters whose healthy direction is UP (limits are floors).
$floors = ['tbn', 'bdv_kv', 'rpvot_pct', 'ift_mn_m', 'flash_point', 'vi'];
?>

<div class="page-head">
    <div>
        <h1>Trend &mdash; <?= $e($asset['tag']) ?></h1>
        <p class="sub">
            <?= $e($asset['client_name']) ?>
            &nbsp;&middot;&nbsp; <?= $e(ElementInfo::applicationLabel((string) ($asset['application'] ?? 'other'))) ?>
            &nbsp;&middot;&nbsp; <?= count($trend['dates']) ?> analysed sample(s)
        </p>
    </div>
    <div class="page-actions">
        <a href="/units/<?= (int) $asset['id'] ?>/edit" class="btn">Edit unit</a>
        <a href="/units" class="btn">Back to units</a>
    </div>
</div>

<?php if (count($trend['dates']) < 2): ?>
    <div class="card">
        <div class="card-body">
            <p class="empty">
                A trend needs at least two analysed samples for this unit.
                <?= count($trend['dates']) === 1
                    ? 'There is one so far - upload the next sample to start trending.'
                    : 'No analysed samples yet.' ?>
            </p>
        </div>
    </div>
<?php else: ?>

    <!-- ---------- condition history ---------- -->
    <div class="card">
        <div class="card-head"><h2>Condition history</h2></div>
        <div class="card-body">
            <table class="table">
                <thead>
                    <tr><th>Sample</th><th>Condition</th><th>Report</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($trend['severities'] as $s): ?>
                    <tr>
                        <td><strong><?= $e($s['label']) ?></strong></td>
                        <td><span class="chip chip--<?= $e($s['severity']) ?>"><?= $e(strtoupper($s['severity'])) ?></span></td>
                        <td><?= $e($s['report_no'] ?? '—') ?></td>
                        <td class="actions">
                            <a href="/samples/<?= (int) $s['sample_id'] ?>" class="btn btn-sm">View sample</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ---------- per-parameter trend ---------- -->
    <?php foreach ($groups as $key => $heading):
        $rows = array_filter($trend['series'], static fn(array $s): bool => ($s['group'] ?? '') === $key);
        if ($rows === []) {
            continue;
        } ?>
        <div class="card">
            <div class="card-head"><h2><?= $e($heading) ?></h2></div>
            <div class="card-body">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Parameter</th>
                            <?php foreach ($trend['dates'] as $d): ?>
                                <th class="r"><?= $e($d) ?></th>
                            <?php endforeach; ?>
                            <th class="r">Change</th>
                            <th>Direction</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $param => $s):
                        $first = (float) $s['first'];
                        $last  = (float) $s['last'];
                        $delta = $last - $first;
                        $pct   = $first != 0.0 ? ($delta / abs($first)) * 100.0 : null;
                        $isFloor = in_array((string) $param, $floors, true);

                        // Flat inside +/-5% is noise, not a trend.
                        $flat = $first != 0.0 ? abs($delta) / abs($first) < 0.05 : $delta == 0.0;
                        if ($flat) {
                            $verdict = 'stable'; $arrow = '→'; $cls = 'dim';
                        } else {
                            $rising  = $delta > 0;
                            $bad     = $isFloor ? !$rising : $rising;
                            $verdict = $bad ? 'degrading' : 'improving';
                            $arrow   = $rising ? '▲' : '▼';
                            $cls     = $bad ? 'trend-bad' : 'trend-good';
                        }
                        ?>
                        <tr>
                            <td>
                                <strong><?= $e($s['label']) ?></strong>
                                <span class="sym"><?= $e($param) ?></span>
                                <?php if ($isFloor): ?>
                                    <span class="hint">(higher is better)</span>
                                <?php endif; ?>
                            </td>
                            <?php foreach ($trend['dates'] as $i => $d):
                                $p = $s['points'][$i] ?? null; ?>
                                <td class="r n <?= $p === null ? 'dim' : '' ?>">
                                    <?php if ($p === null): ?>
                                        <span title="Not reported for this sample">—</span>
                                    <?php else: ?>
                                        <span class="st-<?= $e($p['status']) ?>"><?= $e($fmt($p['value'])) ?></span>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <td class="r n <?= $e($cls) ?>">
                                <?= $delta > 0 ? '+' : '' ?><?= $e($fmt($delta)) ?>
                                <?php if ($pct !== null): ?>
                                    <span class="hint">(<?= $delta > 0 ? '+' : '' ?><?= $e($fmt($pct)) ?>%)</span>
                                <?php endif; ?>
                            </td>
                            <td class="<?= $e($cls) ?>">
                                <?= $arrow ?> <?= $e(ucfirst($verdict)) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="hint">
                    Change compares the oldest and newest reported value. A dash means the
                    laboratory did not report that parameter for that sample &mdash; it is not zero.
                    Movement inside &plusmn;5% is treated as stable rather than a trend.
                </p>
            </div>
        </div>
    <?php endforeach; ?>

<?php endif; ?>

<style>
    .trend-bad  { color: #b23124; font-weight: bold; }
    .trend-good { color: #2f7d4f; font-weight: bold; }
    .st-caution  { color: #b07206; font-weight: bold; }
    .st-critical { color: #b23124; font-weight: bold; }
</style>
