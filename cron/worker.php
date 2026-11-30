<?php
declare(strict_types=1);

/**
 * Queue worker. Run from DirectAdmin cron every minute. On the server it is
 * started by OAR_HOME/cron.php (see installer/stubs/cron.php.stub):
 *
 *   * * * * * /usr/local/bin/php /home/USER/oil-report/cron.php >> /home/USER/oil-report/shared/storage/logs/worker.log 2>&1
 *
 * In a development checkout it can be run directly:
 *
 *   php cron/worker.php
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

    // On the server (started by OAR_HOME/cron.php): look for a new version
    // once an hour, so administrators see "update available".
    if (defined('OAR_HOME') && time() - $startedAt < MAX_RUNTIME - 25) {
        try {
            \App\Updates\Updates::check()->runIfDue(3600);
        } catch (Throwable $e) {
            logLine('Update check failed: ' . $e->getMessage());
        }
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

    // ---- 1. extraction (skip if already done) ----
    if (trim((string) $sample['extracted_text']) === '') {
        $path = \App\Core\Config::get('paths.uploads') . '/' . $sample['stored_name'];

        $extractor = new PdfExtractor();
        $result    = $extractor->extract($path);

        if ($result['scanned']) {
            // Scanned PDF: no usable text layer. Claude reads the PDF itself (vision); OpenAI cannot.
            if (!\App\Services\Ai\AiSettings::make()->readsPdfs()) {
                throw new RuntimeException(
                    'This PDF has no readable text layer, so it appears to be a scan. '
                    . 'Upload a text-based PDF from the laboratory, or choose Claude under Settings → AI for reading lab reports, which reads scans.'
                );
            }
            $samples->saveExtraction($sampleId, '', 'vision', $result['pages']);
            $sample['extracted_text'] = '';
        } else {
            $samples->saveExtraction($sampleId, $result['text'], $result['method'], $result['pages']);
            $sample['extracted_text'] = $result['text'];
        }
    }

    // ---- 2. analysis ----
    $service = new AnalysisService();
    $out     = $service->analyse($sample);

    $requireReview = getSetting('require_review', '1') === '1';

    $reportId = $reports->upsert($sampleId, (int) $sample['client_id'], [
        'severity'       => $out['severity'],
        'analysis_json'  => json_encode($out['analysis'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        'ai_model'       => $out['model'],
        'prompt_version' => AnalysisService::PROMPT_VERSION,
        'raw_response'   => $out['raw'],
        'tokens_prompt'  => $out['usage']['prompt'],
        'tokens_output'  => $out['usage']['output'],
        'text_sha256'    => hash('sha256', (string) $sample['extracted_text']),
        'status'         => $requireReview ? 'pending_review' : 'approved',
    ]);

    $reports->assignReportNo($reportId);
    $samples->setStatus($sampleId, 'analysed');

    AuditService::log('report_generated', 'report', $reportId, 'severity=' . $out['severity']);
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
    if (!empty($report['pdf_path']) && basename((string) $report['pdf_path']) !== basename($path)) {
        @unlink(dirname($path) . '/' . basename((string) $report['pdf_path']));
    }

    $reports->setPdfPath((int) $report['id'], basename($path));
    AuditService::log('report_pdf_rendered', 'report', (int) $report['id']);
}

function getSetting(string $key, string $default = ''): string
{
    $row = Database::selectOne('SELECT value FROM settings WHERE key_name = ?', [$key]);
    return $row === null ? $default : (string) $row['value'];
}
