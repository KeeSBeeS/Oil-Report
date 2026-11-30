<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;

/**
 * The report letterhead, as on the RapidX ViscoPen web portal's reports: a
 * letterhead image across the top of the first page, and the company's
 * contact details with a short disclaimer in the footer of every page.
 *
 * Set under Settings → Report letterhead. Empty fields use DEFAULTS:
 * ISO-Reliability Partners (the owner's details; the same address and phone
 * as its Yateks Africa division). A default that is empty is left off the
 * report. The letterhead image is the one uploaded in Settings, or the
 * standard one (Report/letterhead.jpg: the "Oil Analysis" mark and the
 * ISO-Reliability Partners logo, built by design/letterhead/make-letterhead.php).
 * A client's logo (or, without one, their letterhead image) is shown small,
 * next to the report title.
 */
final class ReportLetterhead
{
    public const DEFAULTS = [
        'report_company'    => 'ISO-Reliability Partners',
        'report_address'    => 'Unit C7 & C8 MotorCity Germiston, Germiston West, Gauteng, 1401',
        'report_phone'      => '010 449 6414',
        'report_email'      => 'info@iiso.co.za',
        'report_website'    => '',
        'report_disclaimer' => 'Oil analysis shows trends and probable conditions. It does not replace inspection of the equipment.',
    ];

    /** Maximum length of each field (Settings form and saving). */
    public const MAX_LENGTH = [
        'report_company'    => 100,
        'report_address'    => 150,
        'report_phone'      => 50,
        'report_email'      => 100,
        'report_website'    => 100,
        'report_disclaimer' => 200,
    ];

    /** Settings key holding the uploaded letterhead's file name (in paths.letterhead). */
    public const IMAGE_KEY = 'report_letterhead';

    public const STANDARD_IMAGE = __DIR__ . '/Report/letterhead.jpg';

    /**
     * Every letterhead value, defaults filled in.
     *
     * @param  array<string, string>|null  $settings  all settings rows, or null to read them
     * @return array<string, string>
     */
    public static function values(?array $settings = null): array
    {
        $settings ??= self::settings();
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $value = trim((string) ($settings[$key] ?? ''));
            $values[$key] = $value !== '' ? $value : $default;
        }

        return $values;
    }

    /**
     * The uploaded letterhead's path, or null when the standard one is used.
     *
     * @param  array<string, string>|null  $settings
     */
    public static function uploadedImage(?array $settings = null): ?string
    {
        $settings ??= self::settings();

        return self::imagePath($settings[self::IMAGE_KEY] ?? null);
    }

    /**
     * The letterhead across the top of every report: the one uploaded in
     * Settings, else the standard ISO-Reliability Partners one. A client's
     * own image never replaces it; it is shown next to the title instead.
     *
     * @param  array<string, string>|null  $settings
     */
    public static function image(?array $settings = null): string
    {
        return self::uploadedImage($settings) ?? self::STANDARD_IMAGE;
    }

    /**
     * The client's image for next to the report title: their logo, else
     * their letterhead image (Clients), or null when they have neither.
     */
    public static function clientImage(?string $logo, ?string $letterhead): ?string
    {
        return self::imagePath($logo) ?? self::imagePath($letterhead);
    }

    /**
     * The size, in mm, to show an image at so that it fits inside
     * $maxWidth x $maxHeight without being stretched. Every report image is
     * sized this way, so no upload, however tall, can take over the page.
     *
     * @return array{0: float, 1: float}|null  [width, height], or null when it is not a readable image
     */
    public static function fit(?string $path, float $maxWidth, float $maxHeight): ?array
    {
        $info = $path !== null && is_file($path) ? @getimagesize($path) : false;
        if ($info === false || $info[0] <= 0 || $info[1] <= 0) {
            return null;
        }
        $scale = min($maxWidth / $info[0], $maxHeight / $info[1]);

        return [round($info[0] * $scale, 2), round($info[1] * $scale, 2)];
    }

    /**
     * An image as a data URI. PDF engines cannot read files outside the web
     * root by path, and these are not web-reachable, so the bytes are inlined.
     */
    public static function dataUri(?string $path): ?string
    {
        if ($path === null || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $info = @getimagesize($path);
        $data = @file_get_contents($path);
        if ($info === false || $data === false) {
            return null;
        }

        return 'data:' . $info['mime'] . ';base64,' . base64_encode($data);
    }

    /**
     * A short fingerprint of everything on the letterhead, so cached PDFs
     * are made again when it changes.
     *
     * @param  array<string, string>|null  $settings
     */
    public static function fingerprint(?array $settings = null): string
    {
        $image = self::image($settings);

        return substr(sha1(json_encode(self::values($settings)) . '|' . basename($image) . '|' . (string) @filesize($image)), 0, 12);
    }

    /**
     * Save an uploaded letterhead image (already checked by UploadService)
     * and remove the one it replaces.
     */
    public static function useUploaded(string $fileName): void
    {
        self::removeUploaded();
        self::set(self::IMAGE_KEY, $fileName);
    }

    /** Go back to the standard letterhead. */
    public static function removeUploaded(): void
    {
        $old = self::uploadedImage();
        if ($old !== null) {
            @unlink($old);
        }
        self::set(self::IMAGE_KEY, '');
    }

    private static function imagePath(?string $name): ?string
    {
        if ($name === null || trim($name) === '') {
            return null;
        }
        $path = (string) Config::get('paths.letterhead') . '/' . basename($name);

        return is_file($path) ? $path : null;
    }

    private static function set(string $key, string $value): void
    {
        Database::execute(
            'INSERT INTO settings (key_name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$key, $value]
        );
    }

    /** @return array<string, string> */
    private static function settings(): array
    {
        $out = [];
        foreach (Database::select('SELECT key_name, value FROM settings') as $row) {
            $out[(string) $row['key_name']] = (string) $row['value'];
        }

        return $out;
    }
}
