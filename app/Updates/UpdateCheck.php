<?php
declare(strict_types=1);

namespace App\Updates;

use App\Core\Version;
use Throwable;

/**
 * Looks for a newer release and remembers the answer in
 * OAR_HOME/update-check.php, so pages can show "update available" without
 * asking GitHub on every visit. cron.php asks GitHub once an hour.
 */
final class UpdateCheck
{
    public function __construct(
        private readonly GitHubReleases $github,
        private readonly Server $server,
    ) {
    }

    /**
     * @return array{release: ?array<string, ?string>, checked_at: int, error: ?string}
     */
    public function run(): array
    {
        try {
            $result = ['release' => $this->github->latest()?->toArray(), 'checked_at' => time(), 'error' => null];
        } catch (Throwable $e) {
            $result = ['release' => $this->last()['release'] ?? null, 'checked_at' => time(), 'error' => $e->getMessage()];
        }
        oar_write_php($this->server->home('update-check.php'), $result);

        return $result;
    }

    /**
     * Check again if the last check is older than $seconds.
     */
    public function runIfDue(int $seconds = 3600): void
    {
        if (time() - (int) ($this->last()['checked_at'] ?? 0) >= $seconds) {
            $this->run();
        }
    }

    /**
     * @return array{release: ?array<string, ?string>, checked_at: int, error: ?string}|null
     */
    public function last(): ?array
    {
        // Every page asks (for the "update available" notice), so a file
        // that can't be read must never break a page.
        try {
            $last = oar_read_php($this->server->home('update-check.php'));

            return is_array($last) ? $last : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The newest release if it is newer than the running version.
     */
    public function available(): ?Release
    {
        $release = $this->last()['release'] ?? null;

        return $release && Release::isNewer((string) $release['version'], Version::current())
            ? Release::fromArray($release)
            : null;
    }
}
