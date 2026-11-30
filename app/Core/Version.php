<?php
declare(strict_types=1);

namespace App\Core;

/**
 * The running version, from the VERSION file, always with a leading "v"
 * (release folders and GitHub tags are named like v1.1.0).
 */
final class Version
{
    public static function current(): string
    {
        $file = BASE_PATH.'/VERSION';
        clearstatcache(true, $file);
        $version = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return $version === '' ? 'dev' : 'v'.ltrim($version, 'v');
    }
}
