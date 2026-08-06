<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Extracts text from a lab PDF.
 *
 * Strategy:
 *  1. smalot/pdfparser if Composer dependencies are installed (best quality)
 *  2. built-in fallback that inflates FlateDecode streams and pulls text
 *     operators - works for most digitally-generated lab reports
 *  3. if both yield too little text the PDF is almost certainly a scan;
 *     we flag it so the worker can route to the vision model instead.
 */
final class PdfExtractor
{
    /** Below this many characters we assume the PDF is a scanned image. */
    public const MIN_USABLE_CHARS = 200;

    /**
     * @return array{text:string, method:string, pages:?int, scanned:bool}
     */
    public function extract(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('PDF not readable: ' . basename($path));
        }

        $text  = '';
        $pages = null;
        $method = 'text';

        // ---- 1. smalot/pdfparser ------------------------------------
        if (class_exists(\Smalot\PdfParser\Parser::class)) {
            try {
                $parser = new \Smalot\PdfParser\Parser();
                $pdf    = $parser->parseFile($path);
                $text   = (string) $pdf->getText();
                $pages  = count($pdf->getPages());
            } catch (\Throwable $e) {
                error_log('pdfparser failed, falling back: ' . $e->getMessage());
                $text = '';
            }
        }

        // ---- 2. built-in fallback -----------------------------------
        if (mb_strlen(trim($text)) < self::MIN_USABLE_CHARS) {
            $fallback = $this->fallbackExtract($path);
            if (mb_strlen(trim($fallback['text'])) > mb_strlen(trim($text))) {
                $text  = $fallback['text'];
                $pages = $fallback['pages'] ?? $pages;
            }
        }

        $text    = $this->normalise($text);
        $scanned = mb_strlen(trim($text)) < self::MIN_USABLE_CHARS;

        if ($scanned) {
            $method = 'vision';
        }

        return [
            'text'    => $text,
            'method'  => $method,
            'pages'   => $pages,
            'scanned' => $scanned,
        ];
    }

    /**
     * Dependency-free extraction.
     * Decompresses FlateDecode content streams and reads Tj / TJ operators.
     *
     * @return array{text:string, pages:?int}
     */
    private function fallbackExtract(string $path): array
    {
        $raw = (string) file_get_contents($path);
        if ($raw === '') {
            return ['text' => '', 'pages' => null];
        }

        // Page count from /Type /Page occurrences (crude but adequate).
        $pages = preg_match_all('#/Type\s*/Page[^s]#', $raw);
        $pages = $pages > 0 ? $pages : null;

        $chunks = [];

        // Every stream ... endstream block.
        if (preg_match_all('#stream\r?\n(.*?)endstream#s', $raw, $matches)) {
            foreach ($matches[1] as $stream) {
                $decoded = @gzuncompress($stream);
                if ($decoded === false) {
                    $decoded = @gzinflate($stream);
                }
                if ($decoded === false) {
                    $decoded = @gzinflate(substr($stream, 2)); // skip zlib header
                }
                if ($decoded === false) {
                    // Possibly an uncompressed stream.
                    $decoded = $stream;
                }
                if (is_string($decoded) && $decoded !== '') {
                    $chunks[] = $this->readTextOperators($decoded);
                }
            }
        }

        return ['text' => implode("\n", array_filter($chunks)), 'pages' => $pages];
    }

    /** Pull literal strings out of PDF text-showing operators. */
    private function readTextOperators(string $content): string
    {
        $out = [];

        // TJ arrays:  [(Fe)-250(28)] TJ
        if (preg_match_all('#\[(.*?)\]\s*TJ#s', $content, $arrays)) {
            foreach ($arrays[1] as $array) {
                if (preg_match_all('#\(((?:\\\\.|[^\\\\()])*)\)#s', $array, $parts)) {
                    $out[] = implode('', array_map([$this, 'unescape'], $parts[1]));
                }
            }
        }

        // Simple Tj:  (Iron) Tj
        if (preg_match_all('#\(((?:\\\\.|[^\\\\()])*)\)\s*Tj#s', $content, $simple)) {
            foreach ($simple[1] as $s) {
                $out[] = $this->unescape($s);
            }
        }

        return implode("\n", $out);
    }

    /** Resolve PDF string escapes. */
    private function unescape(string $s): string
    {
        $map = [
            '\\n' => "\n", '\\r' => "\r", '\\t' => "\t",
            '\\b' => "\x08", '\\f' => "\x0C",
            '\\(' => '(', '\\)' => ')', '\\\\' => '\\',
        ];
        $s = strtr($s, $map);

        // Octal escapes \053
        return (string) preg_replace_callback(
            '#\\\\([0-7]{1,3})#',
            static fn(array $m): string => chr((int) octdec($m[1]) & 0xFF),
            $s
        );
    }

    /** Tidy whitespace, drop control chars, cap length for the prompt. */
    private function normalise(string $text): string
    {
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', ' ', $text);
        $text = (string) preg_replace('/[ \t]+/', ' ', $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);
        $text = trim($text);

        // Guard the token budget. Lab reports are short; 60k chars is generous.
        if (mb_strlen($text) > 60000) {
            $text = mb_substr($text, 0, 60000) . "\n\n[TRUNCATED]";
        }
        return $text;
    }

    /**
     * Render PDF pages to base64 PNG for the vision model.
     * Requires Imagick with Ghostscript - frequently unavailable on shared
     * hosting, so callers must handle the empty-array case.
     *
     * @return string[] base64-encoded PNGs
     */
    public function renderPagesToImages(string $path, int $maxPages = 3): array
    {
        if (!extension_loaded('imagick') || !class_exists(\Imagick::class)) {
            return [];
        }

        try {
            $images = [];
            $im = new \Imagick();
            $im->setResolution(150, 150);
            $im->readImage($path);

            $count = min($im->getNumberImages(), $maxPages);
            for ($i = 0; $i < $count; $i++) {
                $im->setIteratorIndex($i);
                $page = $im->getImage();
                $page->setImageFormat('png');
                $page->setImageBackgroundColor('white');
                $page = $page->flattenImages();
                $images[] = base64_encode($page->getImageBlob());
                $page->clear();
            }
            $im->clear();
            return $images;
        } catch (\Throwable $e) {
            error_log('Imagick render failed: ' . $e->getMessage());
            return [];
        }
    }
}
