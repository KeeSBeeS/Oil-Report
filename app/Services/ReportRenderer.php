<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Version;
use App\Core\View;
use RuntimeException;

/**
 * Turns a report into a PDF on the report letterhead, laid out like the
 * RapidX ViscoPen reports (app/Views/reports/document.php, letterhead and
 * footer details from ReportLetterhead).
 *
 * Engine preference:
 *   1. mPDF   - running "(continued)" header and footer with "Page n of m"
 *   2. Dompdf - workable fallback (footer once, at the end)
 *   3. neither installed -> the HTML print view stays available, which the
 *      user can print to PDF from the browser. The app never hard-fails here.
 */
final class ReportRenderer
{
    /**
     * Part of every cached PDF's name: change it when the layout changes, so
     * reports rendered with an older layout are made again.
     */
    public const LAYOUT = 'v3';

    /** @var array<string, string>|null */
    private ?array $settings = null;

    /** Build the printable HTML for a report. */
    public function html(array $report, bool $forPdf = false, bool $mpdf = false): string
    {
        $analysis = json_decode((string) $report['analysis_json'], true);
        if (!is_array($analysis)) {
            $analysis = [];
        }

        $settings = $this->settings();

        return View::renderBare('reports/document', [
            'report'     => $report,
            'analysis'   => $analysis,
            'settings'   => $settings,
            'forPdf'     => $forPdf,
            'mpdf'       => $mpdf,
            // The letterhead fits the page width and at most 32 mm of height; the client's image
            // (logo, else their letterhead) fits 45 x 14 mm next to the title.
            'letterhead'     => ReportLetterhead::dataUri($banner = ReportLetterhead::image($settings)),
            'letterheadSize' => ReportLetterhead::fit($banner, 182, 32),
            'logo'           => ReportLetterhead::dataUri($client = $this->clientImage($report)),
            'logoSize'       => ReportLetterhead::fit($client, 45, 14),
            'company'    => ReportLetterhead::values($settings),
            'version'    => Version::current(),
        ]);
    }

    /**
     * The file name a report's PDF is kept under. It changes whenever the
     * report, the letterhead or the layout changes, so a cached PDF is only
     * served while it is still what would be rendered now.
     */
    public function fileName(array $report): string
    {
        $fingerprint = substr(sha1(implode('|', [
            self::LAYOUT,
            ReportLetterhead::fingerprint($this->settings()),
            (string) ($report['logo_path'] ?? ''),
            (string) ($report['letterhead_path'] ?? ''),
            (string) ($report['updated_at'] ?? ''),
            (string) ($report['status'] ?? ''),
            Version::current(),
        ])), 0, 10);

        return sprintf(
            '%s-%d-%s.pdf',
            preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($report['report_no'] ?? 'report')),
            (int) $report['id'],
            $fingerprint
        );
    }

    /**
     * Render to PDF on disk.
     * @return string absolute path to the written PDF
     */
    public function toPdf(array $report): string
    {
        $dir = (string) Config::get('paths.reports');
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('The reports folder is not available.');
        }
        $path = $dir . '/' . $this->fileName($report);

        if (class_exists(\Mpdf\Mpdf::class)) {
            file_put_contents($path, $this->pdfBytes($report));
        } elseif (class_exists(\Dompdf\Dompdf::class)) {
            $this->renderWithDompdf($this->html($report, true), $path);
        } else {
            throw new RuntimeException(
                'No PDF engine is installed. Run "composer install" on the server, '
                . 'or use the Print view to save the report as a PDF from your browser.'
            );
        }

        @chmod($path, 0640);
        return $path;
    }

    /** The PDF made with mPDF, as bytes. */
    public function pdfBytes(array $report): string
    {
        $tmp = (string) Config::get('paths.storage') . '/mpdf-tmp';
        if (!is_dir($tmp)) {
            @mkdir($tmp, 0750, true);
        }
        // The letterhead is embedded as a data URI; large images can exceed PCRE's default backtrack limit.
        @ini_set('pcre.backtrack_limit', '5000000');

        // Page 1 starts with the letterhead near the top; later pages leave room
        // for the "(continued)" header. Every page leaves room for the footer.
        $mpdf = new \Mpdf\Mpdf([
            'mode'          => 'utf-8',
            'format'        => 'A4',
            'default_font'  => 'dejavusans',
            'margin_left'   => 14,
            'margin_right'  => 14,
            'margin_top'    => 22,
            'margin_bottom' => 34,
            'margin_header' => 10,
            'margin_footer' => 8,
            'tempDir'       => $tmp,
        ]);
        $mpdf->SetTitle('Oil analysis report ' . ($report['report_no'] ?? ''));
        $mpdf->SetAuthor(ReportLetterhead::values($this->settings())['report_company']);
        $mpdf->SetCreator('Oil Analysis ' . Version::current());

        $mpdf->WriteHTML($this->html($report, true, true));

        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    private function renderWithDompdf(string $html, string $path): void
    {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $output = $dompdf->output();
        if ($output === null || file_put_contents($path, $output) === false) {
            throw new RuntimeException('The PDF could not be written to disk.');
        }
    }

    /** The client's logo, else their letterhead image (both stored in paths.letterhead). */
    private function clientImage(array $report): ?string
    {
        return ReportLetterhead::clientImage($report['logo_path'] ?? null, $report['letterhead_path'] ?? null);
    }

    /** @return array<string,string> */
    private function settings(): array
    {
        if ($this->settings === null) {
            $this->settings = [];
            foreach (Database::select('SELECT key_name, value FROM settings') as $r) {
                $this->settings[(string) $r['key_name']] = (string) $r['value'];
            }
        }
        return $this->settings;
    }

    /**
     * A made-up report for Settings → Report letterhead → Preview, so the
     * letterhead can be checked before any real report exists.
     */
    public static function sampleReport(): array
    {
        $row = static fn (string $symbol, string $label, $value, string $unit, $caution, $critical, string $status, string $source): array => [
            'parameter' => $symbol, 'label' => $label, 'value' => $value, 'unit' => $unit,
            'caution_at' => $caution, 'critical_at' => $critical, 'status' => $status, 'probable_source' => $source,
        ];

        $analysis = [
            'sample' => ['lab_name' => 'Example Laboratory', 'sample_no' => 'L-24-01234', 'sample_date' => date('Y-m-d', strtotime('-3 days')),
                'machine_hours' => 12450, 'oil_hours' => 480, 'oil_changed' => false],
            'summary' => 'Iron and copper are rising compared with normal wear for this engine, and silicon points to dirt getting '
                . 'past the air intake. The oil itself is still in usable condition: viscosity and base number are within limits. '
                . 'Inspect the air intake system and resample after the next 250 hours.',
            'severity_reason' => 'Silicon is above its caution limit and iron is close to it.',
            'wear_metals' => [
                $row('Fe', 'Iron', 68, 'ppm', 70, 100, 'ok', 'Cylinder liners, crankshaft, gears'),
                $row('Cu', 'Copper', 31, 'ppm', 25, 50, 'caution', 'Bearings, oil cooler, bushings'),
                $row('Pb', 'Lead', 4, 'ppm', 20, 40, 'ok', 'Bearing overlay'),
                $row('Al', 'Aluminium', 6, 'ppm', 15, 25, 'ok', 'Pistons, blower, bearings'),
                $row('Cr', 'Chromium', 2, 'ppm', 10, 20, 'ok', 'Piston rings, liners'),
            ],
            'contamination' => [
                $row('Si', 'Silicon', 32, 'ppm', 20, 30, 'critical', 'Dirt through the air intake or breather'),
                $row('Na', 'Sodium', 6, 'ppm', 30, 60, 'ok', 'Coolant additive'),
                $row('water', 'Water', 0.05, '%', 0.2, 0.5, 'ok', 'Condensation, coolant'),
            ],
            'fluid_properties' => [
                $row('visc100', 'Viscosity at 100 °C', 14.2, 'cSt', 12.5, 11.5, 'ok', ''),
                $row('TBN', 'Base number', 6.8, 'mg KOH/g', 5, 3, 'ok', ''),
                $row('soot', 'Soot', 0.6, '%', 1.5, 3, 'ok', ''),
            ],
            'additives' => [
                $row('Zn', 'Zinc', 1180, 'ppm', null, null, 'no_limit', 'Anti-wear additive'),
                $row('Ca', 'Calcium', 2950, 'ppm', null, null, 'no_limit', 'Detergent additive'),
            ],
            'findings' => [
                ['heading' => 'Dirt entry', 'detail' => 'Silicon at 32 ppm with rising iron and copper is the usual sign of abrasive wear from unfiltered air.'],
                ['heading' => 'Oil condition', 'detail' => 'Viscosity, base number and soot are within limits, so the oil does not need changing for its own sake.'],
            ],
            'recommendations' => [
                ['priority' => 'immediate', 'action' => 'Inspect the air filter housing, intake hoses and clamps for leaks.'],
                ['priority' => 'high', 'action' => 'Replace the air filter element if it was not changed at the last service.'],
                ['priority' => 'routine', 'action' => 'Keep the current oil drain interval.'],
            ],
            'next_sample' => 'In 250 hours, to confirm silicon has dropped after the intake repair.',
            'data_gaps' => ['No particle count was reported by the laboratory.'],
        ];

        return [
            'id' => 0,
            'report_no' => 'OA-SAMPLE',
            'severity' => 'critical',
            'status' => 'approved',
            'analysis_json' => json_encode($analysis),
            'client_name' => 'Example Mining (Pty) Ltd',
            'tag' => 'HT-012',
            'manufacturer' => 'Caterpillar',
            'model' => '777G',
            'component_type' => 'Engine',
            'application' => 'diesel_engine',
            'oil_type' => 'SAE 15W-40',
            'oil_grade' => 'API CK-4',
            'lab_name' => 'Example Laboratory',
            'reviewer_name' => 'A. Analyst',
            'reviewed_at' => date('Y-m-d H:i:s'),
            'released_at' => null,
            'analyst_notes' => null,
            'letterhead_path' => null,
            'logo_path' => null,
        ];
    }
}
