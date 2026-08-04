<?php
declare(strict_types=1);

/**
 * Queue worker. Run from DirectAdmin cron every minute:
 *
 *   * * * * * /usr/local/bin/php /home/USER/cron/worker.php >> /home/USER/storage/logs/worker.log 2>&1
 *
 * It self-limits to MAX_RUNTIME seconds so overlapping cron runs stay harmless,
 * and takes a file lock so only one instance processes jobs at a time.
 */

// Refuse to run over HTTP - this must never be web-reachable.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script runs from the command line only.\n");
}

require __DIR__ . '/../app/bootstrap.php';

use App\Core\Database;
use App\Core\RateLimiter;
use App\Repositories\ReportRepository;
use App\Repositories\SampleRepository;
use App\Services\AnalysisService;
use App\Services\AuditService;
use App\Services\JobQueue;
use App\Services\PdfExtractor;
use App\Services\ReportRenderer;

const MAX_RUNTIME    = 50;   // seconds - stay well inside the 60s cron cadence
const MAX_JOBS_PER_RUN = 5;

$startedAt = time();
$workerId  = gethostname() . ':' . getmypid();

// ---------------------------------------------------------------------
// Single-instance lock
// ---------------------------------------------------------------------
$lockFile = \App\Core\Config::get('paths.storage') . '/worker.lock';
$lock     = fopen($lockFile, 'c');

if ($lock === false) {
    fwrite(STDERR, "[" . date('c') . "] Could not open the lock file.\n");
    exit(1);
}
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    // Another worker is already running. Not an error.
    exit(0);
}

function logLine(string $message): void
{
    echo '[' . date('c') . '] ' . $message . PHP_EOL;
}

$processed = 0;

try {
    while (true) {
        if (time() - $startedAt >= MAX_RUNTIME) {
            break;
        }
        if ($processed >= MAX_JOBS_PER_RUN) {
            break;
        }

        $job = JobQueue::claim($workerId);
        if ($job === null) {
            break;
        }

        $jobId    = (int) $job['id'];
        $sampleId = (int) $job['sample_id'];

        logLine("Claimed job {$jobId} (sample {$sampleId}, type {$job['type']})");

        try {
            match ($job['type']) {
                'analyse'    => handleAnalyse($sampleId),
                'render_pdf' => handleRenderPdf($sampleId),
                default      => throw new RuntimeException('Unknown job type: ' . $job['type']),
            };

            JobQueue::complete($jobId);
            logLine("Completed job {$jobId}");
        } catch (Throwable $e) {
            $message = $e->getMessage();
            JobQueue::fail($jobId, $message);
            (new SampleRepository())->setStatus($sampleId, 'failed');
            logLine("FAILED job {$jobId}: {$message}");
            AuditService::log('job_failed', 'sample', $sampleId, $message);
        }

        $processed++;
    }

    // Housekeeping, roughly once an hour.
    if ((int) date('i') === 7) {
        JobQueue::prune();
        RateLimiter::prune();
        Database::execute('DELETE FROM password_resets WHERE expires_at < DATE_SUB(NOW(), INTERVAL 7 DAY)');
        logLine('Housekeeping done.');
    }
} catch (Throwable $e) {
    logLine('WORKER ERROR: ' . $e->getMessage());
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}

if ($processed > 0) {
    logLine("Run finished. {$processed} job(s) processed.");
}
exit(0);


// =====================================================================
// Handlers
// =====================================================================

/**
 * Extract text if needed, then run the analysis pipeline and store the report.
 */
function handleAnalyse(int $sampleId): void
{
    $samples = new SampleRepository();
    $reports = new ReportRepository();

    $sample = $samples->findForWorker($sampleId);
    if ($sample === null) {
        throw new RuntimeException('Sample no longer exists.');
    }

    $samples->setStatus($sampleId, 'processing');

    $path = \App\Core\Config::get('paths.uploads') . '/' . $sample['stored_name'];

    // ---- 1. text extraction (best effort, skip if already done) ----
    // We no longer reject a PDF that lacks a clean text layer. Graphical lab
    // reports and scans are handled downstream by sending the PDF itself to the
    // model. The text layer, when present, is stored for the audit panel and
    // used as a supporting hint during extraction.
    if (trim((string) $sample['extracted_text']) === '') {
        $extractor = new PdfExtractor();

        try {
            $result = $extractor->extract($path);
        } catch (\Throwable $e) {
            // A failed text pass must not block native-PDF analysis.
            error_log('Text extraction failed, continuing with native PDF: ' . $e->getMessage());
            $result = ['text' => '', 'method' => 'native_pdf', 'pages' => null, 'scanned' => true];
        }

        if ($result['scanned'] && !(bool) \App\Core\Config::get('openai.extract_pdf_native', true)) {
            // Only a hard failure when we have no way to read the PDF at all.
            throw new RuntimeException(
                'This PDF has no readable text layer and native-PDF extraction is '
                . 'disabled, so it cannot be analysed. Enable openai.extract_pdf_native '
                . 'or upload a text-based PDF from the laboratory.'
            );
        }

        $method = $result['scanned'] ? 'native_pdf' : $result['method'];
        $samples->saveExtraction($sampleId, $result['text'], $method, $result['pages']);
        $sample['extracted_text'] = $result['text'];
    }

    // ---- 2. analysis (sends the PDF itself to the model) ----
    $service = new AnalysisService();
    $out     = $service->analyse($sample, $path);

    // ---- 2b. compare against the previous sample for this unit ----
    // Stored with the report so the view and the PDF both show the movement
    // without recomputing, and so the comparison is frozen at release time.
    $comparison = null;

    if (!empty($sample['asset_id'])) {
        $previous = $samples->previousForAsset(
            (int) $sample['asset_id'],
            $sampleId,
            $sample['sample_date'] ?? null
        );

        if ($previous !== null) {
            $prevAnalysis = json_decode((string) $previous['analysis_json'], true);
            if (is_array($prevAnalysis)) {
                $deltas = \App\Services\TrendService::compare($out['analysis'], $prevAnalysis);
                if ($deltas !== []) {
                    $comparison = [
                        'source'             => 'previous_report',
                        'previous_sample_id' => (int) $previous['id'],
                        'previous_date'      => $previous['sample_date'] ?? null,
                        'previous_report_no' => $previous['report_no'] ?? null,
                        'previous_severity'  => $previous['severity'] ?? null,
                        'deltas'             => $deltas,
                        'summary'            => \App\Services\TrendService::summarise($deltas),
                    ];
                }
            }
        }
    }

    // No earlier report on file? Many lab PDFs already carry previous columns, so
    // fall back to the newest of those - a first upload can still show movement.
    if ($comparison === null && !empty($out['analysis']['pdf_history'][0])) {
        $inPdf  = $out['analysis']['pdf_history'][0];
        $deltas = \App\Services\TrendService::compare($out['analysis'], $inPdf);
        if ($deltas !== []) {
            $comparison = [
                'source'        => 'same_pdf',
                'previous_date' => $inPdf['sample_date'] ?? null,
                'deltas'        => $deltas,
                'summary'       => \App\Services\TrendService::summarise($deltas),
            ];
        }
    }

    if ($comparison !== null) {
        $out['analysis']['comparison'] = $comparison;
    }

    $requireReview = getSetting('require_review', '1') === '1';

    $reportId = $reports->upsert($sampleId, (int) $sample['client_id'], [
        'severity'       => $out['severity'],
        'analysis_json'  => json_encode($out['analysis'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        'ai_model'       => $out['model'],
        'prompt_version' => AnalysisService::PROMPT_VERSION,
        'raw_response'   => $out['raw'],
        'tokens_prompt'  => $out['usage']['prompt'],
        'tokens_output'  => $out['usage']['output'],
        'text_sha256'    => trim((string) $sample['extracted_text']) !== ''
            ? hash('sha256', (string) $sample['extracted_text'])
            : (is_readable($path) ? hash_file('sha256', $path) : hash('sha256', '')),
        'status'         => $requireReview ? 'pending_review' : 'approved',
    ]);

    $reports->assignReportNo($reportId);
    $samples->setStatus($sampleId, 'analysed');

    // The sample date usually comes from the PDF, not the upload form, so store
    // the extracted date on the sample when it was left blank. Trending and the
    // duplicate-date check below both rely on it.
    $extractedDate = normaliseDate($out['analysis']['sample']['sample_date'] ?? null);
    if ($extractedDate !== null) {
        $samples->setSampleDateIfEmpty($sampleId, $extractedDate);
        $sample['sample_date'] = $sample['sample_date'] ?: $extractedDate;
    }

    AuditService::log('report_generated', 'report', $reportId, 'severity=' . $out['severity']);

    // ---- 3. backfill older columns from a multi-date report ----
    // Many lab PDFs list several sample dates. When those dates are not already
    // on file for this unit, create a report for each so the unit can be trended
    // from a single upload. A date that already exists is skipped, so re-uploading
    // an overlapping report never duplicates history.
    if (!empty($sample['asset_id']) && !empty($out['analysis']['pdf_history'])) {
        backfillHistory($sample, $out, $extractedDate);
    }
}

/**
 * Create deterministic historical reports for the older sample columns found in
 * the same lab PDF. No model call and no cost: the values are already extracted,
 * and the limits are applied in code.
 */
function backfillHistory(array $sample, array $out, ?string $parentDate): void
{
    $samples = new SampleRepository();
    $reports = new ReportRepository();

    $assetId     = (int) $sample['asset_id'];
    $clientId    = (int) $sample['client_id'];
    $application = (string) ($sample['application'] ?? 'other');
    $model       = (string) ($out['model'] ?? '');

    $reEval  = new \App\Services\ReEvaluator();
    $created = 0;

    foreach ($out['analysis']['pdf_history'] as $entry) {
        $date = normaliseDate($entry['sample_date'] ?? null);

        // A column with no date cannot be trended or de-duplicated, and must not
        // collide with the primary sample, so skip it.
        if ($date === null || $date === $parentDate) {
            continue;
        }
        if ($samples->existsForAssetDate($assetId, $date)) {
            continue;   // already have this date for the unit
        }

        // Evaluate the historical readings against the same limits, in code.
        $reeval   = $reEval->forApplication($entry, $application, $clientId);
        $analysis = $reeval['analysis'];
        $analysis['generated_at'] = date('c');
        $analysis['sample']       = [
            'sample_date'   => $date,
            'lab_name'      => $sample['lab_name'] ?? null,
            'machine_hours' => $entry['machine_hours'] ?? null,
            'oil_hours'     => $entry['oil_hours'] ?? null,
        ];
        $analysis['historical']   = true;   // flag: derived from an older column
        $analysis['source']       = 'pdf_history';

        // Historical sample row. It shares the uploaded PDF file; a derived hash
        // keeps it distinct from the primary sample.
        $histSampleId = $samples->create([
            'client_id'       => $clientId,
            'asset_id'        => $assetId,
            'application'     => $sample['application'] ?? '',
            'component_label' => $sample['component_label'] ?? '',
            'uploaded_by'     => $sample['uploaded_by'] ?? null,
            'lab_name'        => $sample['lab_name'] ?? null,
            'lab_sample_no'   => null,
            'sample_date'     => $date,
            'received_date'   => null,
            'machine_hours'   => isset($entry['machine_hours']) && $entry['machine_hours'] !== null ? (string) $entry['machine_hours'] : '',
            'oil_hours'       => isset($entry['oil_hours']) && $entry['oil_hours'] !== null ? (string) $entry['oil_hours'] : '',
            'original_name'   => ($sample['original_name'] ?? 'report.pdf') . ' [' . $date . ']',
            'stored_name'     => $sample['stored_name'],
            'file_size'       => (int) ($sample['file_size'] ?? 0),
            'file_sha256'     => hash('sha256', ($sample['file_sha256'] ?? '') . '|' . $date),
            'status'          => 'analysed',
        ]);

        $histReportId = $reports->upsert($histSampleId, $clientId, [
            'severity'       => $reeval['severity'],
            'analysis_json'  => json_encode($analysis, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'ai_model'       => $model,
            'prompt_version' => AnalysisService::PROMPT_VERSION,
            'raw_response'   => 'Historical column read from the same laboratory report.',
            'tokens_prompt'  => 0,
            'tokens_output'  => 0,
            'text_sha256'    => hash('sha256', json_encode($entry)),
            // Deterministic backfill is approved but not released; staff see it in
            // the trend, and it is never auto-published to a client.
            'status'         => 'approved',
        ]);
        $reports->assignReportNo($histReportId);
        $created++;
    }

    if ($created > 0) {
        logLine("Backfilled {$created} historical sample(s) for unit {$assetId}.");
        AuditService::log('history_backfilled', 'sample', (int) $sample['id'], $created . ' sample(s)');
    }
}

/** Normalise a date to Y-m-d, accepting ISO or DD/MM/YYYY. Returns null if unusable. */
function normaliseDate(?string $raw): ?string
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }
    if (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $raw, $m)) {
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $raw : null;
    }
    if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $raw, $m)) {
        // Day-first, matching the South African lab reports.
        [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
    $ts = strtotime($raw);
    return $ts !== false ? date('Y-m-d', $ts) : null;
}

/** Render an approved report to a letterheaded PDF. */
function handleRenderPdf(int $sampleId): void
{
    $reports = new ReportRepository();
    $report  = $reports->findBySample($sampleId, null);

    if ($report === null) {
        throw new RuntimeException('No report exists for this sample.');
    }

    $renderer = new ReportRenderer();
    $path     = $renderer->toPdf($report);

    $reports->setPdfPath((int) $report['id'], basename($path));
    AuditService::log('report_pdf_rendered', 'report', (int) $report['id']);
}

function getSetting(string $key, string $default = ''): string
{
    $row = Database::selectOne('SELECT value FROM settings WHERE key_name = ?', [$key]);
    return $row === null ? $default : (string) $row['value'];
}
