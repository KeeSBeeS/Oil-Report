<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use RuntimeException;

/**
 * Validates and stores uploaded PDFs outside the web root.
 *
 * Trust nothing the browser sends: the extension and the Content-Type header
 * are both attacker-controlled. We check the magic bytes and re-name the file
 * to a generated UUID so the original name never touches the filesystem path.
 */
final class UploadService
{
    /**
     * @param array $file one entry from $_FILES
     * @return array{stored_name:string, path:string, size:int, sha256:string, original_name:string}
     */
    public function store(array $file): array
    {
        $this->assertUploadOk($file);

        $tmp  = $file['tmp_name'];
        $size = (int) $file['size'];
        $max  = (int) Config::get('upload.max_bytes', 20971520);

        if ($size <= 0) {
            throw new RuntimeException('That file is empty.');
        }
        if ($size > $max) {
            throw new RuntimeException(
                sprintf('That file is %s. The limit is %s.', $this->human($size), $this->human($max))
            );
        }

        if (!is_uploaded_file($tmp)) {
            throw new RuntimeException('The upload could not be verified. Try again.');
        }

        // ---- magic bytes, not the extension ----
        $handle = fopen($tmp, 'rb');
        if ($handle === false) {
            throw new RuntimeException('The uploaded file could not be read.');
        }
        $header = (string) fread($handle, 5);
        fclose($handle);

        if (strncmp($header, '%PDF-', 5) !== 0) {
            throw new RuntimeException('That file is not a PDF. Upload the lab report as a PDF.');
        }

        // ---- finfo as a second opinion ----
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime  = (string) $finfo->file($tmp);
            $allowed = (array) Config::get('upload.allowed_mime', ['application/pdf']);
            if (!in_array($mime, $allowed, true)) {
                throw new RuntimeException('That file type is not accepted. Upload a PDF.');
            }
        }

        $sha256 = (string) hash_file('sha256', $tmp);

        $dir = (string) Config::get('paths.uploads');
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('The upload folder is not available. Contact your administrator.');
        }
        if (!is_writable($dir)) {
            throw new RuntimeException('The upload folder is not writable. Contact your administrator.');
        }

        $storedName = $this->uuid() . '.pdf';
        $target     = $dir . '/' . $storedName;

        if (!move_uploaded_file($tmp, $target)) {
            throw new RuntimeException('The file could not be saved. Try again.');
        }
        @chmod($target, 0640);

        return [
            'stored_name'   => $storedName,
            'path'          => $target,
            'size'          => $size,
            'sha256'        => $sha256,
            'original_name' => $this->safeOriginalName((string) $file['name']),
        ];
    }

    private function assertUploadOk(array $file): void
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        $messages = [
            UPLOAD_ERR_INI_SIZE   => 'That file is larger than the server allows.',
            UPLOAD_ERR_FORM_SIZE  => 'That file is larger than the form allows.',
            UPLOAD_ERR_PARTIAL    => 'The upload was interrupted. Try again.',
            UPLOAD_ERR_NO_FILE    => 'Choose a PDF to upload.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server has no temporary folder configured.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the file to disk.',
            UPLOAD_ERR_EXTENSION  => 'A server extension blocked the upload.',
        ];

        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException($messages[$error] ?? 'The upload failed.');
        }
    }

    /** Keep a readable original name for display only - never used as a path. */
    private function safeOriginalName(string $name): string
    {
        $name = basename($name);
        $name = (string) preg_replace('/[^\w.\- ]+/u', '_', $name);
        return mb_substr($name, 0, 200);
    }

    private function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    private function human(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }
        return round($bytes / 1024) . ' KB';
    }

    /** Store a letterhead or logo image for a client. */
    public function storeLetterhead(array $file, int $clientId, string $kind = 'letterhead'): string
    {
        $this->assertUploadOk($file);

        $tmp = $file['tmp_name'];
        if (!is_uploaded_file($tmp)) {
            throw new RuntimeException('The upload could not be verified.');
        }

        $info = @getimagesize($tmp);
        if ($info === false) {
            throw new RuntimeException('That file is not an image. Upload a PNG or JPG.');
        }

        $allowed = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg'];
        if (!isset($allowed[$info[2]])) {
            throw new RuntimeException('Letterhead images must be PNG or JPG.');
        }

        if ((int) $file['size'] > 5 * 1024 * 1024) {
            throw new RuntimeException('Letterhead images must be under 5 MB.');
        }

        $dir = (string) Config::get('paths.letterhead');
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('The letterhead folder is not available.');
        }

        $name   = sprintf('client-%d-%s-%s.%s', $clientId, $kind, substr(bin2hex(random_bytes(4)), 0, 8), $allowed[$info[2]]);
        $target = $dir . '/' . $name;

        // Downscale on the way in so a hi-res logo/letterhead doesn't bloat the
        // report PDF. Logos are small (header), letterheads span the page width.
        $maxWidth = in_array($kind, ['logo', 'platform'], true) ? 500 : 1600;
        if ($this->saveDownscaled($tmp, $target, (int) $info[0], (int) $info[1], (int) $info[2], $maxWidth)) {
            @chmod($target, 0640);
            return $name;
        }

        // Fallback: store the original bytes (GD missing or re-encode failed).
        if (!move_uploaded_file($tmp, $target)) {
            throw new RuntimeException('The image could not be saved.');
        }
        @chmod($target, 0640);

        return $name;
    }

    /**
     * Re-encode an uploaded image at most $maxWidth wide into $target.
     * Returns false to signal "use the original" (GD missing / not oversized /
     * any failure) - never throws so a dodgy image can't break the upload.
     */
    private function saveDownscaled(string $tmp, string $target, int $w, int $h, int $type, int $maxWidth): bool
    {
        if (!function_exists('imagecreatefromstring') || $w <= 0 || $h <= 0) {
            return false;
        }
        // Only bother when it's actually oversized or a heavy file.
        if ($w <= $maxWidth && (int) @filesize($tmp) < 300 * 1024) {
            return false;
        }

        $bytes = @file_get_contents($tmp);
        if ($bytes === false) {
            return false;
        }
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return false;
        }

        $newW = min($w, $maxWidth);
        $newH = (int) max(1, round($h * ($newW / $w)));
        $dst  = imagecreatetruecolor($newW, $newH);

        if ($type === IMAGETYPE_PNG) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);

        $ok = $type === IMAGETYPE_PNG
            ? @imagepng($dst, $target, 6)
            : @imagejpeg($dst, $target, 85);

        imagedestroy($src);
        imagedestroy($dst);

        return (bool) $ok;
    }
}
