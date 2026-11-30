<?php
declare(strict_types=1);

namespace App\Updates;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use Throwable;

/**
 * Builds the Update Manager's parts from the settings, the server folders
 * and the saved GitHub token.
 *
 * Settings (all optional), under "updates" in config.php:
 *   repository     GitHub repository releases come from (KeeSBeeS/Oil-Report)
 *   api_url        GitHub API address
 *   token          GitHub token; usually saved from the Updates page instead
 *   keep_releases  installed versions kept (3)
 *   keep_backups   database backups kept (5)
 *   window         minutes an update may take to finish before it is undone (15)
 */
final class Updates
{
    public static function server(): Server
    {
        return new Server(defined('OAR_HOME') ? OAR_HOME : null, defined('OAR_WEB') ? OAR_WEB : null);
    }

    public static function github(?Server $server = null): GitHubReleases
    {
        return new GitHubReleases(
            (string) Config::get('updates.api_url', 'https://api.github.com'),
            (string) Config::get('updates.repository', 'KeeSBeeS/Oil-Report'),
            self::token($server ?? self::server()),
        );
    }

    public static function check(?Server $server = null): UpdateCheck
    {
        $server ??= self::server();

        return new UpdateCheck(self::github($server), $server);
    }

    public static function migrator(): Migrator
    {
        return new Migrator(Database::pdo(), BASE_PATH.'/database');
    }

    public static function backups(Server $server): DatabaseBackup
    {
        return new DatabaseBackup((array) Config::get('db', []), $server->home('backups'));
    }

    public static function updater(?Server $server = null): Updater
    {
        $server ??= self::server();
        $migrator = self::migrator();

        return new Updater(
            $server,
            self::github($server),
            self::backups($server),
            $migrator,
            new HealthCheck($migrator),
            new History($server),
            (int) Config::get('updates.keep_releases', 3),
            (int) Config::get('updates.keep_backups', 5),
            (int) Config::get('updates.window', 15),
        );
    }

    /**
     * The GitHub token: saved from the Updates page into
     * OAR_HOME/shared/github-token.php, or set in config.php.
     */
    public static function token(Server $server): ?string
    {
        if ($server->available()) {
            $saved = oar_read_php($server->home('shared/github-token.php'));
            if (is_array($saved) && ! empty($saved['token'])) {
                return (string) $saved['token'];
            }
        }
        $configured = Config::get('updates.token');

        return is_string($configured) && $configured !== '' ? $configured : null;
    }

    public static function saveToken(Server $server, ?string $token): void
    {
        $file = $server->home('shared/github-token.php');
        $token === null ? oar_remove($file) : oar_write_php($file, ['token' => $token, 'saved' => time()]);
    }

    /**
     * The newer version administrators are told about on every page, if any.
     * Never breaks a page.
     */
    public static function availableForBanner(): ?string
    {
        if (! defined('OAR_HOME') || ! Auth::isAdmin()) {
            return null;
        }
        try {
            return self::check()->available()?->version;
        } catch (Throwable) {
            return null;
        }
    }
}
