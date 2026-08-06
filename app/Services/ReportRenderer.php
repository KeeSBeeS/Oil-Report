<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\View;
use RuntimeException;

/**
 * Turns an approved report into a letterheaded PDF.
 *
 * Engine preference:
 *   1. mPDF   - proper running headers/footers and page numbering
 *   2. Dompdf - workable fallback
 *   3. neither installed -> the HTML print view stays available, which the
 *      user can print to PDF from the browser. The app never hard-fails here.
 */
final class ReportRenderer
{
    /** Build the printable HTML for a report. */
    public function html(array $report, bool $forPdf = false): string
    {
        $analysis = json_decode((string) $report['analysis_json'], true);
        if (!is_array($analysis)) {
            $analysis = [];
        }

        $settings = $this->settings();

        return View::renderBare('reports/document', [
            'report'   => $report,
            'analysis' => $analysis,
            'settings' => $settings,
            'forPdf'   => $forPdf,
            'letterhead'   => $this->letterheadDataUri($report),
            'logo'         => $this->logoDataUri($report),
            // Platform-wide logo set under Settings; used when the client has
            // none of its own.
            'platformLogo' => $this->imageDataUri($settings['platform_logo_path'] ?? null),
        ]);
    }

    /**
     * Render to PDF on disk.
     * @return string absolute path to the written PDF
     */
    public function toPdf(array $report): string
    {
        $html = $this->html($report, true);

        $dir = (string) Config::get('paths.reports');
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('The reports folder is not available.');
        }

        $filename = sprintf(
            '%s-%d.pdf',
            preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($report['report_no'] ?? 'report')),
            (int) $report['id']
        );
        $path = $dir . '/' . $filename;

        if (class_exists(\Mpdf\Mpdf::class)) {
            $this->renderWithMpdf($html, $path, $report);
        } elseif (class_exists(\Dompdf\Dompdf::class)) {
            $this->renderWithDompdf($html, $path);
        } else {
            throw new RuntimeException(
                'No PDF engine is installed. Run "composer install" on the server, '
                . 'or use the Print view to save the report as a PDF from your browser.'
            );
        }

        @chmod($path, 0640);
        return $path;
    }

    private function renderWithMpdf(string $html, string $path, array $report): void
    {
        // mPDF needs a writable temp dir (it caches font data there). On some
        // shared hosts storage/ is not writable by the web user, which makes
        // mPDF throw - so fall back to the system temp dir when needed.
        $tmp = (string) Config::get('paths.storage') . '/mpdf-tmp';
        if (!is_dir($tmp)) {
            @mkdir($tmp, 0750, true);
        }
        if (!is_dir($tmp) || !is_writable($tmp)) {
            $tmp = sys_get_temp_dir() . '/oar-mpdf';
            @mkdir($tmp, 0750, true);
        }

        $mpdf = new \Mpdf\Mpdf([
            'mode'          => 'utf-8',
            'format'        => 'A4',
            // Margins are set here, not via an @page CSS rule: an @page margin
            // makes this mPDF version mis-compute the usable page height and emit
            // thousands of blank pages. margin_bottom leaves room for the footer.
            'margin_top'    => 16,
            'margin_bottom' => 16,
            'margin_left'   => 14,
            'margin_right'  => 14,
            'tempDir'       => $tmp,
        ]);

        $mpdf->SetTitle('Oil Analysis Report ' . ($report['report_no'] ?? ''));
        $mpdf->SetAuthor((string) Config::get('app.name'));
        $mpdf->SetCreator((string) Config::get('app.name'));

        // Running footer with the company name and page numbers.
        $company = htmlspecialchars((string) ($this->settings()['company_name'] ?? Config::get('app.name', '')));
        $mpdf->SetHTMLFooter(
            '<table width="100%" style="font-size:7.5pt;color:#5b6470;border-top:0.4pt solid #c9d1d9;padding-top:3mm;">'
            . '<tr><td>' . ($company !== '' ? $company . ' &middot; ' : '')
            . 'Report ' . htmlspecialchars((string) ($report['report_no'] ?? '')) . '</td>'
            . '<td align="center">Generated ' . date('j M Y') . '</td>'
            . '<td align="right">Page {PAGENO} of {nbpg}</td></tr></table>'
        );

        // mPDF parses the whole document with PCRE. A large report (long tables,
        // or an embedded letterhead) can exceed the default pcre.backtrack_limit
        // of 1,000,000 and make WriteHTML() throw. Raise the limits for this
        // render; the input is our own trusted HTML, so this is safe.
        $backtrack = ini_get('pcre.backtrack_limit');
        $recursion = ini_get('pcre.recursion_limit');
        ini_set('pcre.backtrack_limit', '50000000');
        ini_set('pcre.recursion_limit', '50000000');

        try {
            $mpdf->WriteHTML($html);
            $mpdf->Output($path, \Mpdf\Output\Destination::FILE);
        } finally {
            if ($backtrack !== false) { ini_set('pcre.backtrack_limit', $backtrack); }
            if ($recursion !== false) { ini_set('pcre.recursion_limit', $recursion); }
        }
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

    /**
     * Embed the letterhead as a data URI.
     * PDF engines cannot read files outside the web root by path, and we do
     * not want them web-reachable, so inline the bytes instead.
     */
    private function letterheadDataUri(array $report): ?string
    {
        // Full page width - allow a bit more resolution.
        return $this->imageDataUri($report['letterhead_path'] ?? null, 1400);
    }

    private function logoDataUri(array $report): ?string
    {
        return $this->imageDataUri($report['logo_path'] ?? null, 700);
    }

    /**
     * Return an image as a base64 data URI, downscaled if it is large.
     *
     * Letterheads and logos are embedded inline in the report HTML. A high-
     * resolution image turns into a multi-megabyte base64 string, which both
     * bloats the PDF and pushes the HTML past PHP's pcre.backtrack_limit so
     * mPDF cannot parse it. Downscaling to a sensible print width (and re-
     * encoding) keeps the payload small. Falls back to the raw bytes when GD is
     * unavailable or the image is already small.
     *
     * @param int $maxWidth largest width to keep, in pixels
     */
    private function imageDataUri(?string $name, int $maxWidth = 1000): ?string
    {
        if (!$name) {
            return null;
        }
        $path = (string) Config::get('paths.letterhead') . '/' . basename($name);
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $info = @getimagesize($path);
        if ($info === false) {
            return null;
        }

        $downscaled = $this->downscaleImage($path, (int) $info[0], (int) $info[1], $maxWidth);
        if ($downscaled !== null) {
            return $downscaled;
        }

        $data = @file_get_contents($path);
        if ($data === false) {
            return null;
        }
        return 'data:' . $info['mime'] . ';base64,' . base64_encode($data);
    }

    /**
     * Re-encode an image at most $maxWidth wide. Returns a data URI, or null to
     * signal "use the original bytes" (GD missing, image already small, or any
     * failure - never throws, so a dodgy image can't break the whole render).
     */
    private function downscaleImage(string $path, int $width, int $height, int $maxWidth): ?string
    {
        if (!function_exists('imagecreatefromstring') || $width <= 0 || $height <= 0) {
            return null;
        }
        // Only worth it when the image is actually oversized, or heavy on disk.
        if ($width <= $maxWidth && (int) @filesize($path) < 400 * 1024) {
            return null;
        }

        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            return null;
        }
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return null;
        }

        $newW = min($width, $maxWidth);
        $newH = (int) max(1, round($height * ($newW / $width)));

        $dst = imagecreatetruecolor($newW, $newH);
        // Preserve PNG transparency.
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $width, $height);

        ob_start();
        // PNG keeps transparency for logos; the file stays modest at this width.
        $ok = imagepng($dst, null, 6);
        $out = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        if (!$ok || $out === '' || $out === false) {
            return null;
        }
        return 'data:image/png;base64,' . base64_encode($out);
    }

    /** @return array<string,string> */
    private function settings(): array
    {
        $rows = Database::select('SELECT key_name, value FROM settings');
        $out  = [];
        foreach ($rows as $r) {
            $out[$r['key_name']] = (string) $r['value'];
        }
        return $out;
    }
}
