<?php
use App\Core\View;
use App\Services\ElementInfo;

/**
 * The oil analysis report, laid out like the RapidX ViscoPen reports: the
 * letterhead across the top, a coloured result band, the sample and
 * laboratory facts in two columns, tables of measured values with the
 * assessment in colour, findings and what to do next, and the company's
 * details in the footer of every page ("Page n of m"). Pages after the
 * first start with a short "(continued)" header.
 *
 * Rendered by mPDF ($mpdf true: running header and footer) and in the
 * browser as the print view (footer once at the end).
 *
 * @var array   $report
 * @var array   $analysis
 * @var array   $settings
 * @var bool    $forPdf
 * @var bool    $mpdf
 * @var ?string $letterhead      company letterhead image (data URI)
 * @var ?array   $letterheadSize  [width, height] in mm, fitted to the page width and 32 mm high
 * @var ?string $logo            the client's logo, else their letterhead image (data URI)
 * @var ?array   $logoSize        [width, height] in mm, fitted to 45 x 14 mm
 * @var array   $company     letterhead values (ReportLetterhead::values)
 * @var string  $version
 */

$e = static fn ($v): string => View::e($v);

$severity = (string) ($report['severity'] ?? 'normal');
$meta     = $analysis['sample'] ?? [];
$number   = (string) ($report['report_no'] ?? ('#' . $report['id']));
$issued   = date('j F Y', strtotime((string) ($report['released_at'] ?? '') ?: 'now'));

// The ViscoPen report's looks: colour, background and label per result.
$band = [
    'normal'   => ['#1e8e4e', '#e5f4ec', 'Normal', 'No action required.'],
    'monitor'  => ['#1f6fd1', '#e6effb', 'Monitor', 'Keep an eye on this at the next sampling interval.'],
    'caution'  => ['#a86400', '#fbf0dc', 'Caution', 'Action recommended.'],
    'critical' => ['#c03030', '#fbe6e6', 'Critical', 'Immediate action required.'],
][$severity] ?? ['#5a6880', '#f6f8fb', ucfirst($severity), ''];

$assessment = [
    'ok'       => ['Within limits', 'ok'],
    'caution'  => ['Caution', 'warn'],
    'critical' => ['Critical', 'fail'],
    'no_limit' => ['No limit set', 'muted'],
];

$fmt = static function ($v): string {
    if ($v === null || $v === '') {
        return '—';
    }
    if (is_float($v) || is_int($v) || is_numeric($v)) {
        return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    }
    return (string) $v;
};

// How many measured values are outside their limits (shown in the band).
$counts = ['critical' => 0, 'caution' => 0, 'ok' => 0, 'no_limit' => 0];
foreach (['wear_metals', 'contamination', 'fluid_properties', 'additives'] as $group) {
    foreach ($analysis[$group] ?? [] as $row) {
        $status = (string) ($row['status'] ?? '');
        if (isset($counts[$status])) {
            $counts[$status]++;
        }
    }
}
$flagged = array_filter([
    $counts['critical'] ? $counts['critical'] . ' critical' : null,
    $counts['caution'] ? $counts['caution'] . ' caution' : null,
]);
// What the band says about the results. Never "within limits" for results that have no limits.
$resultsNote = match (true) {
    (bool) $flagged => implode(' · ', $flagged),
    $counts['ok'] > 0 && $counts['no_limit'] === 0 => 'All within limits',
    $counts['ok'] > 0 => $counts['ok'] . ' within limits · ' . $counts['no_limit'] . ' without limits',
    $counts['no_limit'] > 0 => 'No limits set',
    default => '',
};
if ($flagged && $counts['no_limit'] > 0) {
    $resultsNote .= ' · ' . $counts['no_limit'] . ' without limits';
}

$facts = static function (array $pairs) use ($e): void {
    echo '<table class="facts">';
    foreach ($pairs as [$label, $value]) {
        echo '<tr><td class="k">', $e($label), '</td><td class="v">', $e($value === '' || $value === null ? '—' : $value), '</td></tr>';
    }
    echo '</table>';
};

$values = static function (array $rows, string $heading) use ($e, $fmt, $assessment): void {
    if (empty($rows)) {
        return;
    }
    ?>
    <table class="grid">
        <thead>
            <tr><td colspan="6" class="cap"><?= $e($heading) ?></td></tr>
            <tr>
                <th width="27%">Parameter</th>
                <th width="14%" class="r">Result</th>
                <th width="11%" class="r">Caution</th>
                <th width="11%" class="r">Critical</th>
                <th width="22%">Probable source</th>
                <th width="15%">Assessment</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row):
            [$label, $tone] = $assessment[(string) ($row['status'] ?? 'ok')] ?? ['', 'muted'];
            // The element symbol after its name (Iron Fe), but not when it only repeats the name (Soot soot).
            $symbol = (string) ($row['parameter'] ?? '');
            $name = (string) ($row['label'] ?? $symbol);
            $showSymbol = $symbol !== '' && strcasecmp($symbol, $name) !== 0 && strlen($symbol) <= 4 && ctype_alpha($symbol); ?>
            <tr>
                <td class="b"><?= $e($name) ?><?php if ($showSymbol): ?> <span class="sym"><?= $e($symbol) ?></span><?php endif; ?></td>
                <td class="r n"><?= $e($fmt($row['value'] ?? null)) ?> <span class="unit"><?= $e($row['unit'] ?? '') ?></span></td>
                <td class="r n dim"><?= $e($fmt($row['caution_at'] ?? null)) ?></td>
                <td class="r n dim"><?= $e($fmt($row['critical_at'] ?? null)) ?></td>
                <td class="note"><?= $e($row['probable_source'] ?? ($row['limit_source'] ?? '')) ?></td>
                <td class="b <?= $e($tone) ?>"><?= $e($label) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
};

$footer = static function (bool $pageNumbers) use ($e, $company, $version, $number): void {
    // Tel · email · website, leaving out whichever is empty.
    $contact = array_filter([
        $company['report_phone'] !== '' ? 'Tel ' . $company['report_phone'] : '',
        $company['report_email'],
        $company['report_website'],
    ], static fn (string $part): bool => $part !== '');
    ?>
    <table class="footer">
        <tr><td colspan="2" class="company"><?= $e($company['report_company']) ?></td></tr>
        <?php if ($company['report_address'] !== ''): ?>
            <tr><td colspan="2" class="contact"><?= $e($company['report_address']) ?></td></tr>
        <?php endif; ?>
        <?php if ($contact): ?>
            <tr><td colspan="2" class="contact"><?= implode('&nbsp;&nbsp;·&nbsp;&nbsp;', array_map($e, $contact)) ?></td></tr>
        <?php endif; ?>
        <tr>
            <td class="small" width="58%"><?= $e($company['report_disclaimer']) ?></td>
            <td class="small r" width="42%">Oil Analysis <?= $e($version) ?>&nbsp;·&nbsp;Report <?= $e($number) ?>
                <?php if ($pageNumbers): ?><br>Page {PAGENO} of {nbpg}<?php endif; ?></td>
        </tr>
    </table>
    <?php
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Oil analysis report <?= $e($number) ?></title>
<style>
    /* The RapidX ViscoPen report's colours */
    body {
        font-family: "DejaVu Sans", Arial, Helvetica, sans-serif;
        font-size: 8.5pt;
        line-height: 1.35;
        color: #14223a;
        margin: 0;
    }
    table { border-collapse: collapse; }

    /* ---------- letterhead ---------- */
    .banner img { display: block; }
    .rule-navy { border-top: 1.6pt solid #0f2a55; margin-top: 2mm; height: 0; }
    .rule-blue { border-top: 0.6pt solid #1f6fd1; margin-top: 0.7mm; height: 0; }

    /* mPDF ignores descendant selectors on blocks inside table cells: one class each. */
    .title { width: 100%; margin-top: 7mm; }
    .title td { vertical-align: bottom; padding: 0; }
    .t-name { font-size: 17pt; font-weight: bold; color: #0f2a55; line-height: 1.15; }
    .t-for { font-size: 9pt; color: #5a6880; padding-top: 1mm; }
    td.t-no { font-size: 9pt; color: #5a6880; text-align: right; line-height: 1.5; }
    td.t-logo { text-align: right; padding-right: 4mm; }

    /* ---------- result band ---------- */
    .band { width: 100%; margin-top: 6mm; }
    .band td { vertical-align: middle; }
    .band .rail { width: 1.8mm; padding: 0; }
    .band .main { padding: 3.6mm 4.5mm; }
    .b-label { font-size: 18pt; font-weight: bold; line-height: 1.15; }
    .b-line { font-size: 9.5pt; color: #14223a; padding-top: 1.2mm; }
    .band .chips { padding: 3.6mm 4mm; text-align: right; font-size: 8.5pt; font-weight: bold; color: #5a6880; white-space: nowrap; }

    /* ---------- sections ---------- */
    .sec {
        font-size: 9pt;
        font-weight: bold;
        color: #0f2a55;
        text-transform: uppercase;
        margin: 7mm 0 2.2mm;
    }
    .cols { width: 100%; margin-top: 2mm; }
    .cols > tbody > tr > td, .cols td.col { vertical-align: top; padding: 0; }

    table.facts { width: 100%; }
    table.facts td { padding: 0.5mm 0 0.9mm; vertical-align: top; font-size: 8.5pt; }
    table.facts .k { color: #5a6880; width: 27mm; }
    table.facts .v { font-weight: bold; color: #14223a; }

    .summary { font-size: 9pt; line-height: 1.45; }
    .reason { font-size: 8pt; color: #5a6880; margin-top: 1.5mm; }

    /* ---------- tables ---------- */
    /* The heading is the table's first header row, so it never ends up alone at the bottom of a page and
       repeats when a table continues on the next page. */
    table.grid { width: 100%; margin-bottom: 1mm; page-break-inside: avoid; }
    table.grid td.cap {
        font-size: 8.5pt; font-weight: bold; color: #0f2a55;
        padding: 3.5mm 0 1.4mm; border-bottom: none;
    }
    table.grid th {
        background: #f6f8fb;
        color: #5a6880;
        font-size: 7.5pt;
        font-weight: bold;
        text-transform: uppercase;
        text-align: left;
        padding: 1.5mm 1.5mm;
    }
    table.grid td {
        padding: 1.6mm 1.5mm;
        border-bottom: 0.5pt solid #d9e1ec;
        font-size: 8.5pt;
        vertical-align: top;
    }
    table.grid .r { text-align: right; }
    table.grid .b { font-weight: bold; }
    table.grid .n { font-family: "DejaVu Sans Mono", monospace; white-space: nowrap; }
    table.grid .dim, table.grid .sym, table.grid .unit { color: #5a6880; }
    table.grid .sym, table.grid .unit { font-size: 7pt; font-weight: normal; }
    table.grid .note { font-size: 7.5pt; color: #5a6880; }
    .ok   { color: #1e8e4e; }
    .warn { color: #a86400; }
    .fail { color: #c03030; }
    .muted { color: #5a6880; }

    /* ---------- findings ---------- */
    table.list { width: 100%; }
    table.list td { padding: 0 0 1.6mm; vertical-align: top; font-size: 8.5pt; }
    table.list .mark { width: 4mm; }
    .next { font-size: 8.5pt; font-weight: bold; color: #0f2a55; margin: 2.5mm 0 1.2mm; }
    .about { font-size: 7.5pt; color: #5a6880; line-height: 1.4; }

    /* ---------- footer (every page) ---------- */
    table.footer { width: 100%; border-top: 0.8pt solid #d9e1ec; }
    table.footer td { padding: 0; vertical-align: top; }
    table.footer .company { font-size: 8.5pt; font-weight: bold; color: #0f2a55; padding-top: 2.4mm; }
    table.footer .contact { font-size: 8pt; color: #14223a; padding-top: 0.6mm; }
    table.footer .small { font-size: 7pt; color: #5a6880; padding-top: 1.6mm; line-height: 1.35; }
    table.footer .r { text-align: right; }

    /* ---------- continued pages ---------- */
    table.continued { width: 100%; }
    table.continued td { padding: 0 0 1.6mm; vertical-align: bottom; }
    td.c-name { font-size: 11pt; font-weight: bold; color: #0f2a55; }
    td.c-no { font-size: 9pt; color: #5a6880; text-align: right; }
    .c-rule { border-top: 1.2pt solid #0f2a55; height: 0; }

</style>
<?php if ($mpdf): ?>
<style>
    /* Page 1 starts with the letterhead near the top, like the ViscoPen report; later pages leave room for the
       "(continued)" header. */
    @page { margin-top: 22mm; header: html_continued; footer: html_footer; }
    @page :first { margin-top: 9mm; header: _blank; footer: html_footer; }
</style>
<?php endif; ?>
<?php if (!$mpdf): ?>
<style>
    /* ---------- print view in the browser (mPDF must not see these: it turns @media rules into blank pages) ---------- */
    .print-bar {
        background: #0f2a55; color: #fff; padding: 3mm 4mm; margin-bottom: 5mm;
        font-family: Arial, sans-serif; font-size: 9pt;
    }
    .print-bar a { color: #fff; text-decoration: underline; margin-left: 3mm; }
    .page { max-width: 182mm; margin: 0 auto; }
    .print-footer { margin-top: 9mm; }
    @media screen { body { background: #fff; padding: 6mm 4mm; } }
    @media print {
        @page { size: A4; margin: 9mm 14mm 14mm; }
        .print-bar { display: none; }
        body { padding: 0; }
    }
</style>
<?php endif; ?>
</head>
<body>

<?php if ($mpdf): ?>
    <htmlpageheader name="continued">
        <table class="continued">
            <tr>
                <td class="c-name">Oil analysis report (continued)</td>
                <td class="c-no">Report no. <?= $e($number) ?></td>
            </tr>
        </table>
        <div class="c-rule"></div>
    </htmlpageheader>
    <htmlpagefooter name="footer"><?php $footer(true); ?></htmlpagefooter>
<?php elseif (!$forPdf): ?>
    <div class="print-bar">
        Press Ctrl&nbsp;+&nbsp;P (or Cmd&nbsp;+&nbsp;P) to save this report as a PDF.
        <a href="/reports/<?= (int) $report['id'] ?>">Back to the report</a>
    </div>
<?php endif; ?>

<div class="page">

<!-- ================= letterhead ================= -->
<?php if ($letterhead): ?>
    <div class="banner"><img src="<?= $e($letterhead) ?>" alt=""<?php if ($letterheadSize): ?> style="width:<?= $letterheadSize[0] ?>mm;height:<?= $letterheadSize[1] ?>mm;"<?php endif; ?>></div>
<?php endif; ?>
<div class="rule-navy"></div>
<div class="rule-blue"></div>

<table class="title">
    <tr>
        <td>
            <div class="t-name">Oil analysis report</div>
            <div class="t-for"><?= $e($report['client_name'] ?? '') ?><?= !empty($report['tag']) ? ' · ' . $e($report['tag']) : '' ?></div>
        </td>
        <?php if ($logo): ?>
            <td class="t-logo" width="27%"><img src="<?= $e($logo) ?>" alt=""<?php if ($logoSize): ?> style="width:<?= $logoSize[0] ?>mm;height:<?= $logoSize[1] ?>mm;"<?php endif; ?>></td>
        <?php endif; ?>
        <td class="t-no" width="34%">Report no. <?= $e($number) ?><br>Issued <?= $e($issued) ?></td>
    </tr>
</table>

<!-- ================= result band ================= -->
<table class="band" style="background:<?= $e($band[1]) ?>;">
    <tr>
        <td class="rail" style="background:<?= $e($band[0]) ?>;"></td>
        <td class="main">
            <div class="b-label" style="color:<?= $e($band[0]) ?>;"><?= $e($band[2]) ?></div>
            <div class="b-line"><?= $e(trim($band[3] . ' ' . ($analysis['severity_reason'] ?? ''))) ?></div>
        </td>
        <td class="chips" width="30%">
            <?= $e($resultsNote) ?>
            <?php if (!empty($report['reviewer_name'])): ?><br>Reviewed by <?= $e($report['reviewer_name']) ?><?php endif; ?>
        </td>
    </tr>
</table>

<!-- ================= sample and laboratory ================= -->
<table class="cols">
    <tr>
        <td class="col" width="49%">
            <div class="sec">Sample</div>
            <?php $facts([
                ['Client', $report['client_name'] ?? ''],
                ['Unit / tag', $report['tag'] ?? ''],
                ['Equipment', trim(($report['manufacturer'] ?? '') . ' ' . ($report['model'] ?? ''))],
                ['Component', $report['component_type'] ?? ''],
                ['Application', ElementInfo::applicationLabel((string) ($report['application'] ?? 'other'))],
                ['Lubricant', trim(($report['oil_type'] ?? '') . ' ' . ($report['oil_grade'] ?? ''))],
            ]); ?>
        </td>
        <td width="2%"></td>
        <td class="col" width="49%">
            <div class="sec">Laboratory</div>
            <?php $facts([
                ['Laboratory', $meta['lab_name'] ?? ($report['lab_name'] ?? '')],
                ['Lab sample no.', $meta['sample_no'] ?? ($report['lab_sample_no'] ?? '')],
                ['Sampled on', $meta['sample_date'] ?? ($report['sample_date'] ?? '')],
                ['Machine hours', $fmt($meta['machine_hours'] ?? $report['machine_hours'] ?? null)],
                ['Oil hours', $fmt($meta['oil_hours'] ?? $report['oil_hours'] ?? null)],
                ['Oil changed', !empty($meta['oil_changed']) ? 'Yes' : 'No'],
            ]); ?>
        </td>
    </tr>
</table>

<!-- ================= summary ================= -->
<div class="sec">Analyst summary</div>
<div class="summary"><?= $e($analysis['summary'] ?? ($analysis['severity_reason'] ?? 'No summary was generated.')) ?></div>

<!-- ================= measured values ================= -->
<div class="sec">Measured values</div>
<?php
$values($analysis['wear_metals']      ?? [], 'Wear metals');
$values($analysis['contamination']    ?? [], 'Contamination');
$values($analysis['fluid_properties'] ?? [], 'Fluid condition');
$values($analysis['additives']        ?? [], 'Additive elements');
?>

<?php if (!empty($analysis['particle_count']['iso_code'])): ?>
    <table class="grid">
        <thead>
            <tr><td colspan="5" class="cap">Cleanliness</td></tr>
            <tr><th>Standard</th><th>ISO code</th><th class="r">&gt;4 µm</th><th class="r">&gt;6 µm</th><th class="r">&gt;14 µm</th></tr>
        </thead>
        <tbody>
            <tr>
                <td><?= $e($analysis['particle_count']['standard'] ?? 'ISO 4406:2021') ?></td>
                <td class="n b"><?= $e($analysis['particle_count']['iso_code']) ?></td>
                <td class="r n"><?= $e($fmt($analysis['particle_count']['c4'] ?? null)) ?></td>
                <td class="r n"><?= $e($fmt($analysis['particle_count']['c6'] ?? null)) ?></td>
                <td class="r n"><?= $e($fmt($analysis['particle_count']['c14'] ?? null)) ?></td>
            </tr>
        </tbody>
    </table>
<?php endif; ?>

<!-- ================= findings and what to do next ================= -->
<?php if (!empty($analysis['findings']) || !empty($analysis['recommendations']) || !empty($analysis['next_sample'])): ?>
    <div class="sec">Findings</div>
    <?php if (!empty($analysis['findings'])): ?>
        <table class="list">
            <?php foreach ($analysis['findings'] as $f): ?>
                <tr><td class="mark">•</td><td><strong><?= $e($f['heading'] ?? '') ?></strong><?= !empty($f['heading']) && !empty($f['detail']) ? ': ' : '' ?><?= $e($f['detail'] ?? '') ?></td></tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>

    <?php if (!empty($analysis['recommendations']) || !empty($analysis['next_sample'])): ?>
        <div class="next">What to do next</div>
        <table class="list">
            <?php foreach ($analysis['recommendations'] ?? [] as $r):
                $priority = (string) ($r['priority'] ?? 'routine');
                $tone = ['immediate' => 'fail', 'high' => 'warn', 'monitor' => 'muted', 'routine' => 'muted'][$priority] ?? 'muted'; ?>
                <tr><td class="mark">–</td><td><strong class="<?= $e($tone) ?>"><?= $e(ucfirst($priority)) ?>:</strong> <?= $e($r['action'] ?? '') ?></td></tr>
            <?php endforeach; ?>
            <?php if (!empty($analysis['next_sample'])): ?>
                <tr><td class="mark">–</td><td><strong>Next sample:</strong> <?= $e($analysis['next_sample']) ?></td></tr>
            <?php endif; ?>
        </table>
    <?php endif; ?>
<?php endif; ?>

<?php if (!empty($report['analyst_notes'])): ?>
    <div class="sec">Analyst notes</div>
    <div class="summary"><?= nl2br($e($report['analyst_notes'])) ?></div>
<?php endif; ?>

<?php if (!empty($analysis['data_gaps'])): ?>
    <div class="sec">Limitations of this analysis</div>
    <table class="list">
        <?php foreach ($analysis['data_gaps'] as $gap): ?>
            <tr><td class="mark">•</td><td><?= $e($gap) ?></td></tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>

<!-- ================= review ================= -->
<div class="sec">Review</div>
<table class="cols">
    <tr>
        <td class="col" width="49%"><?php $facts([
            ['Reviewed by', $report['reviewer_name'] ?? ''],
            ['Reviewed on', !empty($report['reviewed_at']) ? date('j F Y', strtotime((string) $report['reviewed_at'])) : ''],
        ]); ?></td>
        <td width="2%"></td>
        <td class="col" width="49%"><?php $facts([
            ['Released on', !empty($report['released_at']) ? date('j F Y', strtotime((string) $report['released_at'])) : 'Not released yet'],
            ['Report no.', $number],
        ]); ?></td>
    </tr>
</table>

<div class="sec">About this report</div>
<div class="about">
    Results were transcribed from the laboratory report supplied for this sample and compared against the
    condemning limits configured for this application. The assessments and the overall result are calculated
    from those limits, not estimated. The written interpretation was drafted with AI assistance and reviewed by
    the analyst named above before release. Limits should be derived from your own fleet history or the
    equipment manufacturer's guidance in line with ASTM D7720; generic limits are a starting point only.
    Oil analysis indicates trends and probable conditions. It does not replace physical inspection, and no single
    sample should be the sole basis for a major maintenance decision. Where a critical condition is reported,
    confirm by resampling before committing to a significant repair.
</div>

<?php if (!$mpdf): ?>
    <div class="print-footer"><?php $footer(false); ?></div>
<?php endif; ?>

</div>
</body>
</html>
