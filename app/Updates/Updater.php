<?php
declare(strict_types=1);

namespace App\Updates;

use App\Core\Version;
use RuntimeException;
use Throwable;

/**
 * Installs updates and rolls them back.
 *
 * An update happens in two requests. start() runs in the old release: it
 * downloads, backs up, unpacks, switches and records the update as pending.
 * finish() then runs in the new release, so the database changes come from
 * the new code; if they or the health check fail, it switches back and
 * restores the backup. While an update is pending, the front door switches
 * back if the new release can't start at all, and cron.php undoes it if it
 * was never finished.
 */
final class Updater
{
    public function __construct(
        private readonly Server $server,
        private readonly GitHubReleases $github,
        private readonly DatabaseBackup $backups,
        private readonly Migrator $migrator,
        private readonly HealthCheck $health,
        private readonly History $history,
        private readonly int $keepReleases = 3,
        private readonly int $keepBackups = 5,
        private readonly int $windowMinutes = 15,
    ) {
    }

    /**
     * @return array{from: string, to: string, token: string, backup: ?string, migrated: bool, until: int}|null
     */
    public function pending(): ?array
    {
        $pending = oar_read_php($this->server->home('update-pending.php'));

        return is_array($pending) ? $pending : null;
    }

    /**
     * Why the last update was undone, until an administrator dismisses it.
     *
     * @return array{version: string, reason: string, database_restored: bool, at: int}|null
     */
    public function lastFailure(): ?array
    {
        $failure = oar_read_php($this->server->home('update-failed.php'));

        return is_array($failure) ? $failure : null;
    }

    public function dismissFailure(): void
    {
        oar_remove($this->server->home('update-failed.php'));
    }

    /**
     * Runs in the version Oil Analysis switched back to: log the failure if
     * the front door or cron.php undid the update (the application wasn't
     * running to log it then), and remove the failed version so nobody
     * switches to it.
     *
     * @param  array<string, mixed>|null  $user
     */
    public function acknowledgeFailure(?array $user): void
    {
        $failure = $this->lastFailure();
        if (! $failure || ! empty($failure['acknowledged'])) {
            return;
        }

        if (empty($failure['logged'])) {
            UpdateLog::record('update_failed', $user, ['from' => $this->server->current(), 'to' => $failure['version'], 'reason' => $failure['reason']]);
        }
        if ($failure['version'] !== $this->server->current()) {
            Server::deleteDirectory($this->server->release($failure['version']));
        }
        oar_write_php($this->server->home('update-failed.php'), ['acknowledged' => true] + $failure);
    }

    /**
     * Prepare and switch to $release. Returns the token for finish().
     *
     * @param  array<string, mixed>|null  $user
     */
    public function start(Release $release, ?array $user): string
    {
        $current = $this->server->current();
        if ($this->pending()) {
            throw new RuntimeException('Another update is still being finished.');
        }
        if (! Release::isNewer($release->version, $current)) {
            throw new RuntimeException("{$release->version} is not newer than {$current}.");
        }

        @set_time_limit(600);
        ignore_user_abort(true);

        $zip = $this->github->download($release, $this->server->home('updates'));
        try {
            // Left over from an earlier attempt that didn't finish.
            Server::deleteDirectory($this->server->release($release->version));
            oar_setup_unpack($zip, $this->server->home());
        } finally {
            @unlink($zip);
        }

        $backup = $this->backups->create("{$current}-before-{$release->version}");
        $token = bin2hex(random_bytes(20));

        oar_write_php($this->server->home('update-pending.php'), [
            'from' => $current,
            'to' => $release->version,
            'token' => $token,
            'backup' => $backup,
            'migrated' => false,
            'until' => time() + 60 * $this->windowMinutes,
        ]);
        oar_go_down($this->server->home());

        try {
            $this->server->activate($release->version);
        } catch (Throwable $e) {
            oar_remove($this->server->home('update-pending.php'));
            oar_switch($this->server->home(), $current);
            oar_bring_up($this->server->home());
            throw $e;
        }

        UpdateLog::record('update_started', $user, ['from' => $current, 'to' => $release->version]);
        $this->dismissFailure();

        return $token;
    }

    /**
     * Runs in the new release: apply database changes, check health, and
     * keep the update or undo it. Returns null on success, or why it was undone.
     *
     * @param  array<string, mixed>|null  $user
     */
    public function finish(string $token, ?array $user): ?string
    {
        $pending = $this->pending();
        if (! $pending || ! hash_equals((string) $pending['token'], $token)) {
            throw new RuntimeException('There is no update waiting to be finished.');
        }
        if (Version::current() !== $pending['to']) {
            throw new RuntimeException("Oil Analysis is not running {$pending['to']}.");
        }

        @set_time_limit(600);
        ignore_user_abort(true);

        $problems = [];
        try {
            // An upgrade started by the setup file hasn't backed up yet.
            $pending['backup'] ??= $this->backups->create("{$pending['from']}-before-{$pending['to']}");
            $pending['migrated'] = true;
            oar_write_php($this->server->home('update-pending.php'), $pending);

            $this->migrator->run();
        } catch (Throwable $e) {
            $problems[] = 'Applying the database changes failed: '.$e->getMessage();
        }
        $problems = $problems ?: $this->health->problems();

        if ($problems) {
            $reason = implode(' ', $problems);
            $restored = false;
            if ($pending['migrated'] && $pending['backup']) {
                $this->backups->restore($pending['backup']);
                $restored = true;
            }
            oar_revert_pending($this->server->home(), $reason, false, $restored);
            UpdateLog::record('update_failed', $user, ['from' => $pending['from'], 'to' => $pending['to'], 'reason' => $reason]);
            oar_write_php($this->server->home('update-failed.php'), ['logged' => true] + (array) $this->lastFailure());

            return $reason;
        }

        oar_remove($this->server->home('update-pending.php'));
        oar_bring_up($this->server->home());
        $this->history->add('update', $pending['from'], $pending['to'], $pending['backup'], $user['email'] ?? null);
        $this->server->pruneReleases($this->keepReleases, $pending['from']);
        $this->backups->prune($this->keepBackups, $this->history->referencedBackups());
        $this->dismissFailure();
        UpdateLog::record('update_installed', $user, ['from' => $pending['from'], 'to' => $pending['to']]);

        return null;
    }

    /**
     * Switch to another installed version, optionally restoring the database
     * as that version left it.
     *
     * @param  array<string, mixed>|null  $user
     */
    public function rollback(string $version, bool $withDatabase, ?array $user): void
    {
        $current = $this->server->current();
        if ($this->pending()) {
            throw new RuntimeException('An update is still being finished.');
        }
        if ($version === $current || ! in_array($version, $this->server->installed(), true)) {
            throw new RuntimeException("$version is not an installed version you can switch to.");
        }
        if (! $this->server->hasUpdateManager($version)) {
            throw new RuntimeException("$version has no Update Manager, so you couldn't update again afterwards. Use the recovery page if you must.");
        }
        $target = $withDatabase ? $this->history->backupLeaving($version) : null;
        if ($withDatabase && ! $target) {
            throw new RuntimeException("There is no database backup from $version. Switch the code only, or not at all.");
        }

        @set_time_limit(600);
        ignore_user_abort(true);

        // Always keep a way back to exactly where we are now.
        $safety = $this->backups->create("{$current}-before-rollback-to-{$version}");
        oar_go_down($this->server->home());
        try {
            if ($target) {
                try {
                    $this->backups->restore($target);
                } catch (Throwable $e) {
                    $this->backups->restore($safety);
                    throw $e;
                }
            }
            $this->server->activate($version);
        } finally {
            oar_bring_up($this->server->home());
        }

        $this->history->add('rollback', $current, $version, $safety, $user['email'] ?? null);
        UpdateLog::record('update_rolled_back', $user, ['from' => $current, 'to' => $version, 'database_restored' => (bool) $target]);
    }
}
