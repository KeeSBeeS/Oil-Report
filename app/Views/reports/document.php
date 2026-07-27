<?php
use App\Core\View;
use App\Services\ElementInfo;

/**
 * @var array   $report
 * @var array   $analysis
 * @var array   $settings
 * @var bool    $forPdf
 * @var ?string $letterhead
 * @var ?string $logo
 */

$e = static fn($v): string => View::e($v);

$severity = (string) ($report['severity'] ?? 'normal');
$meta     = $analysis['sample'] ?? [];

$severityCopy = [
    'normal'   => 'No action required',
    'monitor'  => 'Monitor at next interval',
    'caution'  => 'Action recommended',
    'critical' => 'Immediate action required',
];

$fmt = static function ($v): string {
    if ($v === null || $v === '') {
        return '—';
    }
    if (is_float($v) || is_int($v)) {
        return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    }
    return (string) $v;
};

$section = static function (array $rows, string $heading) use ($e, $fmt): void {
    if (empty($rows)) {
        return;
    }
    ?>
    <h3 class="sec"><?= $e($heading) ?></h3>
    <table class="grid">
        <thead>
            <tr>
                <th>Parameter</th>
                <th class="r">Result</th>
                <th class="r">Caution</th>
                <th class="r">Critical</th>
                <th>Status</th>
                <th>Probable source / note</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr class="st-<?= $e($row['status'] ?? 'ok') ?>">
                <td><strong><?= $e($row['label'] ?? $row['parameter']) ?></strong>
                    <span class="sym"><?= $e($row['parameter']) ?></span></td>
                <td class="r n"><?= $e($fmt($row['value'] ?? null)) ?>
                    <span class="unit"><?= $e($row['unit'] ?? '') ?></span></td>
                <td class="r n dim"><?= $e($fmt($row['caution_at'] ?? null)) ?></td>
                <td class="r n dim"><?= $e($fmt($row['critical_at'] ?? null)) ?></td>
                <td><span class="chip chip--<?= $e($row['status'] ?? 'ok') ?>">
                    <?= $e(str_replace('_', ' ', (string) ($row['status'] ?? 'ok'))) ?></span></td>
                <td class="note"><?= $e($row['probable_source'] ?? ($row['limit_source'] ?? '')) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Oil Analysis Report <?= $e($report['report_no'] ?? '') ?></title>
<style>
<?php if (!$forPdf): ?>
    /* Browser Print view only. mPDF/Dompdf get their margins from the engine
       (see ReportRenderer); an @page margin rule here makes mPDF mis-compute the
       content height and emit thousands of blank pages. */
    @page { size: A4; margin: 18mm 14mm 20mm; }
<?php endif; ?>

    body {
        font-family: "DejaVu Sans", Arial, Helvetica, sans-serif;
        font-size: 9pt;
        line-height: 1.45;
        color: #16202b;
        margin: 0;
    }

    /* ---------- letterhead ---------- */
    .letterhead { width: 100%; margin-bottom: 6mm; }
    .letterhead img { width: 100%; height: auto; display: block; }

    .head {
        width: 100%;
        border-bottom: 1.2pt solid #16202b;
        padding-bottom: 3mm;
        margin-bottom: 5mm;
    }
    .head td { vertical-align: bottom; }
    .head .logo img { max-height: 52px; max-width: 190px; }
    .company-name { font-size: 13pt; font-weight: bold; letter-spacing: -0.2pt; }
    .company-line { font-size: 7.5pt; color: #5b6b7c; }
    .doc-title {
        font-size: 11.5pt;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 0.6pt;
    }
    .doc-no { font-size: 8pt; color: #5b6b7c; }

    /* ---------- verdict banner ---------- */
    .verdict {
        width: 100%;
        border: 0.8pt solid;
        padding: 3mm 4mm;
        margin-bottom: 5mm;
    }
    .verdict .label {
        font-size: 7pt;
        text-transform: uppercase;
        letter-spacing: 0.8pt;
        font-weight: bold;
    }
    .verdict .rating { font-size: 14pt; font-weight: bold; letter-spacing: -0.3pt; }
    .verdict .action { font-size: 8.5pt; }

    .v-normal   { border-color: #c3e2cf; background: #eaf5ee; }
    .v-monitor  { border-color: #c6d6ec; background: #eaf0f8; }
    .v-caution  { border-color: #ecd6a5; background: #fdf3e0; }
    .v-critical { border-color: #eec4bf; background: #fbecea; }
    .v-normal   .rating, .v-normal   .label { color: #2f7d4f; }
    .v-monitor  .rating, .v-monitor  .label { color: #4a6fa5; }
    .v-caution  .rating, .v-caution  .label { color: #b07206; }
    .v-critical .rating, .v-critical .label { color: #b23124; }

    /* ---------- metadata block ---------- */
    .meta { width: 100%; border-collapse: collapse; margin-bottom: 5mm; }
    .meta td {
        border: 0.4pt solid #d5dce4;
        padding: 1.6mm 2.4mm;
        font-size: 8pt;
        vertical-align: top;
    }
    .meta .k {
        background: #f6f8fa;
        color: #5b6b7c;
        font-size: 6.8pt;
        text-transform: uppercase;
        letter-spacing: 0.4pt;
        font-weight: bold;
        width: 15%;
        white-space: nowrap;
    }
    .meta .v { width: 18%; font-weight: bold; }

    /* ---------- section headings ---------- */
    h2.block {
        font-size: 9pt;
        text-transform: uppercase;
        letter-spacing: 0.7pt;
        border-bottom: 0.8pt solid #16202b;
        padding-bottom: 1.2mm;
        margin: 6mm 0 2.5mm;
    }
    h3.sec {
        font-size: 8.5pt;
        font-weight: bold;
        margin: 4mm 0 1.5mm;
        color: #2c3b4a;
    }

    /* ---------- results tables ---------- */
    table.grid { width: 100%; border-collapse: collapse; margin-bottom: 3mm; }
    table.grid th {
        background: #f6f8fa;
        border: 0.4pt solid #d5dce4;
        padding: 1.4mm 2mm;
        font-size: 6.8pt;
        text-transform: uppercase;
        letter-spacing: 0.4pt;
        text-align: left;
        color: #5b6b7c;
    }
    table.grid td {
        border: 0.4pt solid #d5dce4;
        padding: 1.4mm 2mm;
        font-size: 8pt;
    }
    table.grid .r { text-align: right; }
    table.grid .n { font-family: "DejaVu Sans Mono", monospace; white-space: nowrap; }
    table.grid .dim { color: #7d8b9a; }
    table.grid .sym { color: #7d8b9a; font-size: 7pt; }
    table.grid .unit { color: #7d8b9a; font-size: 7pt; }
    table.grid .note { font-size: 7.2pt; color: #5b6b7c; }

    tr.st-caution  td { background: #fdf3e0; }
    tr.st-critical td { background: #fbecea; }

    .chip {
        font-size: 6.8pt;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 0.3pt;
        padding: 0.4mm 1.4mm;
        border: 0.4pt solid;
    }
    .chip--ok       { color: #2f7d4f; border-color: #c3e2cf; background: #eaf5ee; }
    .chip--caution  { color: #b07206; border-color: #ecd6a5; background: #fdf3e0; }
    .chip--critical { color: #b23124; border-color: #eec4bf; background: #fbecea; }
    .chip--no_limit { color: #7d8b9a; border-color: #d5dce4; background: #f6f8fa; }

    /* ---------- narrative ---------- */
    .summary {
        border-left: 2pt solid #c8791a;
        padding: 2mm 0 2mm 4mm;
        font-size: 9pt;
        margin-bottom: 4mm;
    }
    .finding { margin-bottom: 2.5mm; }
    .finding .h { font-weight: bold; font-size: 8.5pt; }
    .finding .d { font-size: 8.2pt; color: #2c3b4a; }

    table.recs { width: 100%; border-collapse: collapse; }
    table.recs td {
        border-bottom: 0.4pt solid #e8edf2;
        padding: 1.8mm 2mm 1.8mm 0;
        font-size: 8.2pt;
        vertical-align: top;
    }
    table.recs .p { width: 22mm; }
    .prio {
        font-size: 6.8pt;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 0.3pt;
        padding: 0.4mm 1.4mm;
        border: 0.4pt solid;
        white-space: nowrap;
    }
    .prio--immediate { color: #b23124; border-color: #eec4bf; background: #fbecea; }
    .prio--high      { color: #b07206; border-color: #ecd6a5; background: #fdf3e0; }
    .prio--routine   { color: #5b6b7c; border-color: #d5dce4; background: #f6f8fa; }
    .prio--monitor   { color: #4a6fa5; border-color: #c6d6ec; background: #eaf0f8; }

    /* ---------- footer ---------- */
    .disclaimer {
        margin-top: 7mm;
        padding-top: 2.5mm;
        border-top: 0.4pt solid #d5dce4;
        font-size: 6.8pt;
        color: #5b6b7c;
        line-height: 1.4;
    }
    .sig {
        margin-top: 6mm;
        width: 100%;
    }
    .sig td { font-size: 7.5pt; padding-top: 1mm; vertical-align: bottom; }
    .sig .line { border-bottom: 0.5pt solid #16202b; height: 9mm; width: 55mm; }
    .sig .cap { color: #5b6b7c; font-size: 6.8pt; text-transform: uppercase; letter-spacing: 0.4pt; }

    .gaps {
        background: #f6f8fa;
        border: 0.4pt solid #d5dce4;
        padding: 2.5mm 3mm;
        font-size: 7.5pt;
        color: #5b6b7c;
        margin-top: 4mm;
    }
    .gaps ul { margin: 1mm 0 0; padding-left: 4mm; }

    .print-bar {
        background: #16202b; color: #fff; padding: 3mm 4mm; margin-bottom: 5mm;
        font-family: Arial, sans-serif; font-size: 9pt;
    }
    .print-bar a { color: #fff; text-decoration: underline; margin-left: 3mm; }
    @media print { .print-bar { display: none; } }
</style>
</head>
<body>

<?php if (!$forPdf): ?>
    <div class="print-bar">
        Press Ctrl&nbsp;+&nbsp;P (or Cmd&nbsp;+&nbsp;P) to save this report as a PDF.
        <a href="/reports/<?= (int) $report['id'] ?>">Back to the report</a>
    </div>
<?php endif; ?>

<?php if ($letterhead): ?>
    <div class="letterhead"><img src="<?= $e($letterhead) ?>" alt=""></div>
<?php endif; ?>

<table class="head">
    <tr>
        <td class="logo" width="55%">
            <?php if ($logo): ?>
                <img src="<?= $e($logo) ?>" alt="">
            <?php else: ?>
                <div class="company-name"><?= $e($settings['company_name'] ?? 'Oil Analysis Services') ?></div>
                <div class="company-line">
                    <?= $e($settings['company_email'] ?? '') ?>
                    <?php if (!empty($settings['company_phone'])): ?>
                        &nbsp;&middot;&nbsp;<?= $e($settings['company_phone']) ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </td>
        <td align="right" width="45%">
            <div class="doc-title">Used Oil Analysis Report</div>
            <div class="doc-no">
                Report <?= $e($report['report_no'] ?? ('#' . $report['id'])) ?>
                &nbsp;&middot;&nbsp; Issued <?= $e(date('j F Y')) ?>
            </div>
        </td>
    </tr>
</table>

<!-- ================= verdict ================= -->
<table class="verdict v-<?= $e($severity) ?>">
    <tr>
        <td width="30%">
            <div class="label">Overall condition</div>
            <div class="rating"><?= $e(strtoupper($severity)) ?></div>
        </td>
        <td width="70%">
            <div class="label">Recommended response</div>
            <div class="action"><?= $e($severityCopy[$severity] ?? '') ?></div>
        </td>
    </tr>
</table>

<!-- ================= metadata ================= -->
<table class="meta">
    <tr>
        <td class="k">Client</td>
        <td class="v"><?= $e($report['client_name'] ?? '') ?></td>
        <td class="k">Unit / tag</td>
        <td class="v"><?= $e($report['tag'] ?? '—') ?></td>
        <td class="k">Application</td>
        <td class="v"><?= $e(ElementInfo::applicationLabel((string) ($report['application'] ?? 'other'))) ?></td>
    </tr>
    <tr>
        <td class="k">Equipment</td>
        <td class="v"><?= $e(trim(($report['manufacturer'] ?? '') . ' ' . ($report['model'] ?? '')) ?: '—') ?></td>
        <td class="k">Component</td>
        <td class="v"><?= $e($report['component_type'] ?? '—') ?></td>
        <td class="k">Lubricant</td>
        <td class="v"><?= $e(trim(($report['oil_type'] ?? '') . ' ' . ($report['oil_grade'] ?? '')) ?: '—') ?></td>
    </tr>
    <tr>
        <td class="k">Laboratory</td>
        <td class="v"><?= $e($meta['lab_name'] ?? ($report['lab_name'] ?? '—')) ?></td>
        <td class="k">Lab sample no.</td>
        <td class="v"><?= $e($meta['sample_no'] ?? ($report['lab_sample_no'] ?? '—')) ?></td>
        <td class="k">Sampled on</td>
        <td class="v"><?= $e($meta['sample_date'] ?? ($report['sample_date'] ?? '—')) ?></td>
    </tr>
    <tr>
        <td class="k">Machine hours</td>
        <td class="v"><?= $e($fmt($meta['machine_hours'] ?? $report['machine_hours'] ?? null)) ?></td>
        <td class="k">Oil hours</td>
        <td class="v"><?= $e($fmt($meta['oil_hours'] ?? $report['oil_hours'] ?? null)) ?></td>
        <td class="k">Oil changed</td>
        <td class="v"><?= !empty($meta['oil_changed']) ? 'Yes' : 'No' ?></td>
    </tr>
</table>

<!-- ================= summary ================= -->
<h2 class="block">Analyst summary</h2>
<div class="summary"><?= $e($analysis['summary'] ?? ($analysis['severity_reason'] ?? 'No summary was generated.')) ?></div>

<?php if (!empty($analysis['severity_reason'])): ?>
    <p style="font-size:7.5pt;color:#5b6b7c;margin:0 0 3mm;">
        <?= $e($analysis['severity_reason']) ?>
    </p>
<?php endif; ?>

<!-- ================= results ================= -->
<h2 class="block">Laboratory results</h2>

<?php
$section($analysis['wear_metals']      ?? [], 'Wear metals');
$section($analysis['contamination']    ?? [], 'Contamination');
$section($analysis['fluid_properties'] ?? [], 'Fluid condition');
$section($analysis['additives']        ?? [], 'Additive elements');
?>

<?php if (!empty($analysis['particle_count']['iso_code'])): ?>
    <h3 class="sec">Cleanliness</h3>
    <table class="grid">
        <thead>
            <tr><th>Standard</th><th>ISO code</th><th class="r">&gt;4 µm</th><th class="r">&gt;6 µm</th><th class="r">&gt;14 µm</th></tr>
        </thead>
        <tbody>
            <tr>
                <td><?= $e($analysis['particle_count']['standard'] ?? 'ISO 4406:2021') ?></td>
                <td class="n"><strong><?= $e($analysis['particle_count']['iso_code']) ?></strong></td>
                <td class="r n"><?= $e($fmt($analysis['particle_count']['c4'] ?? null)) ?></td>
                <td class="r n"><?= $e($fmt($analysis['particle_count']['c6'] ?? null)) ?></td>
                <td class="r n"><?= $e($fmt($analysis['particle_count']['c14'] ?? null)) ?></td>
            </tr>
        </tbody>
    </table>
<?php endif; ?>

<!-- ================= findings ================= -->
<?php if (!empty($analysis['findings'])): ?>
    <h2 class="block">Findings</h2>
    <?php foreach ($analysis['findings'] as $f): ?>
        <div class="finding">
            <div class="h"><?= $e($f['heading'] ?? '') ?></div>
            <div class="d"><?= $e($f['detail'] ?? '') ?></div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<!-- ================= recommendations ================= -->
<?php if (!empty($analysis['recommendations'])): ?>
    <h2 class="block">Recommended actions</h2>
    <table class="recs">
        <?php foreach ($analysis['recommendations'] as $r): ?>
            <tr>
                <td class="p">
                    <span class="prio prio--<?= $e($r['priority'] ?? 'routine') ?>">
                        <?= $e($r['priority'] ?? 'routine') ?>
                    </span>
                </td>
                <td><?= $e($r['action'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>

<?php if (!empty($analysis['next_sample'])): ?>
    <p style="margin-top:3mm;font-size:8.5pt;">
        <strong>Next sample:</strong> <?= $e($analysis['next_sample']) ?>
    </p>
<?php endif; ?>

<?php if (!empty($report['analyst_notes'])): ?>
    <h2 class="block">Analyst notes</h2>
    <p style="font-size:8.5pt;"><?= nl2br($e($report['analyst_notes'])) ?></p>
<?php endif; ?>

<!-- ================= data gaps ================= -->
<?php if (!empty($analysis['data_gaps'])): ?>
    <div class="gaps">
        <strong>Limitations of this analysis</strong>
        <ul>
            <?php foreach ($analysis['data_gaps'] as $gap): ?>
                <li><?= $e($gap) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<!-- ================= signature ================= -->
<table class="sig">
    <tr>
        <td width="50%">
            <div class="line"></div>
            <div class="cap">Reviewed by</div>
            <div><?= $e($report['reviewer_name'] ?? '') ?></div>
        </td>
        <td width="50%">
            <div class="line"></div>
            <div class="cap">Date</div>
            <div><?= $report['reviewed_at'] ? $e(date('j F Y', strtotime((string) $report['reviewed_at']))) : '' ?></div>
        </td>
    </tr>
</table>

<div class="disclaimer">
    <strong>How to read this report.</strong>
    Results were transcribed from the laboratory report supplied for this sample and compared
    against the condemning limits configured for this application. Status flags and the overall
    condition rating are calculated from those limits, not estimated. The written interpretation
    was drafted with AI assistance and reviewed by the analyst named above before release.
    Limits should be derived from your own fleet history or the equipment manufacturer's
    guidance in line with ASTM D7720; generic limits are a starting point only.
    Oil analysis indicates trends and probable conditions. It does not replace physical
    inspection, and no single sample should be the sole basis for a major maintenance decision.
    Where a critical condition is reported, confirm by resampling before committing to a
    significant repair.
</div>

</body>
</html>
